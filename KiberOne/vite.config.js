import { fileURLToPath, URL } from 'node:url'
import { dirname, resolve } from 'node:path'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import fs from 'node:fs'

const currentDir = dirname(fileURLToPath(import.meta.url))
const devPort = 5180
const devHttpsKey = process.env.DEV_HTTPS_KEY_PATH || ''
const devHttpsCert = process.env.DEV_HTTPS_CERT_PATH || ''
const devHttps =
    devHttpsKey && devHttpsCert && fs.existsSync(devHttpsKey) && fs.existsSync(devHttpsCert)
        ? { key: fs.readFileSync(devHttpsKey), cert: fs.readFileSync(devHttpsCert) }
        : false
const apiTarget = process.env.VITE_DEV_API_TARGET || 'http://127.0.0.1:8080'

export default defineConfig(({ mode }) => ({
    base: process.env.VITE_APP_BASE || '/',
    plugins: [vue()],
    server: {
        port: devPort,
        host: process.env.VITE_DEV_SERVER_HOST || '0.0.0.0',
        strictPort: true,
        allowedHosts: true,
        watch: {
            // Атомарные записи редактора/агентов создают временные .tmpdir-файлы;
            // на Windows попытка смотреть их роняет watcher (EBUSY).
            ignored: ['**/node_modules/**', '**/.git/**', '**/.*.tmpdir/**', '**/*.tmp']
        },
        hmr: {
            protocol: devHttps ? 'wss' : 'ws',
            host: process.env.VITE_DEV_HMR_HOST || undefined,
            clientPort: devPort
        },
        https: devHttps,
        headers: {
            'Permissions-Policy': 'camera=(self), microphone=(self), display-capture=()'
        },
        proxy: {
            '/api': { target: apiTarget, changeOrigin: true, secure: false },
            '/uploads': { target: apiTarget, changeOrigin: true, secure: false }
        }
    },
    preview: {
        proxy: {
            '/api': { target: apiTarget, changeOrigin: true, secure: false },
            '/uploads': { target: apiTarget, changeOrigin: true, secure: false },
            '/backend': {
                target: apiTarget,
                changeOrigin: true,
                secure: false,
                rewrite: (path) => path.replace(/^\/backend(?=\/|$)/, '') || '/'
            }
        }
    },
    resolve: {
        alias: {
            '@app': fileURLToPath(new URL('./src/app', import.meta.url)),
            '@auth': fileURLToPath(new URL('./src/features/auth', import.meta.url)),
            '@chat': fileURLToPath(new URL('./src/features/chat', import.meta.url)),
            '@features': fileURLToPath(new URL('./src/features', import.meta.url)),
            '@homework': fileURLToPath(new URL('./src/features/homework', import.meta.url)),
            '@legal': fileURLToPath(new URL('./src/features/legal', import.meta.url)),
            '@media': fileURLToPath(new URL('./src/features/media', import.meta.url)),
            '@notifications': fileURLToPath(
                new URL('./src/features/notifications', import.meta.url)
            ),
            '@student': fileURLToPath(new URL('./src/features/student', import.meta.url)),
            '@parent': fileURLToPath(new URL('./src/features/parent', import.meta.url)),
            '@profile': fileURLToPath(new URL('./src/features/profile', import.meta.url)),
            '@settings': fileURLToPath(new URL('./src/features/settings', import.meta.url)),
            '@staff': fileURLToPath(new URL('./src/features/staff', import.meta.url)),
            '@shared': fileURLToPath(new URL('./src/shared', import.meta.url)),
            '@vendor': fileURLToPath(new URL('./src/vendor', import.meta.url)),
            '@': fileURLToPath(new URL('./src', import.meta.url))
        }
    },
    esbuild: {
        drop: mode === 'production' ? ['console', 'debugger'] : []
    },
    build: {
        assetsDir: 'assetsVUE',
        outDir: resolve(currentDir, 'dist'),
        emptyOutDir: true,
        sourcemap: false,
        chunkSizeWarningLimit: 2000,
        rollupOptions: {
            onwarn(warning, warn) {
                if (warning.code === 'CIRCULAR_DEPENDENCY') return
                if (
                    warning.message?.includes(
                        'dynamic import will not move module into another chunk'
                    )
                )
                    return
                warn(warning)
            },
            output: {
                manualChunks(id) {
                    if (id.includes('node_modules')) return 'vendor'
                }
            }
        }
    }
}))
