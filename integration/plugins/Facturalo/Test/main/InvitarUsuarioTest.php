<?php
namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\Facturalo\Lib\InvitarUsuario;
use PHPUnit\Framework\TestCase;

/** Necesita base de datos (infraestructura de tests de plugins). */
final class InvitarUsuarioTest extends TestCase
{
    public function testSoloInvitaConCorreoValidoYUsuarioActivo(): void
    {
        $u = new User();
        $u->enabled = true;

        $u->email = 'ana@example.test';
        $this->assertTrue(InvitarUsuario::aplica($u));

        foreach (['', 'no-es-un-correo', 'pruebas@example.invalid'] as $malo) {
            $u->email = $malo;
            $this->assertFalse(InvitarUsuario::aplica($u), $malo);
        }

        $u->email = 'ana@example.test';
        $u->enabled = false;
        $this->assertFalse(InvitarUsuario::aplica($u), 'usuario desactivado');
    }

    public function testSinCorreoNoSeEnvia(): void
    {
        $u = new User();
        $u->email = 'sin-valido';
        $this->assertSame('correo', InvitarUsuario::enviar($u));
    }
}
