#!/usr/bin/env bash
# Pone info@facturizate.com como plantilla de correo de los tenants NUEVOS (/etc/fs-master/email-template.json, root 600).
# La contrasena se teclea AQUI (entrada oculta). Uso en rt-tpv-prod-01:  sudo bash set-email-template-facturizate.sh
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "Ejecutalo con sudo."; exit 1; }
F=/etc/fs-master/email-template.json
read -rsp "Contrasena de info@facturizate.com (no se muestra): " P </dev/tty; echo
[ ${#P} -ge 8 ] || { echo "Contrasena demasiado corta; abortado."; exit 1; }
[ -f "$F" ] && cp -p "$F" "$F.bak-$(date +%Y%m%d%H%M%S)"
umask 077
export P
php -r '$c="info@facturizate.com"; echo json_encode(["mailer"=>"smtp","host"=>"smtp.hostinger.com","port"=>465,"enc"=>"ssl","email"=>$c,"user"=>$c,"password"=>getenv("P"),"lowsecure"=>false]);' > "$F.new"
chown root:root "$F.new"; chmod 600 "$F.new"; mv "$F.new" "$F"; unset P
echo "Plantilla actualizada ($F, copia previa .bak-*). Los tenants nuevos usaran info@facturizate.com."
