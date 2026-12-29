<?php
/**
 * Importes de los abonos: corrección de líneas, recálculo de totales y
 * localización y reparación de los abonos que dejó descuadrados la versión 1.2.0.
 *
 * Todas las cuentas parten de la base sin impuestos y aplican el impuesto que se
 * cobró en el pedido (IVA y, si lo hubo, recargo de equivalencia), no el de hoy.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class CreditSlipPriceUpdater
{
    /** Diferencias de order_detail a la espera de que PrestaShop guarde los suyos (abono recién creado) */
    protected static $pending = array();


    /* ------------------------------------------------------------------ */
    /* Lectura                                                             */
    /* ------------------------------------------------------------------ */

    public static function getSlip($idOrderSlip)
    {
        $row = Db::getInstance()->getRow(
            'SELECT s.*, o.`reference`, o.`id_currency`, o.`id_lang`, o.`id_shop`, o.`id_address_invoice`,
                c.`firstname`, c.`lastname`, c.`email`
            FROM `' . _DB_PREFIX_ . 'order_slip` s
            INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON (o.`id_order` = s.`id_order`)
            LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON (c.`id_customer` = s.`id_customer`)
            WHERE s.`id_order_slip` = ' . (int) $idOrderSlip,
            false
        );

        return $row ? $row : null;
    }

    public static function getLines($idOrderSlip)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT d.*, od.`product_name`, od.`product_reference`, od.`product_id`, od.`product_attribute_id`,
                od.`product_quantity` AS `ordered_quantity`, od.`id_tax_rules_group`,
                od.`unit_price_tax_excl` AS `order_price_excl`, od.`unit_price_tax_incl` AS `order_price_incl`,
                (SELECT IFNULL(SUM(d2.`product_quantity`), 0) FROM `' . _DB_PREFIX_ . 'order_slip_detail` d2
                    WHERE d2.`id_order_detail` = d.`id_order_detail` AND d2.`id_order_slip` <> d.`id_order_slip`) AS `other_quantity`
            FROM `' . _DB_PREFIX_ . 'order_slip_detail` d
            LEFT JOIN `' . _DB_PREFIX_ . 'order_detail` od ON (od.`id_order_detail` = d.`id_order_detail`)
            WHERE d.`id_order_slip` = ' . (int) $idOrderSlip . '
            ORDER BY d.`id_order_detail`',
            true,
            false
        );
        $rows = $rows ? $rows : array();
        foreach ($rows as &$row) {
            $row['tax_rate'] = self::getTaxRate($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * Porcentaje total (IVA + recargo) que se cobró en la línea del pedido.
     */
    public static function getTaxRate(array $line)
    {
        $rate = (float) OrderDetail::getTaxCalculatorStatic((int) $line['id_order_detail'])->getTotalRate();
        if ($rate <= 0 && (float) $line['order_price_excl'] > 0
            && (float) $line['order_price_incl'] > (float) $line['order_price_excl']) {
            // Pedidos importados sin detalle de impuestos: sale de los precios cobrados
            $rate = ((float) $line['order_price_incl'] / (float) $line['order_price_excl'] - 1) * 100;
        }

        return $rate;
    }

    /**
     * Importe total que se devuelve al cliente, impuestos y transporte incluidos.
     */
    public static function getRefundTotal(array $slip, array $lines)
    {
        $excl = (float) $slip['total_products_tax_excl'];
        $incl = (float) $slip['total_products_tax_incl'];
        $shipping = (float) $slip['total_shipping_tax_incl'];

        if (self::hasChosenAmount($slip)) {
            return (float) $slip['amount'] + $shipping;
        }
        if ((int) $slip['order_slip_type'] === 1) {
            // Con un vale descontado, PrestaShop lo resta solo de una de las dos columnas
            $sumExcl = $sumIncl = 0;
            foreach ($lines as $line) {
                $sumExcl += (float) $line['total_price_tax_excl'];
                $sumIncl += (float) $line['total_price_tax_incl'];
            }
            if (($sumExcl - $excl) > ($sumIncl - $incl) + 0.05) {
                $incl -= $sumExcl - $excl;
            }
        }

        return $incl + $shipping;
    }

    /** ¿El empleado eligió a mano el importe devuelto? */
    public static function hasChosenAmount(array $slip)
    {
        return (int) $slip['order_slip_type'] === 2
            && abs((float) $slip['amount'] - (float) $slip['total_products_tax_excl']) > 0.01
            && abs((float) $slip['amount'] - (float) $slip['total_products_tax_incl']) > 0.01;
    }

    /* ------------------------------------------------------------------ */
    /* Corrección                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Pone las líneas al precio actual del producto, sin pasar nunca de lo cobrado.
     *
     * @param bool $creating el abono se está creando en esta misma petición
     *
     * @return array avisos para el empleado
     *
     * @throws PrestaShopException con el motivo si no se puede
     */
    public static function updatePrices($idOrderSlip, $creating = false)
    {
        $slip = self::getSlip($idOrderSlip);
        if (!$slip) {
            throw new PrestaShopException('El abono ' . (int) $idOrderSlip . ' no existe.');
        }

        $warnings = array();
        $changes = array();
        foreach (self::getLines($idOrderSlip) as $line) {
            $price = self::getCurrentPrice($line, $slip);
            $name = (string) $line['product_name'];
            if ($price === null) {
                $warnings[] = $name . ': el producto ya no existe o no tiene precio, se mantiene el del abono.';
                continue;
            }
            $paid = (float) $line['order_price_excl'];
            if ($price > $paid) {
                $price = $paid;
                $warnings[] = $name . ': hoy es más caro que en el pedido, se abona lo que se cobró.';
            }
            $changes[(int) $line['id_order_detail']] = array(
                'price' => $price,
                'quantity' => (int) $line['product_quantity'],
            );
        }
        if ($changes) {
            self::applyLines($idOrderSlip, $changes, $creating);
        }

        return $warnings;
    }

    protected static function getCurrentPrice(array $line, array $slip)
    {
        $product = new Product((int) $line['product_id']);
        if (!Validate::isLoadedObject($product)) {
            return null;
        }
        $context = Context::getContext()->cloneContext();
        $currency = new Currency((int) $slip['id_currency']);
        if (Validate::isLoadedObject($currency)) {
            $context->currency = $currency;
        }
        $specificPrice = null;
        $price = (float) Product::getPriceStatic(
            (int) $line['product_id'],
            false,
            (int) $line['product_attribute_id'],
            6,
            null,
            false,
            true,
            1,
            false,
            (int) $slip['id_customer'],
            null,
            (int) $slip['id_address_invoice'],
            $specificPrice,
            true,
            true,
            $context
        );

        return $price > 0 ? $price : null;
    }

    /**
     * Cambia precio (sin impuestos) y cantidad de las líneas indicadas y recalcula el abono
     * entero: línea, totales, importe y lo devuelto en el pedido. O cambia todo o no cambia nada.
     *
     * @param array $changes id_order_detail => array('price' => float, 'quantity' => int)
     *
     * @throws PrestaShopException con el motivo si no se puede
     */
    public static function applyLines($idOrderSlip, array $changes, $creating = false)
    {
        $idOrderSlip = (int) $idOrderSlip;
        $slip = self::getSlip($idOrderSlip);
        if (!$slip) {
            throw new PrestaShopException('El abono ' . $idOrderSlip . ' no existe.');
        }
        $reason = self::unsupportedReason($slip);
        if ($reason !== '') {
            throw new PrestaShopException($reason);
        }
        $lines = self::getLines($idOrderSlip);
        if (!$lines) {
            throw new PrestaShopException('El abono no tiene líneas de producto (solo transporte): no hay precios que corregir.');
        }

        $precision = self::getPrecision();
        $roundType = (int) Configuration::get('PS_ROUND_TYPE', null, null, (int) $slip['id_shop']);
        $totalExcl = 0;
        $totalIncl = 0;
        $groups = array();
        $result = array();

        foreach ($lines as $line) {
            $id = (int) $line['id_order_detail'];
            $price = (float) $line['unit_price_tax_excl'];
            $quantity = (int) $line['product_quantity'];
            if (isset($changes[$id])) {
                $price = (float) $changes[$id]['price'];
                $quantity = (int) $changes[$id]['quantity'];
                self::checkLine($line, $price, $quantity);
            }

            $factor = 1 + $line['tax_rate'] / 100;
            $unitIncl = Tools::ps_round($price * $factor, $precision);
            $lineIncl = $roundType === (int) Order::ROUND_ITEM
                ? Tools::ps_round($unitIncl * $quantity, $precision)
                : Tools::ps_round($price * $factor * $quantity, $precision);

            $totalExcl += $price * $quantity;
            if ($roundType === (int) Order::ROUND_TOTAL) {
                $key = sprintf('%.3f', $line['tax_rate']);
                $groups[$key] = (isset($groups[$key]) ? $groups[$key] : 0) + $price * $quantity * $factor;
            } else {
                $totalIncl += $lineIncl;
            }

            $result[] = array(
                'old' => $line,
                'price' => $price,
                'quantity' => $quantity,
                'unit_incl' => $unitIncl,
                'line_excl' => Tools::ps_round($price * $quantity, $precision),
                'line_incl' => $lineIncl,
            );
        }
        foreach ($groups as $amount) {
            $totalIncl += Tools::ps_round($amount, $precision);
        }

        // "amount" va sin impuestos o con ellos según cómo se hizo el abono: se respeta
        $amountWithTax = abs((float) $slip['amount'] - (float) $slip['total_products_tax_incl']) <= 0.01
            && abs((float) $slip['amount'] - (float) $slip['total_products_tax_excl']) > 0.01;

        self::run('START TRANSACTION');
        try {
            foreach ($result as $r) {
                self::saveLine($idOrderSlip, $r, $creating);
            }
            self::run(
                'UPDATE `' . _DB_PREFIX_ . 'order_slip`
                SET `total_products_tax_excl` = ' . self::num($totalExcl) . ',
                    `total_products_tax_incl` = ' . self::num($totalIncl) . ',
                    `amount` = ' . self::num($amountWithTax ? $totalIncl : $totalExcl) . ',
                    `date_upd` = NOW()
                WHERE `id_order_slip` = ' . $idOrderSlip
            );
            self::run('COMMIT');
        } catch (Exception $e) {
            self::$pending = array();
            Db::getInstance()->execute('ROLLBACK');
            throw new PrestaShopException('No se ha cambiado nada: ' . $e->getMessage());
        }
    }

    protected static function checkLine(array $line, $price, $quantity)
    {
        $name = (string) $line['product_name'];
        $paid = (float) $line['order_price_excl'];
        $max = (int) $line['ordered_quantity'] - (int) $line['other_quantity'];

        if ($price < 0 || ($price == 0 && $paid > 0)) {
            throw new PrestaShopException($name . ': el precio debe ser mayor que cero.');
        }
        if ($price > $paid + 0.01) {
            throw new PrestaShopException(sprintf('%s: no se puede abonar más de lo que se cobró (%s sin impuestos).', $name, number_format($paid, 2, ',', '.')));
        }
        if ($quantity < 1) {
            throw new PrestaShopException($name . ': la cantidad debe ser 1 como mínimo.');
        }
        if ($quantity > $max && $quantity > (int) $line['product_quantity']) {
            throw new PrestaShopException(sprintf('%s: solo se pueden abonar %d unidades (las pedidas menos las de otros abonos).', $name, $max));
        }
    }

    protected static function saveLine($idOrderSlip, array $r, $creating)
    {
        $old = $r['old'];
        $id = (int) $old['id_order_detail'];

        self::run(
            'UPDATE `' . _DB_PREFIX_ . 'order_slip_detail`
            SET `product_quantity` = ' . (int) $r['quantity'] . ',
                `unit_price_tax_excl` = ' . self::num($r['price']) . ',
                `unit_price_tax_incl` = ' . self::num($r['unit_incl']) . ',
                `total_price_tax_excl` = ' . self::num($r['line_excl']) . ',
                `total_price_tax_incl` = ' . self::num($r['line_incl']) . ',
                `amount_tax_excl` = ' . self::num($r['line_excl']) . ',
                `amount_tax_incl` = ' . self::num($r['line_incl']) . '
            WHERE `id_order_slip` = ' . (int) $idOrderSlip . ' AND `id_order_detail` = ' . $id
        );

        $delta = array(
            'quantity' => (int) $r['quantity'] - (int) $old['product_quantity'],
            'excl' => $r['line_excl'] - (float) $old['total_price_tax_excl'],
            'incl' => $r['line_incl'] - (float) $old['total_price_tax_incl'],
        );
        if ($creating) {
            // PrestaShop suma lo devuelto después de este momento: el ajuste se hace detrás del suyo
            self::$pending[$id] = $delta;
        } else {
            self::adjustOrderDetail($id, $delta);
        }

        if (Configuration::get('CREDITSLIP_LOG_PRICE_CHANGES')
            && abs($r['price'] - (float) $old['unit_price_tax_excl']) >= 0.000001) {
            self::logPriceChange($idOrderSlip, $id, $old['unit_price_tax_excl'], $r['price'], $old['unit_price_tax_incl'], $r['unit_incl']);
        }
    }

    /**
     * Lo llama el módulo cuando PrestaShop ha guardado la línea del pedido tras crear el abono.
     */
    public static function applyPending($idOrderDetail)
    {
        $id = (int) $idOrderDetail;
        if (isset(self::$pending[$id])) {
            $delta = self::$pending[$id];
            unset(self::$pending[$id]);
            self::adjustOrderDetail($id, $delta);
        }
    }

    /**
     * Mantiene al día lo devuelto en la línea del pedido (PrestaShop lo usa para saber cuánto queda por devolver).
     */
    protected static function adjustOrderDetail($id, array $delta)
    {
        $row = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'order_detail` WHERE `id_order_detail` = ' . (int) $id, false);
        if (!$row) {
            return;
        }
        $set = array();
        if ($delta['quantity'] != 0) {
            // Enviado = devuelto; sin enviar = reembolsado. Se toca el contador que lleva las unidades
            $field = (int) $row['product_quantity_refunded'] > 0 ? 'product_quantity_refunded' : 'product_quantity_return';
            if ((int) $row[$field] > 0) {
                $set[] = '`' . $field . '` = ' . max(0, (int) $row[$field] + (int) $delta['quantity']);
            }
        }
        // Columnas que existen desde PrestaShop 1.7.7
        if (array_key_exists('total_refunded_tax_excl', $row)) {
            $set[] = '`total_refunded_tax_excl` = ' . self::num(max(0, (float) $row['total_refunded_tax_excl'] + $delta['excl']));
            $set[] = '`total_refunded_tax_incl` = ' . self::num(max(0, (float) $row['total_refunded_tax_incl'] + $delta['incl']));
        }
        if ($set) {
            self::run('UPDATE `' . _DB_PREFIX_ . 'order_detail` SET ' . implode(', ', $set) . ' WHERE `id_order_detail` = ' . (int) $id);
        }
    }

    /** Abonos cuyo importe no sale de las líneas: corregirlas daría un total falso */
    public static function unsupportedReason(array $slip)
    {
        if ((int) $slip['order_slip_type'] === 1) {
            return 'Este abono lleva un vale descontado: su importe no sale solo de las líneas y no se puede corregir aquí.';
        }
        if (self::hasChosenAmount($slip)) {
            return 'El importe de este abono se eligió a mano al crearlo: no sale de las líneas y no se puede corregir aquí.';
        }

        return '';
    }

    /* ------------------------------------------------------------------ */
    /* Abonos descuadrados por la versión 1.2.0                             */
    /* ------------------------------------------------------------------ */

    /**
     * La 1.2.0 cambiaba precio y cantidad de la línea sin tocar los totales. Los totales son,
     * por tanto, los buenos, y el precio original está en el historial.
     *
     * @return array líneas descuadradas, con 'fix' (precio y cantidad originales) si se pueden reparar
     */
    public static function findBroken($idOrderSlip = 0)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT d.*, s.`id_order`, s.`date_add`, o.`reference`, o.`id_currency`, od.`product_name`
            FROM `' . _DB_PREFIX_ . 'order_slip_detail` d
            INNER JOIN `' . _DB_PREFIX_ . 'order_slip` s ON (s.`id_order_slip` = d.`id_order_slip`)
            INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON (o.`id_order` = s.`id_order`)
            LEFT JOIN `' . _DB_PREFIX_ . 'order_detail` od ON (od.`id_order_detail` = d.`id_order_detail`)
            WHERE d.`total_price_tax_excl` IS NOT NULL AND d.`unit_price_tax_excl` IS NOT NULL
                AND ABS(d.`unit_price_tax_excl` * d.`product_quantity` - d.`total_price_tax_excl`) > 0.01 * d.`product_quantity` + 0.02'
                . ($idOrderSlip ? ' AND d.`id_order_slip` = ' . (int) $idOrderSlip : '')
                . Shop::addSqlRestriction(false, 'o') . '
            ORDER BY d.`id_order_slip` DESC',
            true,
            false
        );
        $rows = $rows ? $rows : array();
        foreach ($rows as &$row) {
            $row['fix'] = self::getOriginalLine($row);
        }
        unset($row);

        return $rows;
    }

    protected static function getOriginalLine(array $row)
    {
        $log = Db::getInstance()->getRow(
            'SELECT `old_price_excl`, `old_price_incl` FROM `' . _DB_PREFIX_ . 'creditslip_price_change_log`
            WHERE `id_order_slip` = ' . (int) $row['id_order_slip'] . ' AND `id_order_detail` = ' . (int) $row['id_order_detail'] . '
            ORDER BY `id_price_change_log` ASC',
            false
        );
        if (!$log || (float) $log['old_price_excl'] <= 0) {
            return null;
        }
        $price = (float) $log['old_price_excl'];
        $total = (float) $row['total_price_tax_excl'];
        $quantity = (int) round($total / $price);
        if ($quantity < 1 || abs($quantity * $price - $total) > 0.01 * $quantity + 0.02) {
            return null;
        }

        return array('price_excl' => $price, 'price_incl' => (float) $log['old_price_incl'], 'quantity' => $quantity);
    }

    /**
     * Devuelve las líneas descuadradas del abono a su precio y cantidad originales.
     *
     * @return int líneas reparadas
     */
    public static function repair($idOrderSlip)
    {
        $done = 0;
        self::run('START TRANSACTION');
        try {
            foreach (self::findBroken((int) $idOrderSlip) as $row) {
                if (!$row['fix']) {
                    continue;
                }
                self::run(
                    'UPDATE `' . _DB_PREFIX_ . 'order_slip_detail`
                    SET `product_quantity` = ' . (int) $row['fix']['quantity'] . ',
                        `unit_price_tax_excl` = ' . self::num($row['fix']['price_excl']) . ',
                        `unit_price_tax_incl` = ' . self::num($row['fix']['price_incl']) . '
                    WHERE `id_order_slip` = ' . (int) $row['id_order_slip'] . ' AND `id_order_detail` = ' . (int) $row['id_order_detail']
                );
                self::logPriceChange(
                    $row['id_order_slip'],
                    $row['id_order_detail'],
                    $row['unit_price_tax_excl'],
                    $row['fix']['price_excl'],
                    $row['unit_price_tax_incl'],
                    $row['fix']['price_incl']
                );
                ++$done;
            }
            if ($done) {
                self::logAction($idOrderSlip, 'repair', sprintf('Reparadas %d líneas descuadradas: vuelven a su precio y cantidad originales.', $done));
            }
            self::run('COMMIT');
        } catch (Exception $e) {
            Db::getInstance()->execute('ROLLBACK');
            throw new PrestaShopException('No se ha reparado el abono ' . (int) $idOrderSlip . ': ' . $e->getMessage());
        }

        return $done;
    }

    /* ------------------------------------------------------------------ */
    /* Historial y utilidades                                              */
    /* ------------------------------------------------------------------ */

    public static function logPriceChange($idOrderSlip, $idOrderDetail, $oldExcl, $newExcl, $oldIncl, $newIncl)
    {
        self::run(
            'INSERT INTO `' . _DB_PREFIX_ . 'creditslip_price_change_log`
            (`id_order_slip`, `id_order_detail`, `old_price_excl`, `new_price_excl`, `old_price_incl`, `new_price_incl`, `date_add`)
            VALUES (' . (int) $idOrderSlip . ', ' . (int) $idOrderDetail . ', ' . self::num($oldExcl) . ', ' . self::num($newExcl) . ', '
            . self::num($oldIncl) . ', ' . self::num($newIncl) . ', NOW())'
        );
    }

    public static function logAction($idOrderSlip, $action, $message)
    {
        $employee = Context::getContext()->employee;
        if (Validate::isLoadedObject($employee)) {
            $message .= ' (' . $employee->firstname . ' ' . $employee->lastname . ')';
        }
        self::run(
            'INSERT INTO `' . _DB_PREFIX_ . 'creditslip_action_log` (`id_order_slip`, `action`, `message`, `date_add`)
            VALUES (' . (int) $idOrderSlip . ', \'' . pSQL($action) . '\', \'' . pSQL($message) . '\', NOW())'
        );
    }

    /**
     * Ejecuta la consulta y, si falla, lanza el motivo. Con el modo debug apagado,
     * Db::execute() solo devuelve false: por eso la 1.2.0 daba por bueno lo que no se guardaba.
     */
    public static function run($sql)
    {
        if (!Db::getInstance()->execute($sql, false)) {
            throw new PrestaShopException('error de base de datos: ' . Db::getInstance()->getMsgError());
        }
    }

    /** Número para SQL, con punto decimal sea cual sea el idioma del servidor */
    protected static function num($value)
    {
        return number_format((float) $value, 6, '.', '');
    }

    protected static function getPrecision()
    {
        $context = Context::getContext();
        if (method_exists($context, 'getComputingPrecision')) {
            return (int) $context->getComputingPrecision();
        }

        return defined('_PS_PRICE_COMPUTE_PRECISION_') ? (int) _PS_PRICE_COMPUTE_PRECISION_ : 2;
    }

    /**
     * Precio escrito por el empleado: admite 10,50 y 10.50 y 1.234,50.
     *
     * @return float|null null si no es un número
     */
    public static function parsePrice($text)
    {
        $text = str_replace(array(' ', "\xc2\xa0", '€'), '', trim((string) $text));
        $comma = strrpos($text, ',');
        $dot = strrpos($text, '.');
        if ($comma !== false && $dot !== false) {
            $text = str_replace($comma > $dot ? '.' : ',', '', $text);
        }
        $text = str_replace(',', '.', $text);

        return preg_match('/^\d+(\.\d+)?$/', $text) ? (float) $text : null;
    }
}
