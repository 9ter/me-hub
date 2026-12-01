<script setup lang="ts">
import { reactive, ref } from 'vue'
import { api, ApiError, type Machine } from '@/api'

const props = defineProps<{ machine?: Machine | null }>()
const emit = defineEmits<{ saved: [Machine]; cancel: [] }>()
const m = props.machine
const form = reactive({
  machine_code: m?.machine_code ?? '',
  name: m?.name ?? '',
  location: m?.location ?? '',
  department: m?.department ?? '',
  responsible_name: m?.responsible_name ?? '',
  brand_model: m?.brand_model ?? '',
  serial_no: m?.serial_no ?? '',
  notes: m?.notes ?? '',
  is_active: m ? !!m.is_active : true,
})
const errors = ref<Record<string, string>>({})
const message = ref('')
const saving = ref(false)

async function submit() {
  saving.value = true
  errors.value = {}
  message.value = ''
  try {
    const saved = m ? await api.put<Machine>(`/admin/machines/${m.id}`, form) : await api.post<Machine>('/admin/machines', form)
    emit('saved', saved)
  } catch (e) {
    message.value = (e as ApiError).message
    errors.value = (e as ApiError).errors ?? {}
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <form class="space-y-4" @submit.prevent="submit">
    <div v-if="message" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ message }}</div>
    <div class="grid gap-3 sm:grid-cols-2">
      <div>
        <label class="label">รหัสเครื่องจักร <span class="text-red-600">*</span></label>
        <input v-model="form.machine_code" class="input font-mono uppercase" :class="{ 'input-error': errors.machine_code }" maxlength="40" />
        <p v-if="errors.machine_code" class="field-error">{{ errors.machine_code }}</p>
        <p v-else-if="m" class="mt-1 text-xs text-amber-700">เปลี่ยนรหัสแล้วต้องพิมพ์ QR ใหม่</p>
      </div>
      <div>
        <label class="label">ชื่อเครื่องจักร <span class="text-red-600">*</span></label>
        <input v-model="form.name" class="input" :class="{ 'input-error': errors.name }" maxlength="150" />
        <p v-if="errors.name" class="field-error">{{ errors.name }}</p>
      </div>
      <div><label class="label">สถานที่ตั้ง</label><input v-model="form.location" class="input" maxlength="150" /></div>
      <div><label class="label">หน่วยงาน / ไลน์ผลิต</label><input v-model="form.department" class="input" maxlength="150" /></div>
      <div><label class="label">ผู้รับผิดชอบเครื่องจักร</label><input v-model="form.responsible_name" class="input" maxlength="150" /></div>
      <div><label class="label">ยี่ห้อ / รุ่น</label><input v-model="form.brand_model" class="input" maxlength="150" /></div>
      <div><label class="label">Serial No.</label><input v-model="form.serial_no" class="input" maxlength="100" /></div>
      <label class="mt-7 inline-flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand-700" />ใช้งานอยู่ (แสดงในฟอร์มแจ้งซ่อม)</label>
    </div>
    <div><label class="label">หมายเหตุ</label><textarea v-model="form.notes" rows="2" class="input"></textarea></div>
    <div class="flex justify-end gap-2">
      <button type="button" class="btn-secondary" @click="emit('cancel')">ยกเลิก</button>
      <button class="btn-primary" :disabled="saving">บันทึก</button>
    </div>
  </form>
</template>
