<script setup lang="ts">
import { computed } from 'vue'
import AttachmentField from './AttachmentField.vue'
import type { Attachment, ReusableInfo } from '../lib/attachments'

interface Item {
  id: number
  kategori_kode: string
  kategori: string
  nomor: number
  item_teks: string
  skala_kondisi: 'baik_buruk' | 'baik_rusak_ringan_rusak_berat'
}

export interface ObservationAnswer {
  ada?: 'ada' | 'tidak_ada'
  kondisi?: string | null
  keterangan?: string | null
}

const props = defineProps<{
  items: Item[]
  modelValue: Record<number, ObservationAnswer>
  attachments?: Record<number, Attachment[]>
  readonly?: boolean
  periode?: { bulan: number; tahun: number }
  reusable?: Record<number, ReusableInfo>
}>()

const emit = defineEmits<{
  'update:modelValue': [value: Record<number, ObservationAnswer>]
  'attachment-uploaded': [itemId: number, attachments: Attachment[]]
  'attachment-deleted': [itemId: number, attachmentId: number]
}>()

const kondisiOptions: Record<Item['skala_kondisi'], { value: string; label: string }[]> = {
  baik_buruk: [
    { value: 'baik', label: 'Baik' },
    { value: 'buruk', label: 'Buruk' },
  ],
  baik_rusak_ringan_rusak_berat: [
    { value: 'baik', label: 'Baik' },
    { value: 'rusak_ringan', label: 'Rusak Ringan' },
    { value: 'rusak_berat', label: 'Rusak Berat' },
  ],
}

const grouped = computed(() => {
  const map = new Map<string, { kategori: string; items: Item[] }>()
  for (const item of props.items) {
    if (!map.has(item.kategori_kode)) {
      map.set(item.kategori_kode, { kategori: item.kategori, items: [] })
    }
    map.get(item.kategori_kode)!.items.push(item)
  }
  return [...map.entries()].sort(([a], [b]) => a.localeCompare(b))
})

function patch(itemId: number, patch: ObservationAnswer) {
  if (props.readonly) return
  const current = props.modelValue[itemId] ?? {}
  emit('update:modelValue', { ...props.modelValue, [itemId]: { ...current, ...patch } })
}

function setAda(item: Item, ada: 'ada' | 'tidak_ada') {
  patch(item.id, { ada })
}
</script>

<template>
  <div class="space-y-5">
    <section v-for="[kode, group] in grouped" :key="kode" class="bg-white rounded-xl border border-gray-200 overflow-hidden">
      <h2 class="px-4 py-3 border-b border-gray-200 bg-brand-50 font-semibold text-sm text-brand-800">
        {{ kode }}. {{ group.kategori }}
      </h2>
      <ul class="divide-y divide-gray-100">
        <li v-for="item in group.items" :key="item.id" class="px-4 py-3.5 space-y-2.5">
          <p class="text-[15px] text-gray-700">{{ item.nomor }}. {{ item.item_teks }}</p>

          <div class="flex flex-wrap items-center gap-2">
            <button
              type="button"
              :disabled="readonly"
              class="px-4 py-2 text-sm font-medium rounded-lg border transition"
              :class="modelValue[item.id]?.ada === 'ada'
                ? 'bg-green-600 text-white border-green-600'
                : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
              @click="setAda(item, 'ada')"
            >
              Ada
            </button>
            <button
              type="button"
              :disabled="readonly"
              class="px-4 py-2 text-sm font-medium rounded-lg border transition"
              :class="modelValue[item.id]?.ada === 'tidak_ada'
                ? 'bg-red-600 text-white border-red-600'
                : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
              @click="setAda(item, 'tidak_ada')"
            >
              Tidak Ada
            </button>

            <select
              v-if="modelValue[item.id]?.ada === 'ada'"
              class="ml-2 text-sm border border-gray-300 rounded-lg px-2.5 py-2 disabled:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-brand-500"
              :disabled="readonly"
              :value="modelValue[item.id]?.kondisi ?? ''"
              @change="patch(item.id, { kondisi: ($event.target as HTMLSelectElement).value || null })"
            >
              <option value="" disabled>Kondisi...</option>
              <option v-for="opt in kondisiOptions[item.skala_kondisi]" :key="opt.value" :value="opt.value">
                {{ opt.label }}
              </option>
            </select>

            <input
              type="text"
              placeholder="Keterangan/temuan (opsional)"
              class="flex-1 min-w-[160px] text-sm border border-gray-300 rounded-lg px-2.5 py-2 disabled:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-brand-500"
              :disabled="readonly"
              :value="modelValue[item.id]?.keterangan ?? ''"
              @input="patch(item.id, { keterangan: ($event.target as HTMLInputElement).value })"
            />
          </div>

          <AttachmentField
            kind="observation"
            :item-id="item.id"
            :attachments="attachments?.[item.id] ?? []"
            :readonly="readonly"
            :periode="periode"
            :reusable="reusable?.[item.id]"
            @uploaded="(id, a) => emit('attachment-uploaded', id, a)"
            @deleted="(id, a) => emit('attachment-deleted', id, a)"
          />
        </li>
      </ul>
    </section>
  </div>
</template>
