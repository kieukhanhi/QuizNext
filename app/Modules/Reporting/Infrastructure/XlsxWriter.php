<?php

namespace App\Modules\Reporting\Infrastructure;

use RuntimeException;
use ZipArchive;

final class XlsxWriter
{
    private function xml(string $value): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '', ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function letter(int $column): string
    {
        $result = '';
        for ($n = $column + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $result = chr(65 + (($n - 1) % 26)).$result;
        }

        return $result;
    }

    private function row(int $number, array $values, bool $header = false): string
    {
        $result = '<row r="'.$number.'">';
        foreach (array_values($values) as $i => $value) {
            $ref = $this->letter($i).$number;
            $style = $header ? ' s="1"' : '';
            if ($value === null) {
                $result .= '<c r="'.$ref.'"/>';
            } elseif (is_int($value) && ! $header) {
                $result .= '<c r="'.$ref.'" t="n"><v>'.$value.'</v></c>';
            } else {
                // Inline string explicitly prevents formula execution, including =,+,-,@ and leading whitespace.
                $result .= '<c r="'.$ref.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.$this->xml((string) $value).'</t></is></c>';
            }
        }

        return $result.'</row>';
    }

    public function write(string $path, array $columns, array $rows, array $metadata): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip extension is required.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create XLSX.');
        }
        $header = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $sheetStart = $header.'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>';
        $sheet = $sheetStart.$this->row(1, array_values($columns), true);
        foreach ($rows as $index => $row) {
            $sheet .= $this->row($index + 2, array_map(fn ($key) => $row[$key] ?? null, array_keys($columns)));
        }
        $sheet .= '</sheetData><autoFilter ref="A1:'.$this->letter(count($columns) - 1).(count($rows) + 1).'"/></worksheet>';
        $meta = $sheetStart.$this->row(1, ['Thông tin', 'Giá trị'], true);
        $index = 2;
        foreach ($metadata as $key => $value) {
            $meta .= $this->row($index++, [$key, $value]);
        }
        $meta .= '</sheetData></worksheet>';
        $entries = [
            '[Content_Types].xml' => $header.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => $header.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $header.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Bao cao" sheetId="1" r:id="rId1"/><sheet name="Thong tin" sheetId="2" r:id="rId2"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $header.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $header.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheet,
            'xl/worksheets/sheet2.xml' => $meta,
        ];
        foreach ($entries as $name => $xml) {
            if (! $zip->addFromString($name, $xml)) {
                $zip->close();
                throw new RuntimeException('Cannot write XLSX entry.');
            }
        }
        if (! $zip->close()) {
            throw new RuntimeException('Cannot finalize XLSX.');
        }
    }
}
