<?php
/**
 * Libro de Excel (.xlsx) sencillo: una hoja, cabecera en negrita, textos y números.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class CreditSlipExport
{
    /**
     * @param array $header títulos de las columnas
     * @param array $rows filas; los int y float salen como número y el resto como texto
     *
     * @return string contenido del archivo
     */
    public static function xlsx(array $header, array $rows)
    {
        if (!class_exists('ZipArchive')) {
            throw new PrestaShopException('No se puede crear el Excel: falta la extensión zip de PHP en este servidor.');
        }
        $xml = self::row($header, 1, true);
        $n = 1;
        foreach ($rows as $row) {
            $xml .= self::row($row, ++$n, false);
        }

        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006/';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
        $files = array(
            '[Content_Types].xml' => '<Types xmlns="' . $pkg . 'content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="' . $type . 'sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $type . 'worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="' . $type . 'styles+xml"/></Types>',
            '_rels/.rels' => '<Relationships xmlns="' . $pkg . 'relationships">'
                . '<Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="' . $main . '" xmlns:r="' . $rel . '"><sheets><sheet name="Abonos" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="' . $pkg . 'relationships">'
                . '<Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<styleSheet xmlns="' . $main . '">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
                . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => '<worksheet xmlns="' . $main . '"><cols><col min="1" max="' . count($header) . '" width="18" customWidth="1"/></cols>'
                . '<sheetData>' . $xml . '</sheetData></worksheet>',
        );

        $path = tempnam(sys_get_temp_dir(), 'csm');
        $zip = new ZipArchive();
        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new PrestaShopException('No se puede crear el Excel: no se puede escribir en ' . sys_get_temp_dir() . '.');
        }
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $head . $content);
        }
        $zip->close();
        $data = file_get_contents($path);
        @unlink($path);

        return $data;
    }

    protected static function row(array $cells, $n, $bold)
    {
        $xml = '';
        $col = 0;
        foreach ($cells as $value) {
            $ref = self::column($col++) . $n;
            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="' . $ref . '"' . (is_float($value) ? ' s="2"' : '') . '><v>'
                    . (is_float($value) ? number_format($value, 6, '.', '') : $value) . '</v></c>';
            } else {
                $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value);
                $xml .= '<c r="' . $ref . '" t="inlineStr"' . ($bold ? ' s="1"' : '') . '><is><t xml:space="preserve">'
                    . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</t></is></c>';
            }
        }

        return '<row r="' . $n . '">' . $xml . '</row>';
    }

    protected static function column($i)
    {
        $name = '';
        for (++$i; $i > 0; $i = (int) (($i - 1) / 26)) {
            $name = chr(65 + ($i - 1) % 26) . $name;
        }

        return $name;
    }
}
