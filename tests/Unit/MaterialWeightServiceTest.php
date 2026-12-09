<?php

namespace Tests\Unit;

use App\Services\MaterialWeightService;
use InvalidArgumentException;
use Tests\TestCase;

class MaterialWeightServiceTest extends TestCase
{
    private MaterialWeightService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new MaterialWeightService;
    }

    public function test_calculates_flat_steel_and_flat_aluminium(): void
    {
        $steel = $this->service->calculate('flat', [
            'thickness' => 10,
            'width' => 20,
            'length' => 30,
        ], 'steel', 2);

        // (10 * 20 * 30 * 0.00785) / 1000 = 0.0471
        $this->assertSame(0.0471, $steel['unit_kg']);
        $this->assertSame(0.0942, $steel['total_kg']);

        $alu = $this->service->calculate('RF', [
            'thickness' => 10,
            'width' => 20,
            'length' => 30,
        ], 'aluminium', 2);

        // (10 * 20 * 30 * 0.00273) / 1000 = 0.01638 -> round HALF_UP 4 = 0.0164
        $this->assertSame(0.0164, $alu['unit_kg']);
        $this->assertSame(0.0328, $alu['total_kg']);
    }

    public function test_calculates_round_and_hollow_using_round_hollow_factor(): void
    {
        $round = $this->service->calculate('RR', [
            'd_outer' => 51,
            'length' => 835,
        ], 'aluminium', 1);

        // (51 * 51 * 835 * 0.006167) / 1000 = 13.393711955 -> 13.3937
        $this->assertSame(13.3937, $round['unit_kg']);
        $this->assertSame(13.3937, $round['total_kg']);

        $hollow = $this->service->calculate('hollow', [
            'd_outer' => 20,
            'd_inner' => 10,
            'length' => 30,
        ], 'steel', 3);

        // ((20^2 - 10^2) * 30 * 0.006167) / 1000 = (300 * 30 * 0.006167) / 1000 = 0.055503 -> 0.0555
        $this->assertSame(0.0555, $hollow['unit_kg']);
        $this->assertSame(0.1665, $hollow['total_kg']);
    }

    public function test_rejects_hollow_when_d_inner_is_not_less_than_d_outer(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculate('RH', [
            'd_outer' => 20,
            'd_inner' => 20,
            'length' => 30,
        ], 'steel', 1);
    }

    public function test_format_size_and_format_kg_helpers(): void
    {
        $this->assertSame('10 x 20 x 30', MaterialWeightService::formatSize('RF', 10, 20, null, null, null, 30));
        $this->assertSame("\u{2300}51 x 835", MaterialWeightService::formatSize('RR', null, null, 51, null, null, 835));
        $this->assertSame('OD 20 x ID 10 x 30', MaterialWeightService::formatSize('RH', null, null, null, 10, 20, 30));

        $this->assertSame('12.5', MaterialWeightService::formatKg(12.5000));
        $this->assertSame('0', MaterialWeightService::formatKg(0));
        $this->assertNull(MaterialWeightService::formatKg(null));
    }

    public function test_calculates_and_formats_finished_good_shape_prefixes(): void
    {
        $flat = $this->service->calculate('FF', [
            'thickness' => 10,
            'width' => 20,
            'length' => 30,
        ], 'steel', 2);

        $this->assertSame(0.0471, $flat['unit_kg']);
        $this->assertSame(0.0942, $flat['total_kg']);

        $round = $this->service->calculate('MR', [
            'd_outer' => 51,
            'length' => 835,
        ], 'steel', 1);

        $this->assertSame(13.3937, $round['unit_kg']);

        $hollow = $this->service->calculate('PH', [
            'd_outer' => 20,
            'd_inner' => 10,
            'length' => 30,
        ], 'steel', 3);

        $this->assertSame(0.0555, $hollow['unit_kg']);
        $this->assertSame(0.1665, $hollow['total_kg']);

        $this->assertSame('10 x 20 x 30', MaterialWeightService::formatSize('FF', 10, 20, null, null, null, 30));
        $this->assertSame("\u{2300}51 x 835", MaterialWeightService::formatSize('MR', null, null, 51, null, null, 835));
        $this->assertSame('OD 20 x ID 10 x 30', MaterialWeightService::formatSize('PH', null, null, null, 10, 20, 30));
    }
}
