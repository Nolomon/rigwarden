#!/usr/bin/env bash
#
# Rigwarden backup: /usr/local/bin/rigwarden-backup, run daily by
# rigwarden-backup.timer as the rigwarden_backup user.
#
# Dumps the database and the private disk (avatars), encrypts both to a public
# key with age, and uploads the result with credentials that can only add
# objects to a bucket with object lock. The matching private key never touches
# this server, so nobody on it can read a backup, and nobody can delete or
# overwrite one before its retention ends.
#
# Settings (from the systemd unit's environment):
#   RIGWARDEN_BACKUP_REMOTE   rclone destination, such as offsite:rigwarden-backups
#   RIGWARDEN_DATABASE        PostgreSQL database name (default: rigwarden)
#   RIGWARDEN_PRIVATE_DISK    the app's private disk (default: /var/www/rigwarden/storage/app/private)

set -euo pipefail
umask 077

config_dir=/etc/rigwarden-backup
remote=${RIGWARDEN_BACKUP_REMOTE:?Set RIGWARDEN_BACKUP_REMOTE, such as offsite:rigwarden-backups}
database=${RIGWARDEN_DATABASE:-rigwarden}
private_disk=${RIGWARDEN_PRIVATE_DISK:-/var/www/rigwarden/storage/app/private}

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

name="rigwarden-$(date -u +%Y-%m-%dT%H%M%SZ).tar.age"

# A consistent snapshot, taken as a role that can read but not change data.
pg_dump --format=custom --no-owner --no-privileges --file="$work/database.dump" "$database"

# tar fails on any file it can't read, so a permissions problem stops the
# backup instead of leaving avatars out.
tar --create --file="$work/private-disk.tar" \
    --directory="$(dirname "$private_disk")" "$(basename "$private_disk")"

tar --create --directory="$work" database.dump private-disk.tar \
    | age --encrypt --recipients-file="$config_dir/recipients.txt" --output="$work/$name"

# Upload only: no bucket check, no read-back, no listing, which the
# credentials don't allow anyway.
rclone --config="$config_dir/rclone.conf" copyto "$work/$name" "$remote/$name" \
    --s3-no-check-bucket --s3-no-head --no-check-dest

echo "Uploaded $name ($(stat --format=%s "$work/$name") bytes)"
