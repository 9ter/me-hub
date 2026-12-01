<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue'

defineProps<{ title: string; wide?: boolean }>()
const emit = defineEmits<{ close: [] }>()
const onKey = (e: KeyboardEvent) => e.key === 'Escape' && emit('close')
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/40 p-0 sm:items-center sm:p-4" @mousedown.self="emit('close')">
      <div class="card max-h-[92dvh] w-full overflow-y-auto rounded-b-none sm:rounded-2xl" :class="wide ? 'max-w-3xl' : 'max-w-lg'" role="dialog" :aria-label="title">
        <div class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-100 bg-white px-5 py-3">
          <h2 class="font-semibold">{{ title }}</h2>
          <button type="button" class="btn-ghost btn-sm" aria-label="ปิด" @click="emit('close')">✕</button>
        </div>
        <div class="p-5"><slot /></div>
      </div>
    </div>
  </Teleport>
</template>
