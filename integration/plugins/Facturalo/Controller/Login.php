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
        return LimiteAcceso::excedido($ip, $username);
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
            parent::loginAction($request);
        }
    }

    protected function twoFactorValidationAction(Request $request): void
    {
        // sin el primer paso superado desde esta IP no se cuenta nada: el núcleo anota antes de comprobarlo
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
