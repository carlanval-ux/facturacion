<?php
namespace FacturaScripts\Plugins\Facturalo\Controller;

use FacturaScripts\Core\Controller\SendMail as CoreSendMail;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Plugins\Facturalo\Lib\Suplido;

/** El SendMail del núcleo no admite extensiones: se hereda para que el justificante del suplido viaje con la factura. */
class SendMail extends CoreSendMail
{
    protected function setAttachment(): void
    {
        parent::setAttachment();

        $factura = new FacturaCliente();
        if ($this->request->queryOrInput('modelClassName') === 'FacturaCliente'
            && $factura->load($this->request->queryOrInput('modelCode', ''))) {
            Suplido::adjuntar($this->newMail, $factura);
        }
    }
}
