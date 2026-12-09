<?php

namespace App\Exports;

use App\Services\MaterialDoubleQueryService;
use App\Services\MaterialWeightService;
use App\Services\ShapeFormatter;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MaterialDoubleExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    private int $rowNumber = 0;

    public function __construct(private array $filters = []) {}

    public function query()
    {
        return app(MaterialDoubleQueryService::class)
            ->duplicateGroupQuery($this->filters)
            ->orderByDesc('duplicate_count')
            ->orderByDesc('scan_results.barcode_material');
    }

    public function headings(): array
    {
        return [
            'No',
            'Barcode Material',
            'Material Name',
            'Shape',
            'Size',
            'Plant',
            'Location',
            'Duplicate Count',
            'Total Kg',
            'Validation Status',
            'Validated By',
            'Validated At',
        ];
    }

    public function map($row): array
    {
        $this->rowNumber++;

        $size = MaterialWeightService::formatSize(
            $row->shape_code,
            $row->thickness !== null ? (int) $row->thickness : null,
            $row->width !== null ? (int) $row->width : null,
            $row->diameter !== null ? (int) $row->diameter : null,
            $row->d_inner !== null ? (int) $row->d_inner : null,
            $row->d_outer !== null ? (int) $row->d_outer : null,
            $row->length !== null ? (int) $row->length : null,
        );

        $validationStatus = $row->validated_at !== null ? 'Validated' : 'Pending';

        return [
            $this->rowNumber,
            $row->barcode_material,
            $row->material_name,
            ShapeFormatter::name($row->shape_code, $row->shape_name),
            $size,
            $row->plant_name ?: '-',
            $row->location_name ?: '-',
            (int) $row->duplicate_count,
            round((float) $row->total_kg, 4),
            $validationStatus,
            $row->validated_by_name ?: '-',
            $row->validated_at ? Carbon::parse($row->validated_at)->format('Y-m-d H:i:s') : '-',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => '0B2545']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '17F0DE'],
                ],
            ],
        ];
    }
}
