<?php
/**
 * Reads the first sheet of a .csv or .xlsx file into a plain 2D
 * array of strings (row 0 = header row), with no third-party
 * libraries. XLSX support uses PHP's built-in ZipArchive + SimpleXML
 * extensions (both are enabled by default on XAMPP/WAMP/Laragon).
 */

function read_spreadsheet(string $filepath, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if ($ext === 'csv') {
        return read_csv_file($filepath);
    }

    if ($ext === 'xlsx') {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('XLSX import requires the PHP "zip" extension, which is not enabled on this server. Please save the file as CSV and upload that instead.');
        }
        return read_xlsx_first_sheet($filepath);
    }

    throw new RuntimeException('Unsupported file type. Please upload a .csv or .xlsx file.');
}

function read_csv_file(string $filepath): array
{
    $rows = [];
    $handle = fopen($filepath, 'r');
    if ($handle === false) {
        throw new RuntimeException('Could not read the uploaded file.');
    }

    // Strip a UTF-8 BOM if present so the first header cell parses cleanly.
    $bom = fread($handle, 3);
    if ($bom !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) === 1 && $row[0] === null) {
            continue; // blank line
        }
        $rows[] = array_map(fn($v) => trim((string) $v), $row);
    }
    fclose($handle);

    return $rows;
}

function read_xlsx_first_sheet(string $filepath): array
{
    $zip = new ZipArchive();
    if ($zip->open($filepath) !== true) {
        throw new RuntimeException('Could not open the XLSX file — it may be corrupted.');
    }

    // Shared strings (most text cells reference this table by index).
    $shared = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $sx = new SimpleXMLElement($sharedXml);
        foreach ($sx->si as $si) {
            // A shared string can be a single <t> or multiple <r><t> runs.
            if (isset($si->t)) {
                $shared[] = (string) $si->t;
            } else {
                $text = '';
                foreach ($si->r as $r) {
                    $text .= (string) $r->t;
                }
                $shared[] = $text;
            }
        }
    }

    // Figure out which sheet file is actually "Sheet 1" (first entry
    // in workbook.xml's <sheets> list, in document order).
    $sheetPath = 'xl/worksheets/sheet1.xml';
    $workbookXml = $zip->getFromName('xl/workbook.xml');
    $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($workbookXml !== false && $relsXml !== false) {
        $wb = new SimpleXMLElement($workbookXml);
        $rels = new SimpleXMLElement($relsXml);
        $relMap = [];
        foreach ($rels->Relationship as $rel) {
            $relMap[(string) $rel['Id']] = (string) $rel['Target'];
        }
        $ns = $wb->getNamespaces(true);
        $rIdAttr = isset($ns['r']) ? $wb->sheets->sheet[0]->attributes($ns['r'])['id'] : null;
        $firstSheetRid = $rIdAttr !== null ? (string) $rIdAttr : null;
        if ($firstSheetRid && isset($relMap[$firstSheetRid])) {
            $target = ltrim($relMap[$firstSheetRid], '/');
            $sheetPath = strpos($target, 'xl/') === 0 ? $target : 'xl/' . $target;
        }
    }

    $sheetXml = $zip->getFromName($sheetPath);
    $zip->close();

    if ($sheetXml === false) {
        throw new RuntimeException('Could not find a worksheet inside the XLSX file.');
    }

    $sheet = new SimpleXMLElement($sheetXml);
    $rows = [];

    foreach ($sheet->sheetData->row as $rowXml) {
        $cells = [];
        $lastCol = -1;

        foreach ($rowXml->c as $c) {
            $ref = (string) $c['r'];           // e.g. "C7"
            $colIndex = xlsx_col_to_index($ref);

            $value = '';
            if (isset($c->v)) {
                $raw = (string) $c->v;
                $type = (string) $c['t'];
                $value = ($type === 's' && isset($shared[(int) $raw])) ? $shared[(int) $raw] : $raw;
            } elseif (isset($c->is->t)) {
                $value = (string) $c->is->t; // inline string
            }

            // Pad any skipped (empty) columns so indices line up.
            for ($i = $lastCol + 1; $i < $colIndex; $i++) {
                $cells[$i] = '';
            }
            $cells[$colIndex] = trim($value);
            $lastCol = $colIndex;
        }

        ksort($cells);
        $rows[] = array_values($cells);
    }

    return $rows;
}

/** Converts a cell reference like "C7" to a 0-based column index (2). */
function xlsx_col_to_index(string $ref): int
{
    preg_match('/^([A-Z]+)/', $ref, $m);
    $letters = $m[1] ?? 'A';
    $index = 0;
    foreach (str_split($letters) as $ch) {
        $index = $index * 26 + (ord($ch) - ord('A') + 1);
    }
    return $index - 1;
}
