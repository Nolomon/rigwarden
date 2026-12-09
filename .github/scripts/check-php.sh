#!/usr/bin/env bash
#
# Installs PHP 8.6 from the ondrej/php PPA on a fresh Ubuntu 24.04 container,
# adds deploy/php/99-rigwarden.ini, and checks what profile pictures need:
# GD with WebP, EXIF, and PHP-FPM upload limits above the app's 2 MB.

set -euo pipefail

root=$(cd "$(dirname "$0")/../.." && pwd)

docker run --rm -i -v "$root/deploy/php/99-rigwarden.ini:/tmp/99-rigwarden.ini:ro" ubuntu:24.04 bash -euo pipefail -s <<'SCRIPT'
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq software-properties-common >/dev/null
add-apt-repository -y ppa:ondrej/php >/dev/null
apt-get install -y -qq php8.6-fpm php8.6-cli php8.6-pgsql php8.6-gd php8.6-intl php8.6-mbstring php8.6-xml php8.6-curl >/dev/null
cp /tmp/99-rigwarden.ini /etc/php/8.6/fpm/conf.d/

# PHP-FPM's own value of an ini setting. Its phpinfo is HTML, not the CLI's
# "name => value" text, so strip both before reading the value.
fpm_ini() {
    php-fpm8.6 -i | sed -e 's/<[^>]*>/ /g' -e 's/=>/ /g' | awk -v name="$1" '$1 == name { value = $2 } END { print value }'
}

failures=0
expect() {
    if [[ $3 == "$2" ]]; then
        echo "ok: $1"
    else
        echo "FAIL: $1: expected '$2', got '$3'"
        failures=$((failures + 1))
    fi
}

expect 'PHP-FPM loads gd' gd "$(php-fpm8.6 -m | grep -x gd || true)"
expect 'PHP-FPM loads exif' exif "$(php-fpm8.6 -m | grep -x exif || true)"
expect 'GD can read and write WebP' yes "$(php8.6 -r 'echo gd_info()["WebP Support"] ? "yes" : "no";')"
expect 'PHP-FPM upload_max_filesize' 3M "$(fpm_ini upload_max_filesize)"
expect 'PHP-FPM post_max_size' 4M "$(fpm_ini post_max_size)"
expect 'PHP-FPM hides its version' Off "$(fpm_ini expose_php)"

php-fpm8.6 -v | head -1
exit "$failures"
SCRIPT
