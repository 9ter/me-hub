<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api, type Dashboard, type Status } from '@/api'
import { meta } from '@/store'
import { minutesLabel, thaiDateTime, thaiMonthLabel } from '@/format'
import StatusBadge from '@/components/StatusBadge.vue'

const d = ref<Dashboard | null>(null)
const error = ref('')
onMounted(async () => {
  try {
    d.value = await api.get<Dashboard>('/admin/dashboard')
  } catch (e) {
    error.value = (e as Error).message
  }
})

const statusOrder: Status[] = ['new', 'approved', 'in_progress', 'waiting', 'repaired', 'closed', 'rejected', 'cancelled']
const maxMonth = computed(() => Math.max(1, ...(d.value?.by_month.map((m) => m.c) ?? [])))
const maxMachine = computed(() => Math.max(1, ...(d.value?.top_machines.map((m) => m.c) ?? [])))
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-2xl font-bold">ภาพรวม</h1>
      <div class="flex gap-2">
        <RouterLink to="/admin/print/blank" class="btn-secondary">พิมพ์ฟอร์มเปล่า</RouterLink>
        <RouterLink to="/admin/tickets/new" class="btn-primary">+ บันทึกใบแจ้งซ่อม</RouterLink>
      </div>
    </div>
    <div v-if="error" class="rounded-xl bg-red-50 p-4 text-red-700">{{ error }}</div>
    <template v-if="d">
      <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <RouterLink to="/admin/tickets?status=new" class="card p-4 hover:border-brand-300">
          <div class="text-sm text-slate-500">รออนุมัติ</div>
          <div class="text-3xl font-bold text-amber-600">{{ d.counts.new }}</div>
        </RouterLink>
        <RouterLink to="/admin/tickets?status=open" class="card p-4 hover:border-brand-300">
          <div class="text-sm text-slate-500">งานค้างทั้งหมด</div>
          <div class="text-3xl font-bold">{{ d.open }}</div>
          <div v-if="d.urgent_open" class="text-xs font-semibold text-red-600">ด่วน {{ d.urgent_open }}</div>
        </RouterLink>
        <RouterLink to="/admin/tickets?status=repaired" class="card p-4 hover:border-brand-300">
          <div class="text-sm text-slate-500">รอตรวจรับ</div>
          <div class="text-3xl font-bold text-teal-600">{{ d.counts.repaired }}</div>
        </RouterLink>
        <div class="card p-4">
          <div class="text-sm text-slate-500">แจ้งเดือนนี้ / ปิดงาน</div>
          <div class="text-3xl font-bold">{{ d.this_month }} <span class="text-lg text-emerald-600">/ {{ d.closed_this_month }}</span></div>
        </div>
        <div class="card col-span-2 p-4 lg:col-span-1">
          <div class="text-sm text-slate-500">เวลาซ่อมเฉลี่ย (90 วัน)</div>
          <div class="text-xl font-bold">{{ minutesLabel(d.avg_repair_minutes) }}</div>
        </div>
      </div>

      <div class="grid gap-6 lg:grid-cols-3">
        <div class="card overflow-hidden lg:col-span-2">
          <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
            <h2 class="font-semibold">งานที่ยังไม่ปิด</h2>
            <RouterLink to="/admin/tickets?status=open" class="text-sm text-brand-700">ดูทั้งหมด →</RouterLink>
          </div>
          <div v-if="!d.recent_open.length" class="p-6 text-center text-slate-500">ไม่มีงานค้าง</div>
          <RouterLink v-for="t in d.recent_open" :key="t.id" :to="`/admin/tickets/${t.id}`" class="flex items-start justify-between gap-3 border-b border-slate-50 px-5 py-3 hover:bg-slate-50">
            <div class="min-w-0">
              <div class="flex items-center gap-2">
                <span class="font-mono text-sm font-semibold text-brand-800">{{ t.ticket_no }}</span>
                <span v-if="t.priority === 'urgent'" class="rounded bg-red-600 px-1.5 text-xs text-white">ด่วน</span>
              </div>
              <div class="truncate text-sm">{{ t.machine_name }} — {{ t.symptom }}</div>
              <div class="text-xs text-slate-400">{{ t.requester_name }} · {{ thaiDateTime(t.created_at) }}</div>
            </div>
            <StatusBadge :status="t.status" />
          </RouterLink>
        </div>

        <div class="space-y-6">
          <div class="card p-5">
            <h2 class="mb-3 font-semibold">สถานะทั้งหมด</h2>
            <RouterLink v-for="s in statusOrder" :key="s" :to="`/admin/tickets?status=${s}`" class="flex items-center justify-between py-1.5 text-sm hover:text-brand-700">
              <span>{{ meta?.statuses[s] }}</span><b>{{ d.counts[s] }}</b>
            </RouterLink>
          </div>
          <div class="card p-5">
            <h2 class="mb-3 font-semibold">เครื่องจักรที่แจ้งซ่อมบ่อย (90 วัน)</h2>
            <div v-if="!d.top_machines.length" class="text-sm text-slate-500">ยังไม่มีข้อมูล</div>
            <div v-for="m in d.top_machines" :key="m.machine_code + m.machine_name" class="mb-2 text-sm">
              <div class="flex justify-between gap-2"><span class="truncate">{{ m.machine_code ? m.machine_code + ' · ' : '' }}{{ m.machine_name }}</span><b>{{ m.c }}</b></div>
              <div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-brand-500" :style="{ width: (m.c / maxMachine) * 100 + '%' }"></div></div>
            </div>
          </div>
        </div>
      </div>

      <div class="card p-5">
        <h2 class="mb-4 font-semibold">จำนวนใบแจ้งซ่อมรายเดือน (12 เดือน)</h2>
        <div class="flex h-40 items-end gap-2">
          <div v-for="m in d.by_month" :key="m.ym" class="flex flex-1 flex-col items-center gap-1">
            <span class="text-xs font-semibold">{{ m.c }}</span>
            <div class="w-full max-w-10 rounded-t bg-brand-500" :style="{ height: (m.c / maxMonth) * 110 + 'px' }"></div>
            <span class="text-[11px] whitespace-nowrap text-slate-500">{{ thaiMonthLabel(m.ym) }}</span>
          </div>
          <div v-if="!d.by_month.length" class="m-auto text-sm text-slate-500">ยังไม่มีข้อมูล</div>
        </div>
      </div>
    </template>
  </div>
</template>
