#!/usr/bin/env bash
# Concede a la clave de un tenant YA aprovisionado los permisos de lectura de la sincronizacion (facturas con lineas, recibos, pagos, series, cambios).
# No rota la clave ni toca el resto de permisos. Root, idempotente:   fs-api-access-sync <slug>
set -Eeuo pipefail
SLUG="${1:?slug}"; [[ "$SLUG" =~ ^[a-z0-9]([a-z0-9-]{0,26}[a-z0-9])$ ]] || { echo slug invalido >&2; exit 1; }
DB="fs_${SLUG//-/_}"; BASE="/srv/fs/$SLUG"
{ echo "SET @id = (SELECT id FROM api_keys WHERE description = 'teleco-bridge' LIMIT 1);"; echo "SELECT IF(@id IS NULL, 'sin clave teleco-bridge', 'ok') AS estado;"; cat /usr/local/share/fs/fs-api-access-sync.sql; } | mysql -uroot "$DB"
rm -rf "$BASE"/shared/MyFiles/Tmp/FileCache/* 2>/dev/null || true   # FS cachea api_keys
echo "[fs-$SLUG] permisos de lectura de sincronizacion aplicados"
