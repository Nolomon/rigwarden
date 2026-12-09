#!/usr/bin/env bash
#
# Runs deploy/nginx/rigwarden.conf in Ubuntu 24.04's own nginx, the one the
# README installs, in a Docker container, and checks what
# the README promises: plain HTTP only ever answers with a 301 to HTTPS, other
# host names get no TLS, only index.php would reach PHP, and request bodies up
# to post_max_size get through while larger ones are refused.
#
# There is no PHP-FPM in the container, so a request nginx passes on to PHP
# answers 502: that is how "reached PHP" shows up here.

set -euo pipefail

root=$(cd "$(dirname "$0")/../.." && pwd)
host=rigwarden.example.com
container=rigwarden-nginx-check
work=$(mktemp -d)
failures=0

cleanup() {
    docker rm -f "$container" >/dev/null 2>&1 || true
    rm -rf "$work"
}
trap cleanup EXIT

# A throwaway certificate where Let's Encrypt keeps the real one, a public
# file, and a challenge token.
mkdir -p "$work/live/$host" "$work/public" "$work/letsencrypt/.well-known/acme-challenge"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=$host" \
    -keyout "$work/live/$host/privkey.pem" -out "$work/live/$host/fullchain.pem" 2>/dev/null
chmod -R a+rX "$work"
echo 'User-agent: *' >"$work/public/robots.txt"
echo 'challenge' >"$work/letsencrypt/.well-known/acme-challenge/token"

volumes=(
    -v "$root/deploy/nginx/rigwarden.conf:/etc/nginx/sites-enabled/rigwarden:ro"
    -v "$work/live:/etc/letsencrypt/live:ro"
    -v "$work/public:/var/www/rigwarden/public:ro"
    -v "$work/letsencrypt:/var/www/letsencrypt:ro"
)

# Install nginx as the README does, replace the default site, check the
# config, and run nginx in the foreground.
docker run -d --name "$container" -p 127.0.0.1:8080:80 -p 127.0.0.1:8443:443 "${volumes[@]}" ubuntu:24.04 bash -euo pipefail -c '
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -qq
    apt-get install -y -qq nginx >/dev/null
    rm /etc/nginx/sites-enabled/default
    nginx -v
    nginx -t
    exec nginx -g "daemon off;"
' >/dev/null

ready=no
for _ in $(seq 1 120); do
    if curl -s -o /dev/null http://127.0.0.1:8080/; then
        ready=yes
        break
    fi
    sleep 1
done

if [[ $ready == no ]]; then
    echo 'FAIL: nginx did not start'
    docker logs "$container" 2>&1 | tail -20
    exit 1
fi

docker logs "$container" 2>&1 | grep -E '^nginx version|syntax is ok|test is successful'

https=(--insecure --resolve "$host:8443:127.0.0.1")

expect() {
    local description=$1 expected=$2 actual=$3

    if [[ $actual == "$expected" ]]; then
        echo "ok: $description"
    else
        echo "FAIL: $description: expected '$expected', got '$actual'"
        failures=$((failures + 1))
    fi
}

# Plain HTTP: a 301 to the same path and query on HTTPS, for every host,
# method and path, including the challenge files.
expect 'HTTP GET redirects to HTTPS' \
    "301 https://$host/miners?page=2" \
    "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H "Host: $host" 'http://127.0.0.1:8080/miners?page=2')"
expect 'HTTP for another host name redirects to the app' \
    "301 https://$host/" \
    "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H 'Host: other.example.net' http://127.0.0.1:8080/)"
expect 'HTTP POST redirects instead of reaching the app' \
    '301' \
    "$(curl -s -o /dev/null -w '%{http_code}' -X POST -d 'x=1' -H "Host: $host" http://127.0.0.1:8080/settings/avatar)"
expect 'HTTP serves no challenge file' \
    '301' \
    "$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $host" http://127.0.0.1:8080/.well-known/acme-challenge/token)"

# HTTPS for the app's host name.
expect 'HTTPS serves public files' \
    '200' \
    "$(curl -s -o /dev/null -w '%{http_code}' "${https[@]}" "https://$host:8443/robots.txt")"
expect 'HTTPS serves the challenge files' \
    '200 challenge' \
    "$(curl -s -w '%{http_code}' -o "$work/challenge" "${https[@]}" "https://$host:8443/.well-known/acme-challenge/token") $(cat "$work/challenge")"
expect 'app routes go to index.php' \
    '502' \
    "$(curl -s -o /dev/null -w '%{http_code}' "${https[@]}" "https://$host:8443/login")"
expect 'no other PHP file reaches PHP' \
    '404' \
    "$(curl -s -o /dev/null -w '%{http_code}' "${https[@]}" "https://$host:8443/uploads/shell.php")"
expect 'dotfiles are not served' \
    '404' \
    "$(curl -s -o /dev/null -w '%{http_code}' "${https[@]}" "https://$host:8443/.env")"

# Request bodies: up to 4 MB (post_max_size) reach PHP, more gets a 413.
head -c $((4 * 1024 * 1024 - 1024)) /dev/zero >"$work/under-limit"
head -c $((4 * 1024 * 1024 + 1)) /dev/zero >"$work/over-limit"
expect 'a body just under 4 MB reaches PHP' \
    '502' \
    "$(curl -s -o /dev/null -w '%{http_code}' "${https[@]}" --data-binary "@$work/under-limit" "https://$host:8443/settings/avatar")"
expect 'a body over 4 MB is refused by nginx' \
    '413' \
    "$(curl -s -o /dev/null -w '%{http_code}' "${https[@]}" --data-binary "@$work/over-limit" "https://$host:8443/settings/avatar")"

# Another host name over HTTPS: the TLS handshake is refused.
if curl -s -o /dev/null --insecure --resolve other.example.net:8443:127.0.0.1 https://other.example.net:8443/; then
    echo 'FAIL: HTTPS for another host name completed a handshake'
    failures=$((failures + 1))
else
    echo 'ok: HTTPS for another host name is refused'
fi

if ((failures > 0)); then
    docker logs "$container" 2>&1 | tail -20
    exit 1
fi
