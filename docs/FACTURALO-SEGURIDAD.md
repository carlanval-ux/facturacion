# Facturízate · requisitos de seguridad

## SEC-LOGIN-001 · Protección de accesos con Cloudflare Turnstile

**Estado:** PLANIFICADO, pendiente de autorización expresa del propietario (registrado el 31/12/2026).
Este documento no autoriza desarrollar, abrir PR de implementación, contratar servicios, modificar la
autenticación ni tocar producción.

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
