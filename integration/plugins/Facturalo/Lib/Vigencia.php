<?php
namespace FacturaScripts\Plugins\Facturalo\Lib;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Http;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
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

    /**
     * Apunta la sesión recién abierta con un billete; false si no se pudo guardar (entonces no se entra).
     * Una fila por clave de sesión: dos entradas a la vez no pueden pisarse y dejar una sesión sin comprobar.
     */
    public static function vincular(string $logkey, string $sub, string $emp, int $now): bool
    {
        // las filas sin actividad durante más de lo que dura la cookie ya no corresponden a ninguna sesión
        foreach (FacturaloSsoSesion::all([Where::lt('comprobado', $now - (int)Tools::config('cookies_expire', 31536000))]) as $old) {
            $old->delete();
        }
        $s = new FacturaloSsoSesion();
        $s->logkeyhash = hash('sha256', $logkey);
        $s->sub = $sub;
        $s->emp = $emp;
        $s->comprobado = $now;
        $s->intento = $now;
        return $s->save();
    }

    /**
     * La clave de sesión cambió sin cerrar la sesión (cambio de contraseña): sigue siendo la misma sesión.
     * false = era de billete y no se pudo apuntar la clave nueva: no hay que entregarla.
     */
    public static function reenlazar(string $anterior, string $nueva, int $now): bool
    {
        $s = self::sesion($anterior);
        return null === $s || self::vincular($nueva, $s->sub, $s->emp, $now);
    }

    /** false = esta sesión debe cerrarse ya. */
    public static function sigue(string $logkey, int $now): bool
    {
        $s = self::sesion($logkey);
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
        if (self::sigue($logkey, $now)) {
            return true;
        }
        // solo la clave y solo si sigue siendo esta: guardar el usuario entero pisaría un acceso o un cambio de contraseña simultáneo
        $db = new DataBase();
        $sql = 'UPDATE ' . User::tableName() . ' SET logkey = ' . $db->var2str(Tools::randomString(99))
            . ' WHERE nick = ' . $db->var2str($nick) . ' AND logkey = ' . $db->var2str($logkey) . ';';
        if ($db->exec($sql)) {
            (new User())->clearCache();
            Tools::log('master')->notice('sso-sesion-cerrada', ['%nick%' => $nick]);
        }
        return false;
    }

    private static function sesion(string $logkey): ?FacturaloSsoSesion
    {
        $s = new FacturaloSsoSesion();
        return $s->load(hash('sha256', $logkey)) ? $s : null;
    }
}
