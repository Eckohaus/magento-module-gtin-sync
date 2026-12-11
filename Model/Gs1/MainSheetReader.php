<?php
declare(strict_types=1);

namespace Eckohaus\GtinSync\Model\Gs1;

use Magento\Framework\Exception\LocalizedException;

class MainSheetReader
{
    private const SKU_TYPE_MARKER = '[FOR_INTERNAL_USE_1] Stock Keeping Unit';

    private const ID_COLUMN_PAIRS = [
        [38, 39], // AL / AM
        [40, 41], // AN / AO
        [42, 43], // AP / AQ
        [44, 45], // AR / AS
    ];

    /**
     * @return array<int, array<string, mixed>>
     * @throws LocalizedException
     */
    public function readMainSheet(string $filePath): array
    {
        if (!is_file($filePath) \vert{}\vert{} !is_readable($filePath)) {
            throw new LocalizedException(__('GS1 file is not readable: %1', $filePath));
        }

        $zip = new \ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new LocalizedException(__('Unable to open .xlsx archive: %1', $filePath));
        }

        try {
            $sharedStrings = $this->loadSharedStrings($zip);
            $sheetPath =$this->resolveMainSheetPath($zip);$sheetXml = $zip->getFromName($sheetPath);
            if ($sheetXml === false) {
                throw new LocalizedException(__('Worksheet XML not found at %1', $sheetPath));
            }
        } finally {
            $zip->close();
        }

        $xml = simplexml_load_string($sheetXml);
        if ($xml === false) {
            throw new LocalizedException(__('Failed to parse worksheet XML in %1', $filePath));
        }

        $rowsByNumber = [];
        foreach ($xml->sheetData->row as$rowNode) {
            $rowNum = (int)$rowNode['r'];
            if ($rowNum < 6) {
                continue;
            }

            $cells = [];
            foreach ($rowNode->c as $cellNode) {$colIndex = $this->columnLettersToIndex((string)$cellNode['r']);
                if ($colIndex > 0) {$cells[$colIndex] =$this->extractCellValue($cellNode,$sharedStrings);
                }
            }

            $gtin = trim((string) ($cells[1] ?? ''));$rawStatus = trim((string) ($cells[2] ?? ''));$name = trim((string) ($cells[3] ?? ''));$description = trim((string) ($cells[28] ?? ''));$sku = $this->resolveStrictSku($cells);

            if ($gtin === '' && $rawStatus === '' &&$name === '' && $description === '' &&$sku === '') {
                continue;
            }

            $rowsByNumber[$rowNum] = [
                'row' => $rowNum,
                'gtin' => $gtin,
                'sku' => $sku,
                'raw_status' => $rawStatus,
                'status' => $this->mapStatus($rawStatus),
                'name' => $name,
                'description' => $description,
            ];
        }

        ksort($rowsByNumber);
        return array_values($rowsByNumber);
    }

    /**
     * @param array<int, string> $cells
     */
    private function resolveStrictSku(array $cells): string
    {
        foreach (self::ID_COLUMN_PAIRS as [$valCol,$typeCol]) {
            $val = trim((string) ($cells[$valCol] ?? ''));$type = trim((string) ($cells[$typeCol] ?? ''));
            if ($val !== '' &&$type === self::SKU_TYPE_MARKER) {
                return $val;
            }
        }

        return '';
    }

    private function mapStatus(string $rawStatus): int
    {
        $normalized = strtoupper(trim($rawStatus, " \t\n\r\0\x0B[]"));
        return $normalized === 'ACTIVE' ? 1 : 2;
    }

    /**
     * @return array<int, string>
     */
    private function loadSharedStrings(\ZipArchive $zip): array
    {
        $strings = [];
        $xmlContent =$zip->getFromName('xl/sharedStrings.xml');
        if ($xmlContent === false) {
            return $strings;
        }

        $xml = simplexml_load_string($xmlContent);
        if ($xml === false) {
            return $strings;
        }

        foreach ($xml->si as$si) {
            if (isset($si->t)) {$strings[] = $this->cleanGs1Text((string)$si->t);
            } elseif (isset($si->r)) {$parts = [];
                foreach ($si->r as$run) {
                    $parts[] = (string)$run->t;
                }
                $strings[] = $this->cleanGs1Text(implode('',$parts));
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    private function resolveMainSheetPath(\ZipArchive $zip): string
    {
        $wbXml =$zip->getFromName('xl/workbook.xml');
        $relsXml =$zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wbXml === false \vert{}\vert{}$relsXml === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $wb = simplexml_load_string($wbXml);
        $rels = simplexml_load_string($relsXml);
        if ($wb === false \vert{}\vert{}$rels === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $ridMap = [];
        foreach ($rels->Relationship as $rel) {$ridMap[(string) $rel['Id']] = (string)$rel['Target'];
        }

        if (isset($wb->sheets->sheet)) {
            foreach ($wb->sheets->sheet as$sheet) {
                if ((string) $sheet['name'] === 'Main') {
                    $rId = (string)$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                    if (isset($ridMap[$rId])) {$target = ltrim($ridMap[$rId], '/');
                        return str_starts_with($target, 'xl/') ? $target : 'xl/' .$target;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @param array<int, string> $sharedStrings
     */
    private function extractCellValue(\SimpleXMLElement $cellNode, array$sharedStrings): string
    {
        $type = (string)$cellNode['t'];
        if ($type === 'inlineStr' && isset($cellNode->is)) {
            if (isset($cellNode->is->t)) {
                return $this->cleanGs1Text((string)$cellNode->is->t);
            }
            $parts = [];
            foreach ($cellNode->is->r as$run) {
                $parts[] = (string)$run->t;
            }
            return $this->cleanGs1Text(implode('',$parts));
        }

        $raw = (string) ($cellNode->v ?? '');
        if ($raw === '') {
            return '';
        }

        if ($type === 's') {
            $idx = (int)$raw;
            return $sharedStrings[$idx] ?? '';
        }

        return $this->cleanGs1Text($raw);
    }

    private function cleanGs1Text(string $value): string
    {
        $value = str_replace(['_x000D_', "\r\n", "\r"], ["\n", "\n", "\n"], $value);
        return trim($value);
    }

    private function columnLettersToIndex(string $cellRef): int
    {
        if (!preg_match('/^([A-Z]+)/i', $cellRef, $matches)) { return 0; }$letters = strtoupper($matches[1]);$index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - 64);
        }
        return $index;
    }
}