<?php
namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Model\ApiAccess;
use FacturaScripts\Core\Model\ApiKey;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Plugins\TelecoBridge\Lib\PermisosClave;
use PHPUnit\Framework\TestCase;

/** Necesita base de datos (infraestructura de tests de plugins). */
final class PermisosClaveTest extends TestCase
{
    private array $claves = [];

    protected function setUp(): void
    {
        foreach (ApiKey::all([Where::eq('description', PermisosClave::CLAVE)], [], 0, 0) as $k) {
            $k->delete();
        }
        Tools::settingsSet('default', PermisosClave::MARKER, '0');
        Tools::settingsSet('default', PermisosClave::MARKER_ADJUNTOS, '0');
    }

    protected function tearDown(): void
    {
        foreach ($this->claves as $k) {
            $k->delete();
        }
        Tools::settingsSet('default', PermisosClave::MARKER, '0');
        Tools::settingsSet('default', PermisosClave::MARKER_ADJUNTOS, '0');
        Tools::settingsSave();
    }

    private function clave(string $descripcion): ApiKey
    {
        $k = new ApiKey();
        $k->description = $descripcion;
        $k->enabled = true;
        $k->fullaccess = false;
        $this->assertTrue($k->save());
        return $this->claves[] = $k;
    }

    private function permisos(ApiKey $k, string $recurso = PermisosClave::RECURSO): ?array
    {
        $a = new ApiAccess();
        return $a->loadWhere([Where::eq('idapikey', $k->id), Where::eq('resource', $recurso)])
            ? array_map('boolval', [$a->allowget, $a->allowpost, $a->allowput, $a->allowdelete]) : null;
    }

    public function testCuentaOperativaRecibeSoloLecturaYElRestoNoCambia(): void
    {
        $puente = $this->clave(PermisosClave::CLAVE);
        $otra = $this->clave('otra');
        $f = new ApiAccess();
        $f->idapikey = $puente->id;
        $f->resource = 'facturaclientes';
        $this->assertTrue($f->setAllowed(true, false, false, false));

        $this->assertTrue(PermisosClave::apply());
        $this->assertSame([true, false, false, false], $this->permisos($puente));
        $this->assertSame([true, false, false, false], $this->permisos($puente, PermisosClave::ADJUNTOS));
        $this->assertSame([true, false, false, false], $this->permisos($puente, 'facturaclientes'));
        $this->assertNull($this->permisos($otra), 'las demás claves no se tocan');
    }

    public function testNoPisaLoQueCambieElAdministrador(): void
    {
        $k = $this->clave(PermisosClave::CLAVE);
        $this->assertTrue(PermisosClave::apply());
        $a = new ApiAccess();
        $a->loadWhere([Where::eq('idapikey', $k->id), Where::eq('resource', PermisosClave::RECURSO)]);
        $this->assertTrue($a->setAllowed(false, false, false, false));
        $this->assertFalse(PermisosClave::apply());
        $this->assertSame([false, false, false, false], $this->permisos($k));
    }

    public function testFilaExistenteSinLecturaSeCorrige(): void
    {
        $k = $this->clave(PermisosClave::CLAVE);
        $a = new ApiAccess();
        $a->idapikey = $k->id;
        $a->resource = PermisosClave::RECURSO;
        $this->assertTrue($a->setAllowed(false, false, false, false));
        $this->assertTrue(PermisosClave::apply());
        $this->assertSame([true, false, false, false], $this->permisos($k));
    }

    public function testSinClaveTodaviaSeReintenta(): void
    {
        $this->assertFalse(PermisosClave::apply());
        $k = $this->clave(PermisosClave::CLAVE);
        $this->assertTrue(PermisosClave::apply());
        $this->assertSame([true, false, false, false], $this->permisos($k));
    }
}
