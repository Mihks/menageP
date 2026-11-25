<?php
require_once __DIR__ . '/ZipReader.php';

/**
 * Transforme un fichier téléversé en "feuilles" normalisées :
 *   ['sheets' => [ ['name' => string, 'headers' => string[], 'rows' => array<int,array<string,string>>,
 *                   'totals' => array<string,string>], ... ], 'warnings' => string[] ]
 *
 * Formats pris en charge : XLSX, CSV/TSV, XML, JSON, DOCX, PDF (texte), TXT.
 */
final class ImportFileParser
{
    private const MAX_ROWS_PER_SHEET = 20000;

    /** @return array{sheets:array,warnings:array} */
    public function parse(string $path, string $filename): array
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return match ($extension) {
            'xlsx', 'xlsm' => $this->parseXlsx($path),
            'csv', 'tsv' => $this->parseDelimited($path, $extension === 'tsv' ? "\t" : null),
            'xml' => $this->parseXml($path),
            'json' => $this->parseJson($path),
            'docx' => $this->parseDocx($path),
            'pdf' => $this->parsePdf($path),
            'txt', 'text' => $this->parseText($path),
            default => throw new RuntimeException('Format de fichier non pris en charge : .' . $extension),
        };
    }

    /* ------------------------------------------------------------------ */
    /* XLSX                                                                */
    /* ------------------------------------------------------------------ */

    private function parseXlsx(string $path): array
    {
        $zip = new ZipReader($path);
        $warnings = [];

        if (!$zip->has('xl/workbook.xml')) {
            throw new RuntimeException('Archive XLSX invalide : workbook.xml absent.');
        }

        $workbook = $this->loadDom($zip->get('xl/workbook.xml'));
        $relationships = [];
        if ($zip->has('xl/_rels/workbook.xml.rels')) {
            $relsDom = $this->loadDom($zip->get('xl/_rels/workbook.xml.rels'));
            foreach ($relsDom->getElementsByTagName('Relationship') as $rel) {
                $relationships[$rel->getAttribute('Id')] = $rel->getAttribute('Target');
            }
        }

        $sharedStrings = [];
        if ($zip->has('xl/sharedStrings.xml')) {
            $sharedDom = $this->loadDom($zip->get('xl/sharedStrings.xml'));
            foreach ($sharedDom->getElementsByTagName('si') as $si) {
                $text = '';
                foreach ($si->getElementsByTagName('t') as $t) {
                    $text .= $t->textContent;
                }
                $sharedStrings[] = $text;
            }
        }

        $dateFormats = $this->readDateFormats($zip);
        $sheets = [];
        $sheetIndex = 0;

        foreach ($workbook->getElementsByTagName('sheet') as $sheetNode) {
            $sheetIndex++;
            $name = $sheetNode->getAttribute('name') ?: ('Feuille ' . $sheetIndex);
            $relationId = $sheetNode->getAttribute('r:id');
            $target = $relationships[$relationId] ?? 'worksheets/sheet' . $sheetIndex . '.xml';
            $target = ltrim($target, '/');
            if (strpos($target, 'xl/') !== 0) {
                $target = 'xl/' . $target;
            }

            if (!$zip->has($target)) {
                $warnings[] = 'Feuille « ' . $name . ' » introuvable dans l’archive (' . $target . ').';
                continue;
            }

            $sheetDom = $this->loadDom($zip->get($target));
            $rawRows = [];

            foreach ($sheetDom->getElementsByTagName('row') as $rowNode) {
                $values = [];
                foreach ($rowNode->getElementsByTagName('c') as $cell) {
                    $reference = $cell->getAttribute('r');
                    $column = 0;
                    if (preg_match('/^([A-Z]+)/', $reference, $matches)) {
                        foreach (str_split($matches[1]) as $char) {
                            $column = $column * 26 + (ord($char) - 64);
                        }
                        $column--;
                    }

                    $type = $cell->getAttribute('t');
                    $styleIndex = (int)$cell->getAttribute('s');
                    $valueNode = null;
                    foreach ($cell->childNodes as $child) {
                        if ($child instanceof DOMElement && $child->localName === 'v') {
                            $valueNode = $child;
                            break;
                        }
                    }

                    if ($type === 'inlineStr') {
                        $text = '';
                        foreach ($cell->getElementsByTagName('t') as $t) {
                            $text .= $t->textContent;
                        }
                        $value = $text;
                    } elseif ($valueNode === null) {
                        $value = '';
                    } elseif ($type === 's') {
                        $index = (int)$valueNode->textContent;
                        $value = $sharedStrings[$index] ?? '';
                    } elseif ($type === 'str' || $type === 'e') {
                        $value = $valueNode->textContent;
                    } elseif ($type === 'b') {
                        $value = $valueNode->textContent === '1' ? 'VRAI' : 'FAUX';
                    } else {
                        $raw = trim($valueNode->textContent);
                        $value = $this->isDateStyle($dateFormats, $styleIndex) && is_numeric($raw)
                            ? $this->excelSerialToDate((float)$raw)
                            : $raw;
                    }

                    $values[$column] = $value;
                }

                if ($values !== []) {
                    $maxColumn = max(array_keys($values));
                    for ($col = 0; $col <= $maxColumn; $col++) {
                        if (!array_key_exists($col, $values)) {
                            $values[$col] = '';
                        }
                    }
                    ksort($values);
                    $rawRows[] = array_values($values);
                }
            }

            $sheets[] = $this->buildTable($name, $rawRows, $warnings);
        }

        if ($sheets === []) {
            throw new RuntimeException('Aucune feuille lisible trouvée dans le classeur.');
        }

        return ['sheets' => $sheets, 'warnings' => $warnings];
    }

    /** @return array<int,bool> */
    private function readDateFormats(ZipReader $zip): array
    {
        if (!$zip->has('xl/styles.xml')) {
            return [];
        }

        $dom = $this->loadDom($zip->get('xl/styles.xml'));
        $custom = [];
        foreach ($dom->getElementsByTagName('numFmt') as $format) {
            $custom[$format->getAttribute('numFmtId')] = $format->getAttribute('formatCode');
        }

        $builtInDates = array_flip(['14', '15', '16', '17', '18', '19', '20', '21', '22', '27', '28', '29', '30', '31', '32', '33', '34', '35', '36', '45', '46', '47']);
        $result = [];
        $cellXfs = $dom->getElementsByTagName('cellXfs')->item(0);
        if ($cellXfs === null) {
            return $result;
        }

        foreach ($cellXfs->getElementsByTagName('xf') as $index => $xf) {
            $id = $xf->getAttribute('numFmtId');
            $code = $custom[$id] ?? '';
            $isDate = isset($builtInDates[$id]);
            if (!$isDate && $code !== '') {
                $cleaned = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $code);
                $isDate = (bool)preg_match('/[dmyhs]/i', (string)$cleaned);
            }
            $result[$index] = $isDate;
        }

        return $result;
    }

    /** @param array<int,bool> $dateFormats */
    private function isDateStyle(array $dateFormats, int $styleIndex): bool
    {
        return $dateFormats[$styleIndex] ?? false;
    }

    private function excelSerialToDate(float $serial): string
    {
        $days = (int)floor($serial);
        $timestamp = strtotime('1899-12-30 +' . $days . ' days');
        return $timestamp === false ? '' : date('Y-m-d', $timestamp);
    }

    /* ------------------------------------------------------------------ */
    /* CSV / TSV / TXT                                                     */
    /* ------------------------------------------------------------------ */

    private function parseDelimited(string $path, ?string $forcedDelimiter = null): array
    {
        $content = $this->ensureUtf8((string)file_get_contents($path));
        $content = preg_replace("/^\xEF\xBB\xBF/", '', $content);
        $lines = preg_split('/\r\n|\n|\r/', $content) ?: [];
        $delimiter = $forcedDelimiter ?? $this->detectDelimiter($lines);
        $warnings = [];

        $rawRows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rawRows[] = str_getcsv($line, $delimiter, '"', '\\');
        }

        return [
            'sheets' => [$this->buildTable('Données', $rawRows, $warnings)],
            'warnings' => $warnings,
        ];
    }

    private function parseText(string $path): array
    {
        $content = $this->ensureUtf8((string)file_get_contents($path));
        $lines = preg_split('/\r\n|\n|\r/', $content) ?: [];
        $delimiter = $this->detectDelimiter($lines);
        $warnings = [];
        $rawRows = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if ($delimiter !== null && strpos($line, $delimiter) !== false) {
                $rawRows[] = str_getcsv($line, $delimiter, '"', '\\');
            } elseif (preg_match('/^\s*([^:=]+?)\s*[:=]\s*(.+)$/', $line, $matches)) {
                $rawRows[] = [$matches[1], $matches[2]];
            } else {
                $rawRows[] = [$line];
            }
        }

        return ['sheets' => [$this->buildTable('Texte', $rawRows, $warnings)], 'warnings' => []];
    }

    private function detectDelimiter(array $lines): ?string
    {
        $sample = implode("\n", array_slice($lines, 0, 10));
        $best = null;
        $bestCount = 0;
        foreach (["\t", ';', ',', '|'] as $candidate) {
            $count = substr_count($sample, $candidate);
            if ($count > $bestCount) {
                $best = $candidate;
                $bestCount = $count;
            }
        }
        return $bestCount > 0 ? $best : null;
    }

    /* ------------------------------------------------------------------ */
    /* XML                                                                 */
    /* ------------------------------------------------------------------ */

    private function parseXml(string $path): array
    {
        $dom = $this->loadDom($path, true);
        $root = $dom->documentElement;
        if ($root === null) {
            throw new RuntimeException('Document XML vide.');
        }

        $records = $this->findRepeatedRecords($root);
        $rows = [];
        foreach ($records as $record) {
            $row = [];
            foreach ($record->attributes as $attribute) {
                $row[$attribute->localName] = trim($attribute->value);
            }
            foreach ($record->childNodes as $child) {
                if (!$child instanceof DOMElement) {
                    continue;
                }
                $text = trim($child->textContent);
                if ($text !== '') {
                    $row[$child->localName] = $text;
                }
            }
            if ($row !== []) {
                $rows[] = $row;
            }
        }

        if ($rows === []) {
            $rows[] = $this->flatNodeToRow($root);
        }

        return ['sheets' => [$this->rowsToSheet('Données XML', $rows)], 'warnings' => []];
    }

    /** @return DOMElement[] */
    private function findRepeatedRecords(DOMElement $root): array
    {
        $groups = [];
        foreach ($root->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $name = $child->localName;
            $groups[$name][] = $child;
        }
        foreach ($groups as $nodes) {
            if (count($nodes) >= 2) {
                return $nodes;
            }
        }
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $nested = $this->findRepeatedRecords($child);
                if ($nested !== []) {
                    return $nested;
                }
            }
        }
        return [];
    }

    /** @return array<string,string> */
    private function flatNodeToRow(DOMElement $node): array
    {
        $row = [];
        foreach ($node->attributes as $attribute) {
            $row[$attribute->localName] = trim($attribute->value);
        }
        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $text = trim($child->textContent);
            if ($text !== '') {
                $row[$child->localName] = $text;
            }
        }
        if ($row === []) {
            $row['valeur'] = trim($node->textContent);
        }
        return $row;
    }

    /* ------------------------------------------------------------------ */
    /* JSON                                                                */
    /* ------------------------------------------------------------------ */

    private function parseJson(string $path): array
    {
        $decoded = json_decode($this->ensureUtf8((string)file_get_contents($path)), true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Fichier JSON invalide.');
        }

        $sheets = [];
        if ($this->isListOfArrays($decoded)) {
            $sheets[] = $this->rowsToSheet('Données JSON', $decoded);
        } else {
            foreach ($decoded as $key => $value) {
                if (is_array($value)) {
                    $rows = $this->isListOfArrays($value) ? $value : [$this->scalarRow($value)];
                    $sheets[] = $this->rowsToSheet((string)$key, $rows);
                }
            }
        }

        if ($sheets === []) {
            $sheets[] = $this->rowsToSheet('Données JSON', [$this->scalarRow($decoded)]);
        }

        return ['sheets' => $sheets, 'warnings' => []];
    }

    private function isListOfArrays(array $data): bool
    {
        foreach ($data as $value) {
            if (!is_array($value)) {
                return false;
            }
        }
        return $data !== [];
    }

    private function scalarRow(array $data): array
    {
        $row = [];
        foreach ($data as $key => $value) {
            $row[(string)$key] = is_scalar($value) ? (string)$value : json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return $row;
    }

    /* ------------------------------------------------------------------ */
    /* DOCX                                                                */
    /* ------------------------------------------------------------------ */

    private function parseDocx(string $path): array
    {
        $zip = new ZipReader($path);
        if (!$zip->has('word/document.xml')) {
            throw new RuntimeException('Archive DOCX invalide : document.xml absent.');
        }

        $dom = $this->loadDom($zip->get('word/document.xml'));
        $rawRows = [];

        foreach ($dom->getElementsByTagName('tbl') as $table) {
            foreach ($table->getElementsByTagName('tr') as $row) {
                $values = [];
                foreach ($row->getElementsByTagName('tc') as $cell) {
                    $text = '';
                    foreach ($cell->getElementsByTagName('t') as $t) {
                        $text .= $t->textContent;
                    }
                    $values[] = trim($text);
                }
                if ($values !== []) {
                    $rawRows[] = $values;
                }
            }
        }

        $warnings = [];
        if ($rawRows === []) {
            foreach ($dom->getElementsByTagName('p') as $paragraph) {
                $text = '';
                foreach ($paragraph->getElementsByTagName('t') as $t) {
                    $text .= $t->textContent;
                }
                $text = trim($text);
                if ($text !== '') {
                    $rawRows[] = [$text];
                }
            }
            $warnings[] = 'Aucun tableau détecté dans le document : import des paragraphes.';
        }

        return ['sheets' => [$this->buildTable('Document', $rawRows, $warnings)], 'warnings' => $warnings];
    }

    /* ------------------------------------------------------------------ */
    /* PDF (texte uniquement)                                              */
    /* ------------------------------------------------------------------ */

    private function parsePdf(string $path): array
    {
        $content = (string)file_get_contents($path);
        $warnings = ['L’import PDF extrait le texte uniquement ; les PDF scannés nécessitent une OCR préalable.'];
        $text = '';

        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $content, $matches)) {
            foreach ($matches[1] as $stream) {
                $decoded = @gzinflate($stream);
                if ($decoded !== false) {
                    $text .= $decoded . "\n";
                } else {
                    $text .= $stream . "\n";
                }
            }
        } else {
            $text = $content;
        }

        $lines = [];
        if (preg_match_all('/BT(.*?)ET/s', $text, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)/', $block, $strings)) {
                    $line = '';
                    foreach ($strings[0] as $string) {
                        $line .= $this->decodePdfString(substr($string, 1, -1));
                    }
                    if (trim($line) !== '') {
                        $lines[] = trim($line);
                    }
                }
            }
        }

        if ($lines === []) {
            throw new RuntimeException('Aucun texte extractible trouvé dans le PDF.');
        }

        $rawRows = [];
        foreach ($lines as $line) {
            if (strpos($line, "\t") !== false) {
                $rawRows[] = array_map('trim', explode("\t", $line));
            } elseif (preg_match('/\s{2,}|\s\|\s/', $line)) {
                $rawRows[] = array_map('trim', preg_split('/\s{2,}|\s\|\s/', $line) ?: [$line]);
            } else {
                $rawRows[] = [$line];
            }
        }

        return ['sheets' => [$this->buildTable('PDF', $rawRows, $warnings)], 'warnings' => $warnings];
    }

    private function decodePdfString(string $value): string
    {
        $value = str_replace(['\\n', '\\r', '\\t', '\\(', '\\)', '\\\\'], ["\n", "\r", "\t", '(', ')', '\\'], $value);
        $value = preg_replace_callback('/\\([0-7]{1,3})/', static function ($m) {
            return chr(octdec($m[1]));
        }, $value) ?? $value;
        return $this->ensureUtf8($value);
    }

    /* ------------------------------------------------------------------ */
    /* Utilities                                                           */
    /* ------------------------------------------------------------------ */

    private function loadDom(string $xml, bool $isFile = false): DOMDocument
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        if ($isFile) {
            $loaded = $dom->load($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        } else {
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        }
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            throw new RuntimeException('Document XML mal formé.');
        }
        return $dom;
    }

    private function ensureUtf8(string $value): string
    {
        if ($value === '' || mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }
        return mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }

    /**
     * @param array<int,array<int,string>> $rawRows
     * @return array{name:string,headers:array,rows:array,totals:array}
     */
    private function buildTable(string $name, array $rawRows, array &$warnings): array
    {
        $rawRows = array_values(array_filter($rawRows, static function ($row) {
            return is_array($row) && array_filter($row, static fn($v) => trim((string)$v) !== '') !== [];
        }));

        if ($rawRows === []) {
            return ['name' => $name, 'headers' => [], 'rows' => [], 'totals' => []];
        }

        $first = array_map(static fn($v) => trim((string)$v), $rawRows[0]);
        $isKeyValue = count(array_filter($first, static fn($v) => $v !== '')) <= 1;

        if ($isKeyValue) {
            $headers = ['Champ', 'Valeur'];
            $rows = [];
            $totals = [];
            foreach (array_slice($rawRows, 1) as $row) {
                $values = array_values(array_filter($row, static fn($v) => trim((string)$v) !== ''));
                if (count($values) < 2) {
                    continue;
                }
                $label = trim((string)$values[0]);
                $value = trim((string)$values[1]);
                if (stripos($label, 'total') === 0) {
                    $totals[$label] = $value;
                    continue;
                }
                $rows[] = ['Champ' => $label, 'Valeur' => $value];
            }
            return ['name' => $name, 'headers' => $headers, 'rows' => $rows, 'totals' => $totals];
        }

        $headers = [];
        foreach ($first as $index => $header) {
            $header = trim((string)$header);
            $headers[] = $header !== '' ? $header : ('Colonne ' . ($index + 1));
        }

        $rows = [];
        $totals = [];
        foreach (array_slice($rawRows, 1) as $row) {
            if (count($rows) >= self::MAX_ROWS_PER_SHEET) {
                $warnings[] = 'Feuille « ' . $name . ' » tronquée à ' . self::MAX_ROWS_PER_SHEET . ' lignes.';
                break;
            }
            $assoc = [];
            foreach ($headers as $index => $header) {
                $assoc[$header] = trim((string)($row[$index] ?? ''));
            }
            $firstValue = trim((string)($row[0] ?? ''));
            if (stripos($firstValue, 'total') === 0) {
                $totals[$firstValue] = (string)($row[count($headers) - 1] ?? '');
                continue;
            }
            if (array_filter($assoc, static fn($v) => $v !== '') === []) {
                continue;
            }
            $rows[] = $assoc;
        }

        return ['name' => $name, 'headers' => $headers, 'rows' => $rows, 'totals' => $totals];
    }

    /** @param array<int,array<string,string>> $rows */
    private function rowsToSheet(string $name, array $rows): array
    {
        $headers = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $key) {
                if (!in_array($key, $headers, true)) {
                    $headers[] = $key;
                }
            }
        }
        return ['name' => $name, 'headers' => $headers, 'rows' => array_values($rows), 'totals' => []];
    }
}
