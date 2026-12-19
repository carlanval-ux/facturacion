<?php
namespace FacturaScripts\Plugins\Facturalo\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Plugins\Facturalo\Lib\Sso;

/** Pantalla «Ayuda»: manual de usuario y asistente de consultas (el contenido viene de Teleco por AyudaApi). Cualquier usuario con sesion. */
class Ayuda extends Controller
{
    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'admin';
        $data['title'] = 'Ayuda';
        $data['icon'] = 'fa-solid fa-circle-question';
        $data['showonmenu'] = false;
        return $data;
    }

    /** Sin fila en los roles el nucleo niega la pagina a los no administradores: la ayuda es para cualquier usuario con sesion. */
    public function privateCore(&$response, $user, $permissions)
    {
        $permissions->allowAccess = true;
        parent::privateCore($response, $user, $permissions);
    }

    /** La ayuda solo se ofrece si el tenant esta ligado a su empresa en Teleco y tiene el secreto compartido. */
    public function disponible(): bool
    {
        return null !== Sso::secret() && '' !== Sso::tenantEmp();
    }
}
