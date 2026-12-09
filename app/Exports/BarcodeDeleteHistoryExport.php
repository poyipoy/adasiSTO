<?php

namespace App\Exports;

use App\Services\MaterialWeightService;
use App\Services\ShapeFormatter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BarcodeDeleteHistoryExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    use Exportable;

    private int $rowNumber = 0;

    public function __construct(
        private Builder $query,
        private array $sourceLabels = [],
    ) {}

    public function query()
    {
        return $this->query;
    }

    public function headings(): array
    {
        return [
            'No',
            'QR Code',
            'Raw Barcode',
            'Material Code',
            'Material',
            'Shape',
            'Size',
            'Lot Number',
            'Qty',
            'Total Kg',
            'Keterangan',
            'Scan Source',
            'STO',
            'Original Owner',
            'Plant',
            'Location',
            'Deleted By',
            'Source',
            'Reason',
            'Original Scan Time',
            'Deleted Time',
        ];
    }

    public function map($history): array
    {
        $this->rowNumber++;

        $size = MaterialWeightService::formatSize(
            $history->shape_code,
            $history->thickness !== null ? (int) $history->thickness : null,
            $history->width !== null ? (int) $history->width : null,
            $history->diameter !== null ? (int) $history->diameter : null,
            $history->d_inner !== null ? (int) $history->d_inner : null,
            $history->d_outer !== null ? (int) $history->d_outer : null,
            $history->length !== null ? (int) $history->length : null,
            false,
        );

        return [
            $this->rowNumber,
            $history->barcode_material ?? '-',
            $history->barcode_raw ?? '-',
            $history->material_code ?? '-',
            $history->material_name ?? '-',
            ShapeFormatter::name($history->shape_code, $history->shape_name),
            $size,
            $history->lot_number ?? '-',
            (int) $history->qty,
            $history->total_kg !== null ? round((float) $history->total_kg, 4) : null,
            $history->keterangan ?? '-',
            $history->scan_source ?? '-',
            $history->sto_code ?? '-',
            $history->original_user_name ?? '-',
            $history->plant_name ?? '-',
            $history->location_name ?? '-',
            $history->deleted_by_name ?? '-',
            $this->sourceLabels[$history->deletion_source] ?? ($history->deletion_source ?? '-'),
            $history->deletion_reason ?? '-',
            $history->original_scanned_at ? Carbon::parse($history->original_scanned_at)->format('Y-m-d H:i:s') : '-',
            $history->deleted_at ? Carbon::parse($history->deleted_at)->format('Y-m-d H:i:s') : '-',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '0054B3'],
                ],
            ],
        ];
    }
}
