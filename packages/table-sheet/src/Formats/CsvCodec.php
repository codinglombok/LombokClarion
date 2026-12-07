<?php

declare(strict_types=1);

namespace Lombok\TableSheet\Formats;

use Lombok\TableSheet\Core\Workbook;

/** Mirrors src/formats/csv.ts (upstream v1.0.2). Uses PHP's native str_getcsv-style parsing
 *  via fgetcsv on an in-memory stream for RFC-4180 correctness (quoted
 *  fields, embedded commas/newlines) rather than hand-rolling a parser
 *  twice — the *behavior* is what's ported, not necessarily every line.
 *
 *  v1.0.2 sync (feedback LombokClarion TS-D01/D02/D03/D05):
 *  - TS-D01: `locale` now drives number coercion (decimal/group separators),
 *    e.g. id-ID `1.234.567,89` parses as 1234567.89 instead of staying a string.
 *  - TS-D02: `coercion: 'none'` keeps every field verbatim (master data);
 *    per-column `columnTypes` overrides produce ImportWarning{row, col} on mismatch.
 *  - TS-D03: decode never produces formula cells (CSV values stay inert strings);
 *    `encode(..., escapeFormulas: true)` guards `=`/`+`/`-`/`@` string cells on export.
 *  - TS-D05: leading UTF-8 BOM is always stripped on decode; `delimiter: 'auto'`
 *    sniffs `,` `;` `\t` `|`; `encode(..., bom: true)` prepends a BOM for Excel id-ID.
 *  - Non-breaking: every new parameter is optional with the historical default. */
final class ImportWarning
{
    public function __construct(public string $message, public ?int $row = null, public ?int $col = null)
    {
    }
}

final class ImportResult
{
    /** @param ImportWarning[] $warnings */
    public function __construct(public ?Workbook $workbook, public array $warnings)
    {
    }
}

final class CsvCodec
{
    private const DEFAULT_MAX_INPUT_BYTES = 100 * 1024 * 1024; // 100MB
    private const DEFAULT_MAX_ROWS = 2_000_000;

    /** Column-type override values accepted by `decode(..., columnTypes: [...])` (TS-D02). */
    public const COLUMN_TYPES = ['auto', 'string', 'number', 'boolean'];

    /** Coercion modes accepted by `decode(..., coercion: ...)` (TS-D02). */
    public const COERCION_MODES = ['smart', 'none'];

    public static function decode(
        string $text,
        string $delimiter = ',',
        string $sheetName = 'Sheet1',
        string $locale = 'en-US',
        int $maxInputBytes = self::DEFAULT_MAX_INPUT_BYTES,
        string $coercion = 'smart',
        ?array $columnTypes = null,
        ?string $decimalSeparator = null,
        ?string $thousandsSeparator = null,
        ?int $maxRows = self::DEFAULT_MAX_ROWS,
    ): ImportResult {
        if (strlen($text) > $maxInputBytes) {
            return new ImportResult(null, [new ImportWarning("Input exceeds the configured size limit of {$maxInputBytes} bytes; refusing to parse (possible resource-exhaustion attempt)")]);
        }
        try {
            // Excel exports open with a UTF-8 BOM; without stripping it, the first
            // header/cell silently inherits it and stops coercing (TS-D05).
            $text = Coerce::stripBom($text);
            if ($delimiter === 'auto') {
                $delimiter = Coerce::sniffDelimiter($text);
            }
            ['decimal' => $dec, 'group' => $grp] = Coerce::resolveSeparators($decimalSeparator, $thousandsSeparator, $locale);
            $columnTypes ??= [];

            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $text);
            rewind($stream);
            $rawRows = [];
            while (($row = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
                if ($row === [null]) {
                    continue; // blank line
                }
                $rawRows[] = $row;
            }
            fclose($stream);

            if (count($rawRows) > $maxRows) {
                return new ImportResult(null, [new ImportWarning('Input has ' . count($rawRows) . " rows, exceeding the configured limit of {$maxRows}; refusing to parse")]);
            }

            $warnings = [];
            $rows = [];
            foreach ($rawRows as $rowIndex => $row) {
                $cells = [];
                foreach ($row as $colIndex => $raw) {
                    $raw = (string) $raw;
                    $override = $columnTypes[$colIndex] ?? null;
                    if ($override === 'string') {
                        // Master-data fidelity: keep the field verbatim (TS-D02).
                        $cells[] = $raw === '' ? null : $raw;
                        continue;
                    }
                    $value = Coerce::coerceCell($raw, $coercion, $dec, $grp);
                    if ($override === 'number' && !is_int($value) && !is_float($value) && $value !== null) {
                        $warnings[] = new ImportWarning("Value \"{$raw}\" in column {$colIndex} is not a valid number; kept as text", $rowIndex, $colIndex);
                    }
                    if ($override === 'boolean' && !is_bool($value) && $value !== null) {
                        $warnings[] = new ImportWarning("Value \"{$raw}\" in column {$colIndex} is not \"true\"/\"false\"; kept as text", $rowIndex, $colIndex);
                    }
                    $cells[] = $value;
                }
                $rows[] = $cells;
            }

            $workbook = Workbook::fromRows($rows, $sheetName, $locale);
            return new ImportResult($workbook, $warnings);
        } catch (\Throwable $e) {
            return new ImportResult(null, [new ImportWarning('CSV parse failed: ' . $e->getMessage())]);
        }
    }

    public static function encode(Workbook $workbook, ?string $sheetName = null, string $delimiter = ',', bool $bom = false, bool $escapeFormulas = false): string
    {
        $sheet = $sheetName !== null ? $workbook->sheet($sheetName) : ($workbook->sheets[0] ?? null);
        if ($sheet === null) {
            return '';
        }
        $stream = fopen('php://memory', 'r+');
        foreach ($sheet->toRows() as $row) {
            $normalized = array_map(function ($v) use ($escapeFormulas) {
                if ($v === null) {
                    return '';
                }
                if (is_bool($v)) {
                    return $v ? 'true' : 'false';
                }
                // Only strings can carry a formula payload — numbers like -5 must not
                // be touched. A leading apostrophe makes Excel/Sheets treat the cell
                // as text so exported CSVs cannot re-arm as live formulas (TS-D03).
                if (is_string($v) && $escapeFormulas && preg_match('/^[=+@-]/', $v) === 1) {
                    return "'" . $v;
                }
                return (string) $v;
            }, $row);
            fputcsv($stream, $normalized, $delimiter, '"', '\\', "\r\n");
        }
        rewind($stream);
        $out = stream_get_contents($stream);
        fclose($stream);
        return ($bom ? "\u{FEFF}" : '') . rtrim($out, "\r\n");
    }
}
