import { fileURLToPath } from 'node:url'
import { mergeConfig, defineConfig, configDefaults } from 'vitest/config'
import viteConfig from './vite.config'

const execArgv = ['--no-warnings']
if (process.allowedNodeEnvironmentFlags.has('--no-experimental-webstorage')) {
    execArgv.push('--no-experimental-webstorage')
}

export default defineConfig((configEnv) => {
    const resolvedViteConfig = typeof viteConfig === 'function' ? viteConfig(configEnv) : viteConfig

    return mergeConfig(resolvedViteConfig, {
        test: {
            environment: 'jsdom',
            cache: false,
            exclude: [...configDefaults.exclude, 'e2e/**'],
            root: fileURLToPath(new URL('./', import.meta.url)),
            execArgv,
            setupFiles: [fileURLToPath(new URL('./src/tests/setup.js', import.meta.url))]
        }
    })
})
