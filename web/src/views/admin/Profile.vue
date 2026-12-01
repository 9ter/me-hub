<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, ApiError } from '@/api'
import { auth } from '@/store'
import SignaturePad from '@/components/SignaturePad.vue'

interface Profile { id: number; username: string; display_name: string; position: string | null; signature_data: string | null }
const p = reactive({ display_name: '', position: '' })
const current = ref<string | null>(null)
const drawing = ref('')
const redraw = ref(false)
const msg = ref('')
const pw = reactive({ current_password: '', new_password: '' })
const pwMsg = ref('')
const pwErr = ref<Record<string, string>>({})

function apply(r: Profile) {
  p.display_name = r.display_name
  p.position = r.position ?? ''
  current.value = r.signature_data
  if (auth.admin) Object.assign(auth.admin, { display_name: r.display_name, position: r.position, has_signature: !!r.signature_data })
}
onMounted(async () => apply(await api.get<Profile>('/auth/profile')))

async function save(signature?: string | null) {
  msg.value = ''
  try {
    const body: Record<string, unknown> = { ...p }
    if (signature !== undefined) body.signature_data = signature
    apply(await api.put<Profile>('/auth/profile', body))
    redraw.value = false
    drawing.value = ''
    msg.value = 'บันทึกแล้ว'
  } catch (e) {
    msg.value = (e as ApiError).message + ' ' + Object.values((e as ApiError).errors ?? {}).join(' ')
  }
}
async function changePassword() {
  pwMsg.value = ''
  pwErr.value = {}
  try {
    await api.post('/auth/password', pw)
    Object.assign(pw, { current_password: '', new_password: '' })
    pwMsg.value = 'เปลี่ยนรหัสผ่านแล้ว'
  } catch (e) {
    pwErr.value = (e as ApiError).errors ?? {}
    pwMsg.value = (e as ApiError).message
  }
}
</script>

<template>
  <div class="max-w-2xl space-y-5">
    <h1 class="text-2xl font-bold">บัญชีของฉัน</h1>
    <section class="card space-y-4 p-5">
      <h2 class="section-title !mb-0">ข้อมูลและลายเซ็น</h2>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="label">ชื่อ-นามสกุล (ใช้ลงนาม)</label><input v-model="p.display_name" class="input" /></div>
        <div><label class="label">ตำแหน่ง</label><input v-model="p.position" class="input" /></div>
      </div>
      <div>
        <label class="label">ลายเซ็น — ใช้พิมพ์ลงช่องที่กด “ลงนามโดยฉัน”</label>
        <div v-if="current && !redraw" class="flex items-center gap-4">
          <img :src="current" alt="ลายเซ็นปัจจุบัน" class="h-20 rounded-lg border border-slate-200 bg-paper" />
          <button class="btn-secondary btn-sm" @click="redraw = true">วาดใหม่</button>
          <button class="btn-ghost btn-sm text-red-600" @click="save(null)">ลบลายเซ็น</button>
        </div>
        <template v-else>
          <SignaturePad v-model="drawing" />
          <div class="mt-2 flex gap-2">
            <button class="btn-primary btn-sm" :disabled="!drawing" @click="save(drawing)">บันทึกลายเซ็น</button>
            <button v-if="current" class="btn-secondary btn-sm" @click="redraw = false">ยกเลิก</button>
          </div>
        </template>
      </div>
      <div class="flex items-center justify-end gap-3">
        <span v-if="msg" class="text-sm text-slate-600">{{ msg }}</span>
        <button class="btn-primary" @click="save()">บันทึกข้อมูล</button>
      </div>
    </section>

    <form class="card space-y-3 p-5" @submit.prevent="changePassword">
      <h2 class="section-title !mb-0">เปลี่ยนรหัสผ่าน</h2>
      <div class="grid gap-3 sm:grid-cols-2">
        <div>
          <label class="label">รหัสผ่านปัจจุบัน</label>
          <input v-model="pw.current_password" type="password" class="input" autocomplete="current-password" />
          <p v-if="pwErr.current_password" class="field-error">{{ pwErr.current_password }}</p>
        </div>
        <div>
          <label class="label">รหัสผ่านใหม่ (อย่างน้อย 8 ตัว)</label>
          <input v-model="pw.new_password" type="password" class="input" autocomplete="new-password" />
          <p v-if="pwErr.new_password" class="field-error">{{ pwErr.new_password }}</p>
        </div>
      </div>
      <div class="flex items-center justify-end gap-3">
        <span v-if="pwMsg" class="text-sm text-slate-600">{{ pwMsg }}</span>
        <button class="btn-primary">เปลี่ยนรหัสผ่าน</button>
      </div>
    </form>
  </div>
</template>
