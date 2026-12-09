#!/usr/bin/env bash
# Correo de SISTEMA de Facturizate (recuperar contrasena): buzon noreply@facturizate.com (SMTP de Hostinger).
# Se guarda en /etc/fs/smtp-sistema.pool y se pone en el pool PHP-FPM de cada tenant (FACTURALO_SMTP_*).
# La contrasena se teclea AQUI (entrada oculta): no va en argumentos, ni en el historial, ni en el chat.
# Uso (root en rt-tpv):  sudo bash set-smtp-sistema.sh [slug ...]   (sin slugs: todos los de /srv/fs/*)
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "Ejecutalo con sudo."; exit 1; }
CUENTA=noreply@facturizate.com
read -rsp "Contrasena de $CUENTA (no se muestra): " S </dev/tty; echo
[ ${#S} -ge 8 ] || { echo "Contrasena demasiado corta; abortado."; exit 1; }
BAD='["\`$]'
[[ "$S" =~ $BAD ]] && { echo "La contrasena no puede llevar comillas dobles, barra invertida, acento grave ni dolar (cambiala en el buzon)."; exit 1; }
install -d -m 700 /etc/fs
( umask 077; printf 'env[FACTURALO_SMTP_USER] = "%s"\nenv[FACTURALO_SMTP_PASS] = "%s"\nenv[FACTURALO_SMTP_HOST] = "smtp.hostinger.com"\nenv[FACTURALO_SMTP_PORT] = "465"\n' "$CUENTA" "$S" > /etc/fs/smtp-sistema.pool )
PHP=$(ls /etc/php | sort -V | tail -1)
[ $# -gt 0 ] && SLUGS=("$@") || SLUGS=($(ls /srv/fs))
for s in "${SLUGS[@]}"; do
  P="/etc/php/$PHP/fpm/pool.d/fs-$s.conf"; [ -f "$P" ] || { echo "== $s: sin pool (omitido)"; continue; }
  grep -v '^env\[FACTURALO_SMTP_' "$P" > "$P.new"; cat /etc/fs/smtp-sistema.pool >> "$P.new"
  chown --reference="$P" "$P.new"; chmod 640 "$P.new"; mv "$P.new" "$P"; echo "== $s: correo de sistema en el pool"
done
unset S
php-fpm"$PHP" -t && systemctl reload "php$PHP-fpm" && echo "PHP-FPM recargado."
