<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { api, type Employee, type SignoffRole, type SignRequest, type Signoff, type Ticket } from '@/api'
import { auth } from '@/store'
import { thaiDateTime } from '@/format'
import EmployeePicker from './EmployeePicker.vue'

/**
 * ช่องลงนาม 1 ช่อง
 * - ยังไม่ลงนาม: เลือกพนักงาน → ส่งอีเมลขอลายเซ็น หรือ “ลงนามโดยฉัน”
 * - รอลงนาม: แสดงผู้ที่ส่งไป + ส่งอีกครั้ง / ยกเลิก
 * - ลงนามแล้ว: ชื่อ ลายเซ็น เวลา + ล้าง
 * ทุกปุ่มบันทึกทันที แล้วส่งใบแจ้งซ่อมล่าสุดออกไปทาง updated
 */
const props = withDefaults(defineProps<{
  ticketId: number
  role: SignoffRole
  label: string
  current?: Signoff | null
  pending?: SignRequest | null
  employees: Employee[]
  allowSelf?: boolean
  /** ชื่อที่ควรเลือกไว้ก่อน (เช่น ผู้แจ้ง) ถ้าตรงกับชื่อพนักงาน */
  suggest?: string | null
  /** ช่องผู้แจ้งมีชื่ออยู่แล้วตั้งแต่ส่งใบ — ถือว่าลงนามเมื่อมีรูปลายเซ็น */
  signedWhenSignature?: boolean
}>(), { allowSelf: true })
const emit = defineEmits<{ updated: [Ticket] }>()

const employeeId = ref<number | null>(null)
const busy = ref('')
const error = ref('')

const signed = computed(() => (props.signedWhenSignature ? !!props.current?.signature : !!props.current?.name))
watch(() => [props.suggest, props.employees.length] as const, () => {
  if (employeeId.value || !props.suggest) return
  const name = props.suggest.trim()
  employeeId.value = props.employees.find((e) => e.email && e.full_name.trim() === name)?.id ?? null
}, { immediate: true })

const methodLabel = computed(() => ({
  email: 'ลงนามผ่านอีเมล',
  admin: 'ลงนามโดยผู้ดูแลระบบ',
  drawn: 'ผู้แจ้งลงนามตอนส่งใบแจ้งซ่อม',
  name: 'บันทึกชื่อ (ไม่มีรูปลายเซ็น)',
})[props.current?.method ?? 'name'])

async function run(kind: string, fn: () => Promise<Ticket>, confirmText?: string) {
  if (confirmText && !confirm(confirmText)) return
  busy.value = kind
  error.value = ''
  try {
    emit('updated', await fn())
    if (kind === 'request') employeeId.value = null
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    busy.value = ''
  }
}
const base = computed(() => `/admin/tickets/${props.ticketId}/sign/${props.role}`)
const request = () => run('request', () => api.post<Ticket>(`${base.value}/request`, { employee_id: employeeId.value }))
const signSelf = () => run('self', () => api.post<Ticket>(`${base.value}/self`))
const clear = () => run('clear', () => api.del<Ticket>(base.value), `ล้างลายเซ็นช่อง “${props.label}”?`)
const resend = () => run('resend', () => api.post<Ticket>(`/admin/sign-requests/${props.pending!.id}/resend`))
const cancel = () => run('cancel', () => api.post<Ticket>(`/admin/sign-requests/${props.pending!.id}/cancel`), `ยกเลิกคำขอลายเซ็นที่ส่งถึง ${props.pending?.signer_name}?`)
</script>

<template>
  <div class="rounded-xl border p-3" :class="signed ? 'border-emerald-200 bg-emerald-50/40' : pending ? 'border-amber-200 bg-amber-50/40' : 'border-slate-200 bg-slate-50/60'">
    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
      <span class="text-sm font-semibold text-slate-700">{{ label }}</span>
      <span v-if="signed" class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">✓ ลงนามแล้ว</span>
      <span v-else-if="pending" class="rounded-full px-2 py-0.5 text-xs" :class="pending.mail_status === 'failed' || pending.expired ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800'">
        {{ pending.mail_status === 'failed' ? 'ส่งอีเมลไม่สำเร็จ' : pending.expired ? 'ลิงก์หมดอายุ' : 'รอลงนาม' }}
      </span>
    </div>

    <!-- ลงนามแล้ว -->
    <div v-if="signed" class="flex flex-wrap items-center gap-3">
      <img v-if="current?.signature" :src="current.signature" alt="ลายเซ็น" class="h-12 max-w-40 rounded border border-slate-200 bg-white object-contain" />
      <div class="min-w-0 flex-1 text-sm">
        <div class="font-medium">{{ current?.name }}</div>
        <div class="text-xs text-slate-500">{{ methodLabel }} · {{ thaiDateTime(current?.at) }}</div>
      </div>
      <button type="button" class="btn-ghost btn-sm text-red-600" :disabled="!!busy" @click="clear">ล้าง</button>
    </div>

    <!-- รอลงนาม -->
    <div v-else-if="pending" class="space-y-2 text-sm">
      <div>
        ส่งถึง <span class="font-medium">{{ pending.signer_name }}</span>
        <span class="text-slate-500">&lt;{{ pending.signer_email }}&gt;</span>
      </div>
      <div class="text-xs text-slate-500">
        <template v-if="pending.mail_status === 'sent'">ส่งเมื่อ {{ thaiDateTime(pending.mail_sent_at) }} · ลิงก์ใช้ได้ถึง {{ thaiDateTime(pending.expires_at) }}</template>
        <span v-else class="text-red-700">{{ pending.mail_error || 'ส่งอีเมลไม่สำเร็จ' }}</span>
      </div>
      <div class="flex flex-wrap gap-1">
        <button type="button" class="btn-secondary btn-sm" :disabled="!!busy" @click="resend">{{ busy === 'resend' ? 'กำลังส่ง…' : 'ส่งอีเมลอีกครั้ง' }}</button>
        <button type="button" class="btn-ghost btn-sm" :disabled="!!busy" @click="cancel">ยกเลิกคำขอ</button>
      </div>
    </div>

    <!-- ยังไม่ลงนาม -->
    <div v-else class="space-y-2">
      <div v-if="current?.name && signedWhenSignature" class="text-xs text-slate-500">{{ current.name }} — ยังไม่มีลายเซ็น</div>
      <div class="flex flex-wrap gap-2">
        <EmployeePicker v-model="employeeId" :employees="employees" />
        <button type="button" class="btn-primary btn-sm" :disabled="!employeeId || !!busy" @click="request">
          {{ busy === 'request' ? 'กำลังส่ง…' : '✉ ส่งอีเมลขอลายเซ็น' }}
        </button>
      </div>
      <div v-if="allowSelf" class="text-xs text-slate-500">
        หรือ <button type="button" class="text-brand-700 underline" :disabled="!!busy" @click="signSelf">ลงนามโดยฉัน ({{ auth.admin?.display_name }})</button>
        <span v-if="!auth.admin?.has_signature" class="text-amber-700"> — บัญชีคุณยังไม่ได้ตั้งลายเซ็น (ตั้งที่ “บัญชีของฉัน”)</span>
      </div>
    </div>

    <p v-if="error" class="mt-2 text-xs text-red-600">{{ error }}</p>
  </div>
</template>
