import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// In development the React app (port 5173) forwards /api and /uploads to the PHP API (port 8000),
// so the browser sees one origin and there are no CORS surprises.
const API = process.env.API_PROXY || 'http://localhost:8000';

export default defineConfig({
  plugins: [react()],
  server: {
    port: 5173,
    proxy: {
      '/api': API,
      '/uploads': API,
    },
  },
});
