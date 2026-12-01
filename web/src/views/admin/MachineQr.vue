<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, type Machine } from '@/api'
import { loadMeta } from '@/store'
import { machineUrl, qrDataUrl } from '@/qr'
import logo from '@/assets/mehub-logo.png'

/** พิมพ์สติกเกอร์ QR ติดเครื่องจักร (A4 แบ่ง 3 คอลัมน์) */
const route = useRoute()
const items = ref<(Machine & { qr: string })[]>([])
const loading = ref(true)
const error = ref('')
const str = (v: unknown) => (typeof v === 'string' ? v : '')

onMounted(async () => {
  try {
    await loadMeta()
    const ids = str(route.query.ids).split(',').map(Number).filter(Boolean)
    const res = await api.get<{ data: Machine[] }>('/admin/machines', ids.length ? { all: 1 } : { all: 1, q: str(route.query.q), active: str(route.query.active) })
    const rows = ids.length ? res.data.filter((m) => ids.includes(m.id)) : res.data
    items.value = await Promise.all(rows.map(async (m) => ({ ...m, qr: await qrDataUrl(machineUrl(m.machine_code), 300) })))
    loading.value = false
    await nextTick()
    if (items.value.length) {
      setTimeout(() => window.print(), 300)
      window.addEventListener('afterprint', () => window.close(), { once: true })
    }
  } catch (e) {
    error.value = (e as Error).message
    loading.value = false
  }
})
const print = () => window.print()
</script>

<template>
  <div class="min-h-dvh bg-slate-200 py-6 print:bg-paper print:py-0">
    <div class="no-print mx-auto mb-4 flex max-w-[210mm] items-center justify-between px-2">
      <span class="text-sm text-slate-600">{{ items.length }} สติกเกอร์ · A4 แนวตั้ง</span>
      <button class="btn-primary" :disabled="!items.length" @click="print">พิมพ์</button>
    </div>
    <div v-if="loading" class="text-center text-slate-500">กำลังสร้าง QR…</div>
    <div v-else-if="error" class="mx-auto max-w-md rounded-xl bg-red-50 p-4 text-red-700">{{ error }}</div>
    <div v-else-if="!items.length" class="text-center text-slate-500">ไม่มีเครื่องจักรที่เลือก</div>
    <div v-else class="sheet mx-auto bg-paper shadow-lg print:shadow-none">
      <div v-for="m in items" :key="m.id" class="sticker">
        <div class="flex items-center justify-between">
          <img :src="logo" alt="" class="h-6 w-auto" />
          <span class="text-[10px] font-semibold text-brand-800">สแกนเพื่อแจ้งซ่อม</span>
        </div>
        <img :src="m.qr" alt="" class="mx-auto my-1 size-[38mm]" />
        <div class="text-center font-mono text-sm font-bold">{{ m.machine_code }}</div>
        <div class="truncate text-center text-[11px]">{{ m.name }}</div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.sheet {
  width: 210mm;
  padding: 8mm;
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 4mm;
  box-sizing: border-box;
}
.sticker {
  border: 1px dashed #94a3b8;
  border-radius: 3mm;
  padding: 3mm;
  break-inside: avoid;
  overflow: hidden;
}
@media print {
  .sheet {
    width: auto;
    padding: 0;
  }
}
</style>
