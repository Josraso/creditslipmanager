<?php
/**
 * Enlaces de los abonos con josradesistimiento (solicitud de desistimiento del pedido)
 * y con FacturaScripts (factura rectificativa), si esos módulos están instalados.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class CreditSlipLinks
{
    /* ------------------------------------------------------------------ */
    /* josradesistimiento                                                  */
    /* ------------------------------------------------------------------ */

    public static function hasWithdrawals()
    {
        return Module::isInstalled('josradesistimiento') && Module::isEnabled('josradesistimiento');
    }

    /**
     * Última solicitud de desistimiento del pedido que no se haya anulado.
     */
    public static function getWithdrawal($idOrder)
    {
        if (!self::hasWithdrawals()) {
            return null;
        }
        try {
            $row = Db::getInstance()->getRow(
                'SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento`
                WHERE `id_order` = ' . (int) $idOrder . ' AND `estado` NOT IN (\'rechazado\', \'cancelado\', \'expirado\')
                ORDER BY `id_desistimiento` DESC'
            );
        } catch (Exception $e) {
            // Tabla de josradesistimiento incompleta: el abono se gestiona igual, sin ese dato
            return null;
        }
        if (!$row) {
            return null;
        }
        $module = Module::getInstanceByName('josradesistimiento');
        $row['label'] = $module && is_callable(array($module, 'getEstadoLabel')) ? strip_tags($module->getEstadoLabel($row['estado'])) : $row['estado'];
        $row['url'] = $module && is_callable(array($module, 'getAdminUrl'))
            ? $module->getAdminUrl(array('josra_ver' => 1, 'id_desistimiento' => (int) $row['id_desistimiento']))
            : '';
        // Solo se puede cerrar desde aquí con la versión que guarda el reembolso
        $row['can_close'] = array_key_exists('reembolsado', $row) && $row['estado'] !== 'completado' && !(int) $row['reembolsado'];

        return $row;
    }

    /**
     * Cierra la solicitud como reembolsada, igual que hace josradesistimiento cuando el pedido
     * pasa a un estado de reembolso (sin correo al cliente).
     */
    public static function closeWithdrawal(array $withdrawal, $slipNumber)
    {
        if (empty($withdrawal['can_close'])) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $ok = Db::getInstance()->update('josra_desistimiento', array(
            'estado' => 'completado',
            'reembolsado' => 1,
            'fecha_reembolsado' => $now,
            'fecha_procesado' => $now,
        ), '`id_desistimiento` = ' . (int) $withdrawal['id_desistimiento']);
        $module = Module::getInstanceByName('josradesistimiento');
        if ($ok && $module && is_callable(array($module, 'addAuditoria'))) {
            $module->addAuditoria((int) $withdrawal['id_desistimiento'], 'Abono ' . $slipNumber . ' pagado: solicitud cerrada como reembolsada.');
        }

        return $ok;
    }

    /* ------------------------------------------------------------------ */
    /* FacturaScripts                                                      */
    /* ------------------------------------------------------------------ */

    /** La búsqueda usa la URL y la clave de la API que ya tiene el módulo fsfacturascripts */
    public static function canSearchInvoices()
    {
        return Module::isInstalled('fsfacturascripts') && Module::isEnabled('fsfacturascripts')
            && Configuration::get('FS_API_ENABLED')
            && trim((string) Configuration::get('FS_API_URL')) !== ''
            && trim((string) Configuration::get('FS_API_KEY')) !== '';
    }

    /**
     * Rectificativas de las facturas de un pedido. En FacturaScripts la referencia del pedido
     * va en numero2 y la rectificativa apunta a su factura con idfacturarect.
     *
     * @return array lista de array(id, code, date, total)
     *
     * @throws PrestaShopException con el motivo si no se puede consultar
     */
    public static function findCreditNotes($reference)
    {
        $found = array();
        $invoices = array();
        foreach (self::fetchInvoices('numero2', $reference) as $invoice) {
            if (!empty($invoice['idfacturarect'])) {
                $found[(int) $invoice['idfactura']] = $invoice;
            } else {
                $invoices[] = (int) $invoice['idfactura'];
            }
        }
        foreach ($invoices as $idInvoice) {
            foreach (self::fetchInvoices('idfacturarect', $idInvoice) as $invoice) {
                // Se comprueba aquí también: un servidor que no filtre devolvería todas
                if (isset($invoice['idfacturarect']) && (int) $invoice['idfacturarect'] === $idInvoice) {
                    $found[(int) $invoice['idfactura']] = $invoice;
                }
            }
        }

        $list = array();
        foreach ($found as $id => $invoice) {
            $time = !empty($invoice['fecha']) ? strtotime($invoice['fecha']) : false;
            $list[] = array(
                'id' => (int) $id,
                'code' => isset($invoice['codigo']) ? (string) $invoice['codigo'] : '',
                'date' => $time ? date('Y-m-d', $time) : '',
                'total' => isset($invoice['total']) ? (float) $invoice['total'] : 0,
            );
        }

        return $list;
    }

    protected static function fetchInvoices($field, $value)
    {
        if (!function_exists('curl_init')) {
            throw new PrestaShopException('No se puede consultar FacturaScripts: falta la extensión curl de PHP.');
        }
        $url = rtrim(trim((string) Configuration::get('FS_API_URL')), '/') . '/api/3/facturaclientes?'
            . http_build_query(array('limit' => 100, 'filter' => array($field => $value)), '', '&');
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => array('Token: ' . trim((string) Configuration::get('FS_API_KEY')), 'Accept: application/json'),
        ));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new PrestaShopException('No se pudo conectar con FacturaScripts: ' . $error . '.');
        }
        if ($code === 401 || $code === 403) {
            throw new PrestaShopException('FacturaScripts rechaza la clave de la API (código ' . $code . '). Revísala en el módulo fsfacturascripts.');
        }
        $data = json_decode($raw, true);
        if ($code !== 200 || !is_array($data)) {
            throw new PrestaShopException('FacturaScripts no respondió como se esperaba (código ' . $code . ').');
        }

        $rows = array();
        foreach ($data as $row) {
            if (is_array($row) && !empty($row['idfactura'])
                && ($field !== 'numero2' || (isset($row['numero2']) && (string) $row['numero2'] === (string) $value))) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
