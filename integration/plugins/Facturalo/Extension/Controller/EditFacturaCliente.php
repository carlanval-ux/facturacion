<?php
namespace FacturaScripts\Plugins\Facturalo\Extension\Controller;

use Closure;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\Facturalo\Lib\Suplido;

/** Aviso (no bloquea) cada vez que se muestra una factura guardada con un suplido. */
class EditFacturaCliente
{
    public function loadData(): Closure
    {
        return function ($viewName, $view) {
            if ('main' === $viewName && $view->model->id() && Suplido::enLineas($view->model->getLines())) {
                Tools::log()->warning('facturalo-suplido-aviso');
            }
        };
    }
}
