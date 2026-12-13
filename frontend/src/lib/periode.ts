import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const BULAN = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
]

const BULAN_SINGKAT = [
  'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
  'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
]

export function formatPeriode(bulan: number, tahun: number): string {
  return `${BULAN[bulan - 1]} ${tahun}`
}

export function formatPeriodeSingkat(bulan: number, tahun: number): string {
  return `${BULAN_SINGKAT[bulan - 1]} ${String(tahun).slice(2)}`
}

export function periodeKey(bulan: number, tahun: number): string {
  return `${tahun}-${String(bulan).padStart(2, '0')}`
}

/**
 * Offset periode pengisian (harus sama dengan PERIODE_OFFSET_BULAN di backend).
 * 1 = bulan lalu (default alur klien), 0 = bulan berjalan.
 */
export const PERIODE_OFFSET_BULAN = 1

export function periodePengisian(base: Date = new Date()): { bulan: number; tahun: number } {
  const d = new Date(base.getFullYear(), base.getMonth() - PERIODE_OFFSET_BULAN, 1)
  return { bulan: d.getMonth() + 1, tahun: d.getFullYear() }
}

/**
 * Periode (bulan/tahun) yang disinkronkan ke query string URL (?bulan=&tahun=),
 * supaya filter periode tetap "nempel" saat pindah halaman (Dashboard <-> Daftar
 * Puskesmas <-> Rekap) dan tahan di-refresh/di-share sebagai link.
 */
export function useQueryPeriode() {
  const route = useRoute()
  const router = useRouter()
  const def = periodePengisian()

  return computed({
    get: () => ({
      bulan: Number(route.query.bulan) || def.bulan,
      tahun: Number(route.query.tahun) || def.tahun,
    }),
    set: (value: { bulan: number; tahun: number }) => {
      router.replace({ query: { ...route.query, bulan: String(value.bulan), tahun: String(value.tahun) } })
    },
  })
}
