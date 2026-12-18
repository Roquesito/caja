#!/usr/bin/env bash
# Respaldo diario automático para cron (ej. todos los días a las 20:00):
#   0 20 * * * /Users/jcpizco/Sites/caja/database/backup_cron.sh >> /Users/jcpizco/Sites/caja/storage/backups/cron.log 2>&1
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PHP_BIN="${PHP_BIN:-$(command -v php)}"

"$PHP_BIN" "$SCRIPT_DIR/backup_cli.php"
