<?php

namespace App\Exports;

use App\Services\ExportService;
use App\Services\ShapeFormatter;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ScanResultsExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    private int $rowNumber = 0;

    public function __construct(private array $filters = []) {}

    public function query()
    {
        return app(ExportService::class)->filteredScanResults($this->filters);
    }

    public function headings(): array
    {
        return [
            'No',
            'Barcode Raw',
            'Barcode Material',
            'Material Code',
            'Material Name',
            'Shape',
            'Thickness',
            'Width',
            'Diameter',
            'D. Outer',
            'D. Inner',
            'Length',
            'Lot Number',
            'Qty',
            'Total Kg',
            'User',
            'Plant',
            'Location/Rack',
            'STO Code',
            'Scan Source',
            'Time',
            'Keterangan',
        ];
    }

    public function map($scanResult): array
    {
        $this->rowNumber++;

        return [
            $this->rowNumber,
            $scanResult->barcode_raw,
            $scanResult->barcode_material,
            $scanResult->material_code,
            $scanResult->material_name,
            ShapeFormatter::name($scanResult->shape_code, $scanResult->shape_name),
            $scanResult->thickness,
            $scanResult->width,
            $scanResult->diameter,
            $scanResult->d_outer,
            $scanResult->d_inner,
            $scanResult->length,
            $scanResult->lot_number,
            $scanResult->qty,
            $scanResult->total_kg !== null ? round((float) $scanResult->total_kg, 4) : null,
            $scanResult->user->name ?? '-',
            $scanResult->plant->name ?? '-',
            $scanResult->location->name ?? '-',
            $scanResult->sto_code,
            $scanResult->scan_source,
            $scanResult->created_at?->format('Y-m-d H:i:s'),
            $scanResult->keterangan,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                    // 'color' => ['rgb' => 'FFFFFF'],
                    'color' => ['rgb' => '0b2545'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '17f0de'],
                ],
            ],
        ];
    }
}
