<script setup lang="ts">
import { isDark } from '@/theme'
import logoLight from '@/assets/mehub-logo.png'
import logoDark from '@/assets/mehub-logo-dark.png'

/** โลโก้ ME-HUB — ธีมมืดใช้รุ่นตัวอักษรสว่าง */
</script>

<template>
  <img :src="isDark ? logoDark : logoLight" alt="ME-HUB ระบบแจ้งซ่อม" />
</template>
