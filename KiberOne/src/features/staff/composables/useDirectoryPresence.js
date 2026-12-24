import { onMounted, onBeforeUnmount, watch } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { unwrapApiData } from '@/shared/lib/http/apiHelpers.js'

export function useDirectoryPresence(ids, chatStore) {
    let mounted = false
    let timer = null
    let controller = null
    let refreshRequested = false

    const refresh = async () => {
        if (!mounted || document.hidden || navigator.onLine === false) return
        if (controller) {
            refreshRequested = true
            return
        }
        clearTimeout(timer)
        controller = new AbortController()
        const signal = controller.signal
        try {
            const unique = [...new Set(ids.value)].filter((id) => id > 0)
            for (let offset = 0; offset < unique.length; offset += 200) {
                const response = await api.get(apiConfig.getPresenceBatch, {
                    params: { ids: unique.slice(offset, offset + 200).join(',') },
                    signal,
                    suppressErrorModal: true
                })
                if (signal.aborted) return
                const presence = unwrapApiData(response)?.presence || {}
                chatStore.usersLastVisit = { ...chatStore.usersLastVisit, ...presence }
            }
        } catch {
            // Retry on the next poll or when the connection resumes.
        } finally {
            controller = null
            if (mounted) {
                const delay = refreshRequested ? 0 : 30000 + Math.random() * 5000
                refreshRequested = false
                timer = setTimeout(refresh, delay)
            }
        }
    }

    watch(() => ids.value.join(','), refresh)
    onMounted(() => {
        mounted = true
        document.addEventListener('visibilitychange', refresh)
        window.addEventListener('online', refresh)
        void refresh()
    })
    onBeforeUnmount(() => {
        mounted = false
        clearTimeout(timer)
        controller?.abort()
        document.removeEventListener('visibilitychange', refresh)
        window.removeEventListener('online', refresh)
    })
}
