import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

export default defineConfig({
    base: './',
    publicDir: false,
    plugins: [
        tailwindcss(),
        {
            name: 'zap-vite-hot-file',
            buildStart() {
                rmSync(resolve(process.cwd(), 'public/hot'), { force: true });
            },
            configureServer(server) {
                const hotFile = resolve(process.cwd(), 'public/hot');
                const cleanupHotFile = () => rmSync(hotFile, { force: true });
                mkdirSync(resolve(process.cwd(), 'public'), { recursive: true });
                process.once('exit', cleanupHotFile);
                server.httpServer?.once('listening', () => {
                    writeFileSync(hotFile, server.config.server.origin);
                });
                server.httpServer?.once('close', cleanupHotFile);
            },
        },
    ],
    server: {
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
        origin: 'http://127.0.0.1:5173',
    },
    build: {
        manifest: 'manifest.json',
        outDir: 'public/build',
        emptyOutDir: true,
        rollupOptions: {
            input: 'resources/js/app.js',
        },
    },
});
