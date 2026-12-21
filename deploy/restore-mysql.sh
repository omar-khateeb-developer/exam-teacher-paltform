#!/usr/bin/env bash
set -euo pipefail

if [ "$#" -lt 1 ]; then
    echo "Usage: $0 <backup_file.sql.gz>"
    exit 1
fi

DB_NAME="${DB_NAME:-exam_platform}"
DB_USER="${DB_USER:-exam_app}"
gunzip -c "$1" | mysql -u "${DB_USER}" -p "${DB_NAME}"
echo "Restored ${DB_NAME} from $1"
