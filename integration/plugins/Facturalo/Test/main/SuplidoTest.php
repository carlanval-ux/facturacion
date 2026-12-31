<?php
namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Plugins\Facturalo\Lib\Suplido;
use PHPUnit\Framework\TestCase;

final class SuplidoTest extends TestCase
{
    public function testDetectaCasillaODescripcion(): void
    {
        $linea = fn(string $d, bool $s = false) => (object)['descripcion' => $d, 'suplido' => $s];
        $this->assertTrue(Suplido::enLineas([$linea('Tasa registro', true)]));
        $this->assertTrue(Suplido::enLineas([$linea('Honorarios'), $linea('SUPLIDO')]));
        $this->assertTrue(Suplido::enLineas([$linea('Suplidos: tasa del registro')]));
        $this->assertFalse(Suplido::enLineas([$linea('Suministro de suplementos')]));
        $this->assertFalse(Suplido::enLineas([]));
    }
}
