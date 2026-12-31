<?php
namespace FacturaScripts\Plugins\Facturalo\Lib;

use Closure;
use FacturaScripts\Core\Cache;
use FacturaScripts\Core\Http;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Tools;

/**
 * Cloudflare Turnstile en los formularios de acceso humanos (SEC-LOGIN-001).
 * Inactivo mientras no existan las DOS variables de entorno; activo, falla cerrado.
 * La API, los webhooks, las importaciones y los procesos automáticos no pasan por aquí.
 */
final class Turnstile
{
    const URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** @var Closure|null sustituye la llamada a Cloudflare en las pruebas: fn(array $datos): ?array */
    public static $transporte;

    /** Clave pública del widget, o null si Turnstile está inactivo. */
    public static function sitekey(): ?string
    {
        $key = (string)getenv('FACTURALO_TURNSTILE_SITEKEY');
        return '' !== $key && '' !== (string)getenv('FACTURALO_TURNSTILE_SECRET') ? $key : null;
    }

    /** true si está inactivo o si Cloudflare da por bueno el token para este formulario. */
    public static function superado(?string $token, string $accion): bool
    {
        if (null === self::sitekey()) {
            return true;
        }

        $token = (string)$token;
        if ('' !== $token && strlen($token) <= 2048) {
            $data = [
                'secret' => (string)getenv('FACTURALO_TURNSTILE_SECRET'),
                'response' => $token,
                'remoteip' => Session::getClientIp(),
            ];
            $result = self::$transporte ? (self::$transporte)($data) : Http::post(self::URL, $data)->setTimeout(10)->json(true);
            $action = (string)($result['action'] ?? '');
            if (true === ($result['success'] ?? false) && ('' === $action || $action === $accion)) {
                return true;
            }
        }

        // un aviso por IP mientras dure la caché: un robot no debe llenar el registro
        $key = 'turnstile-rechazo-' . sha1(Session::getClientIp());
        if (null === Cache::get($key)) {
            Cache::set($key, 1);
            Tools::log('audit')->warning('facturalo-turnstile-rechazado', ['%ip%' => Session::getClientIp(), '%form%' => $accion]);
        }
        Tools::log()->warning('facturalo-turnstile-fallo');
        return false;
    }
}
