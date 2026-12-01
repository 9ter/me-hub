<script setup lang="ts">
import { computed } from 'vue'
import type { Status } from '@/api'
import { meta } from '@/store'

const props = defineProps<{ status: Status }>()
const COLORS: Record<Status, string> = {
  new: 'bg-amber-100 text-amber-800 ring-amber-200',
  approved: 'bg-sky-100 text-sky-800 ring-sky-200',
  in_progress: 'bg-indigo-100 text-indigo-800 ring-indigo-200',
  waiting: 'bg-purple-100 text-purple-800 ring-purple-200',
  repaired: 'bg-teal-100 text-teal-800 ring-teal-200',
  closed: 'bg-emerald-100 text-emerald-800 ring-emerald-200',
  rejected: 'bg-red-100 text-red-700 ring-red-200',
  cancelled: 'bg-slate-100 text-slate-600 ring-slate-200',
}
const label = computed(() => meta.value?.statuses[props.status] ?? props.status)
</script>

<template>
  <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-inset" :class="COLORS[status]">
    {{ label }}
  </span>
</template>
