<script setup lang="ts">
import { computed, watchEffect } from 'vue'
import { useRoute } from 'vue-router'
import AppLogo from './components/AppLogo.vue'
import ThemeToggle from './components/ThemeToggle.vue'
import { forceLight } from './theme'

const route = useRoute()
// หน้าพิมพ์เป็นกระดาษ — ธีมสว่างเสมอ
watchEffect(() => (forceLight.value = route.matched.some((r) => r.meta.paper)))
// หน้า admin / หน้าพิมพ์ มี layout ของตัวเอง
const bare = computed(() => route.matched.some((r) => r.meta.admin) || route.name === 'login')
</script>

<template>
  <RouterView v-if="bare" />
  <div v-else class="min-h-dvh">
    <header class="border-b border-slate-200 bg-surface">
      <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3">
        <RouterLink to="/" class="flex min-w-0 items-center gap-3">
          <AppLogo class="h-11 w-auto shrink-0" />
          <span class="hidden truncate border-l border-slate-200 pl-3 text-xs text-slate-500 sm:block">ฝ่ายวิศวกรรมซ่อมบำรุง</span>
        </RouterLink>
        <nav class="flex shrink-0 gap-1 text-sm whitespace-nowrap">
          <RouterLink to="/request" class="btn-ghost btn-sm">แจ้งซ่อม</RouterLink>
          <RouterLink to="/track" class="btn-ghost btn-sm">ติดตาม</RouterLink>
          <ThemeToggle />
        </nav>
      </div>
    </header>
    <main class="mx-auto max-w-3xl px-4 py-6">
      <RouterView />
    </main>
    <footer class="pb-8 text-center text-xs text-slate-400">
      <RouterLink to="/admin" class="hover:text-slate-600">สำหรับเจ้าหน้าที่</RouterLink>
    </footer>
  </div>
</template>
