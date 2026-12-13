<script setup lang="ts">
import { computed } from 'vue'
import { formatPeriode, periodePengisian } from '../lib/periode'

const props = defineProps<{
  modelValue: { bulan: number; tahun: number }
  monthsBack?: number
}>()

const emit = defineEmits<{
  'update:modelValue': [value: { bulan: number; tahun: number }]
}>()

// Data aplikasi resmi dimulai September 2026 (data sebelumnya adalah data
// uji/dummy dan sudah dihapus) — filter bulan tidak pernah mundur dari sini.
const DATA_START_BULAN = 9
const DATA_START_TAHUN = 2026
const DATA_START_INDEX = DATA_START_TAHUN * 12 + DATA_START_BULAN

const options = computed(() => {
  const count = props.monthsBack ?? 12
  const anchor = periodePengisian()
  const list: { key: string; bulan: number; tahun: number; label: string }[] = []

  for (let i = 0; i < count; i++) {
    // anchor.bulan bernilai 1-12; kurangi 1 agar cocok dengan argumen month (0-11).
    const d = new Date(anchor.tahun, anchor.bulan - 1 - i, 1)
    const bulan = d.getMonth() + 1
    const tahun = d.getFullYear()
    if (tahun * 12 + bulan < DATA_START_INDEX) break
    const label = i === 0 ? `(Bulan Lalu) ${formatPeriode(bulan, tahun)}` : formatPeriode(bulan, tahun)
    list.push({ key: `${tahun}-${bulan}`, bulan, tahun, label })
  }

  return list
})

function onChange(event: Event) {
  const [tahun, bulan] = (event.target as HTMLSelectElement).value.split('-').map(Number)
  emit('update:modelValue', { bulan, tahun })
}
</script>

<template>
  <select
    :value="`${modelValue.tahun}-${modelValue.bulan}`"
    class="text-sm font-medium border border-gray-300 rounded-lg px-3 py-2.5 bg-white focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-brand-500"
    @change="onChange"
  >
    <option v-for="opt in options" :key="opt.key" :value="opt.key">{{ opt.label }}</option>
  </select>
</template>
