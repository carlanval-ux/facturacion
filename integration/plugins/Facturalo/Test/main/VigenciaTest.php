<?php
namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\Facturalo\Lib\Sso;
use FacturaScripts\Plugins\Facturalo\Lib\Vigencia;
use PHPUnit\Framework\TestCase;

final class VigenciaTest extends TestCase
{
    private const SECRET = 'secreto-de-prueba-de-al-menos-32-caracteres';
    private const SUB = '22222222-2222-4222-8222-222222222222';
    private const EMP = '33333333-3333-4333-8333-333333333333';
    private const T0 = 1800000000;

    private int $llamadas = 0;

    protected function setUp(): void
    {
        putenv('FACTURALO_SSO_SECRET=' . self::SECRET);
    }

    protected function tearDown(): void
    {
        putenv('FACTURALO_SSO_SECRET');
        Vigencia::$master = null;
    }

    private function responde(int $estado, $json): void
    {
        Vigencia::$master = function () use ($estado, $json): array {
            $this->llamadas++;
            return [$estado, $json];
        };
    }

    private function sesion(string $logkey): void
    {
        $this->assertTrue(Vigencia::vincular($logkey, self::SUB, self::EMP, self::T0));
    }

    public function testLaPreguntaVaFirmadaYNoValeComoBilleteDeAcceso(): void
    {
        $visto = null;
        Vigencia::$master = function (string $url, array $cuerpo) use (&$visto): array {
            $visto = [$url, $cuerpo['token']];
            return [200, ['vigente' => true]];
        };
        $this->assertTrue(Vigencia::consultar(self::SECRET, self::EMP, self::SUB));
        $this->assertStringEndsWith('/api/facturizate/cuenta/vigencia', $visto[0]);
        $d = json_decode(base64_decode(strtr(explode('.', $visto[1])[1], '-_', '+/')), true);
        $this->assertSame([Vigencia::AUD, self::EMP, self::SUB], [$d['aud'], $d['emp'], $d['sub']]);
        $this->assertNull(Sso::verify(self::SECRET, $visto[1]));
    }

    public function testSoloUnSiExplicitoCuentaComoAcceso(): void
    {
        $this->responde(200, ['vigente' => false]);
        $this->assertFalse(Vigencia::consultar(self::SECRET, self::EMP, self::SUB));
        foreach ([[0, null], [404, ['vigente' => true]], [500, null], [200, null], [200, ['vigente' => 'true']]] as [$estado, $json]) {
            $this->responde($estado, $json);
            $this->assertNull(Vigencia::consultar(self::SECRET, self::EMP, self::SUB));
        }
    }

    public function testRevocadaSeCierraAlVencerLaCacheYNoAntes(): void
    {
        $this->sesion('vg-rev');
        $this->responde(200, ['vigente' => false]);
        $this->assertTrue(Vigencia::sigue('vg-rev', self::T0 + 59));
        $this->assertSame(0, $this->llamadas);
        $this->assertFalse(Vigencia::sigue('vg-rev', self::T0 + 60));
        $this->assertFalse(Vigencia::sigue('vg-rev', self::T0 + 61));
    }

    public function testSinRespuestaAguantaLaGraciaYDespuesSeCierra(): void
    {
        $this->sesion('vg-caida');
        $this->responde(0, null);
        $this->assertTrue(Vigencia::sigue('vg-caida', self::T0 + 100));
        $this->assertTrue(Vigencia::sigue('vg-caida', self::T0 + 110));
        $this->assertSame(1, $this->llamadas, 'no insiste antes del reintento');
        $this->assertFalse(Vigencia::sigue('vg-caida', self::T0 + Vigencia::GRACIA + 1));
    }

    public function testConfirmadaRenuevaElPlazoYSigueAunqueCambieLaClaveDeSesion(): void
    {
        $this->sesion('vg-ok');
        $this->responde(200, ['vigente' => true]);
        $this->assertTrue(Vigencia::sigue('vg-ok', self::T0 + 800));
        $this->assertTrue(Vigencia::reenlazar('vg-ok', 'vg-nueva', self::T0 + 800));
        $this->responde(200, ['vigente' => false]);
        $this->assertFalse(Vigencia::sigue('vg-nueva', self::T0 + 900));
    }

    public function testUnaSesionConContrasenaPropiaNoSePregunta(): void
    {
        $this->sesion('vg-local');
        $this->sesion('vg-local-2');
        $this->responde(200, ['vigente' => false]);
        $this->assertTrue(Vigencia::sigue('clave-de-login-propio', self::T0 + 5000));
        $this->assertTrue(Vigencia::sigue('otra-clave-propia', self::T0 + 5000));
        $this->assertSame(0, $this->llamadas);
    }

    public function testDosEntradasDelMismoUsuarioSeCompruebanLasDos(): void
    {
        $this->sesion('vg-doble-a');
        $this->sesion('vg-doble-b');
        $this->responde(200, ['vigente' => false]);
        $this->assertFalse(Vigencia::sigue('vg-doble-a', self::T0 + 60));
        $this->assertFalse(Vigencia::sigue('vg-doble-b', self::T0 + 60));
    }

    public function testAlRevocarLaCookieDejaDeValerEnElServidor(): void
    {
        $u = new User();
        $u->nick = 'vg-cookie';
        $u->email = 'vg-cookie@example.com';
        $this->assertTrue($u->setPassword('Prueba123'));
        $logkey = $u->newLogkey('127.0.0.1');
        $this->assertTrue($u->save());
        $this->sesion($logkey);
        $this->responde(200, ['vigente' => false]);

        $this->assertFalse(Vigencia::cerrarSiRevocada('vg-cookie', $logkey, self::T0 + 60));
        $despues = new User();
        $this->assertTrue($despues->load('vg-cookie'));
        $this->assertFalse($despues->verifyLogkey($logkey));
        $this->assertTrue($despues->delete());
    }
}
