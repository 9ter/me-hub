<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, type MachineLite, type Status } from '@/api'
import { thaiDateTime } from '@/format'
import StatusBadge from '@/components/StatusBadge.vue'

/** หน้าที่เปิดจาก QR บนเครื่องจักร */
const props = defineProps<{ code: string }>()
type PublicMachine = MachineLite & { open_tickets: { ticket_no: string; status: Status; symptom: string; created_at: string }[] }
const machine = ref<PublicMachine | null>(null)
const error = ref('')

onMounted(async () => {
  try {
    machine.value = await api.get<PublicMachine>(`/machines/${encodeURIComponent(props.code)}`)
  } catch (e) {
    error.value = (e as Error).message
  }
})
</script>

<template>
  <div class="space-y-5">
    <div v-if="error" class="card p-6 text-center">
      <p class="text-red-700">{{ error }}</p>
      <RouterLink :to="{ name: 'request', query: { machine: code } }" class="btn-primary mt-4">แจ้งซ่อมโดยกรอกเอง</RouterLink>
    </div>
    <template v-else-if="machine">
      <div class="card p-5">
        <div class="font-mono text-sm font-semibold text-brand-800">{{ machine.machine_code }}</div>
        <h1 class="text-xl font-bold">{{ machine.name }}</h1>
        <div class="mt-1 text-sm text-slate-500">{{ [machine.location, machine.department].filter(Boolean).join(' · ') }}</div>
        <RouterLink :to="{ name: 'request', query: { machine: machine.machine_code } }" class="btn-primary mt-5 w-full sm:w-auto">แจ้งซ่อมเครื่องนี้</RouterLink>
      </div>
      <div v-if="machine.open_tickets.length" class="card p-5">
        <h2 class="section-title">ใบแจ้งซ่อมที่ยังไม่ปิดงาน</h2>
        <p class="mb-3 text-sm text-amber-700">ถ้าเป็นอาการเดียวกัน ไม่ต้องแจ้งซ้ำ — กดดูสถานะได้</p>
        <RouterLink v-for="t in machine.open_tickets" :key="t.ticket_no" :to="{ name: 'track', params: { no: t.ticket_no } }" class="flex items-start justify-between gap-3 border-t border-slate-100 py-3 hover:bg-slate-50">
          <div>
            <div class="font-mono text-sm font-semibold">{{ t.ticket_no }}</div>
            <div class="text-sm text-slate-600">{{ t.symptom }}</div>
            <div class="text-xs text-slate-400">{{ thaiDateTime(t.created_at) }}</div>
          </div>
          <StatusBadge :status="t.status" />
        </RouterLink>
      </div>
    </template>
    <div v-else class="text-slate-500">กำลังโหลด…</div>
  </div>
</template>
