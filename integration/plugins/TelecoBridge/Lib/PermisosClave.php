<?php
// La clave de la gestoría lee las cabeceras de las facturas pero nacía sin permiso para leer sus líneas (IVA, retención y recargo por línea).
// Se corrige aquí, y no solo en el alta, para que llegue a las cuentas ya operativas con la actualización normal, sin entrar en ellas.
namespace FacturaScripts\Plugins\TelecoBridge\Lib;

use FacturaScripts\Core\Model\ApiAccess;
use FacturaScripts\Core\Model\ApiKey;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;

final class PermisosClave
{
    const CLAVE = 'teleco-bridge';
    const MARKER = 'telecobridge_lectura_lineas';
    const RECURSO = 'lineafacturaclientes';

    /** Concede solo la lectura, una vez por instalación (no pisa lo que el administrador cambie después). Devuelve true si la ha concedido. */
    public static function apply(): bool
    {
        if (Tools::settings('default', self::MARKER) === '1') {
            return false;
        }
        $claves = ApiKey::all([Where::eq('description', self::CLAVE)], [], 0, 0);
        if (empty($claves)) {
            return false; // el alta crea la clave después de activar el plugin: se reintenta en la siguiente petición
        }
        foreach ($claves as $clave) {
            $acceso = new ApiAccess();
            if (false === $acceso->loadWhere([Where::eq('idapikey', $clave->id), Where::eq('resource', self::RECURSO)])) {
                $acceso->idapikey = $clave->id;
                $acceso->resource = self::RECURSO;
                $acceso->allowpost = $acceso->allowput = $acceso->allowdelete = false; // el modelo nace con todo permitido
            }
            $acceso->allowget = true;
            if (false === $acceso->save()) {
                return false;
            }
        }
        Tools::settingsSet('default', self::MARKER, '1');
        return Tools::settingsSave();
    }
}
