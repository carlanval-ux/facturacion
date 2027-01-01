<?php
namespace FacturaScripts\Plugins\Facturalo\Lib;

use FacturaScripts\Core\Http;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\User;
use FacturaScripts\Plugins\Facturalo\Model\FacturaloSsoSesion;

/**
 * Quien entra con billete sigue dentro solo mientras la gestoría confirme su acceso: se pregunta al canjear y, durante la sesión, cada FRESCO segundos.
 * Un «no» cierra en el acto. Sin respuesta (caída, error o respuesta no reconocida) la sesión aguanta GRACIA segundos desde la última confirmación y después se cierra;
 * en el canje no hay margen: sin un «sí» no se entra. Las sesiones con contraseña propia del panel no pasan por aquí.
 */
final class Vigencia
{
    const AUD = 'facturizate-vigencia';
    const FRESCO = 60;
    const REINTENTO = 30;
    const GRACIA = 900;

    /** @var callable|null sustituye al envío a la gestoría (pruebas): fn(string $url, array $cuerpo): array{0:int,1:mixed} estado HTTP y JSON */
    public static $master = null;

    /** true = con acceso; false = sin acceso (definitivo); null = no se sabe. */
    public static function consultar(string $secret, string $emp, string $sub): ?bool
    {
        $url = Sso::masterUrl() . '/api/facturizate/cuenta/vigencia';
        $cuerpo = ['token' => Sso::firmar($secret, ['emp' => $emp, 'sub' => $sub], null, self::AUD)];
        try {
            if (is_callable(self::$master)) {
                [$estado, $json] = (self::$master)($url, $cuerpo);
            } else {
                $r = Http::postJson($url, $cuerpo)->setTimeout(5);
                $estado = $r->status();
                $json = $r->json();
            }
        } catch (\Throwable $e) {
            return null;
        }
        return 200 === $estado && is_array($json) && is_bool($json['vigente'] ?? null) ? $json['vigente'] : null;
    }

    /** Apunta la sesión recién abierta con un billete; false si no se pudo guardar (entonces no se entra). */
    public static function vincular(string $nick, string $logkey, string $sub, string $emp, int $now): bool
    {
        $s = new FacturaloSsoSesion();
        $s->load($nick);
        $s->nick = $nick;
        $s->logkeyhash = hash('sha256', $logkey);
        $s->sub = $sub;
        $s->emp = $emp;
        $s->comprobado = $now;
        $s->intento = $now;
        return $s->save();
    }

    /** La clave de sesión cambió sin cerrar la sesión (cambio de contraseña): sigue siendo la misma sesión. */
    public static function reenlazar(string $nick, string $anterior, string $nueva): void
    {
        $s = self::sesion($nick, $anterior);
        if (null !== $s) {
            $s->logkeyhash = hash('sha256', $nueva);
            $s->save();
        }
    }

    /** false = esta sesión debe cerrarse ya. */
    public static function sigue(string $nick, string $logkey, int $now): bool
    {
        $s = self::sesion($nick, $logkey);
        if (null === $s || $now - $s->comprobado < self::FRESCO) {
            return true;
        }
        $enGracia = $now - $s->comprobado <= self::GRACIA;
        if ($enGracia && $now - $s->intento < self::REINTENTO) {
            return true;
        }
        $secret = Sso::secret();
        $r = null === $secret ? null : self::consultar($secret, $s->emp, $s->sub);
        if (false === $r) {
            return false;
        }
        $s->intento = $now;
        if (true === $r) {
            $s->comprobado = $now;
        }
        $s->save();
        return true === $r || $enGracia;
    }

    /** true si la sesión puede seguir; si no, anula su clave en servidor (la cookie deja de valer) y devuelve false. */
    public static function cerrarSiRevocada(string $nick, string $logkey, int $now): bool
    {
        if (self::sigue($nick, $logkey, $now)) {
            return true;
        }
        $u = new User();
        if ($u->load($nick) && $u->verifyLogkey($logkey)) {
            $u->logkey = Tools::randomString(99);
            if ($u->save()) {
                Tools::log('master')->notice('sso-sesion-cerrada', ['%nick%' => $nick]);
            }
        }
        return false;
    }

    private static function sesion(string $nick, string $logkey): ?FacturaloSsoSesion
    {
        $s = new FacturaloSsoSesion();
        return $s->load($nick) && hash_equals((string)$s->logkeyhash, hash('sha256', $logkey)) ? $s : null;
    }
}
