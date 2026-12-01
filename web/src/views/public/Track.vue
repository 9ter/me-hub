<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api, type PublicTicket } from '@/api'
import { meta } from '@/store'
import { thaiDateTime } from '@/format'
import StatusBadge from '@/components/StatusBadge.vue'

const props = defineProps<{ no?: string }>()
const router = useRouter()
const input = ref(props.no ?? '')
const ticket = ref<PublicTicket | null>(null)
const error = ref('')
const loading = ref(false)

async function load(no?: string) {
  ticket.value = null
  error.value = ''
  if (!no) return
  loading.value = true
  try {
    ticket.value = await api.get<PublicTicket>(`/track/${encodeURIComponent(no)}`)
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    loading.value = false
  }
}
watch(() => props.no, (no) => { input.value = no ?? ''; load(no) }, { immediate: true })

function search() {
  const no = input.value.trim().toUpperCase()
  if (no) router.push({ name: 'track', params: { no } })
}
</script>

<template>
  <div class="space-y-5">
    <h1 class="text-xl font-bold">ติดตามสถานะใบแจ้งซ่อม</h1>
    <form class="flex gap-2" @submit.prevent="search">
      <input v-model="input" class="input font-mono uppercase" placeholder="ME-6912-0001" aria-label="เลขที่ใบแจ้งซ่อม" />
      <button class="btn-primary shrink-0">ค้นหา</button>
    </form>
    <div v-if="loading" class="text-slate-500">กำลังโหลด…</div>
    <div v-else-if="error" class="rounded-xl bg-red-50 px-4 py-3 text-red-700">{{ error }}</div>
    <div v-else-if="ticket" class="card p-5">
      <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
          <div class="font-mono text-lg font-bold text-brand-800">{{ ticket.ticket_no }}</div>
          <div class="text-sm text-slate-500">{{ meta?.work_types[ticket.work_type] }} · แจ้งเมื่อ {{ thaiDateTime(ticket.created_at) }}</div>
        </div>
        <StatusBadge :status="ticket.status" />
      </div>
      <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="text-slate-500">เครื่องจักร</dt><dd class="font-medium">{{ ticket.machine_name }} <span v-if="ticket.machine_code" class="font-mono text-slate-500">({{ ticket.machine_code }})</span></dd></div>
        <div><dt class="text-slate-500">สถานที่ตั้ง</dt><dd>{{ ticket.location || '-' }}</dd></div>
        <div><dt class="text-slate-500">เริ่มซ่อม</dt><dd>{{ thaiDateTime(ticket.repair_started_at) }}</dd></div>
        <div><dt class="text-slate-500">ซ่อมเสร็จ</dt><dd>{{ thaiDateTime(ticket.repair_finished_at) }}</dd></div>
      </dl>
      <h2 class="mt-6 mb-3 text-sm font-semibold text-slate-600">ความคืบหน้า</h2>
      <ol class="relative ml-2 border-l-2 border-slate-200">
        <li v-for="(l, i) in ticket.timeline" :key="i" class="mb-3 ml-4">
          <span class="absolute -left-[7px] mt-1.5 size-3 rounded-full" :class="i === ticket.timeline.length - 1 ? 'bg-brand-600' : 'bg-slate-300'"></span>
          <div class="text-sm font-medium">{{ meta?.statuses[l.to_status] ?? l.to_status }}</div>
          <div class="text-xs text-slate-500">{{ thaiDateTime(l.created_at) }}</div>
        </li>
      </ol>
    </div>
  </div>
</template>
