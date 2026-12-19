<?php
// Rol «Administración»: la operación diaria contable de la empresa sin ser administrador (sin usuarios, correo ni ajustes técnicos).
namespace FacturaScripts\Plugins\Facturalo\Lib;

use FacturaScripts\Core\Model\Page;
use FacturaScripts\Core\Model\Role;
use FacturaScripts\Core\Tools;

final class RolAdministracion
{
    const CODIGO = 'administracion';
    const MARKER = 'facturalo_rol_administracion';

    /** Las mismas páginas del rol Empleado (facturas, clientes, productos, compras, contabilidad) más cobros, recurrentes, remesas, recordatorios e informes. Nunca usuarios, correo ni ajustes. */
    const PAGINAS = [
        // ventas, compras, catálogo y contabilidad
        'Dashboard', 'MegaSearch', 'CopyModel', 'DocumentStitcher', 'SendMail', 'EditContacto', 'EditAttachedFile', 'ListAttachedFile', 'EditEmailSent',
        'ListCliente', 'EditCliente', 'EditGrupoClientes', 'ListProveedor', 'EditProveedor',
        'ListPresupuestoCliente', 'EditPresupuestoCliente', 'ListPedidoCliente', 'EditPedidoCliente', 'ListAlbaranCliente', 'EditAlbaranCliente',
        'ListFacturaCliente', 'EditFacturaCliente', 'EditReciboCliente',
        'ListPresupuestoProveedor', 'EditPresupuestoProveedor', 'ListPedidoProveedor', 'EditPedidoProveedor', 'ListAlbaranProveedor', 'EditAlbaranProveedor',
        'ListFacturaProveedor', 'EditFacturaProveedor', 'EditReciboProveedor',
        'ListProducto', 'EditProducto', 'ListFamilia', 'EditFamilia', 'ListFabricante', 'EditFabricante', 'ListAtributo', 'EditAtributo',
        'ListTarifa', 'EditTarifa', 'ListAlmacen', 'EditAlmacen', 'ListAgenciaTransporte', 'EditAgenciaTransporte',
        'ListFormaPago', 'EditFormaPago', 'ListSerie', 'EditSerie', 'ListImpuesto', 'EditImpuesto', 'EditRetencion', 'EditCuentaBanco',
        'ListEjercicio', 'EditEjercicio', 'ListAsiento', 'EditAsiento', 'ListCuenta', 'EditCuenta', 'EditSubcuenta', 'EditCuentaEspecial', 'EditDiario', 'EditConceptoPartida',
        // cobros, recurrentes, remesas y recordatorios
        'CobrarFacturas', 'ListCobroRegistro', 'ListAnticipo', 'ListRecurrente', 'EditRecurrente',
        'ListRemesaSepa', 'EditRemesaSepa', 'EditMandatoSepa', 'EditAcreedorSepa', 'RecordatorioImpagos', 'AceptacionAccion', 'PaqueteTrimestral',
        // informes
        'ListReport', 'EditReport', 'ListReportAccounting', 'ReportAgents', 'EditReportAmount', 'EditBalanceCode', 'EditReportBalance', 'ReportBooks',
        'ReportContacts', 'ReportCustomers', 'ReportSuppliers', 'EditReportLedger', 'ReportBreakdown', 'ReportTransport', 'EditReportBoard',
        'ReportResult', 'ReportTreasury', 'ReportProducto', 'ReportTaxes',
        // ayuda
        'Ayuda',
    ];

    /** Crea el rol una sola vez por instalación (no pisa lo que el administrador cambie después). Solo añade las páginas que existan en este tenant. */
    public static function apply(): bool
    {
        if (Tools::settings('default', self::MARKER) === '1') {
            return false;
        }
        $existentes = [];
        foreach ((new Page())->all([], [], 0, 0) as $p) {
            $existentes[$p->name] = true;
        }
        if (empty($existentes['EditFacturaCliente'])) {
            return false; // instalación aún sin páginas: se reintenta en la siguiente petición
        }
        $rol = new Role();
        if (false === $rol->load(self::CODIGO)) {
            $rol->codrole = self::CODIGO;
            $rol->descripcion = 'Administración';
            if (false === $rol->save()) {
                return false;
            }
            foreach (self::PAGINAS as $nombre) {
                if (isset($existentes[$nombre])) {
                    $rol->addPage($nombre);
                }
            }
        }
        Tools::settingsSet('default', self::MARKER, '1');
        return Tools::settingsSave();
    }
}
