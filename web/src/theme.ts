import { computed, ref, watch } from 'vue'

/** ธีม: ตามระบบ / สว่าง / มืด — จำไว้ในเบราว์เซอร์ (index.html ใส่ class ก่อนโหลดแอปกันจอกระพริบ) */
export type ThemeMode = 'system' | 'light' | 'dark'
const KEY = 'mehub.theme'

function stored(): ThemeMode {
  try {
    const v = localStorage.getItem(KEY)
    return v === 'light' || v === 'dark' ? v : 'system'
  } catch {
    return 'system'
  }
}

export const themeMode = ref<ThemeMode>(stored())
const media = window.matchMedia('(prefers-color-scheme: dark)')
const systemDark = ref(media.matches)
media.addEventListener('change', (e) => (systemDark.value = e.matches))

/** หน้าพิมพ์ (ฟอร์ม / สติกเกอร์ QR) ใช้ธีมสว่างเสมอ */
export const forceLight = ref(false)

export const isDark = computed(() => !forceLight.value && (themeMode.value === 'dark' || (themeMode.value === 'system' && systemDark.value)))

watch(isDark, (dark) => {
  document.documentElement.classList.toggle('dark', dark)
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#1c1316' : '#8f0a20')
}, { immediate: true })

watch(themeMode, (m) => {
  try {
    if (m === 'system') localStorage.removeItem(KEY)
    else localStorage.setItem(KEY, m)
  } catch {
    /* โหมดส่วนตัวบางเบราว์เซอร์ */
  }
})

const ORDER: ThemeMode[] = ['system', 'light', 'dark']
export function cycleTheme() {
  themeMode.value = ORDER[(ORDER.indexOf(themeMode.value) + 1) % ORDER.length]
}
export const THEME_LABEL: Record<ThemeMode, string> = { system: 'ตามระบบ', light: 'สว่าง', dark: 'มืด' }
