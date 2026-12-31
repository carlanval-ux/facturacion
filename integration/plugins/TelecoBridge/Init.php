<?php
namespace FacturaScripts\Plugins\TelecoBridge;

use FacturaScripts\Core\Controller\ApiRoot;
use FacturaScripts\Core\Kernel;
use FacturaScripts\Core\Template\InitClass;
use FacturaScripts\Plugins\TelecoBridge\Lib\PermisosClave;

class Init extends InitClass
{
    public function init(): void
    {
        ApiRoot::addCustomResource('telecoFacturaCliente');
        Kernel::addRoute('/api/3/telecoFacturaCliente', '\FacturaScripts\Dinamic\Controller\ApiTelecoFacturaCliente');
        // MAPA-23: rectificar y cobrar con Idempotency-Key
        ApiRoot::addCustomResource('telecoRectificativaCliente');
        Kernel::addRoute('/api/3/telecoRectificativaCliente', '\FacturaScripts\Dinamic\Controller\ApiTelecoRectificativaCliente');
        ApiRoot::addCustomResource('telecoPagarFacturaCliente');
        Kernel::addRoute('/api/3/telecoPagarFacturaCliente/*', '\FacturaScripts\Dinamic\Controller\ApiTelecoPagarFacturaCliente');
        // justificantes de una factura con suplido, solo lectura
        ApiRoot::addCustomResource('telecoAdjuntosFactura');
        Kernel::addRoute('/api/3/telecoAdjuntosFactura/*', '\FacturaScripts\Dinamic\Controller\ApiTelecoAdjuntosFactura');
        try {
            PermisosClave::apply();
        } catch (\Throwable $e) {
            // sin base de datos aún: se reintenta en la siguiente petición
        }
    }

    public function uninstall(): void
    {
    }

    public function update(): void
    {
        new \FacturaScripts\Dinamic\Model\TelecoIdempotencia(); // crea la tabla si falta
    }
}
