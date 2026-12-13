<?php

namespace App\Support;

use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class Periode
{
    /**
     * Zona waktu acuan perhitungan periode (WIB). Dipakai agar batas bulan
     * tidak meleset walau server/DB berjalan di UTC.
     */
    private const ZONA = 'Asia/Jakarta';

    public static function bulanSekarang(): int
    {
        return (int) now(self::ZONA)->format('n');
    }

    public static function tahunSekarang(): int
    {
        return (int) now(self::ZONA)->format('Y');
    }

    /**
     * Berapa bulan mundur periode yang boleh diisi (default 1 = bulan lalu).
     * Bisa diubah lewat PERIODE_OFFSET_BULAN tanpa menyentuh kode.
     */
    public static function offsetBulan(): int
    {
        return max(0, (int) config('periode.offset_bulan', 1));
    }

    /**
     * Bulan yang sedang menjadi target pengisian (default: bulan lalu).
     */
    public static function bulanPengisian(): int
    {
        return (int) now(self::ZONA)->startOfMonth()->subMonths(self::offsetBulan())->format('n');
    }

    public static function tahunPengisian(): int
    {
        return (int) now(self::ZONA)->startOfMonth()->subMonths(self::offsetBulan())->format('Y');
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
     * Rentang periode yang boleh diisi/diubah. Saat ini tunggal: bulan lalu
     * (lihat offsetBulan()), karena Puskesmas mengisi data setelah bulan
     * berjalan selesai.
     *
     * @return array{min: array{bulan: int, tahun: int}, max: array{bulan: int, tahun: int}}
     */
    public static function editableRange(): array
    {
        $bulan = self::bulanPengisian();
        $tahun = self::tahunPengisian();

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
