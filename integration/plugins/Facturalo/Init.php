<?php
namespace FacturaScripts\Plugins\Facturalo;

use FacturaScripts\Core\Html;
use FacturaScripts\Core\Lib\AssetManager;
use FacturaScripts\Core\Template\InitClass;
use FacturaScripts\Core\Tools;
use FacturaScripts\Plugins\Facturalo\Lib\Defaults;
use FacturaScripts\Plugins\Facturalo\Lib\LoginEmail;
use FacturaScripts\Plugins\Facturalo\Lib\RolAdministracion;
use FacturaScripts\Plugins\Facturalo\Lib\Staff;
use FacturaScripts\Plugins\Facturalo\Lib\Sso;
use FacturaScripts\Plugins\Facturalo\Lib\Turnstile;
use FacturaScripts\Plugins\Facturalo\Lib\Vigencia;
use Twig\TwigFunction;

final class Init extends InitClass
{
    public function init(): void
    {
        // La generacion de PDF escribe su cache de fuentes aqui; con MyFiles compartido entre releases puede no existir.
        $dir = FS_FOLDER . '/MyFiles/Cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $this->cerrarPanel();
        $this->vigenciaSso();
        $this->loginConEmail();
        // SEC-LOGIN-001: clave pública del widget (null = inactivo)
        Html::addFunction(new TwigFunction('flTurnstile', fn() => Turnstile::sitekey()));
        $this->personalDePlataforma();
        $this->aplicarDefectos();
        // protección de fecha: no se emiten facturas de cliente con fecha futura
        $this->loadExtension(new Extension\Model\FacturaCliente());
        // una sola empresa por tenant (se puede levantar con el ajuste facturalo.multiempresa=1)
        $this->loadExtension(new Extension\Model\Empresa());
        // usuarios: email único y límite user_limit al crear
        $this->loadExtension(new Extension\Model\User());
        $this->loadExtension(new Extension\Controller\EditUser());
        $this->loadExtension(new Extension\Controller\ListEmpresa());
        // «Nueva cuenta» desde el desplegable de cuenta bancaria de Formas de pago
        $this->loadExtension(new Extension\Controller\EditFormaPago());
        // pestaña «Persona de contacto» en la ficha de cliente (modelo Contacto del nucleo)
        $this->loadExtension(new Extension\Controller\EditCliente());
        // la API (activarla y sus claves) solo la ve el staff de plataforma
        $this->loadExtension(new Extension\Controller\EditSettings());
        // aviso de suplido al ver la factura
        $this->loadExtension(new Extension\Controller\EditFacturaCliente());
        // identidad visual (se carga tras el CSS del nucleo)
        AssetManager::addCss(Tools::config('route') . '/Dinamic/Assets/CSS/facturalo.css', 10);
        AssetManager::addJs(Tools::config('route') . '/Dinamic/Assets/JS/facturalo.js', 10);
        $this->ayuda();
    }

    // manual y asistente: solo si el tenant esta ligado a su empresa en Teleco y tiene el secreto compartido
    private function ayuda(): void
    {
        $activa = false;
        try {
            $activa = null !== Sso::secret() && '' !== Sso::tenantEmp();
        } catch (\Throwable $e) {
            // sin base de datos aun: sin ayuda hasta la siguiente peticion
        }
        Html::addFunction(new TwigFunction('flAyuda', fn() => $activa));
        // el script lo pinta la plantilla del menu (MenuTemplate) y no AssetManager: en tenants reales (plug19) AssetManager no lo emitia aunque la ayuda estuviera activa
        $js = Tools::config('route') . '/Dinamic/Assets/JS/facturalo-ayuda.js';
        $v = (int)@filemtime(Tools::folder('Dinamic', 'Assets', 'JS', 'facturalo-ayuda.js'));
        Html::addFunction(new TwigFunction('flAyudaJs', fn() => $js . '?v=' . $v));
    }

    // lo técnico solo para el staff; el menú se filtra con la función flMenu
    private function personalDePlataforma(): void
    {
        // primero la función: la plantilla del menú la usa siempre
        Html::addFunction(new TwigFunction('flMenu', fn($item) => Staff::filterMenu($item)));
        try {
            Staff::seed();
            Staff::guard();
        } catch (\Throwable $e) {
            // sin base de datos aún: se reintenta en la siguiente petición
        }
    }

    private function loginConEmail(): void
    {
        try {
            LoginEmail::apply();
        } catch (\Throwable $e) {
            // sin base de datos: el login funciona solo con usuario
        }
    }

    private function aplicarDefectos(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        try {
            Defaults::apply();
            RolAdministracion::apply();
        } catch (\Throwable $e) {
            // base de datos aun no instalada: se reintenta en la siguiente peticion
        }
    }

    // sesión abierta con billete cuyo acceso la gestoría ya no confirma: se anula en servidor y la petición sigue como anónima
    private function vigenciaSso(): void
    {
        $nick = $_COOKIE['fsNick'] ?? '';
        $logkey = $_COOKIE['fsLogkey'] ?? '';
        if (PHP_SAPI === 'cli' || !is_string($nick) || !is_string($logkey) || '' === $nick || '' === $logkey) {
            return;
        }
        try {
            if (Vigencia::cerrarSiRevocada($nick, $logkey, time())) {
                return;
            }
            setcookie('fsLogkey', '', time() - 3600, Tools::config('route', '/'));
        } catch (\Throwable $e) {
            Tools::log('master')->warning('sso-vigencia-error');
        }
        // ante la duda, esta petición no lleva sesión
        unset($_COOKIE['fsNick'], $_COOKIE['fsLogkey']);
    }

    // Facturizate ES el panel de FS con marca blanca: abierto por defecto. Con FACTURALO_PANEL_CERRADO=1 (variable de entorno del pool) fuera de loopback solo se atiende la API.
    private function cerrarPanel(): void
    {
        if (PHP_SAPI === 'cli' || getenv('FACTURALO_PANEL_CERRADO') !== '1') {
            return;
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return;
        }
        $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (str_starts_with($path, '/api/') || $path === '/api') {
            return;
        }
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'No encontrado';
        exit;
    }

    public function uninstall(): void {}

    public function update(): void {}
}
