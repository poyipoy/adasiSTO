<?php

namespace App\Services;

use App\Models\MasterMaterial;
use App\Support\StoCategory;
use Illuminate\Support\Facades\Log;

class BarcodeParserService
{
    public function parse(string $qr, string $category = StoCategory::RAW_MATERIAL): array
    {
        $rawQr = $qr;

        // Normalisasi barcode untuk semua input (menghilangkan gap spasi yang panjang)
        $qr = preg_replace('/\s+/', ' ', $qr);
        $qr = preg_replace('/\s*\|\s*/', ' | ', $qr);
        $qr = trim($qr);
        // Hapus karakter pipa | di paling akhir jika ada
        $qr = rtrim($qr, '|');
        $qr = trim($qr);

        $parts = array_map('trim', explode('|', $qr));
        $isFinishedGood = $category === StoCategory::FINISHED_GOOD;

        // FG labels in the field may stop after the barcode or the lot; RM labels are always complete.
        if ($isFinishedGood ? count($parts) > 3 : count($parts) !== 3) {
            return $this->invalid($isFinishedGood
                ? 'Format barcode tidak valid (Lebih dari 3 bagian).'
                : 'Format barcode tidak valid (Bukan 3 bagian).', $rawQr);
        }

        [$barcodeMaterial, $lotNumber, $qty] = array_pad($parts, 3, '');
        $barcodeMaterial = strtoupper($barcodeMaterial);

        if ($lotNumber === '') {
            $lotNumber = '-';
        }

        if ($barcodeMaterial === '' || ($qty === '' && ! $isFinishedGood)) {
            return $this->invalid('Format barcode tidak valid (Ada bagian kosong).', $rawQr);
        }

        if ($qty !== '' && ! ctype_digit($qty)) {
            return $this->invalid('Qty tidak valid.', $rawQr);
        }

        // Client rule: a label printed with qty 0 is counted as one piece.
        $qty = max((int) $qty, 1);

        $pattern = $category === StoCategory::FINISHED_GOOD
            ? '/^([A-Z])(F|R|H)([A-Z0-9]{2})(\d{3})-(\d{8})([A-Z])$/'
            : '/^(R)(F|R|H)([A-Z0-9]{2})(\d{3})-(\d{8})([A-Z])$/';

        if (! preg_match($pattern, $barcodeMaterial, $matches)) {
            return $this->invalid('Format barcode tidak valid (Pola Material Code).', $rawQr);
        }

        $shapeCode = $matches[1].$matches[2];
        $shapeLetter = $matches[2];
        $materialCode = $matches[3];
        $primary = (int) $matches[4];
        $secondary = $matches[5];

        $material = MasterMaterial::findByCode($materialCode);

        if (! $material) {
            return $this->invalid('Kode material tidak ditemukan di Master Material.', $rawQr);
        }

        $firstSecondary = (int) substr($secondary, 0, 4);
        $length = (int) substr($secondary, 4, 4);

        $result = [
            'valid' => true,
            'barcode_material' => $barcodeMaterial,
            'lot_number' => $lotNumber,
            'qty' => (int) $qty,
            'shape_code' => $shapeCode,
            'shape_name' => ShapeFormatter::name($shapeCode),
            'material_code' => $materialCode,
            'material_name' => $material->material_name,
            'density_profile' => $material->densityProfile(),
            'thickness' => null,
            'width' => null,
            'diameter' => null,
            'd_inner' => null,
            'd_outer' => null,
            'length' => $length,
        ];

        $weightService = app(MaterialWeightService::class);

        if ($shapeLetter === 'F') {
            if ($primary <= 0 || $firstSecondary <= 0 || $length <= 0) {
                return $this->invalid("Format barcode tidak valid. {$shapeCode} membutuhkan thickness, width, dan length yang lebih besar dari 0.", $rawQr);
            }

            $result['thickness'] = $primary;
            $result['width'] = $firstSecondary;
            $weights = $weightService->tryCalculateForAttributes($result, $material->densityProfile(), $result['qty']);
            $result['unit_kg'] = $weights['unit_kg'];
            $result['total_kg'] = $weights['total_kg'];
            $result['size'] = MaterialWeightService::formatSize($shapeCode, $primary, $firstSecondary, null, null, null, $length);

            return $result;
        }

        if ($shapeLetter === 'H') {
            if ($primary <= 0 || $firstSecondary <= 0 || $length <= 0) {
                return $this->invalid("Format barcode tidak valid. {$shapeCode} membutuhkan diameter luar (d_outer), diameter dalam (d_inner), dan length yang lebih besar dari 0.", $rawQr);
            }

            if ($firstSecondary >= $primary) {
                return $this->invalid("Format barcode tidak valid. Diameter dalam (d_inner) harus lebih kecil dari diameter luar (d_outer) untuk {$shapeCode}.", $rawQr);
            }

            $result['d_outer'] = $primary;
            $result['d_inner'] = $firstSecondary;
            $weights = $weightService->tryCalculateForAttributes($result, $material->densityProfile(), $result['qty']);
            $result['unit_kg'] = $weights['unit_kg'];
            $result['total_kg'] = $weights['total_kg'];
            $result['size'] = MaterialWeightService::formatSize($shapeCode, null, null, null, $firstSecondary, $primary, $length);

            return $result;
        }

        if ($shapeLetter === 'R') {
            if ($firstSecondary > 0) {
                return $this->invalid("Format barcode tidak valid. {$shapeCode} tidak boleh memiliki nilai width.", $rawQr);
            }
            if ($primary <= 0 || $length <= 0) {
                return $this->invalid("Format barcode tidak valid. {$shapeCode} membutuhkan diameter dan length yang lebih besar dari 0.", $rawQr);
            }

            $result['diameter'] = $primary;
            $weights = $weightService->tryCalculateForAttributes($result, $material->densityProfile(), $result['qty']);
            $result['unit_kg'] = $weights['unit_kg'];
            $result['total_kg'] = $weights['total_kg'];
            $result['size'] = MaterialWeightService::formatSize($shapeCode, null, null, $primary, null, null, $length);

            return $result;
        }

        return $this->invalid('Shape tidak dikenal.', $rawQr);
    }

    private function invalid(string $message, string $rawQr = ''): array
    {
        Log::warning('Barcode parsing failed', ['message' => $message, 'raw_input' => $rawQr]);

        return [
            'valid' => false,
            'message' => $message,
        ];
    }

    public static function normalizeSearch(?string $search): array
    {
        if (empty($search)) {
            return [
                'original' => '',
                'normalized' => '',
                'first_part' => '',
            ];
        }

        $normalized = preg_replace('/\s+/', ' ', $search);
        $normalized = preg_replace('/\s*\|\s*/', ' | ', $normalized);
        $normalized = trim($normalized);

        $parts = explode('|', $normalized);
        $firstPart = trim($parts[0]);

        return [
            'original' => $search,
            'normalized' => $normalized,
            'first_part' => $firstPart,
        ];
    }
}
