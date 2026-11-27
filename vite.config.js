import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// Fixed (un-hashed) file names so PHP views can reference them at any base path.
// Output is committed to public/build so XAMPP users don't need Node.
export default defineConfig({
  plugins: [vue(), react(), tailwindcss()],
  base: './',
  build: {
    outDir: 'public/build',
    emptyOutDir: true,
    rollupOptions: {
      input: 'resources/js/app.js',
      output: {
        entryFileNames: 'js/app.js',
        chunkFileNames: 'js/[name].js',
        assetFileNames: (info) =>
          (info.names?.[0] ?? info.name ?? '').endsWith('.css') ? 'css/app.css' : 'assets/[name][extname]',
      },
    },
  },
});
