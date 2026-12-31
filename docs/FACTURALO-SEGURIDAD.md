# Facturízate · requisitos de seguridad

## SEC-LOGIN-001 · Protección de accesos con Cloudflare Turnstile

**Estado:** AUTORIZADO por el propietario (31/12/2026), en desarrollo. La autorización cubre el código;
no incluye contratar servicios, desplegar ni activar.

Seguimiento: estándar `red-telecom/red-telecom-suite-standard#75`, proyecto `#76` (repositorio interno).

### Alcance

- Todos los inicios de sesión humanos: administradores, empleados, autónomos, empresas y demás usuarios.
- Formularios de recuperación de contraseña y de registro, cuando existan.
- Cloudflare Turnstile en modalidad de mínima fricción, validado obligatoriamente en el servidor.
- Límite persistente de intentos por IP de confianza y por cuenta, sin permitir el bloqueo masivo de
  usuarios ni revelar qué cuentas existen.
- Protección contra fuerza bruta y uso masivo de credenciales robadas.
- Sin vía directa a la API de autenticación que eluda estas protecciones.
- Compatibilidad con la autenticación multifactor existente.
- Registro y alertas de intentos de acceso anómalos.

### Compatibilidad obligatoria

- Se preservan todas las integraciones empresariales existentes.
- **Sin CAPTCHA** en APIs máquina a máquina, webhooks, importaciones automáticas ni procesos de
  facturación automatizados; conservan su propia autenticación y sus límites.
- Se respeta la arquitectura de FacturaScripts y las personalizaciones propias (plugin antes que núcleo),
  para no dificultar las actualizaciones.

### Aceptación futura

- Inventario de accesos humanos por rol, portal y dispositivo.
- Pruebas legítimas y negativas: sin token, token inválido, caducado o reutilizado, llamada directa,
  bloqueo temporal, MFA e integraciones automáticas.
- Vuelta atrás preparada y verificación real. Claves fuera del repositorio. Sin coste añadido sin
  autorización.

### Implementación (plugin `Facturalo`)

| Acceso humano | Turnstile | Límite persistente |
|---|---|---|
| Login usuario o email (`/login`) | sí | IP, IP+cuenta, cuenta |
| Cambio de contraseña de emergencia (`action=change-password`) | sí | IP, IP+cuenta, cuenta |
| Recuperar contraseña (`/RecuperarClave`, pedir y fijar) | sí | IP |
| Segundo factor | no se repite (exige la contraseña superada antes) | IP, IP+cuenta, cuenta |
| Entrada SSO con billete firmado (`/SsoCanjear`) | no (sin formulario ni contraseña) | su límite propio por IP |

No hay registro público. API, webhooks, importaciones, cron y facturación automática no se tocan.

- **Activación:** variables de entorno `FACTURALO_TURNSTILE_SITEKEY` y `FACTURALO_TURNSTILE_SECRET` en el
  proceso PHP. Con las dos, el servidor exige el token y, si Cloudflare no responde, **rechaza** el acceso.
  Si falta alguna, Turnstile queda inactivo. Para volver atrás basta con quitarlas y recargar PHP.
- **Límites** (ventana de 15 minutos, activos aunque Turnstile no lo esté): 10 intentos fallidos por IP,
  6 por IP y cuenta, 30 por cuenta. El límite por cuenta no afecta a una IP desde la que esa cuenta entró
  en los últimos 30 días.
  Si no se puede registrar o contar el intento, el acceso se deniega con un aviso. El segundo factor
  solo se admite desde el navegador que superó la contraseña.
- **Tabla:** `facturalo_intentos_acceso` se crea sola en el primer uso (hace falta `Dinamic` reconstruido).
  Si no pudiera crearse o escribirse, nadie entra con contraseña: revisar permisos de la base de datos o
  volver a la versión anterior. La entrada SSO no depende de ella.
- **IP de confianza:** la que resuelve `Core/Lib/ClientIp` (proxies propios en `FS_TRUSTED_PROXIES`).
  **Antes de activar**, comprobar en cada tenant que `FS_TRUSTED_PROXIES` solo lista los proxies propios,
  que estos sobrescriben `X-Forwarded-For` y `CF-Connecting-IP` en lugar de reenviar lo que mande el
  cliente, que la aplicación no es accesible saltándose el proxy y que la IP registrada es la del visitante.
- **Widget:** ya creado en Cloudflare («FACTURIZATE - login», dominios `facturizate.com` y
  `facturalo.redtelecom.app`). En otro dominio no funcionará hasta añadirlo al widget.
- **Registro:** rechazos y bloqueos en el canal `audit` del registro de FacturaScripts. No hay aviso activo
  (correo o similar): queda pendiente.
- Requiere el plugin `Facturalo` activo y reconstruir `Dinamic` al desplegar (`/deploy`).
