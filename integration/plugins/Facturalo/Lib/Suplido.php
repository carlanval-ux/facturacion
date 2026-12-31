<?php
namespace FacturaScripts\Plugins\Facturalo\Lib;

use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Model\AttachedFileRelation;

/**
 * Suplidos: líneas con la casilla marcada o cuya descripción dice «suplido». Nunca bloquea; solo avisa y
 * hace que el justificante adjunto a la factura viaje con ella (email y API de la gestoría).
 */
final class Suplido
{
    public static function enLineas(iterable $lineas): bool
    {
        foreach ($lineas as $linea) {
            if ($linea->suplido || preg_match('/\bsuplid[oa]s?\b/iu', (string)$linea->descripcion)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Adjuntos de una factura de cliente con suplido; vacío si no tiene suplido.
     * shortcut: van todos los adjuntos de la factura (no hay tipo «justificante»); añadir marca si se necesitan adjuntos internos.
     */
    public static function adjuntos(object $factura): array
    {
        if (false === self::enLineas($factura->getLines())) {
            return [];
        }

        $files = [];
        $where = [Where::eq('model', 'FacturaCliente'), Where::eq('modelid', $factura->idfactura)];
        foreach (AttachedFileRelation::all($where, ['orden' => 'ASC', 'id' => 'ASC'], 0, 0) as $relation) {
            $file = $relation->getFile();
            if ($file && is_file($file->getFullPath())) {
                $files[] = $file;
            }
        }
        return $files;
    }

    public static function adjuntar(object $mail, object $factura): void
    {
        foreach (self::adjuntos($factura) as $file) {
            $mail->addAttachment($file->getFullPath(), $file->filename);
        }
    }
}
