<?php

namespace Tests\Unit;

use App\Models\MasterMaterial;
use App\Services\BarcodeParserService;
use App\Support\StoCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarcodeParserServiceTest extends TestCase
{
    use RefreshDatabase;

    private BarcodeParserService $parser;

    protected function setUp(): void
    {
        parent::setUp();

        MasterMaterial::create(['material_code' => '1H', 'material_name' => 'SKD11', 'is_active' => true]);
        MasterMaterial::create(['material_code' => '2P', 'material_name' => 'SKD61', 'is_active' => true]);
        $this->parser = app(BarcodeParserService::class);
    }

    public function test_parse_rf_valid(): void
    {
        $result = $this->parser->parse('RF1H059-00960099B|ST2605|1');

        $this->assertTrue($result['valid']);
        $this->assertSame('Flat', $result['shape_name']);
        $this->assertSame('1H', $result['material_code']);
        $this->assertSame(59, $result['thickness']);
        $this->assertSame(96, $result['width']);
        $this->assertSame(99, $result['length']);
        $this->assertSame('ST2605', $result['lot_number']);
        $this->assertSame(1, $result['qty']);
    }

    public function test_parse_rr_valid(): void
    {
        $result = $this->parser->parse('RR2P051-00000835B|ST2605|1');

        $this->assertTrue($result['valid']);
        $this->assertSame('Round', $result['shape_name']);
        $this->assertSame('2P', $result['material_code']);
        $this->assertNull($result['thickness']);
        $this->assertNull($result['width']);
        $this->assertSame(51, $result['diameter']);
        $this->assertSame(835, $result['length']);
    }

    public function test_parse_rh_valid(): void
    {
        $result = $this->parser->parse('RH1H020-00100030B|ST2605|1');

        $this->assertTrue($result['valid']);
        $this->assertSame('RH', $result['shape_code']);
        $this->assertSame('Hollow', $result['shape_name']);
        $this->assertNull($result['thickness']);
        $this->assertNull($result['width']);
        $this->assertNull($result['diameter']);
        $this->assertSame(20, $result['d_outer']);
        $this->assertSame(10, $result['d_inner']);
        $this->assertSame(30, $result['length']);
        $this->assertSame('OD 20 x ID 10 x 30', $result['size']);
        $this->assertSame(0.0555, $result['unit_kg']);
        $this->assertSame(0.0555, $result['total_kg']);
    }

    public function test_reject_rh_when_d_inner_greater_or_equal_d_outer(): void
    {
        $equal = $this->parser->parse('RH1H020-00200030B|ST2605|1');
        $this->assertFalse($equal['valid']);
        $this->assertStringContainsString('Diameter dalam', $equal['message']);

        $greater = $this->parser->parse('RH1H010-00200030B|ST2605|1');
        $this->assertFalse($greater['valid']);
        $this->assertStringContainsString('Diameter dalam', $greater['message']);
    }

    public function test_reject_unknown_shape(): void
    {
        $result = $this->parser->parse('XX1H059-00960099B|ST2605|1');

        $this->assertFalse($result['valid']);
    }

    public function test_reject_unknown_material(): void
    {
        $result = $this->parser->parse('RFZZ059-00960099B|ST2605|1');

        $this->assertFalse($result['valid']);
        $this->assertSame('Kode material tidak ditemukan di Master Material.', $result['message']);
    }

    public function test_parse_missing_or_empty_lot_defaults_to_dash(): void
    {
        $formats = [
            'RF1H059-00960099B || 1',
            'RF1H059-00960099B | | 1',
            'RF1H059-00960099B |  | 1',
            'RF1H059-00960099B | - | 1',
            'RF1H059-00960099B||1',
        ];

        foreach ($formats as $qr) {
            $result = $this->parser->parse($qr);
            $this->assertTrue($result['valid'], "QR [$qr] seharusnya valid.");
            $this->assertSame('-', $result['lot_number'], "QR [$qr] lot_number seharusnya '-'");
        }
    }

    public function test_reject_missing_qty(): void
    {
        $result = $this->parser->parse('RF1H059-00960099B|ST2605');

        $this->assertFalse($result['valid']);
    }

    public function test_reject_invalid_qty(): void
    {
        $result = $this->parser->parse('RF1H059-00960099B|ST2605|ABC');

        $this->assertFalse($result['valid']);
        $this->assertSame('Qty tidak valid.', $result['message']);
    }

    public function test_reject_negative_qty(): void
    {
        $result = $this->parser->parse('RF1H059-00960099B|ST2605|-1');

        $this->assertFalse($result['valid']);
        $this->assertSame('Qty tidak valid.', $result['message']);
    }

    public function test_zero_qty_is_read_as_one_for_both_categories(): void
    {
        $cases = [
            ['RF1H059-00960099B|ST2605|0', StoCategory::RAW_MATERIAL],
            ['RF1H059-00960099B|ST2605|00', StoCategory::RAW_MATERIAL],
            ['SF1H059-00960099B|LOT01|0', StoCategory::FINISHED_GOOD],
        ];

        foreach ($cases as [$qr, $category]) {
            $result = $this->parser->parse($qr, $category);

            $this->assertTrue($result['valid'], "QR [$qr] seharusnya valid");
            $this->assertSame(1, $result['qty'], "QR [$qr] qty seharusnya dibaca 1");
            $this->assertEquals($result['unit_kg'], $result['total_kg'], "QR [$qr] total_kg seharusnya sama dengan unit_kg");
        }
    }

    public function test_finished_good_accepts_missing_lot_and_qty(): void
    {
        $cases = [
            'SF1H059-00960099C' => ['-', 1],
            'SF1H059-00960099C|LOT123' => ['LOT123', 1],
            'SF1H059-00960099C|LOT123|' => ['LOT123', 1],
            'SF1H059-00960099C||' => ['-', 1],
            'SF1H059-00960099C| |0' => ['-', 1],
            'SF1H059-00960099C|0' => ['0', 1],
            'SF1H059-00960099C|LOT123|3' => ['LOT123', 3],
        ];

        foreach ($cases as $qr => [$lot, $qty]) {
            $result = $this->parser->parse($qr, StoCategory::FINISHED_GOOD);

            $this->assertTrue($result['valid'], "QR [$qr] seharusnya valid untuk FG");
            $this->assertSame('SF1H059-00960099C', $result['barcode_material'], "QR [$qr] barcode_material");
            $this->assertSame($lot, $result['lot_number'], "QR [$qr] lot_number");
            $this->assertSame($qty, $result['qty'], "QR [$qr] qty");
        }
    }

    public function test_finished_good_still_rejects_bad_qty_and_extra_parts(): void
    {
        $this->assertSame('Qty tidak valid.', $this->parser->parse('SF1H059-00960099C|LOT|ABC', StoCategory::FINISHED_GOOD)['message']);
        $this->assertFalse($this->parser->parse('SF1H059-00960099C|LOT|1|X', StoCategory::FINISHED_GOOD)['valid']);
        $this->assertFalse($this->parser->parse('|LOT|1', StoCategory::FINISHED_GOOD)['valid']);
        $this->assertFalse($this->parser->parse('SF1H059', StoCategory::FINISHED_GOOD)['valid']);
    }

    public function test_raw_material_still_requires_three_parts(): void
    {
        foreach (['RF1H059-00960099B', 'RF1H059-00960099B|ST2605', 'RF1H059-00960099B|ST2605|'] as $qr) {
            $this->assertFalse($this->parser->parse($qr, StoCategory::RAW_MATERIAL)['valid'], "QR [$qr] RM seharusnya ditolak");
        }
    }

    public function test_trim_whitespace_around_qr_parts(): void
    {
        $result = $this->parser->parse('RF1H059-00960099B | ST2605 | 1');

        $this->assertTrue($result['valid']);
        $this->assertSame('ST2605', $result['lot_number']);
    }

    public function test_raw_material_rejects_non_r_prefix(): void
    {
        foreach (['FF1H059-00960099B|ST2605|1', 'MR2P051-00000835B|ST2605|1', 'PH1H020-00100030B|ST2605|1'] as $qr) {
            $result = $this->parser->parse($qr, StoCategory::RAW_MATERIAL);

            $this->assertFalse($result['valid'], "RM parser harus menolak QR [$qr]");
        }
    }

    public function test_finished_good_accepts_any_leading_letter_with_valid_shape_letter(): void
    {
        $flat = $this->parser->parse('FF1H059-00960099B|FG2605|2', StoCategory::FINISHED_GOOD);
        $this->assertTrue($flat['valid']);
        $this->assertSame('FF', $flat['shape_code']);
        $this->assertSame('Flat', $flat['shape_name']);
        $this->assertSame(59, $flat['thickness']);
        $this->assertSame(96, $flat['width']);
        $this->assertSame(99, $flat['length']);
        $this->assertSame('59 x 96 x 99', $flat['size']);
        $this->assertNotNull($flat['unit_kg']);
        $this->assertNotNull($flat['total_kg']);

        $round = $this->parser->parse('MR2P051-00000835B|FG2605|1', StoCategory::FINISHED_GOOD);
        $this->assertTrue($round['valid']);
        $this->assertSame('MR', $round['shape_code']);
        $this->assertSame('Round', $round['shape_name']);
        $this->assertSame(51, $round['diameter']);
        $this->assertSame(835, $round['length']);
        $this->assertSame("\u{2300}51 x 835", $round['size']);

        $hollow = $this->parser->parse('PH1H020-00100030B|FG2605|1', StoCategory::FINISHED_GOOD);
        $this->assertTrue($hollow['valid']);
        $this->assertSame('PH', $hollow['shape_code']);
        $this->assertSame('Hollow', $hollow['shape_name']);
        $this->assertSame(20, $hollow['d_outer']);
        $this->assertSame(10, $hollow['d_inner']);
        $this->assertSame(30, $hollow['length']);
        $this->assertSame('OD 20 x ID 10 x 30', $hollow['size']);
        $this->assertSame(0.0555, $hollow['unit_kg']);

        $alsoAllowsR = $this->parser->parse('RF1H059-00960099B|FG2605|1', StoCategory::FINISHED_GOOD);
        $this->assertTrue($alsoAllowsR['valid']);
        $this->assertSame('RF', $alsoAllowsR['shape_code']);
    }

    public function test_finished_good_rejects_invalid_second_letter_or_dimensions(): void
    {
        $invalidShape = $this->parser->parse('FA1H059-00960099B|FG2605|1', StoCategory::FINISHED_GOOD);
        $this->assertFalse($invalidShape['valid']);

        $invalidRound = $this->parser->parse('MR2P051-00100835B|FG2605|1', StoCategory::FINISHED_GOOD);
        $this->assertFalse($invalidRound['valid']);

        $invalidHollow = $this->parser->parse('PH1H020-00200030B|FG2605|1', StoCategory::FINISHED_GOOD);
        $this->assertFalse($invalidHollow['valid']);
    }
}
