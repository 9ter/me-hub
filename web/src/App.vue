<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import logo from './assets/logo.png'

const route = useRoute()
// หน้า admin / หน้าพิมพ์ มี layout ของตัวเอง
const bare = computed(() => route.matched.some((r) => r.meta.admin) || route.name === 'login')
</script>

<template>
  <RouterView v-if="bare" />
  <div v-else class="min-h-dvh">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-3">
          <img :src="logo" alt="" class="h-9 w-auto" />
          <div class="min-w-0 leading-tight">
            <div class="font-bold text-brand-800">Me Hub</div>
            <div class="truncate text-xs text-slate-500">ฝ่ายวิศวกรรมซ่อมบำรุง</div>
          </div>
        </RouterLink>
        <nav class="flex shrink-0 gap-1 text-sm whitespace-nowrap">
          <RouterLink to="/request" class="btn-ghost btn-sm">แจ้งซ่อม</RouterLink>
          <RouterLink to="/track" class="btn-ghost btn-sm">ติดตาม</RouterLink>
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
