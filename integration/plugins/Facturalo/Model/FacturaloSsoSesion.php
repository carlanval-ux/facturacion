<?php
namespace FacturaScripts\Plugins\Facturalo\Model;

use FacturaScripts\Core\Template\ModelClass;
use FacturaScripts\Core\Template\ModelTrait;

/** Sesión abierta con billete SSO (por la huella de su clave de sesión): de quién es en la gestoría y cuándo se confirmó su acceso. */
class FacturaloSsoSesion extends ModelClass
{
    use ModelTrait;

    public $logkeyhash;
    public $sub;
    public $emp;
    public $comprobado;
    public $intento;

    public static function primaryColumn(): string
    {
        return 'logkeyhash';
    }

    public static function tableName(): string
    {
        return 'facturalo_sso_sesiones';
    }
}
