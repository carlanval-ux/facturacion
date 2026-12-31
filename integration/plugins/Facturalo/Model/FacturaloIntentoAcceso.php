<?php
namespace FacturaScripts\Plugins\Facturalo\Model;

use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Template\ModelTrait;

/** Intentos de acceso (IP y cuenta solo como hash). ok = false: fallido o en curso; ok = true: origen ya conocido. */
class FacturaloIntentoAcceso extends ModelClass
{
    use ModelTrait;

    public $id;
    public $ip;
    public $cuenta;
    public $fecha;
    public $ok;

    public static function primaryColumn(): string
    {
        return 'id';
    }

    public static function tableName(): string
    {
        return 'facturalo_intentos_acceso';
    }
}
