<?php
namespace FacturaScripts\Plugins\Facturalo\Model;

use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Template\ModelTrait;

/** Sesión abierta con billete SSO: de quién es en la gestoría y cuándo se confirmó su acceso. Una por usuario, como la clave de sesión. */
class FacturaloSsoSesion extends ModelClass
{
    use ModelTrait;

    public $nick;
    public $logkeyhash;
    public $sub;
    public $emp;
    public $comprobado;
    public $intento;

    public static function primaryColumn(): string
    {
        return 'nick';
    }

    public static function tableName(): string
    {
        return 'facturalo_sso_sesiones';
    }
}
