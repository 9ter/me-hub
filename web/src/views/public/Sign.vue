<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { api, ApiError, type SignView } from '@/api'
import { thaiDateTime } from '@/format'
import SignaturePad from '@/components/SignaturePad.vue'

/** หน้าลงนามจากลิงก์ในอีเมล: /sign#<token> — token อยู่หลัง # จึงไม่ถูกส่งไปกับ URL / access log */
const token = ref('')
const view = ref<SignView | null>(null)
const loading = ref(true)
const error = ref('')
const message = ref('')
const errors = ref<Record<string, string>>({})
const sending = ref(false)
const done = ref<{ ticket_no: string; role_label: string; decision: 'approved' | 'rejected' | null } | null>(null)

const form = reactive({
  use_saved_signature: false,
  signature_data: '',
  remember_signature: true,
  decision: '' as '' | 'approved' | 'rejected',
  decision_note: '',
  consent: false,
})

onMounted(async () => {
  token.value = location.hash.replace(/^#/, '')
  // เอา token ออกจากแถบที่อยู่ (กันติดไปกับการแชร์หน้าจอ / ประวัติ)
  if (token.value) history.replaceState(history.state, '', location.pathname)
  try {
    if (!/^[a-f0-9]{64}$/.test(token.value)) throw new ApiError('ลิงก์ไม่ถูกต้อง กรุณาเปิดจากอีเมลอีกครั้ง', 404)
    view.value = await api.post<SignView>('/sign/view', { token: token.value })
    form.use_saved_signature = !!view.value.saved_signature
    if (view.value.ticket.approval) form.decision = view.value.ticket.approval
    form.decision_note = view.value.ticket.approval_note ?? ''
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    loading.value = false
  }
})

const tk = computed(() => view.value?.ticket)
const role = computed(() => view.value?.role)
const showCause = computed(() => ['assigner', 'repairer', 'owner', 'inspector'].includes(role.value ?? ''))
const showFix = computed(() => ['repairer', 'owner', 'inspector'].includes(role.value ?? ''))
const showInspection = computed(() => ['owner', 'inspector'].includes(role.value ?? ''))

async function submit() {
  errors.value = {}
  message.value = ''
  if (view.value?.needs_decision && !form.decision) {
    message.value = 'กรุณาเลือก อนุมัติ หรือ ไม่อนุมัติ'
    return
  }
  if (!form.use_saved_signature && !form.signature_data) {
    message.value = 'กรุณาลงลายเซ็นในช่อง'
    return
  }
  if (!form.consent) {
    message.value = 'กรุณาติ๊กยืนยันการลงนาม'
    return
  }
  sending.value = true
  try {
    done.value = await api.post('/sign/submit', {
      token: token.value,
      ...form,
      signature_data: form.use_saved_signature ? null : form.signature_data,
      decision: view.value?.needs_decision ? form.decision : null,
      decision_note: form.decision === 'rejected' ? form.decision_note : null,
    })
    window.scrollTo({ top: 0 })
  } catch (e) {
    const err = e as ApiError
    message.value = err.message
    errors.value = err.errors ?? {}
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <div v-if="loading" class="text-slate-500">กำลังโหลด…</div>

  <div v-else-if="error" class="card p-6 text-center">
    <div class="mx-auto mb-3 flex size-14 items-center justify-center rounded-full bg-amber-100 text-2xl text-amber-700">!</div>
    <h1 class="text-lg font-bold">เปิดหน้าลงนามไม่ได้</h1>
    <p class="mt-2 text-slate-600">{{ error }}</p>
  </div>

  <div v-else-if="done" class="card p-6 text-center">
    <div class="mx-auto mb-3 flex size-14 items-center justify-center rounded-full bg-emerald-100 text-3xl text-emerald-700">✓</div>
    <h1 class="text-xl font-bold">ลงนามเรียบร้อย</h1>
    <p class="mt-2 text-slate-600">
      ลงนาม “{{ done.role_label }}” ใบแจ้งซ่อม <span class="font-mono font-semibold">{{ done.ticket_no }}</span>
      <template v-if="done.decision"> — {{ done.decision === 'approved' ? 'อนุมัติ' : 'ไม่อนุมัติ' }}</template>
    </p>
    <p class="mt-3 text-sm text-slate-500">ปิดหน้านี้ได้เลย ลิงก์นี้ใช้ซ้ำไม่ได้แล้ว</p>
  </div>

  <form v-else-if="view && tk" class="space-y-5" novalidate @submit.prevent="submit">
    <div>
      <h1 class="text-xl font-bold">ขอลงนาม: {{ view.role_label }}</h1>
      <p class="text-sm text-slate-500">
        ใบแจ้งซ่อม {{ view.form_code.split(',')[0] }} — เรียน คุณ{{ view.signer_name }}<template v-if="view.signer_position"> ({{ view.signer_position }})</template>
      </p>
    </div>

    <section class="card p-5">
      <div class="mb-3 flex flex-wrap items-center gap-2">
        <span class="font-mono text-lg font-bold text-brand-800">{{ tk.ticket_no }}</span>
        <span class="rounded bg-slate-100 px-2 py-0.5 text-xs">{{ tk.work_type }}</span>
        <span v-if="tk.urgent" class="rounded bg-red-600 px-2 py-0.5 text-xs text-white">ด่วน</span>
      </div>
      <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        <div><dt class="text-slate-500">เครื่องจักรที่เสีย / งาน</dt><dd class="font-medium">{{ tk.machine_name }}<span v-if="tk.machine_code" class="font-mono text-slate-500"> ({{ tk.machine_code }})</span></dd></div>
        <div><dt class="text-slate-500">สถานที่ตั้ง</dt><dd>{{ tk.location || '-' }}</dd></div>
        <div><dt class="text-slate-500">วันที่/เวลาเครื่องจักรเสีย</dt><dd>{{ thaiDateTime(tk.broken_at) }}</dd></div>
        <div><dt class="text-slate-500">ผู้แจ้ง</dt><dd>{{ tk.requester_name }} <span class="text-slate-500">{{ tk.requester_dept }}</span> · {{ thaiDateTime(tk.created_at) }}</dd></div>
        <div class="sm:col-span-2"><dt class="text-slate-500">อาการที่เสีย / รายละเอียดของงาน</dt><dd class="whitespace-pre-wrap">{{ tk.symptom }}</dd></div>

        <template v-if="showCause">
          <div class="sm:col-span-2 border-t border-slate-100 pt-3"><dt class="text-slate-500">สาเหตุของปัญหา</dt>
            <dd>{{ [...tk.causes.filter((c) => c !== 'อื่นๆ'), tk.cause_other].filter(Boolean).join(', ') || '-' }}<span v-if="tk.cause_detail" class="block whitespace-pre-wrap text-slate-600">{{ tk.cause_detail }}</span></dd></div>
          <div class="sm:col-span-2"><dt class="text-slate-500">ช่างผู้รับผิดชอบ</dt><dd>{{ tk.assigned_technicians || '-' }}</dd></div>
        </template>
        <template v-if="showFix">
          <div class="sm:col-span-2 border-t border-slate-100 pt-3"><dt class="text-slate-500">การแก้ไข</dt>
            <dd>{{ tk.fix_method || '-' }}<template v-if="tk.outsource_vendor"> — {{ tk.outsource_vendor }}</template>
              <span v-if="tk.fix_detail" class="block whitespace-pre-wrap text-slate-600">{{ tk.fix_detail }}</span></dd></div>
          <div><dt class="text-slate-500">เริ่มซ่อม – ซ่อมแล้ว</dt><dd>{{ thaiDateTime(tk.repair_started_at) }} – {{ thaiDateTime(tk.repair_finished_at) }}</dd></div>
          <div><dt class="text-slate-500">ระยะเวลาดำเนินการ</dt><dd>{{ tk.duration || '-' }}</dd></div>
        </template>
        <template v-if="showInspection">
          <div class="sm:col-span-2 border-t border-slate-100 pt-3"><dt class="text-slate-500">ผลตรวจรับ</dt>
            <dd class="font-medium">{{ tk.inspection_result || 'ยังไม่ระบุ' }}<span v-if="tk.inspection_note" class="font-normal text-slate-600"> — {{ tk.inspection_note }}</span></dd></div>
        </template>
      </dl>
    </section>

    <div v-if="message" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{{ message }}</div>

    <section v-if="view.needs_decision" class="card space-y-3 p-5">
      <h2 class="section-title !mb-0">ผลการพิจารณา</h2>
      <div class="grid grid-cols-2 gap-2">
        <label class="choice justify-center"><input v-model="form.decision" type="radio" value="approved" />อนุมัติ</label>
        <label class="choice justify-center"><input v-model="form.decision" type="radio" value="rejected" />ไม่อนุมัติ</label>
      </div>
      <div v-if="form.decision === 'rejected'">
        <input v-model="form.decision_note" class="input" :class="{ 'input-error': errors.decision_note }" placeholder="เหตุผลที่ไม่อนุมัติ" maxlength="255" />
        <p v-if="errors.decision_note" class="field-error">{{ errors.decision_note }}</p>
      </div>
    </section>

    <section class="card space-y-3 p-5">
      <h2 class="section-title !mb-0">ลายเซ็น</h2>
      <div v-if="view.saved_signature" class="grid gap-2 sm:grid-cols-2">
        <label class="choice items-center"><input v-model="form.use_saved_signature" type="radio" :value="true" />
          <span>ใช้ลายเซ็นที่บันทึกไว้<img :src="view.saved_signature" alt="ลายเซ็นที่บันทึกไว้" class="mt-1 h-12 rounded border border-slate-200 bg-white" /></span></label>
        <label class="choice items-center"><input v-model="form.use_saved_signature" type="radio" :value="false" />วาดลายเซ็นใหม่</label>
      </div>
      <template v-if="!form.use_saved_signature">
        <SignaturePad v-model="form.signature_data" class="max-w-xl" />
        <p v-if="errors.signature_data" class="field-error">{{ errors.signature_data }}</p>
        <label class="flex items-center gap-2 text-sm"><input v-model="form.remember_signature" type="checkbox" class="size-4 accent-brand-700" />จำลายเซ็นนี้ไว้ใช้ครั้งต่อไป</label>
      </template>
      <label class="flex items-start gap-2 rounded-xl bg-slate-50 p-3 text-sm">
        <input v-model="form.consent" type="checkbox" class="mt-0.5 size-4 shrink-0 accent-brand-700" />
        <span>ข้าพเจ้า {{ view.signer_name }} ได้ตรวจสอบรายละเอียดแล้ว และยืนยันลงนามในช่อง “{{ view.role_label }}” ของใบแจ้งซ่อมนี้</span>
      </label>
      <p class="text-xs text-slate-500">ลิงก์ใช้ได้ถึง {{ thaiDateTime(view.expires_at) }} และลงนามได้ครั้งเดียว</p>
    </section>

    <button type="submit" class="btn-primary w-full" :disabled="sending">{{ sending ? 'กำลังบันทึก…' : 'ยืนยันลงนาม' }}</button>
  </form>
</template>
