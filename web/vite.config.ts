import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'
import { fileURLToPath, URL } from 'node:url'

export default defineConfig({
  base: '/me-hub/',
  plugins: [vue(), tailwindcss()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  build: {
    // แท็บที่เปิดค้างยัง import chunk เดิม — เก็บไฟล์ build เก่าไว้
    emptyOutDir: false,
  },
  server: {
    port: 5174,
    // npm run dev → ส่ง API ไปที่ PHP dev server (php -S 127.0.0.1:8098 dev/router.php)
    proxy: { '/me-hub/api': 'http://127.0.0.1:8098' },
  },
})
