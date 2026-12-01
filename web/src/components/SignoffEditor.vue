<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { api, type Employee, type SignoffRole, type SignRequest, type Signoff, type Ticket } from '@/api'
import { auth } from '@/store'
import { thaiDateTime } from '@/format'
import EmployeePicker from './EmployeePicker.vue'
import SignaturePad from './SignaturePad.vue'
import { useTrimmedSignature } from '@/signature'

/**
 * ช่องลงนาม 1 ช่อง
 * - ยังไม่ลงนาม: เลือกพนักงาน → ส่งอีเมลขอลายเซ็น หรือ “เซ็นที่หน้านี้” (admin วาด / ใช้ลายเซ็นบัญชีตัวเอง)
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

const signatureImg = useTrimmedSignature(() => props.current?.signature)
const signed = computed(() => (props.signedWhenSignature ? !!props.current?.signature : !!props.current?.name))
watch(() => [props.suggest, props.employees.length] as const, () => {
  if (employeeId.value || !props.suggest) return
  const name = props.suggest.trim()
  employeeId.value = props.employees.find((e) => e.email && e.full_name.trim() === name)?.id ?? null
}, { immediate: true })

const methodLabel = computed(() => ({
  email: 'ลงนามผ่านอีเมล',
  admin: 'เซ็นที่หน้าเว็บ',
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

// ---------- เซ็นที่หน้านี้ ----------
const selfOpen = ref(false)
const accountSignature = ref<string | null>(null)
const self = reactive({ use_account_signature: false, signature_data: '', save_to_profile: false })
async function openSelf() {
  if (props.pending && !confirm(`ยกเลิกคำขอที่ส่งถึง ${props.pending.signer_name} แล้วเซ็นเองแทน?`)) return
  error.value = ''
  try {
    accountSignature.value = (await api.get<{ signature_data: string | null }>('/auth/profile')).signature_data
  } catch {
    accountSignature.value = null
  }
  Object.assign(self, { use_account_signature: !!accountSignature.value, signature_data: '', save_to_profile: !accountSignature.value })
  selfOpen.value = true
}
watch(() => self.signature_data, (v) => v && (error.value = ''))
async function signSelf() {
  if (!self.use_account_signature && !self.signature_data) {
    error.value = 'กรุณาวาดลายเซ็นในช่อง'
    return
  }
  await run('self', () => api.post<Ticket>(`${base.value}/self`, {
    use_account_signature: self.use_account_signature,
    signature_data: self.use_account_signature ? null : self.signature_data,
    save_to_profile: self.save_to_profile,
  }))
  if (!error.value) selfOpen.value = false
}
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
      <img v-if="signatureImg" :src="signatureImg" alt="ลายเซ็น" class="h-12 max-w-36 rounded border border-slate-200 bg-paper object-contain p-1" />
      <div class="min-w-36 flex-1 text-sm">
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
        <button v-if="allowSelf && !selfOpen" type="button" class="btn-secondary btn-sm" :disabled="!!busy" @click="openSelf">✍ เซ็นที่หน้านี้</button>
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
      <div v-if="allowSelf && !selfOpen" class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
        หรือ <button type="button" class="btn-secondary btn-sm" :disabled="!!busy" @click="openSelf">✍ เซ็นที่หน้านี้ ({{ auth.admin?.display_name }})</button>
      </div>
    </div>

    <!-- เซ็นที่หน้านี้ -->
    <div v-if="selfOpen && !signed" class="mt-3 space-y-2 rounded-lg border border-brand-200 bg-surface p-3">
      <div class="text-sm font-medium">เซ็นในนาม {{ auth.admin?.display_name }}</div>
      <div v-if="accountSignature" class="grid gap-2 sm:grid-cols-2">
        <label class="choice items-center"><input v-model="self.use_account_signature" type="radio" :value="true" />
          <span>ใช้ลายเซ็นของบัญชีฉัน<img :src="accountSignature" alt="ลายเซ็นของบัญชี" class="mt-1 h-10 rounded border border-slate-200 bg-paper" /></span></label>
        <label class="choice items-center"><input v-model="self.use_account_signature" type="radio" :value="false" />วาดลายเซ็นใหม่</label>
      </div>
      <template v-if="!self.use_account_signature">
        <SignaturePad v-model="self.signature_data" class="max-w-xl" />
        <label class="flex items-center gap-2 text-xs"><input v-model="self.save_to_profile" type="checkbox" class="size-4 accent-brand-700" />บันทึกเป็นลายเซ็นของบัญชีฉัน (ใช้ครั้งต่อไปได้เลย)</label>
      </template>
      <div class="flex justify-end gap-2">
        <button type="button" class="btn-ghost btn-sm" :disabled="!!busy" @click="selfOpen = false">ยกเลิก</button>
        <button type="button" class="btn-primary btn-sm" :disabled="!!busy" @click="signSelf">{{ busy === 'self' ? 'กำลังบันทึก…' : 'ยืนยันลงนาม' }}</button>
      </div>
    </div>

    <p v-if="error" class="mt-2 text-xs text-red-600">{{ error }}</p>
  </div>
</template>
