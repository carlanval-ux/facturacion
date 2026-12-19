<?php
namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Model\Role;
use FacturaScripts\Plugins\Facturalo\Lib\RolAdministracion;
use PHPUnit\Framework\TestCase;

final class RolAdministracionTest extends TestCase
{
    public function testNuncaDaUsuariosCorreoNiAjustes(): void
    {
        foreach (['ListUser', 'EditUser', 'ConfigEmail', 'EditRole', 'EditSettings', 'EditEmailNotification', 'EditApiKey', 'AdminPlugins', 'PlataformaStaff', 'ListEmpresa', 'EditEmpresa'] as $p) {
            $this->assertNotContains($p, RolAdministracion::PAGINAS, $p);
        }
    }

    public function testIncluyeLaOperacionContable(): void
    {
        foreach (['ListRecurrente', 'CobrarFacturas', 'ListRemesaSepa', 'RecordatorioImpagos', 'ListReport', 'EditFacturaCliente', 'Ayuda'] as $p) {
            $this->assertContains($p, RolAdministracion::PAGINAS, $p);
        }
    }

    /** Necesita base de datos (infraestructura de tests de plugins). */
    public function testCreaElRolUnaVez(): void
    {
        RolAdministracion::apply();
        $rol = new Role();
        $this->assertTrue($rol->load(RolAdministracion::CODIGO));
        $this->assertFalse(RolAdministracion::apply(), 'segunda vez: no hace nada');
    }
}
