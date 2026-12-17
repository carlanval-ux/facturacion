<?php
namespace FacturaScripts\Plugins\Facturalo\Lib;

use FacturaScripts\Core\Lib\Email\ButtonBlock;
use FacturaScripts\Core\Lib\Email\TextBlock;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\EmailSent;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\Facturalo\Controller\RecuperarClave;
use FacturaScripts\Plugins\Facturalo\Model\FacturaloResetToken;

/**
 * Invitación por correo al crear un usuario (o al reenviarla): enlace de un solo uso, 7 días, para elegir contraseña.
 * Reutiliza el flujo y la tabla de RecuperarClave y sale por el correo de la PLATAFORMA (CorreoSistema), nunca por el del tenant.
 */
final class InvitarUsuario
{
    const TTL = 604800;

    /** ¿Tiene sentido invitar a este usuario? (activo, con correo válido y no de marcador de sitio). */
    public static function aplica(User $u): bool
    {
        $email = (string)$u->email;
        return $u->enabled && false !== filter_var($email, FILTER_VALIDATE_EMAIL) && !str_ends_with(strtolower($email), '.invalid');
    }

    /** Error ('correo', 'url', 'envio') o null si se envió. */
    public static function enviar(User $u): ?string
    {
        if (false === self::aplica($u)) {
            return 'correo';
        }
        $base = RecuperarClave::baseUrl();
        if ('' === $base) {
            return 'url';
        }
        foreach (FacturaloResetToken::all([Where::eq('nick', $u->nick)]) as $old) {
            $old->delete();
        }
        $token = bin2hex(random_bytes(32));
        $row = new FacturaloResetToken();
        $row->tokenhash = RecuperarClave::hashToken($token);
        $row->nick = $u->nick;
        $row->expira = time() + self::TTL;
        $row->save();

        try {
            $sent = CorreoSistema::create()
                ->to($u->email)
                ->subject('Te han invitado a Facturizate')
                ->addMainBlock(new TextBlock('Te han creado un acceso a Facturizate. Tu usuario es: ' . $u->nick
                    . '. Pulsa el botón para elegir tu contraseña. El enlace es de un solo uso y caduca en 7 días.'))
                ->addMainBlock(new ButtonBlock('Elegir mi contraseña', $base . '/RecuperarClave?t=' . $token))
                ->addMainBlock(new TextBlock('Si no esperabas este correo, ignóralo: no se cambiará nada. '
                    . 'Cuando caduque, puedes pedir otro enlace desde «¿Has olvidado tu contraseña?» en la pantalla de acceso.'))
                ->send();
        } catch (\Throwable $e) {
            $sent = false;
        }
        if (false === $sent) {
            $row->delete();
            return 'envio';
        }
        // el registro de correos enviados guarda el HTML con el enlace: se borra el token en claro
        foreach (EmailSent::all([Where::like('html', '%' . $token . '%')]) as $registro) {
            $registro->delete();
        }
        Tools::log('audit')->notice('Invitación de usuario: enlace enviado', ['nick' => $u->nick]);
        return null;
    }
}
