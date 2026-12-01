<script setup lang="ts">
import { THEME_LABEL, cycleTheme, themeMode } from '@/theme'

defineProps<{ showLabel?: boolean }>()
</script>

<template>
  <button
    type="button"
    class="btn-ghost btn-sm"
    :title="`ธีม: ${THEME_LABEL[themeMode]} (กดเพื่อเปลี่ยน)`"
    :aria-label="`ธีม: ${THEME_LABEL[themeMode]} — กดเพื่อเปลี่ยน`"
    @click="cycleTheme"
  >
    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <template v-if="themeMode === 'light'">
        <circle cx="12" cy="12" r="4" />
        <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
      </template>
      <path v-else-if="themeMode === 'dark'" d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z" />
      <template v-else>
        <rect x="2" y="4" width="20" height="13" rx="2" />
        <path d="M8 21h8M12 17v4" />
      </template>
    </svg>
    <span v-if="showLabel">ธีม{{ THEME_LABEL[themeMode] }}</span>
  </button>
</template>
