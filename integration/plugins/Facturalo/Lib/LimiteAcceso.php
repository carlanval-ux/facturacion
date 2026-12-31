<?php
namespace FacturaScripts\Plugins\Facturalo\Lib;

use FacturaScripts\Core\Cache;
use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Plugins\Facturalo\Model\FacturaloIntentoAcceso;

/**
 * Límite persistente de intentos de acceso, en base de datos (sobrevive al borrado de la caché).
 * Para que nadie pueda dejar fuera a otro fallando con su usuario, el límite corto es por pareja IP+cuenta;
 * el global por cuenta es más alto y no se aplica a las IP desde las que esa cuenta ya entró.
 * No distingue cuentas existentes de inexistentes.
 */
final class LimiteAcceso
{
    const VENTANA = 900;
    const MAX_IP = 10;
    const MAX_IP_CUENTA = 6;
    const MAX_CUENTA = 30;
    const ORIGEN_CONOCIDO = 2592000;

    /** @var \Closure|null sustituye los recuentos en las pruebas: fn(array $filtro): int */
    public static $recuento;

    /** Anota el intento antes de comprobar la contraseña. Devuelve su identificador, o null si está bloqueado. */
    public static function reservar(string $ip, string $cuenta = ''): ?string
    {
        $row = self::anotar($ip, $cuenta);
        if (null === $row->id) {
            // sin registro no hay control: se deniega
            Tools::log()->critical('facturalo-acceso-sin-registro');
            return null;
        }

        // se cuenta después de escribir: las peticiones simultáneas no pueden colarse por debajo del umbral
        $excedido = self::excedido($ip, $cuenta, 1);
        if (null === $excedido) {
            // el recuento ni siquiera ve la reserva recién guardada: se deniega
            self::liberar((string)$row->id);
            Tools::log()->critical('facturalo-acceso-sin-registro');
            return null;
        }
        if ($excedido) {
            self::liberar((string)$row->id);
            $key = 'acceso-bloqueado-' . sha1($ip . '|' . $cuenta);
            if (null === Cache::get($key)) {
                Cache::set($key, 1);
                Tools::log('audit')->warning('facturalo-acceso-bloqueado', ['%ip%' => $ip, '%user%' => htmlspecialchars(mb_substr($cuenta, 0, 50))]);
            }
            return null;
        }

        return (string)$row->id;
    }

    public static function anotar(string $ip, string $cuenta = '', ?int $fecha = null, bool $ok = false): FacturaloIntentoAcceso
    {
        $row = new FacturaloIntentoAcceso();
        $row->ip = self::hash($ip);
        $row->cuenta = '' === $cuenta ? '' : self::hash($cuenta);
        $row->fecha = $fecha ?? time();
        $row->ok = $ok;
        if (false === $row->save()) {
            $row->id = null;
        }
        return $row;
    }

    /** false (con aviso) si ahora mismo no se pueden registrar o contar intentos. */
    public static function disponible(): bool
    {
        $id = self::anotar('0.0.0.0')->id;
        $ok = null !== $id && self::fallos(['id' => (int)$id]) > 0;
        if (null !== $id) {
            self::liberar((string)$id);
        }
        if (false === $ok) {
            Tools::log()->critical('facturalo-acceso-sin-registro');
        }
        return $ok;
    }

    /**
     * @param int $margen 1 si el intento actual ya está anotado
     * @return bool|null null si un recuento no ve ese intento: la lectura no es fiable
     */
    public static function excedido(string $ip, string $cuenta = '', int $margen = 0): ?bool
    {
        $porIp = self::fallos(['ip' => self::hash($ip)]);
        if ($porIp < $margen) {
            return null;
        }
        if ($porIp >= self::MAX_IP + $margen) {
            return true;
        }
        if ('' === $cuenta) {
            return false;
        }
        $porPareja = self::fallos(['ip' => self::hash($ip), 'cuenta' => self::hash($cuenta)]);
        if ($porPareja < $margen) {
            return null;
        }
        if ($porPareja >= self::MAX_IP_CUENTA + $margen) {
            return true;
        }
        $porCuenta = self::fallos(['cuenta' => self::hash($cuenta)]);
        if ($porCuenta < $margen) {
            return null;
        }
        if ($porCuenta < self::MAX_CUENTA + $margen) {
            return false;
        }

        return 0 === self::query()
            ->whereEq('ip', self::hash($ip))
            ->whereEq('cuenta', self::hash($cuenta))
            ->whereEq('ok', true)
            ->where([Where::gt('fecha', time() - self::ORIGEN_CONOCIDO)])
            ->count();
    }

    public static function liberar(string $id): void
    {
        if ('' !== $id && false === self::query()->whereEq('id', (int)$id)->delete()) {
            // la reserva seguirá contando como fallo durante la ventana: que el administrador lo vea
            Tools::log('audit')->critical('facturalo-acceso-no-liberado');
        }
    }

    /** Acceso completado: recuerda el origen y limpia lo caducado. */
    public static function exito(string $ip, string $cuenta): void
    {
        self::query()->whereEq('ip', self::hash($ip))->whereEq('cuenta', self::hash($cuenta))->whereEq('ok', true)->delete();
        self::anotar($ip, $cuenta, null, true);
        self::query()->where([Where::lt('fecha', time() - self::ORIGEN_CONOCIDO)])->delete();
    }

    public static function vaciar(): void
    {
        self::query()->where([Where::gt('id', 0)])->delete();
    }

    private static function fallos(array $filtro): int
    {
        $query = self::query()->whereEq('ok', false)->where([Where::gt('fecha', time() - self::VENTANA)]);
        foreach ($filtro as $campo => $valor) {
            $query->whereEq($campo, $valor);
        }
        return self::$recuento ? (self::$recuento)($filtro) : $query->count();
    }

    private static function hash(string $valor): string
    {
        return hash('sha256', mb_strtolower(trim($valor)));
    }

    private static function query(): DbQuery
    {
        new FacturaloIntentoAcceso(); // crea la tabla si aún no existe
        return DbQuery::table(FacturaloIntentoAcceso::tableName());
    }
}
