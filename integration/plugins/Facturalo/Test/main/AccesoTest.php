<?php
namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Base\MiniLog;
use FacturaScripts\Core\Cache;
use FacturaScripts\Core\DbUpdater;
use FacturaScripts\Core\Html;
use FacturaScripts\Core\Lib\MultiRequestProtection;
use FacturaScripts\Core\Request;
use FacturaScripts\Core\Session;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\Facturalo\Controller\Login;
use FacturaScripts\Plugins\Facturalo\Controller\RecuperarClave;
use FacturaScripts\Plugins\Facturalo\Lib\LimiteAcceso;
use FacturaScripts\Plugins\Facturalo\Lib\Turnstile;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/** SEC-LOGIN-001. Sin llamadas a Cloudflare: Turnstile::$transporte las sustituye. */
final class AccesoTest extends TestCase
{
    /** @var int llamadas a Cloudflare */
    private $llamadas = 0;

    protected function setUp(): void
    {
        LimiteAcceso::vaciar();
        Cache::clear();
        $this->llamadas = 0;
    }

    protected function tearDown(): void
    {
        putenv('FACTURALO_TURNSTILE_SITEKEY');
        putenv('FACTURALO_TURNSTILE_SECRET');
        Turnstile::$transporte = null;
        LimiteAcceso::$recuento = null;
        LimiteAcceso::vaciar();
        (new MultiRequestProtection())->clearSeed();
    }

    public function testSinLasDosClavesEstaInactivo(): void
    {
        $this->assertNull(Turnstile::sitekey());
        $this->assertTrue(Turnstile::superado(null, 'login'));
        putenv('FACTURALO_TURNSTILE_SITEKEY=clave-publica-ficticia');
        $this->assertNull(Turnstile::sitekey());
        $this->assertTrue(Turnstile::superado(null, 'login'));
    }

    public function testActivoSoloPasaConTokenValidoDeEseFormulario(): void
    {
        $this->activar(['success' => true, 'action' => 'login']);
        $this->assertFalse(Turnstile::superado(null, 'login'));
        $this->assertFalse(Turnstile::superado('', 'login'));
        $this->assertFalse(Turnstile::superado(str_repeat('a', 2049), 'login'));
        $this->assertSame(0, $this->llamadas);
        $this->assertTrue(Turnstile::superado('token', 'login'));
        $this->assertFalse(Turnstile::superado('token', 'recuperar'));

        $this->activar(['success' => false, 'error-codes' => ['timeout-or-duplicate']]);
        $this->assertFalse(Turnstile::superado('token', 'login'));
        $this->activar(null); // Cloudflare no responde: se cierra
        $this->assertFalse(Turnstile::superado('token', 'login'));
    }

    public function testElLimitePorParejaNoDejaFueraAOtrosOrigenes(): void
    {
        $this->assertSame(LimiteAcceso::MAX_IP_CUENTA, $this->reservas('10.0.0.1', 'ana', 20));
        $this->assertNotNull(LimiteAcceso::reservar('10.0.0.2', 'ana'));
        $this->assertNull(LimiteAcceso::reservar('10.0.0.1', 'ANA'), 'las mayúsculas no abren un cupo nuevo');
    }

    public function testElLimitePorIpCubreElRociadoDeCuentas(): void
    {
        for ($i = 0; $i < LimiteAcceso::MAX_IP; $i++) {
            $this->assertNotNull(LimiteAcceso::reservar('10.0.0.3', 'cuenta' . $i));
        }
        $this->assertNull(LimiteAcceso::reservar('10.0.0.3', 'otra'));
    }

    public function testElLimitePorCuentaRespetaElOrigenConocido(): void
    {
        LimiteAcceso::exito('10.0.1.1', 'eva');
        for ($i = 0; $i < LimiteAcceso::MAX_CUENTA; $i++) {
            $this->assertNotNull(LimiteAcceso::reservar('10.1.0.' . $i, 'eva'));
        }
        $this->assertNull(LimiteAcceso::reservar('10.2.0.1', 'eva'), 'ataque repartido entre muchas IP');
        $this->assertNotNull(LimiteAcceso::reservar('10.0.1.1', 'eva'), 'el dueño entra desde donde ya entraba');
    }

    public function testLiberarYCaducidad(): void
    {
        $id = LimiteAcceso::reservar('10.0.0.4', 'leo');
        LimiteAcceso::liberar($id);
        for ($i = 0; $i < 20; $i++) {
            LimiteAcceso::anotar('10.0.0.4', 'leo', time() - LimiteAcceso::VENTANA - 1);
        }
        $this->assertFalse(LimiteAcceso::excedido('10.0.0.4', 'leo'));
        Cache::clear();
        $this->assertSame(LimiteAcceso::MAX_IP_CUENTA, $this->reservas('10.0.0.4', 'leo', 10));
        Cache::clear();
        $this->assertTrue(LimiteAcceso::excedido('10.0.0.4', 'leo'), 'persiste aunque se borre la caché');
    }

    public function testElPluginSustituyeElLoginDelNucleo(): void
    {
        $this->assertTrue(is_a('\\FacturaScripts\\Dinamic\\Controller\\Login', Login::class, true));
    }

    public function testSinTokenNoSeCompruebaLaContrasenaNiSeGastaCupo(): void
    {
        $user = $this->usuario('acc-uno');
        $this->activar(['success' => true, 'action' => 'login']);
        $login = new Login('Login');
        for ($i = 0; $i < 20; $i++) {
            $this->entrar($login, $user->nick, 'mala', '');
        }
        $this->assertFalse($login->userHasManyIncidents(Session::getClientIp(), $user->nick));

        for ($i = 0; $i < LimiteAcceso::MAX_IP_CUENTA; $i++) {
            $this->entrar($login, $user->nick, 'mala', 'token');
        }
        $this->assertTrue($login->userHasManyIncidents(Session::getClientIp(), $user->nick));
        $user->delete();
    }

    public function testElSegundoFactorSigueExigiendose(): void
    {
        $user = $this->usuario('acc-mfa');
        $user->enableTwoFactor();
        $this->assertTrue($user->save());
        $this->activar(['success' => true, 'action' => 'login']);

        $login = new Login('Login');
        $this->entrar($login, $user->nick, 'Prueba123', 'token');
        $this->assertSame($user->nick, $login->two_factor_user);
        $this->assertFalse($login->userHasManyIncidents(Session::getClientIp(), $user->nick));
        $user->delete();
    }

    public function testRecuperarClaveExigeElCaptcha(): void
    {
        $this->activar(['success' => true, 'action' => 'recuperar']);
        $this->assertSame('request', $this->recuperar('')->step);
        $this->assertSame('sent', $this->recuperar('token')->step);
    }

    public function testElWidgetSoloSePintaConClaves(): void
    {
        $plantilla = 'Macro/Turnstile.html.twig';
        $this->assertStringNotContainsString('turnstile', Html::render($plantilla, ['accion' => 'login']));
        $this->activar(null);
        $html = Html::render($plantilla, ['accion' => 'login']);
        $this->assertStringContainsString('data-sitekey="clave-publica-ficticia"', $html);
        $this->assertStringNotContainsString('secreto-ficticio', $html);
    }

    public function testSegundoFactorSoloCuentaTrasElPrimerPaso(): void
    {
        $user = $this->usuario('acc-dos');
        $user->enableTwoFactor();
        $this->assertTrue($user->save());
        $this->activar(['success' => true, 'action' => 'login']);
        $login = new Login('Login');

        for ($i = 0; $i < 20; $i++) {
            $this->segundoFactor($login, $user->nick);
        }
        $this->assertFalse($login->userHasManyIncidents(Session::getClientIp(), $user->nick));

        // superado el primer paso, los códigos erróneos sí gastan cupo
        $this->entrar($login, $user->nick, 'Prueba123', 'token');
        for ($i = 0; $i < LimiteAcceso::MAX_IP_CUENTA; $i++) {
            $this->segundoFactor($login, $user->nick, $login->paso ?? '');
        }
        $this->assertTrue($login->userHasManyIncidents(Session::getClientIp(), $user->nick));
        $user->delete();
    }

    public function testSiNoSePuedeRegistrarElIntentoNoHayAcceso(): void
    {
        $user = $this->usuario('acc-tres');
        $user->enableTwoFactor();
        $this->assertTrue($user->save());
        $this->activar(['success' => true, 'action' => 'login']);
        $db = new DataBase();
        $db->connect();
        // la tabla desaparece sin que FacturaScripts se entere: las escrituras fallan
        $this->assertTrue($db->exec('DROP TABLE facturalo_intentos_acceso;'));
        try {
            $this->assertNull(LimiteAcceso::reservar('10.0.0.9', 'ana'));
            $login = new Login('Login');
            $this->entrar($login, $user->nick, 'Prueba123', 'token');
            $this->assertNull($login->two_factor_user);
        } finally {
            DbUpdater::rebuild();
            $user->delete();
        }
    }

    public function testLaTablaSeCreaSolaEnElPrimerUso(): void
    {
        $db = new DataBase();
        $db->connect();
        $this->assertTrue($db->exec('DROP TABLE facturalo_intentos_acceso;'));
        DbUpdater::rebuild();
        $this->assertNotNull(LimiteAcceso::reservar('10.0.0.8', 'ana'));
    }

    public function testElOrigenConocidoCaduca(): void
    {
        LimiteAcceso::anotar('10.0.3.1', 'eva', time() - LimiteAcceso::ORIGEN_CONOCIDO - 1, true);
        for ($i = 0; $i < LimiteAcceso::MAX_CUENTA; $i++) {
            $this->assertNotNull(LimiteAcceso::reservar('10.3.0.' . $i, 'eva'));
        }
        $this->assertNull(LimiteAcceso::reservar('10.0.3.1', 'eva'));
    }

    public function testSegundoFactorSoloDesdeElNavegadorDelPrimerPaso(): void
    {
        $user = $this->usuario('acc-nav');
        $user->enableTwoFactor();
        $this->assertTrue($user->save());
        $this->activar(['success' => true, 'action' => 'login']);
        $login = new Login('Login');
        $this->entrar($login, $user->nick, 'Prueba123', 'token');

        foreach (['', 'otro-navegador'] as $paso) {
            for ($i = 0; $i < 20; $i++) {
                $this->segundoFactor(new Login('Login'), $user->nick, $paso);
            }
        }
        $this->assertFalse($login->userHasManyIncidents(Session::getClientIp(), $user->nick));
        $user->delete();
    }

    public function testSiElRecuentoNoRespondeNoHayAcceso(): void
    {
        LimiteAcceso::$recuento = function () {
            return 0;
        };
        $this->assertNull(LimiteAcceso::reservar('10.0.0.7', 'ana'));
        $this->assertFalse(LimiteAcceso::disponible());
    }

    public function testSiNoSePuedeLiberarUnaReservaQuedaRegistrado(): void
    {
        $id = LimiteAcceso::reservar('10.0.0.6', 'ana');
        $db = new DataBase();
        $db->connect();
        $this->assertTrue($db->exec('CREATE TRIGGER fl_sin_borrado BEFORE DELETE ON facturalo_intentos_acceso'
            . " FOR EACH ROW SIGNAL SQLSTATE '45000';"));
        try {
            MiniLog::clear();
            LimiteAcceso::liberar($id);
            $this->assertNotEmpty(MiniLog::read('audit', ['critical']));
        } finally {
            $db->exec('DROP TRIGGER fl_sin_borrado;');
        }
    }

    private function segundoFactor(Login $login, string $nick, string $paso = ''): void
    {
        $request = new Request(['cookies' => ['flPaso' => $paso], 'request' => [
            'fsNick' => $nick,
            'fsTwoFactorCode' => '000000x',
            'multireqtoken' => $this->token(),
        ]]);
        $method = new ReflectionMethod(Login::class, 'twoFactorValidationAction');
        $method->setAccessible(true);
        $method->invoke($login, $request);
    }

    private function activar(?array $respuesta): void
    {
        putenv('FACTURALO_TURNSTILE_SITEKEY=clave-publica-ficticia');
        putenv('FACTURALO_TURNSTILE_SECRET=secreto-ficticio');
        Turnstile::$transporte = function () use ($respuesta) {
            $this->llamadas++;
            return $respuesta;
        };
    }

    private function reservas(string $ip, string $cuenta, int $veces): int
    {
        $ok = 0;
        for ($i = 0; $i < $veces; $i++) {
            $ok += null === LimiteAcceso::reservar($ip, $cuenta) ? 0 : 1;
        }
        return $ok;
    }

    private function usuario(string $nick): User
    {
        $u = new User();
        $u->nick = $nick;
        $u->email = $nick . '@example.com';
        $this->assertTrue($u->setPassword('Prueba123'));
        $this->assertTrue($u->save());
        return $u;
    }

    private function token(): string
    {
        $protection = new MultiRequestProtection();
        $protection->clearSeed();
        return $protection->newToken();
    }

    private function entrar(Login $login, string $nick, string $password, string $captcha): void
    {
        $request = new Request(['request' => [
            'fsNick' => $nick,
            'fsPassword' => $password,
            'multireqtoken' => $this->token(),
            'cf-turnstile-response' => $captcha,
        ]]);
        $method = new ReflectionMethod(Login::class, 'loginAction');
        $method->setAccessible(true);
        $method->invoke($login, $request);
    }

    private function recuperar(string $captcha): RecuperarClave
    {
        $request = new Request(['request' => [
            'usuario' => 'nadie@example.com',
            'multireqtoken' => $this->token(),
            'cf-turnstile-response' => $captcha,
        ]]);
        $controller = new RecuperarClave('RecuperarClave');
        $method = new ReflectionMethod(RecuperarClave::class, 'requestAction');
        $method->setAccessible(true);
        $method->invoke($controller, $request);
        return $controller;
    }
}
