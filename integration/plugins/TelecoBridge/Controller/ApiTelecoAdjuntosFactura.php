<?php
namespace FacturaScripts\Plugins\TelecoBridge\Controller;

use FacturaScripts\Core\Response;
use FacturaScripts\Core\Template\ApiController;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Plugins\Facturalo\Lib\Suplido;

/** GET /api/3/telecoAdjuntosFactura/{idfactura}: justificantes de una factura con suplido (sin dar acceso al resto de archivos). */
class ApiTelecoAdjuntosFactura extends ApiController
{
    protected function runResource(): void
    {
        $factura = new FacturaCliente();
        $id = (string)$this->getUriParam(3);
        if (false === $this->request->isMethod('GET') || $id === '' || false === $factura->load($id)) {
            $this->response->setHttpCode(Response::HTTP_NOT_FOUND)->json(['status' => 'error', 'message' => 'record-not-found']);
            return;
        }

        $this->response->json(array_map(fn($file) => [
            'idfile' => $file->idfile,
            'filename' => $file->filename,
            'mimetype' => $file->mimetype,
            'size' => $file->size,
            'download' => $file->url('download-permanent'),
        ], Suplido::adjuntos($factura)));
    }
}
