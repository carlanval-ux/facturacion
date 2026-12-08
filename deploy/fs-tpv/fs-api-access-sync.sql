-- Permisos de LECTURA de la clave 'teleco-bridge' para la sincronizacion incremental de la gestoria (solo allowget; sin escritura).
-- Se incluye desde fs-bootstrap-tenant.sh y fs-api-access-sync.sh. Requiere @id = api_keys.id de la clave. Idempotente (no pisa permisos existentes).
INSERT INTO api_access (idapikey, resource, allowget, allowpost, allowput, allowdelete)
SELECT @id, r.resource, 1, 0, 0, 0 FROM (
  SELECT 'lineafacturaclientes' AS resource UNION SELECT 'reciboclientes' UNION SELECT 'pagoclientes'
  UNION SELECT 'facturaproveedores' UNION SELECT 'lineafacturaproveedores' UNION SELECT 'reciboproveedores' UNION SELECT 'pagoproveedores'
  UNION SELECT 'series' UNION SELECT 'impuestos' UNION SELECT 'retenciones' UNION SELECT 'cambios'
) r
WHERE NOT EXISTS (SELECT 1 FROM api_access a WHERE a.idapikey = @id AND a.resource = r.resource);
