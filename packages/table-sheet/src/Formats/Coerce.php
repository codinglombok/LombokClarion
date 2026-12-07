<?php

declare(strict_types=1);

namespace Lombok\TableSheet\Formats;

/**
 * Shared value-coercion rules for text-borne imports (CSV).
 * Mirrors src/formats/coerce.ts (upstream v1.0.2) — extracted from the
 * per-codec `coerce()` copy so locale-aware number parsing and explicit
 * coercion modes behave identically everywhere.
 *
 * Design notes (ported verbatim from coerce.ts):
 * - "smart" mode keeps the historical behavior: exact lowercase `true`/`false`
 *   become booleans, anything numeric becomes a number. Uppercase "TRUE",
 *   trade-name strings, and leading-zero codes stay strings.
 * - Locale-aware parsing honors the decimal/group separator conventions of the
 *   workbook locale (e.g. `1.234.567,89` for id-ID) — the gap reported by
 *   LombokClarion in FEEDBACK (TS-D01). Only a curated set of locale primary
 *   codes is mapped; unknown locales fall back to en-US conventions and callers
 *   can override explicitly with `decimalSeparator` / `thousandsSeparator`.
 * - "none" mode preserves every field verbatim (empty field still becomes
 *   `null`, which represents "no value", not the string ""). For master data
 *   (supplier codes, account codes, phone numbers) use `coercion: 'none'` or
 *   per-column `columnTypes` overrides — TS-D02.
 * - Values starting with `=`, `+`, `-`, `@` are NEVER parsed as formulas by any
 *   codec: coercion produces inert strings and no formula cells (TS-D03).
 */
final class Coerce
{
    /** Locale primary codes whose convention is comma-decimal, dot-grouped. */
    private const COMMA_DECIMAL_LANGS = [
        'ar', 'cs', 'da', 'de', 'el', 'es', 'fa', 'fi', 'fr', 'id', 'it',
        'nb', 'nl', 'no', 'pl', 'pt', 'ro', 'ru', 'sv', 'tr', 'uk', 'vi',
    ];

    /** @return array{decimal: string, group: string} */
    public static function resolveSeparators(?string $decimalSeparator, ?string $thousandsSeparator, string $locale): array
    {
        if ($decimalSeparator !== null && $decimalSeparator !== '') {
            return [
                'decimal' => $decimalSeparator,
                'group' => $thousandsSeparator ?? ($decimalSeparator === ',' ? '.' : ','),
            ];
        }
        if ($thousandsSeparator !== null && $thousandsSeparator !== '') {
            return ['decimal' => $decimalSeparator ?? '.', 'group' => $thousandsSeparator];
        }
        $lang = strtolower(explode('-', $locale)[0] ?? 'en');
        return in_array($lang, self::COMMA_DECIMAL_LANGS, true)
            ? ['decimal' => ',', 'group' => '.']
            : ['decimal' => '.', 'group' => ','];
    }

    /**
     * Parse `raw` as a number under locale separator conventions.
     * Returns `null` when the string is not a well-formed number, in which case
     * the caller keeps the original string (never guesses).
     */
    public static function parseLocaleNumber(string $raw, string $decimal, string $group): int|float|null
    {
        $s = trim($raw);
        if ($s === '') {
            return null;
        }

        if ($decimal === '.') {
            // Fast path preserves the historical behavior (exponents, signs).
            if (is_numeric($s)) {
                return self::toNumber($s);
            }
            // Grouped form: 1,234 / 1,234,567.89 — strict 3-digit groups only, so
            // ambiguous strings like "12,34" stay strings.
            if (preg_match('/^[+-]?\d{1,3}(,\d{3})+(\.\d+)?$/', $s) === 1) {
                return self::toNumber(str_replace(',', '', $s));
            }
            return null;
        }

        // Comma-decimal locale: 89,5 and 1,5e3.
        if (preg_match('/^[+-]?\d+(,\d+)?([eE][+-]?\d+)?$/', $s) === 1) {
            return self::toNumber(str_replace(',', '.', $s));
        }
        // Grouped form: 1.234.567,89 — strip group dots, then switch decimal comma.
        if (preg_match('/^[+-]?\d{1,3}(\.\d{3})+(,\d+)?$/', $s) === 1) {
            return self::toNumber(str_replace(',', '.', str_replace('.', '', $s)));
        }
        return null;
    }

    /** PHP mirror of JS `Number()`: integral strings that fit stay int, overflow/exponent become float. */
    private static function toNumber(string $s): int|float
    {
        if (!str_contains($s, '.') && strpbrk($s, 'eE') === false) {
            return $s + 0; // int when integral & in range, float on overflow — no (int) clamp surprises
        }
        return (float) $s;
    }

    /** Coerce one raw text field into a cell value under the given options. */
    public static function coerceCell(string $raw, string $mode, string $decimal, string $group): mixed
    {
        if ($raw === '') {
            return null;
        }
        if ($mode === 'none') {
            return $raw;
        }
        if ($raw === 'true') {
            return true;
        }
        if ($raw === 'false') {
            return false;
        }
        $n = self::parseLocaleNumber($raw, $decimal, $group);
        return $n ?? $raw;
    }

    /**
     * Sniff the delimiter of a CSV sample from its first non-empty line
     * (outside quoted fields). Returns the most frequent candidate among
     * `,` `;` `\t` `|`; ties and empty samples resolve to `,`.
     */
    public static function sniffDelimiter(string $text): string
    {
        $candidates = [',', ';', "\t", '|'];
        $counts = [',' => 0, ';' => 0, "\t" => 0, '|' => 0];
        $inQuotes = false;
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === "\n") {
                break;
            }
            if ($ch === '"') {
                $inQuotes = !$inQuotes;
                continue;
            }
            if (!$inQuotes && isset($counts[$ch])) {
                $counts[$ch]++;
            }
        }
        $best = ',';
        $bestCount = 0;
        foreach ($candidates as $c) {
            if ($counts[$c] > $bestCount) {
                $best = $c;
                $bestCount = $counts[$c];
            }
        }
        return $best;
    }

    /** Strip a leading UTF-8 BOM (U+FEFF) if present — Excel exports start with one. */
    public static function stripBom(string $text): string
    {
        return str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;
    }
}
