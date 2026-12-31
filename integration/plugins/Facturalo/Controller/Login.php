<?php
namespace FacturaScripts\Plugins\Facturalo\Controller;

use FacturaScripts\Core\Cache;
use FacturaScripts\Core\Controller\Login as CoreLogin;
use FacturaScripts\Core\Request;
use FacturaScripts\Core\Session;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\Facturalo\Lib\LimiteAcceso;
use FacturaScripts\Plugins\Facturalo\Lib\Turnstile;

/**
 * Login del núcleo con Turnstile y límite de intentos persistente (SEC-LOGIN-001).
 * El segundo factor no repite el CAPTCHA: el núcleo solo lo admite tras una contraseña ya superada.
 */
class Login extends CoreLogin
{
    const COOKIE_PASO = 'flPaso';

    /** @var string testigo del navegador que superó la contraseña y tiene pendiente el segundo factor */
    public $paso = '';

    public function clearIncidents(): void
    {
        LimiteAcceso::vaciar();
    }

    public function releaseAttempt(string $id): void
    {
        LimiteAcceso::liberar($id);
    }

    public function reserveAttempt(string $ip, string $user = ''): ?string
    {
        return LimiteAcceso::reservar($ip, $user);
    }

    public function saveIncident(string $ip, string $user = '', ?int $time = null): void
    {
        LimiteAcceso::anotar($ip, $user, $time);
    }

    public function userHasManyIncidents(string $ip, string $username = ''): bool
    {
        // sin margen no hay resultado nulo
        return (bool)LimiteAcceso::excedido($ip, $username);
    }

    protected function changePasswordAction(Request $request): void
    {
        if (Turnstile::superado($request->input('cf-turnstile-response'), 'login') && LimiteAcceso::disponible()) {
            parent::changePasswordAction($request);
        }
    }

    protected function loginAction(Request $request): void
    {
        // antes de contar el intento: sin CAPTCHA no se puede gastar el cupo de nadie
        if (Turnstile::superado($request->input('cf-turnstile-response'), 'login') && LimiteAcceso::disponible()) {
            // el pendiente del segundo factor queda ligado a este navegador (ver twoFactorPendingKey)
            $this->paso = bin2hex(random_bytes(16));
            parent::loginAction($request);
            if (null !== $this->two_factor_user && false === headers_sent()) {
                setcookie(self::COOKIE_PASO, $this->paso, [
                    'expires' => time() + self::TWO_FACTOR_PENDING_TTL,
                    'path' => Tools::config('route', '/'),
                    'secure' => $request->isSecure(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
    }

    protected function twoFactorPendingKey(string $ip, string $userName): string
    {
        return parent::twoFactorPendingKey($ip, $userName) . '-' . sha1($this->paso);
    }

    protected function twoFactorValidationAction(Request $request): void
    {
        // sin el primer paso superado en este navegador no se cuenta nada: el núcleo anota antes de comprobarlo
        $this->paso = (string)$request->cookie(self::COOKIE_PASO, '');
        $key = $this->twoFactorPendingKey(Session::getClientIp(), (string)$request->input('fsNick'));
        $desde = Cache::get($key);
        if (false === is_int($desde) || time() - $desde > self::TWO_FACTOR_PENDING_TTL) {
            Tools::log()->warning('login-password-fail');
            return;
        }
        if (LimiteAcceso::disponible()) {
            parent::twoFactorValidationAction($request);
        }
    }

    protected function updateUserAndRedirect(User $user, string $ip, Request $request): void
    {
        LimiteAcceso::exito($ip, $user->nick);
        parent::updateUserAndRedirect($user, $ip, $request);
    }
}
