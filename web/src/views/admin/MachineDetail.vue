<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { api, type Machine, type TicketRow } from '@/api'
import { meta } from '@/store'
import { thaiDateTime } from '@/format'
import { machineUrl, qrDataUrl } from '@/qr'
import StatusBadge from '@/components/StatusBadge.vue'
import Modal from '@/components/Modal.vue'
import MachineForm from '@/components/MachineForm.vue'

const props = defineProps<{ id: number }>()
const router = useRouter()
const m = ref<(Machine & { tickets: TicketRow[] }) | null>(null)
const qr = ref('')
const editing = ref(false)
const error = ref('')

async function load() {
  try {
    m.value = await api.get<Machine & { tickets: TicketRow[] }>(`/admin/machines/${props.id}`)
    qr.value = await qrDataUrl(machineUrl(m.value.machine_code), 240)
  } catch (e) {
    error.value = (e as Error).message
  }
}
watch(() => props.id, load, { immediate: true })

async function remove() {
  if (!m.value || !confirm(`ลบเครื่องจักร ${m.value.machine_code}?`)) return
  try {
    await api.del(`/admin/machines/${props.id}`)
    router.replace('/admin/machines')
  } catch (e) {
    alert((e as Error).message)
  }
}
function printQr() {
  window.open(router.resolve({ name: 'machine-qr', query: { ids: String(props.id) } }).href, '_blank')
}
</script>

<template>
  <div v-if="error" class="rounded-xl bg-red-50 p-4 text-red-700">{{ error }}</div>
  <div v-else-if="m" class="space-y-5">
    <RouterLink to="/admin/machines" class="text-sm text-slate-500 hover:text-slate-700">← ทะเบียนเครื่องจักร</RouterLink>
    <div class="card flex flex-wrap gap-6 p-5">
      <img v-if="qr" :src="qr" alt="QR Code" class="size-36 rounded-lg border border-slate-200" />
      <div class="min-w-0 flex-1">
        <div class="font-mono text-sm font-semibold text-brand-800">{{ m.machine_code }}</div>
        <h1 class="text-2xl font-bold">{{ m.name }} <span v-if="!m.is_active" class="text-base font-normal text-slate-500">(เลิกใช้งาน)</span></h1>
        <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-3">
          <div><dt class="text-slate-500">สถานที่ตั้ง</dt><dd>{{ m.location || '-' }}</dd></div>
          <div><dt class="text-slate-500">หน่วยงาน</dt><dd>{{ m.department || '-' }}</dd></div>
          <div><dt class="text-slate-500">ผู้รับผิดชอบ</dt><dd>{{ m.responsible_name || '-' }}</dd></div>
          <div><dt class="text-slate-500">ยี่ห้อ / รุ่น</dt><dd>{{ m.brand_model || '-' }}</dd></div>
          <div><dt class="text-slate-500">Serial No.</dt><dd>{{ m.serial_no || '-' }}</dd></div>
          <div v-if="m.notes" class="sm:col-span-3"><dt class="text-slate-500">หมายเหตุ</dt><dd class="whitespace-pre-wrap">{{ m.notes }}</dd></div>
        </dl>
      </div>
      <div class="flex flex-col gap-2">
        <button class="btn-secondary" @click="editing = true">แก้ไข</button>
        <button class="btn-secondary" @click="printQr">พิมพ์ QR</button>
        <button v-if="!m.tickets.length" class="btn-secondary text-red-600" @click="remove">ลบ</button>
      </div>
    </div>

    <div class="card overflow-x-auto">
      <h2 class="border-b border-slate-100 px-5 py-3 font-semibold">ประวัติแจ้งซ่อม ({{ m.tickets.length }})</h2>
      <table class="table">
        <thead><tr><th>เลขที่</th><th>ประเภท</th><th>อาการ</th><th>ผู้แจ้ง</th><th>แจ้งเมื่อ</th><th>ซ่อมเสร็จ</th><th>สถานะ</th></tr></thead>
        <tbody>
          <tr v-for="t in m.tickets" :key="t.id" class="cursor-pointer" @click="router.push(`/admin/tickets/${t.id}`)">
            <td class="font-mono font-semibold text-brand-800">{{ t.ticket_no }}</td>
            <td>{{ meta?.work_types[t.work_type] }}</td>
            <td class="max-w-xs"><div class="line-clamp-2">{{ t.symptom }}</div></td>
            <td>{{ t.requester_name }}</td>
            <td class="text-sm whitespace-nowrap">{{ thaiDateTime(t.created_at) }}</td>
            <td class="text-sm whitespace-nowrap">{{ thaiDateTime(t.repair_finished_at) }}</td>
            <td><StatusBadge :status="t.status" /></td>
          </tr>
          <tr v-if="!m.tickets.length"><td colspan="7" class="py-8 text-center text-slate-500">ยังไม่มีประวัติแจ้งซ่อม</td></tr>
        </tbody>
      </table>
    </div>

    <Modal v-if="editing" :title="`แก้ไข ${m.machine_code}`" wide @close="editing = false">
      <MachineForm :machine="m" @saved="editing = false; load()" @cancel="editing = false" />
    </Modal>
  </div>
  <div v-else class="text-slate-500">กำลังโหลด…</div>
</template>
