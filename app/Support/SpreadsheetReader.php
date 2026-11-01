<?php

namespace App\Support;

/**
 * Reads the first sheet of an .xlsx file, or a .csv file, into rows of cell strings
 * (header row included), without an external library.
 */
class SpreadsheetReader
{
    /** @return array<int, array<int, string>> */
    public static function rows(string $path, string $extension): array
    {
        return strtolower($extension) === 'xlsx' ? self::xlsx($path) : self::csv($path);
    }

    private static function csv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [];
        }

        $first = (string) fgets($handle);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first); // UTF-8 BOM
        // Excel in Indonesian locale saves CSV with ";"
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($handle);

        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (!$rows) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
            }
            if (array_filter($row, fn ($cell) => trim((string) $cell) !== '')) {
                $rows[] = array_map(fn ($cell) => trim((string) $cell), $row);
            }
        }
        fclose($handle);

        return $rows;
    }

    private static function xlsx(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return [];
        }

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheet === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name)) {
                    $sheet = $zip->getFromIndex($i);
                    break;
                }
            }
        }
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();

        if (!$sheet) {
            return [];
        }

        $shared = [];
        if ($sharedXml && ($xml = simplexml_load_string($sharedXml))) {
            foreach ($xml->si as $si) {
                // Rich-text cells keep their text in several <r><t> runs instead of one <t>
                $text = (string) $si->t;
                foreach ($si->r as $run) {
                    $text .= (string) $run->t;
                }
                $shared[] = $text;
            }
        }

        $xml = simplexml_load_string($sheet);
        if (!$xml) {
            return [];
        }

        $rows = [];
        foreach ($xml->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $type = (string) $cell['t'];
                $value = match ($type) {
                    's' => $shared[(int) $cell->v] ?? '',
                    'inlineStr' => (string) $cell->is->t,
                    default => (string) $cell->v,
                };
                // Empty cells are left out of the XML: place each value by its column letters
                $cells[self::columnIndex((string) $cell['r'], count($cells))] = trim($value);
            }
            if (!array_filter($cells, fn ($cell) => $cell !== '')) {
                continue;
            }
            $width = max(array_keys($cells)) + 1;
            $rows[] = array_replace(array_fill(0, $width, ''), $cells);
        }

        return $rows;
    }

    /** "C12" -> 2. Falls back to $next when the cell has no reference. */
    private static function columnIndex(string $reference, int $next): int
    {
        if (!preg_match('/^([A-Z]+)/', $reference, $m)) {
            return $next;
        }
        $index = 0;
        foreach (str_split($m[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }
        return $index - 1;
    }
}
