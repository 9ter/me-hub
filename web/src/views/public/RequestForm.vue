<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, ApiError, type MachineLite, type WorkType } from '@/api'
import { loadMeta, meta, rememberTicket, savedRequester, saveRequester } from '@/store'
import { nowLocalInput } from '@/format'
import MachinePicker from '@/components/MachinePicker.vue'
import SignaturePad from '@/components/SignaturePad.vue'

const props = defineProps<{ adminMode?: boolean }>()
const route = useRoute()
const router = useRouter()

const saved = savedRequester()
const form = reactive({
  work_type: 'repair' as WorkType,
  priority: 'normal' as 'normal' | 'urgent',
  machine_name: '',
  machine_code: '',
  location: '',
  broken_at: nowLocalInput(),
  symptom: '',
  requester_name: props.adminMode ? '' : saved.name,
  requester_dept: props.adminMode ? '' : saved.dept,
  requester_phone: props.adminMode ? '' : saved.phone,
  requester_signature: '',
  reported_at: nowLocalInput(),
})
/** เครื่องจักรที่เลือกจากทะเบียน (ถ้ามี) — แก้ชื่อ/รหัสเองเมื่อไรก็เลิกผูกกับทะเบียน */
const machine = ref<MachineLite | null>(null)
const photo = ref<Blob | null>(null)
const photoPreview = ref('')
const errors = ref<Record<string, string>>({})
const message = ref('')
const sending = ref(false)
const done = ref<{ ticket_no: string } | null>(null)

function selectMachine(m: MachineLite) {
  machine.value = m
  form.machine_name = m.name
  form.machine_code = m.machine_code
  form.location = m.location ?? form.location
}
watch(() => [form.machine_name, form.machine_code], () => {
  const m = machine.value
  if (m && (form.machine_name !== m.name || form.machine_code !== m.machine_code)) machine.value = null
})

const workTypes = computed(() => Object.entries(meta.value?.work_types ?? {}) as [WorkType, string][])

onMounted(async () => {
  await loadMeta().catch(() => {})
  const code = typeof route.query.machine === 'string' ? route.query.machine : ''
  if (code) {
    try {
      selectMachine(await api.get<MachineLite>(`/machines/${encodeURIComponent(code)}`))
    } catch {
      form.machine_code = code
    }
  }
})

/** ย่อรูปจากมือถือให้ไม่เกิน 1600px ก่อนส่ง (ส่งเร็วขึ้น ประหยัดพื้นที่) */
async function onPhoto(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  photo.value = null
  photoPreview.value = ''
  if (!file) return
  try {
    const bmp = await createImageBitmap(file)
    const scale = Math.min(1, 1600 / Math.max(bmp.width, bmp.height))
    const c = document.createElement('canvas')
    c.width = Math.round(bmp.width * scale)
    c.height = Math.round(bmp.height * scale)
    c.getContext('2d')!.drawImage(bmp, 0, 0, c.width, c.height)
    photo.value = await new Promise<Blob | null>((r) => c.toBlob(r, 'image/jpeg', 0.85))
  } catch {
    photo.value = file
  }
  if (photo.value) photoPreview.value = URL.createObjectURL(photo.value)
}

async function submit() {
  errors.value = {}
  message.value = ''
  sending.value = true
  const payload = {
    ...form,
    machine_id: machine.value?.id ?? null,
    requester_signature: form.requester_signature || null,
    reported_at: props.adminMode ? form.reported_at : undefined,
  }
  const body = new FormData()
  body.append('payload', JSON.stringify(payload))
  if (photo.value) body.append('photo', photo.value, 'photo.jpg')
  try {
    const res = await api.post<{ id: number; ticket_no: string }>(props.adminMode ? '/admin/tickets' : '/tickets', body)
    if (props.adminMode) {
      router.replace({ name: 'ticket', params: { id: res.id } })
      return
    }
    saveRequester({ name: form.requester_name, dept: form.requester_dept, phone: form.requester_phone })
    rememberTicket(res.ticket_no)
    done.value = res
    window.scrollTo({ top: 0 })
  } catch (e) {
    const err = e as ApiError
    message.value = err.message
    errors.value = err.errors ?? {}
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <div :class="adminMode ? 'mx-auto max-w-3xl' : ''">
    <div v-if="done" class="card p-6 text-center">
      <div class="mx-auto mb-3 flex size-14 items-center justify-center rounded-full bg-emerald-100 text-3xl text-emerald-700">✓</div>
      <h1 class="text-xl font-bold">ส่งใบแจ้งซ่อมเรียบร้อย</h1>
      <p class="mt-2 text-slate-600">เลขที่ใบแจ้งซ่อม</p>
      <div class="mt-1 font-mono text-2xl font-bold text-brand-800">{{ done.ticket_no }}</div>
      <p class="mt-3 text-sm text-slate-500">เก็บเลขนี้ไว้เพื่อติดตามสถานะ ฝ่ายวิศวกรรมซ่อมบำรุงจะดำเนินการต่อ</p>
      <div class="mt-6 flex flex-wrap justify-center gap-2">
        <RouterLink :to="{ name: 'track', params: { no: done.ticket_no } }" class="btn-primary">ติดตามสถานะ</RouterLink>
        <RouterLink to="/" class="btn-secondary">กลับหน้าแรก</RouterLink>
      </div>
    </div>

    <form v-else class="space-y-5" novalidate @submit.prevent="submit">
      <div>
        <h1 class="text-xl font-bold">{{ adminMode ? 'บันทึกใบแจ้งซ่อม (แทนผู้แจ้ง)' : 'แจ้งซ่อม' }}</h1>
        <p class="text-sm text-slate-500">ใบแจ้งซ่อม FM-ME-005 — ส่วน “ผู้แจ้งกรอก”</p>
      </div>
      <div v-if="message" class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{{ message }}</div>

      <section class="card p-5">
        <h2 class="section-title">ประเภทงาน</h2>
        <div class="grid grid-cols-3 gap-2">
          <label v-for="[k, label] in workTypes" :key="k" class="choice items-center justify-center gap-2 px-2 whitespace-nowrap">
            <input v-model="form.work_type" type="radio" name="work_type" :value="k" class="!mt-0" />{{ label }}
          </label>
        </div>
        <label class="mt-3 flex cursor-pointer items-start gap-2 text-sm">
          <input v-model="form.priority" type="checkbox" true-value="urgent" false-value="normal" class="mt-0.5 size-4 shrink-0 accent-red-600" />
          <span><span class="font-medium whitespace-nowrap text-red-700">งานด่วน</span> (เครื่องหยุดไลน์ผลิต / กระทบความปลอดภัย)</span>
        </label>
      </section>

      <section class="card space-y-4 p-5">
        <h2 class="section-title !mb-0">เครื่องจักร</h2>
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label class="label" for="mn">เครื่องจักรที่เสีย / งาน <span class="text-red-600">*</span></label>
            <MachinePicker id="mn" v-model="form.machine_name" :invalid="!!errors.machine_name" placeholder="พิมพ์ชื่อเครื่องจักร / รหัส" @select="selectMachine" />
            <p v-if="errors.machine_name" class="field-error">{{ errors.machine_name }}</p>
          </div>
          <div>
            <label class="label" for="mc">รหัสเครื่องจักร (ถ้ามี)</label>
            <input id="mc" v-model="form.machine_code" class="input" maxlength="40" />
            <p v-if="machine" class="mt-1 text-xs text-emerald-700">✓ จากทะเบียนเครื่องจักร</p>
          </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label class="label" for="loc">สถานที่ตั้ง</label>
            <input id="loc" v-model="form.location" class="input" maxlength="150" />
          </div>
          <div>
            <label class="label" for="ba">วันที่ / เวลาเครื่องจักรเสีย</label>
            <input id="ba" v-model="form.broken_at" type="datetime-local" class="input" :class="{ 'input-error': errors.broken_at }" />
            <p v-if="errors.broken_at" class="field-error">{{ errors.broken_at }}</p>
          </div>
        </div>
        <div>
          <label class="label" for="sym">อาการที่เสีย / รายละเอียดของงาน <span class="text-red-600">*</span></label>
          <textarea id="sym" v-model="form.symptom" rows="4" class="input" :class="{ 'input-error': errors.symptom }" maxlength="5000" placeholder="เช่น มอเตอร์ไม่หมุน มีเสียงดังผิดปกติ มีกลิ่นไหม้"></textarea>
          <p v-if="errors.symptom" class="field-error">{{ errors.symptom }}</p>
        </div>
        <div>
          <label class="label" for="photo">รูปถ่าย (ถ้ามี)</label>
          <input id="photo" type="file" accept="image/*" capture="environment" class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2" @change="onPhoto" />
          <img v-if="photoPreview" :src="photoPreview" alt="" class="mt-2 max-h-48 rounded-lg" />
        </div>
      </section>

      <section class="card space-y-4 p-5">
        <h2 class="section-title !mb-0">ผู้แจ้ง</h2>
        <div class="grid gap-4 sm:grid-cols-3">
          <div>
            <label class="label" for="rn">ชื่อ-นามสกุล <span class="text-red-600">*</span></label>
            <input id="rn" v-model="form.requester_name" class="input" :class="{ 'input-error': errors.requester_name }" maxlength="150" autocomplete="name" />
            <p v-if="errors.requester_name" class="field-error">{{ errors.requester_name }}</p>
          </div>
          <div>
            <label class="label" for="rd">แผนก / หน่วยงาน</label>
            <input id="rd" v-model="form.requester_dept" class="input" maxlength="150" />
          </div>
          <div>
            <label class="label" for="rp">เบอร์โทร / เบอร์ภายใน</label>
            <input id="rp" v-model="form.requester_phone" class="input" maxlength="30" inputmode="tel" />
          </div>
        </div>
        <div v-if="adminMode">
          <label class="label" for="ra">วันที่ / เวลาที่แจ้ง (ตามใบกระดาษ)</label>
          <input id="ra" v-model="form.reported_at" type="datetime-local" class="input sm:max-w-xs" />
        </div>
        <div v-else>
          <label class="label">ลายเซ็นผู้แจ้ง (ไม่บังคับ — จะพิมพ์ลงช่อง “ผู้แจ้ง”)</label>
          <SignaturePad v-model="form.requester_signature" />
          <p v-if="errors.requester_signature" class="field-error">{{ errors.requester_signature }}</p>
        </div>
      </section>

      <div class="flex justify-end gap-2">
        <button v-if="adminMode" type="button" class="btn-secondary" @click="$router.back()">ยกเลิก</button>
        <button type="submit" class="btn-primary w-full sm:w-auto" :disabled="sending">{{ sending ? 'กำลังส่ง…' : adminMode ? 'บันทึกใบแจ้งซ่อม' : 'ส่งใบแจ้งซ่อม' }}</button>
      </div>
    </form>
  </div>
</template>
