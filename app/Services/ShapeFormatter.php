<?php

namespace App\Services;

final class ShapeFormatter
{
    private const NAMES = [
        'RF' => 'Flat',
        'RR' => 'Round',
        'RH' => 'Hollow',
    ];

    private const LETTERS = [
        'F' => 'flat',
        'R' => 'round',
        'H' => 'hollow',
    ];

    public static function shapeKey(?string $shapeCode, ?string $fallback = null): ?string
    {
        $code = strtoupper(trim((string) $shapeCode));

        if ($code !== '') {
            if (preg_match('/^[A-Z]([FRH])$/', $code, $matches) === 1) {
                return self::LETTERS[$matches[1]];
            }

            $lowerCode = strtolower($code);
            if (in_array($lowerCode, self::LETTERS, true)) {
                return $lowerCode;
            }
        }

        $lowerFallback = strtolower(trim((string) $fallback));

        return in_array($lowerFallback, self::LETTERS, true) ? $lowerFallback : null;
    }

    public static function shapeLetterFromKey(?string $shapeKey): ?string
    {
        return match (self::shapeKey($shapeKey, $shapeKey)) {
            'flat' => 'F',
            'round' => 'R',
            'hollow' => 'H',
            default => null,
        };
    }

    public static function name(?string $shapeCode, ?string $fallback = null): string
    {
        $key = self::shapeKey($shapeCode, $fallback);
        if ($key !== null) {
            return ucfirst($key);
        }

        $clean = trim((string) $fallback);

        return $clean === '' ? '' : ucfirst(strtolower($clean));
    }

    public static function supportedCodes(): array
    {
        return array_keys(self::NAMES);
    }
}
