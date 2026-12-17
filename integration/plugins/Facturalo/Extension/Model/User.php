<?php
namespace FacturaScripts\Plugins\Facturalo\Extension\Model;

use Closure;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\Facturalo\Lib\InvitarUsuario;
use FacturaScripts\Plugins\Facturalo\Lib\LimiteUsuarios;

/** Usuarios del tenant: email único (el login por email lo necesita) y límite del plan al crear. */
class User
{
    public function saveBefore(): Closure
    {
        return function () {
            $nuevo = false === $this->exists();
            // solo al crear o cambiar el email: el login guarda el usuario y no debe romperse con duplicados antiguos
            if (($nuevo || $this->hasChanged('email')) && LimiteUsuarios::emailRepetido($this->nick, (string)$this->email)) {
                Tools::log()->error('facturalo-email-usuario-repetido', ['%email%' => $this->email]);
                return false;
            }
            if ($nuevo && LimiteUsuarios::alcanzado()) {
                Tools::log()->error('facturalo-limite-usuarios', ['%limit%' => LimiteUsuarios::limite(), '%url%' => LimiteUsuarios::URL_PLAN]);
                return false;
            }
            return true;
        };
    }

    /** Tras crear un usuario con correo válido se le envía la invitación; si falla, el alta sigue y el admin puede reenviarla. */
    public function saveInsert(): Closure
    {
        return function () {
            if (InvitarUsuario::aplica($this)) {
                $error = InvitarUsuario::enviar($this);
                if (null === $error) {
                    Tools::log()->notice('Invitación enviada a ' . $this->email);
                } else {
                    Tools::log()->warning('No se pudo enviar la invitación a ' . $this->email . '. Puedes reenviarla desde la ficha del usuario.');
                }
            }
            return true;
        };
    }
}
