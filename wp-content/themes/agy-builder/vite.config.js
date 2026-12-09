import fs from 'node:fs';
import path from 'node:path';
import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';

const hotFile = path.resolve(__dirname, 'public/hot');

/**
 * Minimal Sage/Laravel-style Vite hotfile plugin so WordPress/SageBridge
 * automatically detects the Vite HMR dev server when `npm run dev` is running.
 */
function agyHotFilePlugin() {
  return {
    name: 'agy-sage-hot-file',
    configureServer(server) {
      server.httpServer?.once('listening', () => {
        const addr = server.httpServer.address();
        const port = typeof addr === 'object' && addr ? addr.port : 5173;
        fs.mkdirSync(path.dirname(hotFile), { recursive: true });
        fs.writeFileSync(hotFile, `http://localhost:${port}`);
      });

      const cleanup = () => {
        if (fs.existsSync(hotFile)) {
          fs.unlinkSync(hotFile);
        }
      };
      process.on('exit', cleanup);
      process.on('SIGINT', () => {
        cleanup();
        process.exit();
      });
    },
  };
}

export default defineConfig({
  base: './',
  plugins: [tailwindcss(), agyHotFilePlugin()],
  build: {
    outDir: 'public/build',
    emptyOutDir: true,
    manifest: 'manifest.json',
    rollupOptions: {
      input: {
        app: path.resolve(__dirname, 'resources/js/app.js'),
        styles: path.resolve(__dirname, 'resources/css/app.css'),
        editor: path.resolve(__dirname, 'resources/css/editor.css'),
      },
    },
  },
  server: {
    host: '0.0.0.0',
    port: 5173,
    strictPort: true,
    cors: true,
  },
});
