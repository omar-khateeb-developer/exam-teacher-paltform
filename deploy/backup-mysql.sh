#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/exam-platform}"
DB_NAME="${DB_NAME:-exam_platform}"
DB_USER="${DB_USER:-exam_app}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"

mkdir -p "${BACKUP_DIR}"
mysqldump -u "${DB_USER}" -p --single-transaction --routines --triggers "${DB_NAME}" | gzip > "${BACKUP_DIR}/${DB_NAME}_${TIMESTAMP}.sql.gz"
find "${BACKUP_DIR}" -type f -name "*.sql.gz" -mtime +14 -delete
echo "Backup created: ${BACKUP_DIR}/${DB_NAME}_${TIMESTAMP}.sql.gz"
