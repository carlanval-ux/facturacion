<?php
namespace FacturaScripts\Plugins\Facturalo\Extension\Controller;

use Closure;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\Facturalo\Lib\InvitarUsuario;

/** Botón «Reenviar invitación» en la ficha de un usuario existente (solo administradores). */
class EditUser
{
    public function loadData(): Closure
    {
        return function ($viewName, $view) {
            if ('EditUser' === $viewName && $this->user->admin && $view->model->exists() && InvitarUsuario::aplica($view->model)) {
                $view->addButton([
                    'action' => 'reenviar-invitacion',
                    'color' => 'info',
                    'confirm' => true,
                    'icon' => 'fa-solid fa-envelope',
                    'label' => 'Reenviar invitación',
                ]);
            }
        };
    }

    public function execPreviousAction(): Closure
    {
        return function ($action) {
            if ('reenviar-invitacion' !== $action) {
                return true;
            }
            $user = new User();
            if (false === $this->user->admin || false === $this->validateFormToken()
                || false === $user->load((string)$this->request->inputOrQuery('code', ''))) {
                Tools::log()->warning('not-allowed-update');
                return true;
            }
            if (null === InvitarUsuario::enviar($user)) {
                Tools::log()->notice('Invitación enviada a ' . $user->email);
            } else {
                Tools::log()->warning('No se pudo enviar la invitación. Revisa que el correo del usuario sea válido y que el correo de la plataforma esté configurado.');
            }
            return true;
        };
    }
}
