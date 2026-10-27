<?php

namespace App\Support;

use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class Periode
{
    public static function bulanSekarang(): int
    {
        return (int) now()->format('n');
    }

    public static function tahunSekarang(): int
    {
        return (int) now()->format('Y');
    }

    /**
     * Parse string periode format "YYYY-MM" menjadi [bulan, tahun].
     *
     * @return array{0: int, 1: int}
     */
    public static function parse(string $periode): array
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $periode, $matches)) {
            throw new NotFoundHttpException('Format periode tidak valid. Gunakan format YYYY-MM.');
        }

        return [(int) $matches[2], (int) $matches[1]];
    }

    public static function format(int $bulan, int $tahun): string
    {
        return Carbon::createFromDate($tahun, $bulan, 1)->translatedFormat('F Y');
    }

    /**
     * Mekanisme darurat: selama Oktober & November 2026, Puskesmas boleh
     * mengisi/mengubah periode mulai September 2026 sampai bulan saat akses
     * (bukan hanya bulan berjalan seperti biasa). Di luar jendela ini,
     * perilaku normal berlaku: hanya bulan berjalan yang bisa diisi/diubah.
     */
    private const EMERGENCY_WINDOW = [
        ['bulan' => 10, 'tahun' => 2026],
        ['bulan' => 11, 'tahun' => 2026],
    ];

    private const EMERGENCY_FLOOR_BULAN = 9;

    private const EMERGENCY_FLOOR_TAHUN = 2026;

    /**
     * @return array{min: array{bulan: int, tahun: int}, max: array{bulan: int, tahun: int}}
     */
    public static function editableRange(): array
    {
        $bulan = self::bulanSekarang();
        $tahun = self::tahunSekarang();

        $isEmergency = collect(self::EMERGENCY_WINDOW)
            ->contains(fn (array $w) => $w['bulan'] === $bulan && $w['tahun'] === $tahun);

        if ($isEmergency) {
            return [
                'min' => ['bulan' => self::EMERGENCY_FLOOR_BULAN, 'tahun' => self::EMERGENCY_FLOOR_TAHUN],
                'max' => ['bulan' => $bulan, 'tahun' => $tahun],
            ];
        }

        return [
            'min' => ['bulan' => $bulan, 'tahun' => $tahun],
            'max' => ['bulan' => $bulan, 'tahun' => $tahun],
        ];
    }

    public static function isEditable(int $bulan, int $tahun): bool
    {
        $range = self::editableRange();
        $value = $tahun * 12 + $bulan;

        return $value >= $range['min']['tahun'] * 12 + $range['min']['bulan']
            && $value <= $range['max']['tahun'] * 12 + $range['max']['bulan'];
    }

    /**
     * Daftar periode yang boleh diisi/diubah saat ini, terbaru lebih dulu.
     *
     * @return list<array{bulan: int, tahun: int}>
     */
    public static function editablePeriods(): array
    {
        $range = self::editableRange();
        $min = $range['min']['tahun'] * 12 + $range['min']['bulan'];
        $max = $range['max']['tahun'] * 12 + $range['max']['bulan'];

        $periods = [];
        for ($value = $max; $value >= $min; $value--) {
            $tahun = intdiv($value - 1, 12);
            $periods[] = ['bulan' => $value - $tahun * 12, 'tahun' => $tahun];
        }

        return $periods;
    }
}
