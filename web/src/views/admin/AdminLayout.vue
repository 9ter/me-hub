<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '@/api'
import { auth } from '@/store'
import AppLogo from '@/components/AppLogo.vue'
import ThemeToggle from '@/components/ThemeToggle.vue'

const route = useRoute()
const router = useRouter()
const menuOpen = ref(false)
const pending = ref(0)
let timer: ReturnType<typeof setInterval> | undefined

const nav = [
  { to: '/admin', label: 'ภาพรวม', exact: true },
  { to: '/admin/tickets', label: 'ใบแจ้งซ่อม' },
  { to: '/admin/machines', label: 'ทะเบียนเครื่องจักร' },
  { to: '/admin/employees', label: 'พนักงาน (ผู้ลงนาม)' },
  { to: '/admin/technicians', label: 'รายชื่อช่าง' },
  { to: '/admin/admins', label: 'ผู้ใช้งานระบบ' },
  { to: '/admin/profile', label: 'บัญชีของฉัน / ลายเซ็น' },
]
const active = (item: (typeof nav)[number]) => (item.exact ? route.path === item.to : route.path.startsWith(item.to))

/** จำนวนใบแจ้งซ่อมรออนุมัติ — แสดงบนเมนูและชื่อแท็บ */
async function poll() {
  try {
    pending.value = (await api.get<{ new: number }>('/admin/pending-count')).new
    document.title = `${pending.value ? `(${pending.value}) ` : ''}Me Hub — เจ้าหน้าที่`
  } catch {
    // 401 จัดการใน api.ts
  }
}
onMounted(() => {
  poll()
  timer = setInterval(poll, 30000)
  document.addEventListener('visibilitychange', onVisible)
})
onBeforeUnmount(() => {
  clearInterval(timer)
  document.removeEventListener('visibilitychange', onVisible)
})
const onVisible = () => document.visibilityState === 'visible' && poll()
watch(() => route.fullPath, () => {
  menuOpen.value = false
  poll()
})

async function logout() {
  await api.post('/auth/logout').catch(() => {})
  auth.admin = null
  router.replace({ name: 'login' })
}
</script>

<template>
  <div class="min-h-dvh lg:flex">
    <aside
      class="no-print fixed inset-y-0 left-0 z-40 w-64 -translate-x-full border-r border-slate-200 bg-surface transition lg:sticky lg:top-0 lg:h-dvh lg:translate-x-0"
      :class="{ 'translate-x-0': menuOpen }"
    >
      <div class="border-b border-slate-100 px-5 py-4">
        <AppLogo class="h-14 w-auto" />
        <div class="mt-1 text-xs text-slate-500">ฝ่ายวิศวกรรมซ่อมบำรุง</div>
      </div>
      <nav class="space-y-1 p-3">
        <RouterLink
          v-for="item in nav"
          :key="item.to"
          :to="item.to"
          class="flex items-center justify-between rounded-xl px-3 py-2.5 text-sm font-medium"
          :class="active(item) ? 'bg-brand-50 text-brand-800' : 'text-slate-600 hover:bg-slate-100'"
        >
          {{ item.label }}
          <span v-if="item.to === '/admin/tickets' && pending" class="rounded-full bg-red-600 px-2 py-0.5 text-xs text-white">{{ pending }}</span>
        </RouterLink>
      </nav>
      <div class="absolute inset-x-0 bottom-0 border-t border-slate-100 p-4 text-sm">
        <div class="flex items-start justify-between gap-2">
          <div class="min-w-0">
            <div class="truncate font-medium">{{ auth.admin?.display_name }}</div>
            <div class="mb-3 truncate text-xs text-slate-500">{{ auth.admin?.position || auth.admin?.username }}</div>
          </div>
          <ThemeToggle />
        </div>
        <div class="flex gap-2">
          <RouterLink to="/" class="btn-secondary btn-sm flex-1">หน้าแจ้งซ่อม</RouterLink>
          <button class="btn-secondary btn-sm flex-1" @click="logout">ออกจากระบบ</button>
        </div>
      </div>
    </aside>
    <div v-if="menuOpen" class="fixed inset-0 z-30 bg-black/40 lg:hidden" @click="menuOpen = false"></div>

    <div class="min-w-0 flex-1">
      <header class="no-print sticky top-0 z-20 flex items-center gap-3 border-b border-slate-200 bg-surface px-4 py-3 lg:hidden">
        <button class="btn-ghost btn-sm" aria-label="เมนู" @click="menuOpen = true">☰</button>
        <AppLogo class="h-8 w-auto" />
        <RouterLink v-if="pending" to="/admin/tickets?status=new" class="ml-auto rounded-full bg-red-600 px-2.5 py-0.5 text-xs text-white">รออนุมัติ {{ pending }}</RouterLink>
        <ThemeToggle :class="{ 'ml-auto': !pending }" />
      </header>
      <main class="p-4 lg:p-8">
        <RouterView />
      </main>
    </div>
  </div>
</template>
