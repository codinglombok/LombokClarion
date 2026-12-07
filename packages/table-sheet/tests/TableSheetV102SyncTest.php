<?php

declare(strict_types=1);

namespace Lombok\TableSheet\Tests;

use Lombok\TableSheet\Formats\Coerce;
use Lombok\TableSheet\Formats\CsvCodec;
use Lombok\TableSheet\Core\Workbook;
use PHPUnit\Framework\TestCase;

/** Locking tests for the v1.0.2 sync into the PHP port — feedback TS-D01/D02/D03/D05
 *  dari FEEDBACK-LOMBOKTABLESHEET.md. Mirrors the upstream formats.test.ts pins. */
final class TableSheetV102SyncTest extends TestCase
{
    // TS-D01 — locale-aware number coercion (the original gap: `1.234.567,89` fell as string)

    public function testLocaleIdIdCommaDecimalCoercion(): void
    {
        $result = CsvCodec::decode("kode;anggaran\nSUP-001;1.234.567,89\n", ';', locale: 'id-ID');
        $this->assertCount(0, $result->warnings);
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame(1234567.89, $rows[1][1]);
    }

    public function testLocaleIdIdSimpleDecimalAndExponent(): void
    {
        // ';' delimiter: a ',' delimiter would split "89,5" into two fields.
        $result = CsvCodec::decode("v\n89,5\n1,5e3\n", ';', locale: 'id-ID');
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame(89.5, $rows[1][0]);
        $this->assertSame(1500.0, $rows[2][0]);
    }

    public function testEnUsSmartModeStaysBackwardCompatible(): void
    {
        $result = CsvCodec::decode("a;b;c;d\n1,234;12,34;30;30.5\n", ';', locale: 'en-US');
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame(1234, $rows[1][0]); // strict 3-digit groups coerce
        $this->assertSame('12,34', $rows[1][1]); // ambiguous string stays string
        $this->assertSame(30, $rows[1][2]);
        $this->assertSame(30.5, $rows[1][3]);
    }

    public function testExplicitSeparatorOverrideBeatsLocale(): void
    {
        $result = CsvCodec::decode("v\n1.234,56\n", ';', locale: 'en-US', decimalSeparator: ',');
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame(1234.56, $rows[1][0]);
    }

    // TS-D02 — coercion modes + per-column overrides with row/col warnings

    public function testCoercionNoneKeepsMasterDataVerbatim(): void
    {
        $result = CsvCodec::decode("a,b,c,d\nTRUE,123,+6281234567,\n", coercion: 'none');
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame('TRUE', $rows[1][0]);
        $this->assertSame('123', $rows[1][1]);
        $this->assertSame('+6281234567', $rows[1][2]);
        $this->assertNull($rows[1][3]); // empty stays null ("no value")
    }

    public function testColumnTypesStringKeepsCodesAndNumberWarnsWithRowCol(): void
    {
        $result = CsvCodec::decode(
            "kode;anggaran;aktif\n00123;abc;maybe\n",
            ';',
            columnTypes: [0 => 'string', 1 => 'number', 2 => 'boolean'],
        );
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame('00123', $rows[1][0]); // leading-zero code untouched
        $this->assertSame('abc', $rows[1][1]); // bad number kept as text
        // columnTypes apply to EVERY row — the model has no header concept,
        // so the first row warns too (upstream parity: grid.map()).
        $this->assertCount(4, $result->warnings);
        [$wNum] = array_values(array_filter($result->warnings, fn ($w) => $w->row === 1 && $w->col === 1));
        $this->assertSame(1, $wNum->row);
        $this->assertSame(1, $wNum->col);
        $this->assertStringContainsString('not a valid number', $wNum->message);
        [$wBool] = array_values(array_filter($result->warnings, fn ($w) => $w->row === 1 && $w->col === 2));
        $this->assertSame(2, $wBool->col);
        $this->assertStringContainsString('not "true"/"false"', $wBool->message);
    }

    public function testColumnTypesNumberOverrideWithLocaleProducesCleanDataRow(): void
    {
        $result = CsvCodec::decode(
            "kode;anggaran\n00123;1.234,56\n",
            ';',
            locale: 'id-ID',
            columnTypes: [0 => 'string', 1 => 'number'],
        );
        // Only the header cell "anggaran" warns (not a number); the data row is clean.
        $this->assertCount(1, $result->warnings);
        $this->assertSame(0, $result->warnings[0]->row);
        $this->assertSame(1, $result->warnings[0]->col);
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame('00123', $rows[1][0]);
        $this->assertSame(1234.56, $rows[1][1]);
    }

    // TS-D03 — CSV values never become live formulas; encode guard is opt-in

    public function testCsvDecodeNeverProducesFormulaCells(): void
    {
        $result = CsvCodec::decode("a,b,c\n=SUM(A1),@cmd,+1\n-5,1+1,=2+2\n");
        $this->assertNotNull($result->workbook);
        foreach ($result->workbook->sheets as $sheet) {
            foreach ($sheet->iterCells() as [, $cell]) {
                $this->assertNotSame('formula', $cell->type);
                $this->assertNull($cell->formula);
            }
        }
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame('=SUM(A1)', $rows[1][0]); // inert string, nothing else
        $this->assertSame(-5, $rows[2][0]); // numbers still coerce
    }

    public function testEncodeEscapeFormulasGuardsPrefixesButNotNumbers(): void
    {
        $wb = Workbook::fromRows([['x', 'n', 'a', 'b'], ['=SUM(A1)', -5, '@cmd', '-note']]);
        $out = CsvCodec::encode($wb, escapeFormulas: true);
        $this->assertSame("x,n,a,b\r\n'=SUM(A1),-5,'@cmd,'-note", $out);
        $plain = CsvCodec::encode($wb);
        $this->assertSame("x,n,a,b\r\n=SUM(A1),-5,@cmd,-note", $plain); // opt-in: default unchanged
    }

    // TS-D05 — BOM handling + delimiter sniffing

    public function testLeadingUtf8BomIsAlwaysStrippedOnDecode(): void
    {
        $result = CsvCodec::decode("\u{FEFF}name,age\nAlice,30\n");
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame('name', $rows[0][0]); // no BOM inherited
        $this->assertSame(30, $rows[1][1]); // coercion still works on first data col
    }

    public function testDelimiterAutoSniffing(): void
    {
        $result = CsvCodec::decode("a;b\n1;2\n", delimiter: 'auto');
        $rows = $result->workbook->sheets[0]->toRows();
        $this->assertSame([['a', 'b'], [1, 2]], $rows);
        // Tie (equal counts) resolves to ',' — mirror of sniffDelimiter contract.
        $this->assertSame(',', Coerce::sniffDelimiter("a,b;c\n")); // tie → ','
        $this->assertSame(';', Coerce::sniffDelimiter("a;b;c,d\n")); // ';' majority wins
        $this->assertSame(',', Coerce::sniffDelimiter(""));
    }

    public function testEncodeBomPrependedAndRoundTrips(): void
    {
        $wb = Workbook::fromRows([['name'], ['Alice']]);
        $out = CsvCodec::encode($wb, bom: true);
        $this->assertSame("\u{FEFF}", substr($out, 0, 3));
        $reparsed = CsvCodec::decode($out);
        $this->assertSame($wb->sheets[0]->toRows(), $reparsed->workbook->sheets[0]->toRows());
    }

    public function testMaxRowsRefusal(): void
    {
        $result = CsvCodec::decode("h\n1\n2\n3\n", maxRows: 2);
        $this->assertNull($result->workbook);
        $this->assertStringContainsString('exceeding the configured limit', $result->warnings[0]->message);
    }

    public function testResolveSeparatorsConventionTable(): void
    {
        $this->assertSame(['decimal' => ',', 'group' => '.'], Coerce::resolveSeparators(null, null, 'id-ID'));
        $this->assertSame(['decimal' => ',', 'group' => '.'], Coerce::resolveSeparators(null, null, 'de-DE'));
        $this->assertSame(['decimal' => '.', 'group' => ','], Coerce::resolveSeparators(null, null, 'en-US'));
        $this->assertSame(['decimal' => '.', 'group' => ','], Coerce::resolveSeparators(null, null, 'xx-XX')); // unknown → en fallback
        $this->assertSame(['decimal' => ',', 'group' => "'"], Coerce::resolveSeparators(',', "'", 'en-US')); // explicit wins
    }
}
