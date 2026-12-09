#!/usr/bin/env bash
#
# Installs PHP on a fresh Ubuntu LTS container with the README's commands,
# adds deploy/php/99-rigwarden.ini, and checks what profile pictures need:
# GD with WebP, EXIF, and PHP-FPM upload limits above the app's 2 MB.

set -euo pipefail

root=$(cd "$(dirname "$0")/../.." && pwd)

docker run --rm -v "$root/deploy/php/99-rigwarden.ini:/tmp/99-rigwarden.ini:ro" ubuntu:24.04 bash -euo pipefail -c '
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -qq
    apt-get install -y -qq software-properties-common >/dev/null
    add-apt-repository -y ppa:ondrej/php >/dev/null
    apt-get install -y -qq php8.6-fpm php8.6-cli php8.6-pgsql php8.6-gd php8.6-intl php8.6-mbstring php8.6-xml php8.6-curl >/dev/null
    cp /tmp/99-rigwarden.ini /etc/php/8.6/fpm/conf.d/

    failures=0
    check() {
        if eval "$2"; then echo "ok: $1"; else echo "FAIL: $1"; failures=$((failures + 1)); fi
    }

    check "PHP-FPM loads gd" "php-fpm8.6 -m | grep -qx gd"
    check "PHP-FPM loads exif" "php-fpm8.6 -m | grep -qx exif"
    check "GD can read and write WebP" "php8.6 -r '\''exit(gd_info()[\"WebP Support\"] ? 0 : 1);'\''"
    check "PHP-FPM upload_max_filesize is 3M" "php-fpm8.6 -i | grep -qE \"^upload_max_filesize => 3M\""
    check "PHP-FPM post_max_size is 4M" "php-fpm8.6 -i | grep -qE \"^post_max_size => 4M\""
    check "PHP-FPM hides its version" "php-fpm8.6 -i | grep -qE \"^expose_php => Off\""

    php-fpm8.6 -v | head -1
    exit "$failures"
'
