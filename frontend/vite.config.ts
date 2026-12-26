import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

// The result goes into the repository: whoever starts Vatra needs only PHP, not Node.
export default defineConfig({
  base: '/app/',
  plugins: [vue()],
  build: { outDir: '../backend/public/app', emptyOutDir: true, assetsInlineLimit: 0 },
  server: { proxy: { '/api': process.env.VATRA ?? 'http://127.0.0.1:8000' } },
})
