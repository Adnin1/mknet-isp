#!/usr/bin/env bash
# =========================================================================
# MK Net ISP — Enterprise Production Database Backup & Retention Engine
# Governance: Zero-Credentials-On-Command-Line | Atomic Snapshots | DR Audit
# =========================================================================

set -euo pipefail

# Production Configuration Paths (Outside DocumentRoot)
CONFIG_DIR="/var/www/mknet-config"
CNF_FILE="${CONFIG_DIR}/.my.cnf"
BACKUP_DIR="/var/backups/mknet"
RETENTION_DAYS=30
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
TMP_BACKUP="${BACKUP_DIR}/tmp_mknet_${TIMESTAMP}.sql.gz"
FINAL_BACKUP="${BACKUP_DIR}/mknet_${TIMESTAMP}.sql.gz"
CHECKSUM_FILE="${FINAL_BACKUP}.sha256"
LOG_FILE="/var/log/mknet_backup.log"

# Preflight Checks
if [ ! -f "${CNF_FILE}" ]; then
    echo "[$(date -Iseconds)] [ERROR] MariaDB option file missing: ${CNF_FILE}" | tee -a "${LOG_FILE}" >&2
    echo "Please create ${CNF_FILE} with mode 0600 containing [client] credentials." >&2
    exit 1
fi

# Ensure correct permissions on credentials file (must be 0600 or 0400)
PERMS=$(stat -c "%a" "${CNF_FILE}" 2>/dev/null || stat -f "%OLp" "${CNF_FILE}" 2>/dev/null || echo "unknown")
if [ "${PERMS}" != "600" ] && [ "${PERMS}" != "400" ]; then
    echo "[$(date -Iseconds)] [WARN] Hardening permissions on ${CNF_FILE} to 0600..."
    chmod 600 "${CNF_FILE}"
fi

mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

# Cleanup temporary files on unexpected exit
cleanup() {
    if [ -f "${TMP_BACKUP}" ]; then
        rm -f "${TMP_BACKUP}"
    fi
}
trap cleanup EXIT ERR

echo "[$(date -Iseconds)] [INFO] Starting atomic MariaDB snapshot..." >> "${LOG_FILE}"

# Execute mysqldump with credentials read strictly from protected option file.
# Invariants: --single-transaction (InnoDB consistency), --quick, --routines, --triggers.
# Zero passwords in process command line (ps aux safe).
mysqldump --defaults-extra-file="${CNF_FILE}" \
    --single-transaction \
    --quick \
    --routines \
    --triggers \
    mknet_production | gzip -9 -c > "${TMP_BACKUP}"

# Verify exit codes of pipeline
DUMP_STATUS="${PIPESTATUS[0]}"
GZIP_STATUS="${PIPESTATUS[1]}"

if [ "${DUMP_STATUS}" -ne 0 ] || [ "${GZIP_STATUS}" -ne 0 ]; then
    echo "[$(date -Iseconds)] [ERROR] mysqldump failed (code: ${DUMP_STATUS}) or gzip failed (code: ${GZIP_STATUS})" | tee -a "${LOG_FILE}" >&2
    exit 2
fi

# Verify archive integrity
if ! gzip -t "${TMP_BACKUP}"; then
    echo "[$(date -Iseconds)] [ERROR] Gzip integrity check failed for ${TMP_BACKUP}" | tee -a "${LOG_FILE}" >&2
    exit 3
fi

# Atomic promotion to final backup
mv "${TMP_BACKUP}" "${FINAL_BACKUP}"
chmod 600 "${FINAL_BACKUP}"

# Generate SHA-256 Checksum for disaster recovery provenance
sha256sum "${FINAL_BACKUP}" > "${CHECKSUM_FILE}"
chmod 600 "${CHECKSUM_FILE}"

BACKUP_SIZE=$(stat -c "%s" "${FINAL_BACKUP}" 2>/dev/null || stat -f "%z" "${FINAL_BACKUP}" 2>/dev/null || echo "unknown")
echo "[$(date -Iseconds)] [SUCCESS] Backup completed: ${FINAL_BACKUP} (${BACKUP_SIZE} bytes)" | tee -a "${LOG_FILE}"

# Automated Retention Pruning (Remove snapshots older than 30 days)
echo "[$(date -Iseconds)] [INFO] Pruning backups older than ${RETENTION_DAYS} days..." >> "${LOG_FILE}"
find "${BACKUP_DIR}" -name "mknet_*.sql.gz" -mtime "+${RETENTION_DAYS}" -delete
find "${BACKUP_DIR}" -name "mknet_*.sql.gz.sha256" -mtime "+${RETENTION_DAYS}" -delete

exit 0
