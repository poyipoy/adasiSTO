<?php

namespace App\Exports;

use App\Models\User;
use App\Services\MaterialWeightService;
use App\Services\OverviewService;
use App\Services\ShapeFormatter;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MaterialSummaryExport implements FromCollection, ShouldAutoSize, WithEvents, WithHeadings, WithStyles
{
    use Exportable;

    private int $totalScanCount = 0;

    private float $totalKg = 0.0;

    private int $rowCount = 0;

    public function __construct(
        private ?User $scopeUser = null,
        private array $filters = [],
        private ?string $search = null,
    ) {}

    public function collection(): Collection
    {
        $overview = app(OverviewService::class);
        $query = $overview->materialSummaryQuery($this->scopeUser, $this->filters);
        $overview->applyMaterialSummarySearch($query, $this->search);

        $rows = $query->orderByDesc('max_created_at')->get();
        $this->rowCount = $rows->count();
        $this->totalScanCount = (int) $rows->sum('scan_count');
        $this->totalKg = round((float) $rows->sum('kg_total'), 4);

        $mapped = $rows->values()->map(function ($item, int $index) {
            $size = MaterialWeightService::formatSize(
                $item->shape_code,
                $item->thickness !== null ? (int) $item->thickness : null,
                $item->width !== null ? (int) $item->width : null,
                $item->diameter !== null ? (int) $item->diameter : null,
                $item->d_inner !== null ? (int) $item->d_inner : null,
                $item->d_outer !== null ? (int) $item->d_outer : null,
                $item->length !== null ? (int) $item->length : null,
            );

            return [
                $index + 1,
                $item->barcode_material,
                $item->material_code,
                $item->material_name,
                $item->plant_name ?? '-',
                $item->location_name ?? '-',
                ShapeFormatter::name($item->shape_code, $item->shape_name),
                $size,
                (int) $item->qty_total,
                (int) $item->scan_count,
                round((float) $item->kg_total, 4),
            ];
        });

        $mapped->push([
            '',
            'Total Scan',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            $this->totalScanCount,
            $this->totalKg,
        ]);

        return $mapped;
    }

    public function headings(): array
    {
        return [
            'No',
            'QR Code',
            'Material Code',
            'Material',
            'Plant',
            'Location',
            'Shape',
            'Size',
            'Qty Total',
            'Total Scan Count',
            'Total Kg',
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

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $summaryRow = $this->rowCount + 2;
                $sheet = $event->sheet->getDelegate();
                $sheet->getStyle("A{$summaryRow}:K{$summaryRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'EEF2F6'],
                    ],
                ]);
            },
        ];
    }
}
