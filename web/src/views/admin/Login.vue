<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, type Admin } from '@/api'
import { auth } from '@/store'
import logo from '@/assets/logo.png'

const route = useRoute()
const router = useRouter()
const form = reactive({ username: '', password: '' })
const error = ref('')
const loading = ref(false)

async function submit() {
  error.value = ''
  loading.value = true
  try {
    auth.admin = await api.post<Admin>('/auth/login', form)
    auth.checked = true
    const next = typeof route.query.next === 'string' && route.query.next.startsWith('/admin') ? route.query.next : '/admin'
    router.replace(next)
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="flex min-h-dvh items-center justify-center bg-slate-100 p-4">
    <form class="card w-full max-w-sm space-y-4 p-6" @submit.prevent="submit">
      <div class="text-center">
        <img :src="logo" alt="" class="mx-auto h-14 w-auto" />
        <h1 class="mt-2 text-lg font-bold">Me Hub — เจ้าหน้าที่</h1>
        <p class="text-sm text-slate-500">ระบบแจ้งซ่อม ฝ่ายวิศวกรรมซ่อมบำรุง</p>
      </div>
      <div v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</div>
      <div>
        <label class="label" for="u">ชื่อผู้ใช้</label>
        <input id="u" v-model="form.username" class="input" autocomplete="username" required />
      </div>
      <div>
        <label class="label" for="p">รหัสผ่าน</label>
        <input id="p" v-model="form.password" type="password" class="input" autocomplete="current-password" required />
      </div>
      <button class="btn-primary w-full" :disabled="loading">{{ loading ? 'กำลังเข้าสู่ระบบ…' : 'เข้าสู่ระบบ' }}</button>
      <RouterLink to="/" class="block text-center text-sm text-slate-500 hover:text-slate-700">← หน้าแจ้งซ่อม</RouterLink>
    </form>
  </div>
</template>
