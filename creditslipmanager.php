<?php
/**
 * Gestión de abonos
 *
 * Listado de los abonos de la tienda con motivo, forma de devolución y estado del
 * reembolso, exportación, envío al cliente, corrección controlada de importes y
 * enlace con desistimientos y con la rectificativa de FacturaScripts.
 *
 * Compatible con PrestaShop 1.7 a 9.2 y PHP 5.6 a 8.x
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/CreditslipmanagerUpdater.php';
require_once dirname(__FILE__) . '/classes/CreditSlipPriceUpdater.php';
require_once dirname(__FILE__) . '/classes/CreditSlipLinks.php';
require_once dirname(__FILE__) . '/classes/CreditSlipExport.php';

class Creditslipmanager extends Module
{
    const PER_PAGE = 50;

    /** Tope de abonos en un solo PDF, para no agotar la memoria del servidor */
    const MAX_PDF = 200;

    public function __construct()
    {
        $this->name = 'creditslipmanager';
        $this->tab = 'administration';
        $this->version = '1.3.1';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => _PS_VERSION_);
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Gestión de abonos');
        $this->description = $this->l('Listado de abonos con motivo, estado del reembolso, exportación, envío al cliente y corrección controlada de importes.');
        $this->confirmUninstall = $this->l('Se borrarán el historial de cambios y los datos añadidos a los abonos (motivo, forma de devolución, estado y rectificativa). Los abonos de PrestaShop no se tocan. ¿Desinstalar?');
    }

    /* ------------------------------------------------------------------ */
    /* Instalación                                                         */
    /* ------------------------------------------------------------------ */

    public function install()
    {
        return parent::install()
            && $this->installTables()
            && $this->installConfiguration()
            && $this->registerModuleHooks();
    }

    public function uninstall()
    {
        // Aviso al servidor de actualizaciones (no impide desinstalar si no responde)
        $this->getUpdater()->notifyUninstall();

        foreach (array('CREDITSLIPMANAGER_UPD_TS', 'CREDITSLIPMANAGER_UPD_INFO', 'CREDITSLIPMANAGER_UPD_SU', 'CREDITSLIPMANAGER_UPD_LT') as $key) {
            Configuration::deleteByName($key);
        }
        foreach (array_keys($this->getDefaults()) as $key) {
            Configuration::deleteByName($key);
        }
        $this->removeOldTab();

        $ok = true;
        foreach (array('creditslip_info', 'creditslip_price_change_log', 'creditslip_action_log') as $table) {
            $ok = Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . $table . '`') && $ok;
        }

        return $ok && parent::uninstall();
    }

    public function installTables()
    {
        $end = ') ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8';
        $ok = Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'creditslip_price_change_log` (
            `id_price_change_log` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_order_slip` int(10) unsigned NOT NULL,
            `id_order_detail` int(10) unsigned NOT NULL,
            `old_price_excl` decimal(20,6) NOT NULL,
            `new_price_excl` decimal(20,6) NOT NULL,
            `old_price_incl` decimal(20,6) NOT NULL,
            `new_price_incl` decimal(20,6) NOT NULL,
            `date_add` datetime NOT NULL,
            PRIMARY KEY (`id_price_change_log`),
            KEY `id_order_slip` (`id_order_slip`),
            KEY `id_order_detail` (`id_order_detail`)
        ' . $end);
        $ok = Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'creditslip_action_log` (
            `id_action_log` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_order_slip` int(10) unsigned NOT NULL,
            `action` varchar(50) NOT NULL,
            `message` text NOT NULL,
            `date_add` datetime NOT NULL,
            PRIMARY KEY (`id_action_log`),
            KEY `id_order_slip` (`id_order_slip`)
        ' . $end) && $ok;

        return Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'creditslip_info` (
            `id_order_slip` int(10) unsigned NOT NULL,
            `reason` varchar(20) NOT NULL DEFAULT \'\',
            `method` varchar(20) NOT NULL DEFAULT \'\',
            `status` varchar(10) NOT NULL DEFAULT \'\',
            `date_paid` date DEFAULT NULL,
            `payment_ref` varchar(100) NOT NULL DEFAULT \'\',
            `note` text,
            `fs_id` int(10) unsigned NOT NULL DEFAULT 0,
            `fs_code` varchar(64) NOT NULL DEFAULT \'\',
            `fs_date` date DEFAULT NULL,
            `date_email` datetime DEFAULT NULL,
            `date_add` datetime NOT NULL,
            `date_upd` datetime NOT NULL,
            PRIMARY KEY (`id_order_slip`),
            KEY `status` (`status`)
        ' . $end) && $ok;
    }

    protected function getDefaults()
    {
        return array(
            'CREDITSLIP_USE_CURRENT_PRICES' => 0,
            'CREDITSLIP_LOG_PRICE_CHANGES' => 1,
            'CREDITSLIP_ALLOW_EDIT' => 0,
        );
    }

    /** Crea los ajustes que falten, sin pisar los que ya hay */
    public function installConfiguration()
    {
        $ok = true;
        foreach ($this->getDefaults() as $key => $value) {
            if (!Configuration::hasKey($key)) {
                $ok = Configuration::updateValue($key, $value) && $ok;
            }
        }

        return $ok;
    }

    public function getModuleHooks()
    {
        $hooks = version_compare(_PS_VERSION_, '1.7.7.0', '>=')
            ? array('displayAdminOrderTabLink', 'displayAdminOrderTabContent')
            : array('displayAdminOrderTabOrder', 'displayAdminOrderContentOrder');

        return array_merge($hooks, array('actionOrderSlipAdd', 'actionObjectOrderDetailUpdateAfter'), $this->getUpdater()->getHooks());
    }

    public function registerModuleHooks()
    {
        $ok = true;
        foreach ($this->getModuleHooks() as $hook) {
            if (!$this->isRegisteredInHook($hook)) {
                $ok = $this->registerHook($hook) && $ok;
            }
        }

        return $ok;
    }

    /** La 1.2.0 ponía una entrada en el menú lateral: ahora todo está en Configurar */
    public function removeOldTab()
    {
        $idTab = (int) Tab::getIdFromClassName('AdminCreditSlipManager');
        if (!$idTab) {
            return true;
        }
        $tab = new Tab($idTab);

        return (bool) $tab->delete();
    }

    /** Archivos de la 1.2.0 que ya no se usan (actualizar no borra los que desaparecen) */
    public function removeOldFiles()
    {
        $dir = dirname(__FILE__) . '/';
        foreach (array(
            'controllers/admin/AdminCreditSlipManagerController.php',
            'sql/install.php',
            'sql/uninstall.php',
            'views/templates/admin/view.tpl',
        ) as $file) {
            if (is_file($dir . $file)) {
                @unlink($dir . $file);
            }
        }
    }

    public function getUpdater()
    {
        return new CreditslipmanagerUpdater($this);
    }

    /* ------------------------------------------------------------------ */
    /* Hooks                                                               */
    /* ------------------------------------------------------------------ */

    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /**
     * Abono recién creado: queda pendiente de pagar. Nunca impide que se cree.
     */
    public function hookActionOrderSlipAdd($params)
    {
        if (empty($params['order']) || !Validate::isLoadedObject($params['order'])) {
            return;
        }
        $order = $params['order'];

        try {
            // PrestaShop 9 pasa el abono; en las anteriores es el último del pedido
            $idSlip = !empty($params['orderSlipCreated']) && is_object($params['orderSlipCreated'])
                ? (int) $params['orderSlipCreated']->id
                : 0;
            if (!$idSlip) {
                $idSlip = (int) Db::getInstance()->getValue(
                    'SELECT MAX(`id_order_slip`) FROM `' . _DB_PREFIX_ . 'order_slip` WHERE `id_order` = ' . (int) $order->id,
                    false
                );
            }
            if (!$idSlip) {
                return;
            }

            $this->saveInfo($idSlip, array(
                'status' => 'pending',
                'reason' => CreditSlipLinks::getWithdrawal($order->id) ? 'withdrawal' : '',
            ));
            CreditSlipPriceUpdater::logAction($idSlip, 'created', 'Abono creado');

            if (Configuration::get('CREDITSLIP_USE_CURRENT_PRICES')) {
                $warnings = CreditSlipPriceUpdater::updatePrices($idSlip, true);
                CreditSlipPriceUpdater::logAction($idSlip, 'update', trim('Precios actuales aplicados al crearlo. ' . implode(' ', $warnings)));
            }
        } catch (Exception $e) {
            PrestaShopLogger::addLog('creditslipmanager: ' . strip_tags($e->getMessage()), 3, null, 'Order', (int) $order->id, true);
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('creditslipmanager: ' . strip_tags($e->getMessage()), 3, null, 'Order', (int) $order->id, true);
        }
    }

    public function hookActionObjectOrderDetailUpdateAfter($params)
    {
        if (empty($params['object']->id)) {
            return;
        }
        try {
            CreditSlipPriceUpdater::applyPending($params['object']->id);
        } catch (Exception $e) {
            PrestaShopLogger::addLog('creditslipmanager: ' . strip_tags($e->getMessage()), 3, null, 'OrderDetail', (int) $params['object']->id, true);
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('creditslipmanager: ' . strip_tags($e->getMessage()), 3, null, 'OrderDetail', (int) $params['object']->id, true);
        }
    }

    public function hookDisplayAdminOrderTabLink($params)
    {
        return $this->renderOrderTab($params, 'order_tab_link.tpl');
    }

    public function hookDisplayAdminOrderTabContent($params)
    {
        return $this->renderOrderTab($params, 'order_tab_content.tpl');
    }

    public function hookDisplayAdminOrderTabOrder($params)
    {
        return $this->renderOrderTab($params, 'order_tab_link.tpl');
    }

    public function hookDisplayAdminOrderContentOrder($params)
    {
        return $this->renderOrderTab($params, 'order_tab_content.tpl');
    }

    protected function renderOrderTab($params, $template)
    {
        $idOrder = !empty($params['id_order']) ? (int) $params['id_order'] : (!empty($params['order']->id) ? (int) $params['order']->id : 0);
        $ids = $idOrder ? Db::getInstance()->executeS(
            'SELECT `id_order_slip` FROM `' . _DB_PREFIX_ . 'order_slip` WHERE `id_order` = ' . $idOrder . ' ORDER BY `id_order_slip` DESC'
        ) : array();
        if (!$ids) {
            return '';
        }

        $slips = array();
        foreach ($ids as $row) {
            $slip = $this->presentSlip((int) $row['id_order_slip']);
            if ($slip) {
                $slips[] = $slip;
            }
        }
        $this->context->smarty->assign(array(
            'csm_slips' => $slips,
            'csm_new_theme' => version_compare(_PS_VERSION_, '1.7.7.0', '>='),
        ));

        return $this->fetchTemplate($template);
    }

    /* ------------------------------------------------------------------ */
    /* Configuración: entrada                                              */
    /* ------------------------------------------------------------------ */

    /**
     * URL completa de la configuración del módulo. En PrestaShop 9 la clásica no acepta POST:
     * se usa la ruta de Symfony, que en versiones anteriores solo redirige.
     */
    public function getModuleUrl(array $extra = array())
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=')) {
            return $this->context->link->getAdminLink('AdminModules', true, array_merge(
                array('route' => 'admin_module_configure_action', 'module_name' => $this->name),
                $extra
            ));
        }
        $adminDir = defined('_PS_ADMIN_DIR_') ? basename(_PS_ADMIN_DIR_) . '/' : '';

        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . $adminDir . 'index.php?'
            . http_build_query(array_merge(array(
                'controller' => 'AdminModules',
                'configure' => $this->name,
                'token' => Tools::getAdminTokenLite('AdminModules'),
            ), $extra), '', '&');
    }

    public function getContent()
    {
        $updater = $this->getUpdater();
        $output = $updater->processRequest();

        // Autorreparación, por si el módulo se subió por FTP sin reinstalar
        $this->installTables();
        $this->installConfiguration();
        $this->registerModuleHooks();
        $this->removeOldTab();
        $this->removeOldFiles();

        $extra = '';
        try {
            $this->processDownloads();
            $output .= $this->processActions($extra);
        } catch (Exception $e) {
            $output .= $this->displayError(Tools::safeOutput($e->getMessage()));
        }

        $idSlip = (int) Tools::getValue('csm_id');
        if ($idSlip) {
            $detail = $this->renderDetail($idSlip);
            if ($detail !== '') {
                return $output . $extra . $detail;
            }
            $output .= $this->displayError(sprintf($this->l('El abono %d no existe.'), $idSlip));
        }

        $body = $this->renderBroken() . $this->renderList() . $this->renderSettings();
        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available']) ? $output . $panel . $body : $output . $body . $panel;
    }

    /* ------------------------------------------------------------------ */
    /* Configuración: descargas y acciones                                 */
    /* ------------------------------------------------------------------ */

    protected function processDownloads()
    {
        if (Tools::getValue('csm_export')) {
            $this->downloadExcel();
        }
        if (Tools::getValue('csm_pdf')) {
            $this->downloadPdf(array((int) Tools::getValue('csm_pdf')));
        }
        if (Tools::getValue('csm_pdf_all')) {
            $ids = array();
            foreach ($this->findSlips($this->getFilters(), 0, self::MAX_PDF + 1) as $row) {
                $ids[] = (int) $row['id_order_slip'];
            }
            $this->downloadPdf($ids);
        }
        if (Tools::isSubmit('csm_bulk_pdf')) {
            $this->downloadPdf($this->getSelectedIds());
        }
    }

    protected function getSelectedIds()
    {
        $ids = Tools::getValue('csm_ids');
        $ids = is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids)))) : array();
        if (!$ids) {
            throw new PrestaShopException($this->l('No has marcado ningún abono de la lista.'));
        }

        return $ids;
    }

    protected function send($content, $mime, $name, $inline = false)
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: private, no-store');
        echo $content;
        exit;
    }

    protected function buildPdf(array $ids)
    {
        if (count($ids) > self::MAX_PDF) {
            throw new PrestaShopException(sprintf($this->l('Son demasiados abonos para un solo PDF (máximo %d): acota las fechas del filtro.'), self::MAX_PDF));
        }
        $slips = array();
        foreach ($ids as $id) {
            $slip = new OrderSlip((int) $id);
            if (Validate::isLoadedObject($slip)) {
                $slips[] = $slip;
            }
        }
        if (!$slips) {
            throw new PrestaShopException($this->l('No hay ningún abono que poner en el PDF.'));
        }
        // La carpeta temporal del generador de PDF, como hace el propio PrestaShop
        if (!is_dir(_PS_CACHE_DIR_ . 'tcpdf/')) {
            @mkdir(_PS_CACHE_DIR_ . 'tcpdf/');
        }
        $pdf = new PDF($slips, PDF::TEMPLATE_ORDER_SLIP, $this->context->smarty);
        $content = $pdf->render(false);
        if (!is_string($content) || strpos($content, '%PDF') !== 0) {
            throw new PrestaShopException($this->l('PrestaShop no ha podido generar el PDF del abono.'));
        }

        return $content;
    }

    protected function downloadPdf(array $ids)
    {
        $content = $this->buildPdf($ids);
        $name = count($ids) === 1 ? 'abono-' . (int) $ids[0] : 'abonos-' . date('Y-m-d');
        $this->send($content, 'application/pdf', $name . '.pdf');
    }

    protected function downloadExcel()
    {
        $header = array(
            $this->l('Abono'), $this->l('Fecha'), $this->l('Pedido'), $this->l('Referencia'), $this->l('Cliente'), $this->l('Email'),
            $this->l('Productos sin impuestos'), $this->l('Productos con impuestos'), $this->l('Transporte sin impuestos'),
            $this->l('Transporte con impuestos'), $this->l('Total devuelto'), $this->l('Moneda'), $this->l('Motivo'),
            $this->l('Forma de devolución'), $this->l('Estado'), $this->l('Fecha de pago'), $this->l('Referencia del pago'),
            $this->l('Rectificativa FacturaScripts'), $this->l('Fecha rectificativa'), $this->l('Enviado al cliente'), $this->l('Nota'),
        );
        $rows = array();
        foreach ($this->findSlips($this->getFilters(), 0, 0) as $row) {
            $rows[] = array(
                $this->getSlipNumber($row['id_order_slip']),
                $this->formatDate($row['date_add']),
                (int) $row['id_order'],
                $row['reference'],
                trim($row['firstname'] . ' ' . $row['lastname']),
                $row['email'],
                (float) $row['total_products_tax_excl'],
                (float) $row['total_products_tax_incl'],
                (float) $row['total_shipping_tax_excl'],
                (float) $row['total_shipping_tax_incl'],
                (float) $row['refund_total'],
                $row['iso_code'],
                $this->getLabel($this->getReasons(), $row['reason']),
                $this->getLabel($this->getMethods(), $row['method']),
                $this->getLabel($this->getStatuses(), $row['status']),
                $this->formatDate($row['date_paid']),
                (string) $row['payment_ref'],
                (string) $row['fs_code'],
                $this->formatDate($row['fs_date']),
                $this->formatDate($row['date_email'], true),
                (string) $row['note'],
            );
        }
        $content = CreditSlipExport::xlsx($header, $rows);
        $this->send($content, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'abonos-' . date('Y-m-d') . '.xlsx');
    }

    /**
     * @param string $extra HTML que va además de los mensajes (rectificativas encontradas)
     */
    protected function processActions(&$extra)
    {
        $actions = array(
            'submitCreditslipmanager' => 'actionSettings',
            'csm_bulk_paid' => 'actionBulkPaid',
            'csm_repair' => 'actionRepair',
            'csm_save_info' => 'actionSaveInfo',
            'csm_save_lines' => 'actionSaveLines',
            'csm_current_prices' => 'actionCurrentPrices',
            'csm_send_email' => 'actionSendEmail',
            'csm_fs_save' => 'actionSaveInvoice',
            'csm_fs_clear' => 'actionClearInvoice',
            'csm_fs_search' => 'actionSearchInvoice',
        );
        foreach ($actions as $submit => $method) {
            if (Tools::isSubmit($submit)) {
                if (!$this->getPermission('configure')) {
                    throw new PrestaShopException($this->l('Tu perfil de empleado no tiene permiso para configurar este módulo, así que no puedes hacer cambios en los abonos.'));
                }

                return $this->$method($extra);
            }
        }

        return '';
    }

    protected function actionSettings()
    {
        foreach (array_keys($this->getDefaults()) as $key) {
            Configuration::updateValue($key, (int) (bool) Tools::getValue($key));
        }

        return $this->displayConfirmation($this->l('Ajustes guardados.'));
    }

    protected function actionBulkPaid()
    {
        $done = 0;
        foreach ($this->getSelectedIds() as $id) {
            $info = $this->getInfo($id);
            if ($info['status'] === 'paid' || !CreditSlipPriceUpdater::getSlip($id)) {
                continue;
            }
            $this->saveInfo($id, array('status' => 'paid', 'date_paid' => date('Y-m-d')));
            CreditSlipPriceUpdater::logAction($id, 'paid', 'Marcado como pagado desde el listado');
            ++$done;
        }

        return $this->displayConfirmation(sprintf($this->l('Marcados como pagados hoy: %d.'), $done));
    }

    protected function actionRepair()
    {
        $idSlip = (int) Tools::getValue('csm_repair');
        $ids = array();
        foreach (CreditSlipPriceUpdater::findBroken($idSlip) as $row) {
            if ($row['fix']) {
                $ids[(int) $row['id_order_slip']] = true;
            }
        }
        $lines = 0;
        foreach (array_keys($ids) as $id) {
            $lines += CreditSlipPriceUpdater::repair($id);
        }

        return $this->displayConfirmation(sprintf($this->l('Abonos reparados: %1$d (%2$d líneas).'), count($ids), $lines));
    }

    /** Abono que se está viendo, o error si no existe */
    protected function requireSlip()
    {
        $slip = CreditSlipPriceUpdater::getSlip((int) Tools::getValue('csm_id'));
        if (!$slip) {
            throw new PrestaShopException($this->l('El abono no existe.'));
        }

        return $slip;
    }

    protected function actionSaveInfo()
    {
        $slip = $this->requireSlip();
        $id = (int) $slip['id_order_slip'];
        $status = $this->validKey($this->getStatuses(), Tools::getValue('csm_status'));
        $datePaid = trim((string) Tools::getValue('csm_date_paid'));
        if ($datePaid !== '' && !$this->isDay($datePaid)) {
            throw new PrestaShopException($this->l('La fecha de pago no es una fecha válida.'));
        }
        if ($status !== 'paid') {
            $datePaid = '';
        } elseif ($datePaid === '') {
            $datePaid = date('Y-m-d');
        }

        $before = $this->getInfo($id);
        $this->saveInfo($id, array(
            'reason' => $this->validKey($this->getReasons(), Tools::getValue('csm_reason')),
            'method' => $this->validKey($this->getMethods(), Tools::getValue('csm_method')),
            'status' => $status,
            'date_paid' => $datePaid !== '' ? $datePaid : null,
            'payment_ref' => Tools::substr(trim(strip_tags((string) Tools::getValue('csm_payment_ref'))), 0, 100),
            'note' => trim(strip_tags((string) Tools::getValue('csm_note'))),
        ));
        if ($before['status'] !== $status) {
            CreditSlipPriceUpdater::logAction($id, 'status', 'Estado: ' . $this->getLabel($this->getStatuses(), $status));
        }

        $message = $this->l('Datos del abono guardados.');
        if ($status === 'paid' && Tools::getValue('csm_close_withdrawal')) {
            $withdrawal = CreditSlipLinks::getWithdrawal($slip['id_order']);
            if ($withdrawal && CreditSlipLinks::closeWithdrawal($withdrawal, $this->getSlipNumber($id))) {
                $message .= ' ' . $this->l('La solicitud de desistimiento queda cerrada como reembolsada.');
                CreditSlipPriceUpdater::logAction($id, 'withdrawal', 'Solicitud de desistimiento #' . (int) $withdrawal['id_desistimiento'] . ' cerrada como reembolsada');
            }
        }

        return $this->displayConfirmation($message);
    }

    protected function actionSaveLines()
    {
        $slip = $this->requireSlip();
        $id = (int) $slip['id_order_slip'];
        $this->requireEditable($slip);

        $prices = Tools::getValue('csm_price');
        $quantities = Tools::getValue('csm_quantity');
        $changes = array();
        foreach (CreditSlipPriceUpdater::getLines($id) as $line) {
            $idDetail = (int) $line['id_order_detail'];
            if (!is_array($prices) || !is_array($quantities) || !isset($prices[$idDetail], $quantities[$idDetail])) {
                continue;
            }
            $price = CreditSlipPriceUpdater::parsePrice($prices[$idDetail]);
            if ($price === null) {
                throw new PrestaShopException(sprintf($this->l('%1$s: "%2$s" no es un precio válido.'), $line['product_name'], $prices[$idDetail]));
            }
            if (!ctype_digit(trim((string) $quantities[$idDetail]))) {
                throw new PrestaShopException(sprintf($this->l('%s: la cantidad debe ser un número entero.'), $line['product_name']));
            }
            $quantity = (int) $quantities[$idDetail];
            if (abs($price - (float) $line['unit_price_tax_excl']) >= 0.000001 || $quantity !== (int) $line['product_quantity']) {
                $changes[$idDetail] = array('price' => $price, 'quantity' => $quantity);
            }
        }
        if (!$changes) {
            return $this->displayWarning($this->l('No has cambiado ningún precio ni cantidad.'));
        }
        CreditSlipPriceUpdater::applyLines($id, $changes);
        CreditSlipPriceUpdater::logAction($id, 'manual_update', 'Líneas corregidas a mano');

        return $this->displayConfirmation($this->l('Abono corregido: líneas, totales y PDF ya llevan los importes nuevos.'));
    }

    protected function actionCurrentPrices()
    {
        $slip = $this->requireSlip();
        $this->requireEditable($slip);
        $warnings = CreditSlipPriceUpdater::updatePrices($slip['id_order_slip']);
        CreditSlipPriceUpdater::logAction($slip['id_order_slip'], 'update', trim('Precios actuales aplicados. ' . implode(' ', $warnings)));

        return $this->displayConfirmation($this->l('Abono recalculado con los precios actuales.'))
            . ($warnings ? $this->displayWarning(implode('<br>', array_map(array('Tools', 'safeOutput'), $warnings))) : '');
    }

    protected function actionSendEmail()
    {
        $slip = $this->requireSlip();
        $id = (int) $slip['id_order_slip'];
        if (!Validate::isEmail($slip['email'])) {
            throw new PrestaShopException($this->l('El cliente de este abono no tiene un email válido.'));
        }
        $data = $this->presentSlip($id);
        if ($data['broken']) {
            throw new PrestaShopException($this->l('El abono está descuadrado: repáralo antes de enviarlo.'));
        }
        $info = $this->getInfo($id);
        $spanish = Tools::strtolower((string) Language::getIsoById((int) $slip['id_lang'])) === 'es';
        $english = array(
            'transfer' => 'Bank transfer', 'card' => 'Card', 'bizum' => 'Bizum', 'paypal' => 'PayPal', 'cash' => 'Cash',
            'voucher' => 'Voucher', 'exchange' => 'Exchange', 'other' => 'Other', 'pending' => 'Pending', 'paid' => 'Refunded',
        );
        $method = $spanish || !isset($english[$info['method']]) ? $data['method'] : $english[$info['method']];
        $status = $spanish || !isset($english[$info['status']]) ? $data['status_label'] : $english[$info['status']];
        $vars = array(
            '{csm_nombre}' => $slip['firstname'],
            '{csm_abono}' => $data['number'],
            '{csm_pedido}' => $slip['reference'],
            '{csm_fecha}' => $data['date'],
            '{csm_importe}' => $data['total'],
            '{csm_forma}' => $method !== '' ? $method : '-',
            '{csm_estado}' => $status !== '' ? $status : '-',
        );
        $vars = array_map(array('Tools', 'safeOutput'), $vars);
        $sent = Mail::Send(
            (int) $slip['id_lang'],
            'creditslip_send',
            sprintf($spanish ? 'Abono %1$s de tu pedido %2$s' : 'Credit slip %1$s for your order %2$s', $data['number'], $slip['reference']),
            $vars,
            $slip['email'],
            trim($slip['firstname'] . ' ' . $slip['lastname']),
            null,
            null,
            array('content' => $this->buildPdf(array($id)), 'name' => 'abono-' . $id . '.pdf', 'mime' => 'application/pdf'),
            null,
            dirname(__FILE__) . '/mails/',
            false,
            (int) $slip['id_shop']
        );
        if (!$sent) {
            throw new PrestaShopException(sprintf($this->l('No se ha podido enviar el email a %s: revisa Parámetros avanzados > Correo electrónico.'), $slip['email']));
        }
        $this->saveInfo($id, array('date_email' => date('Y-m-d H:i:s')));
        CreditSlipPriceUpdater::logAction($id, 'email', 'Enviado a ' . $slip['email']);

        return $this->displayConfirmation(sprintf($this->l('Abono enviado a %s.'), Tools::safeOutput($slip['email'])));
    }

    protected function actionSaveInvoice()
    {
        $slip = $this->requireSlip();
        $code = Tools::substr(trim(strip_tags((string) Tools::getValue('csm_fs_code'))), 0, 64);
        $date = trim((string) Tools::getValue('csm_fs_date'));
        if ($code === '') {
            throw new PrestaShopException($this->l('Escribe el número de la factura rectificativa.'));
        }
        if ($date !== '' && !$this->isDay($date)) {
            throw new PrestaShopException($this->l('La fecha de la rectificativa no es una fecha válida.'));
        }
        $this->linkInvoice((int) $slip['id_order_slip'], $code, $date, (int) Tools::getValue('csm_fs_id'));

        return $this->displayConfirmation(sprintf($this->l('Rectificativa %s enlazada. El abono queda bloqueado para correcciones.'), Tools::safeOutput($code)));
    }

    protected function linkInvoice($idSlip, $code, $date, $fsId)
    {
        $used = (int) Db::getInstance()->getValue(
            'SELECT `id_order_slip` FROM `' . _DB_PREFIX_ . 'creditslip_info`
            WHERE `fs_code` = \'' . pSQL($code) . '\' AND `id_order_slip` <> ' . (int) $idSlip
        );
        if ($used) {
            throw new PrestaShopException(sprintf($this->l('La rectificativa %1$s ya está enlazada con el abono %2$s.'), $code, $this->getSlipNumber($used)));
        }
        $this->saveInfo($idSlip, array('fs_code' => $code, 'fs_date' => $date !== '' ? $date : null, 'fs_id' => $fsId));
        CreditSlipPriceUpdater::logAction($idSlip, 'invoice', 'Rectificativa enlazada: ' . $code);
    }

    protected function actionClearInvoice()
    {
        $slip = $this->requireSlip();
        $info = $this->getInfo($slip['id_order_slip']);
        $this->saveInfo($slip['id_order_slip'], array('fs_code' => '', 'fs_date' => null, 'fs_id' => 0));
        CreditSlipPriceUpdater::logAction($slip['id_order_slip'], 'invoice', 'Rectificativa desenlazada: ' . $info['fs_code']);

        return $this->displayConfirmation($this->l('Rectificativa desenlazada. En FacturaScripts no se ha tocado nada.'));
    }

    protected function actionSearchInvoice(&$extra)
    {
        $slip = $this->requireSlip();
        $id = (int) $slip['id_order_slip'];
        if (!CreditSlipLinks::canSearchInvoices()) {
            throw new PrestaShopException($this->l('Para buscar en FacturaScripts hace falta el módulo fsfacturascripts con su API REST configurada. Puedes escribir el número a mano.'));
        }
        $total = CreditSlipPriceUpdater::getRefundTotal($slip, CreditSlipPriceUpdater::getLines($id));
        $matches = array();
        $list = array();
        foreach (CreditSlipLinks::findCreditNotes($slip['reference']) as $invoice) {
            $used = Db::getInstance()->getValue(
                'SELECT `id_order_slip` FROM `' . _DB_PREFIX_ . 'creditslip_info`
                WHERE `fs_code` = \'' . pSQL($invoice['code']) . '\' AND `id_order_slip` <> ' . $id
            );
            if ($used) {
                continue;
            }
            $invoice['match'] = abs(abs($invoice['total']) - $total) <= 0.02;
            $invoice['date_label'] = $this->formatDate($invoice['date']);
            $invoice['total_label'] = $this->formatPrice($invoice['total'], $slip['id_currency']);
            $list[] = $invoice;
            if ($invoice['match']) {
                $matches[] = $invoice;
            }
        }
        if (!$list) {
            return $this->displayWarning(sprintf($this->l('FacturaScripts no tiene ninguna rectificativa sin enlazar para el pedido %s.'), Tools::safeOutput($slip['reference'])));
        }
        if (count($matches) === 1) {
            $this->linkInvoice($id, $matches[0]['code'], $matches[0]['date'], $matches[0]['id']);

            return $this->displayConfirmation(sprintf($this->l('Encontrada y enlazada la rectificativa %s, con el mismo importe que el abono.'), Tools::safeOutput($matches[0]['code'])));
        }
        $this->context->smarty->assign(array(
            'csm_found' => $list,
            'csm_action' => $this->getModuleUrl(array('csm_id' => $id)),
            'csm_total' => $this->formatPrice($total, $slip['id_currency']),
        ));
        $extra = $this->fetchTemplate('invoices.tpl');

        return '';
    }

    /* ------------------------------------------------------------------ */
    /* Datos                                                               */
    /* ------------------------------------------------------------------ */

    public function getReasons()
    {
        return array(
            'withdrawal' => $this->l('Desistimiento'),
            'defective' => $this->l('Producto defectuoso o dañado'),
            'wrong' => $this->l('Producto equivocado'),
            'missing' => $this->l('Falta de stock o no entregado'),
            'price' => $this->l('Ajuste de precio'),
            'cancel' => $this->l('Pedido cancelado'),
            'other' => $this->l('Otro'),
        );
    }

    public function getMethods()
    {
        return array(
            'transfer' => $this->l('Transferencia'),
            'card' => $this->l('Tarjeta'),
            'bizum' => $this->l('Bizum'),
            'paypal' => $this->l('PayPal'),
            'cash' => $this->l('Efectivo'),
            'voucher' => $this->l('Vale'),
            'exchange' => $this->l('Cambio de producto'),
            'other' => $this->l('Otra'),
        );
    }

    public function getStatuses()
    {
        return array(
            'pending' => $this->l('Pendiente'),
            'paid' => $this->l('Pagado'),
        );
    }

    protected function getLabel(array $options, $key)
    {
        return isset($options[(string) $key]) ? $options[(string) $key] : '';
    }

    protected function validKey(array $options, $key)
    {
        return is_string($key) && isset($options[$key]) ? $key : '';
    }

    protected function isDay($value)
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    protected function getInfo($idSlip)
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'creditslip_info` WHERE `id_order_slip` = ' . (int) $idSlip,
            false
        );

        return array_merge(array(
            'reason' => '', 'method' => '', 'status' => '', 'date_paid' => '', 'payment_ref' => '', 'note' => '',
            'fs_id' => 0, 'fs_code' => '', 'fs_date' => '', 'date_email' => '',
        ), $row ? $row : array());
    }

    /**
     * Guarda solo los campos indicados; null vacía la fecha.
     */
    protected function saveInfo($idSlip, array $fields)
    {
        $columns = array('`id_order_slip`', '`date_add`', '`date_upd`');
        $values = array((int) $idSlip, 'NOW()', 'NOW()');
        $update = array('`date_upd` = NOW()');
        foreach ($fields as $name => $value) {
            $sql = $value === null ? 'NULL' : (is_int($value) ? (string) $value : '\'' . pSQL($value) . '\'');
            $columns[] = '`' . bqSQL($name) . '`';
            $values[] = $sql;
            $update[] = '`' . bqSQL($name) . '` = ' . $sql;
        }
        CreditSlipPriceUpdater::run(
            'INSERT INTO `' . _DB_PREFIX_ . 'creditslip_info` (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')
            ON DUPLICATE KEY UPDATE ' . implode(', ', $update)
        );
    }

    /** Motivo por el que el abono no se puede corregir; vacío si se puede */
    protected function getLockReason(array $slip, array $info)
    {
        if (CreditSlipPriceUpdater::findBroken($slip['id_order_slip'])) {
            return $this->l('El abono está descuadrado: repáralo antes de corregirlo.');
        }
        if ($info['fs_code'] !== '') {
            return sprintf($this->l('Tiene enlazada la rectificativa %s de FacturaScripts. Si hay un error, se corrige allí.'), $info['fs_code']);
        }
        if ($info['status'] === 'paid') {
            return $this->l('Está marcado como pagado.');
        }
        if (!Configuration::get('CREDITSLIP_ALLOW_EDIT')) {
            return $this->l('Los abonos ya emitidos no se tocan. Si necesitas corregir uno, activa "Permitir corregir abonos ya emitidos" en los ajustes.');
        }

        return CreditSlipPriceUpdater::unsupportedReason($slip);
    }

    protected function requireEditable(array $slip)
    {
        $reason = $this->getLockReason($slip, $this->getInfo($slip['id_order_slip']));
        if ($reason !== '') {
            throw new PrestaShopException($this->l('No se puede corregir este abono.') . ' ' . $reason);
        }
    }

    public function getSlipNumber($idSlip)
    {
        return (string) Configuration::get('PS_CREDIT_SLIP_PREFIX', (int) $this->context->language->id) . sprintf('%06d', (int) $idSlip);
    }

    protected function formatPrice($amount, $idCurrency)
    {
        $currency = new Currency((int) $idCurrency);
        if (method_exists($this->context, 'getCurrentLocale') && $this->context->getCurrentLocale()) {
            return $this->context->getCurrentLocale()->formatPrice((float) $amount, $currency->iso_code);
        }

        return Tools::displayPrice((float) $amount, $currency);
    }

    protected function formatDate($date, $time = false)
    {
        if (!$date || strpos($date, '0000') === 0) {
            return '';
        }

        return date($time ? 'd/m/Y H:i' : 'd/m/Y', strtotime($date));
    }

    protected function getOrderUrl($idOrder)
    {
        return version_compare(_PS_VERSION_, '1.7.7.0', '>=')
            ? $this->context->link->getAdminLink('AdminOrders', true, array('route' => 'admin_orders_view', 'orderId' => (int) $idOrder))
            : $this->context->link->getAdminLink('AdminOrders') . '&vieworder&id_order=' . (int) $idOrder;
    }

    protected function presentSlip($idSlip)
    {
        $slip = CreditSlipPriceUpdater::getSlip($idSlip);
        if (!$slip) {
            return null;
        }
        $lines = CreditSlipPriceUpdater::getLines($idSlip);
        $info = $this->getInfo($idSlip);
        $products = array();
        foreach ($lines as $line) {
            $products[] = array(
                'id' => (int) $line['id_order_detail'],
                'name' => $line['product_name'],
                'reference' => $line['product_reference'],
                'quantity' => (int) $line['product_quantity'],
                'max' => max((int) $line['product_quantity'], (int) $line['ordered_quantity'] - (int) $line['other_quantity']),
                'price_excl' => rtrim(rtrim(number_format((float) $line['unit_price_tax_excl'], 6, ',', ''), '0'), ','),
                'rate' => round($line['tax_rate'], 3),
                'rate_label' => rtrim(rtrim(number_format($line['tax_rate'], 2, ',', ''), '0'), ','),
                'unit_excl' => $this->formatPrice($line['unit_price_tax_excl'], $slip['id_currency']),
                'unit_incl' => $this->formatPrice($line['unit_price_tax_incl'], $slip['id_currency']),
                'total_excl' => $this->formatPrice($line['total_price_tax_excl'], $slip['id_currency']),
                'total_incl' => $this->formatPrice($line['total_price_tax_incl'], $slip['id_currency']),
            );
        }

        return array(
            'id' => (int) $idSlip,
            'number' => $this->getSlipNumber($idSlip),
            'date' => $this->formatDate($slip['date_add']),
            'id_order' => (int) $slip['id_order'],
            'reference' => $slip['reference'],
            'customer' => trim($slip['firstname'] . ' ' . $slip['lastname']),
            'email' => (string) $slip['email'],
            'products' => $products,
            'products_excl' => $this->formatPrice($slip['total_products_tax_excl'], $slip['id_currency']),
            'products_incl' => $this->formatPrice($slip['total_products_tax_incl'], $slip['id_currency']),
            'shipping' => (float) $slip['total_shipping_tax_incl'] > 0 ? $this->formatPrice($slip['total_shipping_tax_incl'], $slip['id_currency']) : '',
            'total' => $this->formatPrice(CreditSlipPriceUpdater::getRefundTotal($slip, $lines), $slip['id_currency']),
            'status' => $info['status'],
            'status_label' => $this->getLabel($this->getStatuses(), $info['status']),
            'reason' => $this->getLabel($this->getReasons(), $info['reason']),
            'method' => $this->getLabel($this->getMethods(), $info['method']),
            'date_paid' => $this->formatDate($info['date_paid']),
            'fs_code' => $info['fs_code'],
            'broken' => (bool) CreditSlipPriceUpdater::findBroken($idSlip),
            'url' => $this->getModuleUrl(array('csm_id' => (int) $idSlip)),
            'pdf_url' => $this->getModuleUrl(array('csm_pdf' => (int) $idSlip)),
        );
    }

    /* ------------------------------------------------------------------ */
    /* Listado                                                             */
    /* ------------------------------------------------------------------ */

    /** Filtros del listado, tal como van en la URL (solo los que tienen valor) */
    protected function getFilters()
    {
        $filters = array('csm_q' => trim((string) Tools::getValue('csm_q')));
        foreach (array('csm_from', 'csm_to') as $key) {
            $value = Tools::getValue($key);
            $filters[$key] = $this->isDay($value) ? $value : '';
        }
        $none = array('none' => '');
        $filters['csm_f_status'] = $this->validKey($this->getStatuses() + $none, Tools::getValue('csm_f_status'));
        $filters['csm_f_reason'] = $this->validKey($this->getReasons() + $none, Tools::getValue('csm_f_reason'));
        $filters['csm_f_method'] = $this->validKey($this->getMethods() + $none, Tools::getValue('csm_f_method'));
        $filters['csm_f_fs'] = $this->validKey(array('yes' => 1, 'no' => 1), Tools::getValue('csm_f_fs'));

        return array_filter($filters, 'strlen');
    }

    protected function getWhere(array $filters)
    {
        $where = '1' . Shop::addSqlRestriction(false, 'o');
        if (isset($filters['csm_q'])) {
            // Se admite tal como se ve en pantalla: "3", "#3", "000003" o el número de abono con su prefijo
            $q = $filters['csm_q'];
            $number = trim(ltrim($q, '#'));
            $prefix = trim(ltrim((string) Configuration::get('PS_CREDIT_SLIP_PREFIX', (int) $this->context->language->id), '#'));
            $slip = $prefix !== '' && stripos($number, $prefix) === 0 ? trim(substr($number, strlen($prefix))) : '';
            if (ctype_digit($slip)) {
                $where .= ' AND s.`id_order_slip` = ' . (int) $slip;
            } elseif (ctype_digit($number)) {
                // Un número busca ese pedido o ese abono, no todo lo que lo contenga
                $where .= ' AND (s.`id_order_slip` = ' . (int) $number . ' OR s.`id_order` = ' . (int) $number
                    . ' OR o.`reference` = \'' . pSQL($number) . '\' OR i.`fs_code` = \'' . pSQL($number) . '\')';
            } else {
                $like = '\'%' . pSQL(addcslashes($q, '%_')) . '%\'';
                $where .= ' AND (o.`reference` LIKE ' . $like . ' OR CONCAT(c.`firstname`, \' \', c.`lastname`) LIKE ' . $like
                    . ' OR c.`email` LIKE ' . $like . ' OR i.`fs_code` LIKE ' . $like . ')';
            }
        }
        if (isset($filters['csm_from'])) {
            $where .= ' AND s.`date_add` >= \'' . pSQL($filters['csm_from']) . ' 00:00:00\'';
        }
        if (isset($filters['csm_to'])) {
            $where .= ' AND s.`date_add` <= \'' . pSQL($filters['csm_to']) . ' 23:59:59\'';
        }
        foreach (array('status', 'reason', 'method') as $field) {
            if (isset($filters['csm_f_' . $field])) {
                $value = $filters['csm_f_' . $field];
                $where .= ' AND IFNULL(i.`' . $field . '`, \'\') = \'' . ($value === 'none' ? '' : pSQL($value)) . '\'';
            }
        }
        if (isset($filters['csm_f_fs'])) {
            $where .= ' AND IFNULL(i.`fs_code`, \'\') ' . ($filters['csm_f_fs'] === 'yes' ? '<>' : '=') . ' \'\'';
        }

        return $where;
    }

    protected function getFrom()
    {
        return ' FROM `' . _DB_PREFIX_ . 'order_slip` s
            INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON (o.`id_order` = s.`id_order`)
            LEFT JOIN `' . _DB_PREFIX_ . 'currency` cu ON (cu.`id_currency` = o.`id_currency`)
            LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON (c.`id_customer` = s.`id_customer`)
            LEFT JOIN `' . _DB_PREFIX_ . 'creditslip_info` i ON (i.`id_order_slip` = s.`id_order_slip`) ';
    }

    /**
     * @param int $limit 0 = todos
     */
    protected function findSlips(array $filters, $offset, $limit)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT s.*, o.`reference`, o.`id_currency`, cu.`iso_code`, c.`firstname`, c.`lastname`, c.`email`,
                i.`reason`, i.`method`, i.`status`, i.`date_paid`, i.`payment_ref`, i.`note`, i.`fs_code`, i.`fs_date`, i.`date_email`,
                (SELECT SUM(d.`total_price_tax_excl`) FROM `' . _DB_PREFIX_ . 'order_slip_detail` d WHERE d.`id_order_slip` = s.`id_order_slip`) AS `sum_excl`,
                (SELECT SUM(d.`total_price_tax_incl`) FROM `' . _DB_PREFIX_ . 'order_slip_detail` d WHERE d.`id_order_slip` = s.`id_order_slip`) AS `sum_incl`'
            . $this->getFrom() . ' WHERE ' . $this->getWhere($filters) . '
            ORDER BY s.`id_order_slip` DESC'
            . ($limit ? ' LIMIT ' . (int) $offset . ', ' . (int) $limit : ''),
            true,
            false
        );
        $rows = $rows ? $rows : array();
        foreach ($rows as &$row) {
            $row['refund_total'] = CreditSlipPriceUpdater::getRefundTotal($row, array(array(
                'total_price_tax_excl' => $row['sum_excl'],
                'total_price_tax_incl' => $row['sum_incl'],
            )));
        }
        unset($row);

        return $rows;
    }

    /** Pendiente de pagar por moneda, con los filtros puestos */
    protected function getPendingTotals(array $filters)
    {
        if (isset($filters['csm_f_status']) && $filters['csm_f_status'] !== 'pending') {
            return array();
        }
        $filters['csm_f_status'] = 'pending';
        $totals = array();
        foreach ($this->findSlips($filters, 0, 0) as $row) {
            $id = (int) $row['id_currency'];
            $totals[$id] = (isset($totals[$id]) ? $totals[$id] : 0) + $row['refund_total'];
        }
        $labels = array();
        foreach ($totals as $id => $total) {
            $labels[] = $this->formatPrice($total, $id);
        }

        return $labels;
    }

    protected function renderList()
    {
        $filters = $this->getFilters();
        $total = (int) Db::getInstance()->getValue('SELECT COUNT(*)' . $this->getFrom() . ' WHERE ' . $this->getWhere($filters), false);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) Tools::getValue('csm_page')));

        $rows = array();
        foreach ($this->findSlips($filters, ($page - 1) * self::PER_PAGE, self::PER_PAGE) as $row) {
            $rows[] = array(
                'id' => (int) $row['id_order_slip'],
                'number' => $this->getSlipNumber($row['id_order_slip']),
                'date' => $this->formatDate($row['date_add']),
                'id_order' => (int) $row['id_order'],
                'reference' => $row['reference'],
                'order_url' => $this->getOrderUrl($row['id_order']),
                'customer' => trim($row['firstname'] . ' ' . $row['lastname']),
                'total' => $this->formatPrice($row['refund_total'], $row['id_currency']),
                'reason' => $this->getLabel($this->getReasons(), $row['reason']),
                'method' => $this->getLabel($this->getMethods(), $row['method']),
                'status' => (string) $row['status'],
                'status_label' => $this->getLabel($this->getStatuses(), $row['status']),
                'date_paid' => $this->formatDate($row['date_paid']),
                'fs_code' => (string) $row['fs_code'],
                'emailed' => $this->formatDate($row['date_email'], true),
                'url' => $this->getModuleUrl(array('csm_id' => (int) $row['id_order_slip'])),
                'pdf_url' => $this->getModuleUrl(array('csm_pdf' => (int) $row['id_order_slip'])),
            );
        }

        // En un formulario GET se pierde lo que lleve la URL detrás de "?": va en campos ocultos
        $url = $this->getModuleUrl();
        $hidden = array();
        parse_str((string) parse_url($url, PHP_URL_QUERY), $hidden);

        $this->context->smarty->assign(array(
            'csm_rows' => $rows,
            'csm_total_rows' => $total,
            'csm_pending' => $this->getPendingTotals($filters),
            'csm_filters' => array_merge(array_fill_keys(array('csm_q', 'csm_from', 'csm_to', 'csm_f_status', 'csm_f_reason', 'csm_f_method', 'csm_f_fs'), ''), $filters),
            'csm_filtered' => (bool) $filters,
            'csm_reasons' => $this->getReasons(),
            'csm_methods' => $this->getMethods(),
            'csm_statuses' => $this->getStatuses(),
            'csm_form_url' => strtok($url, '?'),
            'csm_hidden' => $hidden,
            'csm_url' => $url,
            'csm_action' => $this->getModuleUrl($filters + array('csm_page' => $page)),
            'csm_export_url' => $this->getModuleUrl($filters + array('csm_export' => 1)),
            'csm_pdf_all_url' => $this->getModuleUrl($filters + array('csm_pdf_all' => 1)),
            'csm_page' => $page,
            'csm_pages' => $pages,
            'csm_prev_url' => $page > 1 ? $this->getModuleUrl($filters + array('csm_page' => $page - 1)) : '',
            'csm_next_url' => $page < $pages ? $this->getModuleUrl($filters + array('csm_page' => $page + 1)) : '',
        ));

        return $this->fetchTemplate('list.tpl');
    }

    /* ------------------------------------------------------------------ */
    /* Abonos descuadrados, ficha del abono y ajustes                      */
    /* ------------------------------------------------------------------ */

    protected function renderBroken($idSlip = 0)
    {
        $rows = array();
        $fixable = 0;
        foreach (CreditSlipPriceUpdater::findBroken($idSlip) as $row) {
            $fix = $row['fix'];
            $fixable += $fix ? 1 : 0;
            $rows[] = array(
                'id' => (int) $row['id_order_slip'],
                'number' => $this->getSlipNumber($row['id_order_slip']),
                'reference' => $row['reference'],
                'product' => $row['product_name'],
                'now' => (int) $row['product_quantity'] . ' × ' . $this->formatPrice($row['unit_price_tax_excl'], $row['id_currency']),
                'total' => $this->formatPrice($row['total_price_tax_excl'], $row['id_currency']),
                'fix' => $fix ? $fix['quantity'] . ' × ' . $this->formatPrice($fix['price_excl'], $row['id_currency']) : '',
                'url' => $this->getModuleUrl(array('csm_id' => (int) $row['id_order_slip'])),
            );
        }
        if (!$rows) {
            return '';
        }
        $this->context->smarty->assign(array(
            'csm_broken' => $rows,
            'csm_fixable' => $fixable,
            'csm_repair_id' => (int) $idSlip,
            'csm_action' => $this->getModuleUrl($idSlip ? array('csm_id' => (int) $idSlip) : array()),
        ));

        return $this->fetchTemplate('broken.tpl');
    }

    protected function renderDetail($idSlip)
    {
        $data = $this->presentSlip($idSlip);
        if (!$data) {
            return '';
        }
        $slip = CreditSlipPriceUpdater::getSlip($idSlip);
        $info = $this->getInfo($idSlip);
        $names = array();
        foreach ($data['products'] as $product) {
            $names[$product['id']] = $product['name'];
        }

        $prices = array();
        foreach (Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'creditslip_price_change_log` WHERE `id_order_slip` = ' . (int) $idSlip . ' ORDER BY `id_price_change_log` DESC',
            true,
            false
        ) ?: array() as $row) {
            $prices[] = array(
                'date' => $this->formatDate($row['date_add'], true),
                'product' => isset($names[$row['id_order_detail']]) ? $names[$row['id_order_detail']] : '#' . (int) $row['id_order_detail'],
                'old_excl' => $this->formatPrice($row['old_price_excl'], $slip['id_currency']),
                'new_excl' => $this->formatPrice($row['new_price_excl'], $slip['id_currency']),
                'old_incl' => $this->formatPrice($row['old_price_incl'], $slip['id_currency']),
                'new_incl' => $this->formatPrice($row['new_price_incl'], $slip['id_currency']),
            );
        }
        $actions = array();
        foreach (Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'creditslip_action_log` WHERE `id_order_slip` = ' . (int) $idSlip . ' ORDER BY `id_action_log` DESC',
            true,
            false
        ) ?: array() as $row) {
            $actions[] = array('date' => $this->formatDate($row['date_add'], true), 'message' => $row['message']);
        }

        $broken = $this->renderBroken($idSlip);
        $this->context->smarty->assign(array(
            'csm_slip' => $data,
            'csm_info' => $info,
            'csm_lock' => $this->getLockReason($slip, $info),
            'csm_emailed' => $this->formatDate($info['date_email'], true),
            'csm_fs_date_label' => $this->formatDate($info['fs_date']),
            'csm_can_search' => CreditSlipLinks::canSearchInvoices(),
            'csm_withdrawal' => CreditSlipLinks::getWithdrawal($slip['id_order']),
            'csm_reasons' => $this->getReasons(),
            'csm_methods' => $this->getMethods(),
            'csm_statuses' => $this->getStatuses(),
            'csm_prices' => $prices,
            'csm_actions' => $actions,
            'csm_order_url' => $this->getOrderUrl($slip['id_order']),
            'csm_url' => $this->getModuleUrl(),
            'csm_action' => $this->getModuleUrl(array('csm_id' => (int) $idSlip)),
        ));

        return $broken . $this->fetchTemplate('detail.tpl');
    }

    protected function renderSettings()
    {
        $switch = function ($name, $label, $desc) {
            return array(
                'type' => 'switch',
                'label' => $label,
                'name' => $name,
                'is_bool' => true,
                'desc' => $desc,
                'values' => array(
                    array('id' => $name . '_on', 'value' => 1, 'label' => $this->l('Sí')),
                    array('id' => $name . '_off', 'value' => 0, 'label' => $this->l('No')),
                ),
            );
        };
        $form = array('form' => array(
            'legend' => array('title' => $this->l('Ajustes'), 'icon' => 'icon-cogs'),
            'input' => array(
                $switch(
                    'CREDITSLIP_ALLOW_EDIT',
                    $this->l('Permitir corregir abonos ya emitidos'),
                    $this->l('Apagado, los abonos no se pueden modificar. Encendido, se corrigen los que no estén pagados ni enlazados con una rectificativa de FacturaScripts.')
                ),
                $switch(
                    'CREDITSLIP_USE_CURRENT_PRICES',
                    $this->l('Abonar al precio actual del producto'),
                    $this->l('Apagado (recomendado), se abona lo que se cobró en el pedido. Encendido, los abonos nuevos usan el precio de hoy si es más bajo. No lo enciendas si devuelves con vales: PrestaShop hace el vale por el importe del pedido.')
                ),
                $switch(
                    'CREDITSLIP_LOG_PRICE_CHANGES',
                    $this->l('Guardar historial de precios'),
                    $this->l('Apunta el precio de antes y el de después de cada corrección.')
                ),
            ),
            'submit' => array('title' => $this->l('Guardar')),
        ));

        $values = array();
        foreach (array_keys($this->getDefaults()) as $key) {
            $values[$key] = (int) Configuration::get($key);
        }
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = (int) $this->context->language->id;
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitCreditslipmanager';
        $helper->currentIndex = $this->getModuleUrl();
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = array(
            'fields_value' => $values,
            'languages' => Language::getLanguages(false),
            'id_language' => (int) $this->context->language->id,
        );

        return $helper->generateForm(array($form));
    }

    protected function fetchTemplate($name)
    {
        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . $this->name . '/views/templates/admin/' . $name);
    }
}
