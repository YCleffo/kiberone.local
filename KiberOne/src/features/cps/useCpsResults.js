import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig.js'
import { calculateCps } from './useCpsSession.js'

export function useCpsResults() {
    const auth = useAuthStore()
    const toast = useToastStore()
    const ownerKey = () => `${auth.account?.actor_type}:${auth.account?.id}`
    const owner = ownerKey()
    const storageKey = `kiberone.cps.pending.${owner}`
    const saved = ref([])
    const best = ref([])
    const pending = ref([])
    const loading = ref(false)
    const saving = ref(false)
    const failure = ref('')
    let disposed = false

    try {
        const stored = JSON.parse(localStorage.getItem(storageKey) || '[]')
        if (Array.isArray(stored)) pending.value = stored
    } catch {
        // The current attempt stays available in memory if storage is unavailable.
    }

    const updatePendingStorage = () => {
        try {
            localStorage.setItem(storageKey, JSON.stringify(pending.value))
        } catch {
            // A network retry is still possible while the page is open.
        }
    }

    const acceptHistory = (response) => {
        const data = unwrapApiData(response)
        saved.value = data.records || []
        best.value = data.best || []
        const savedIds = new Set(saved.value.map((row) => row.attempt_id))
        pending.value = pending.value.filter((row) => !savedIds.has(row.attempt_id))
        updatePendingStorage()
    }

    const records = computed(() => [
        ...pending.value.slice().reverse().map((row) => ({
            ...row,
            id: row.attempt_id,
            cps: calculateCps(row.clicks, row.elapsed_ms),
            pending: true
        })),
        ...saved.value
    ])

    const personalBests = computed(() => {
        const entries = new Map(best.value.map((row) => [`${row.mode}:${row.target}`, row]))
        for (const row of pending.value) {
            const key = `${row.mode}:${row.target}`
            const previous = entries.get(key)
            if (!previous || (row.mode === 'time' ? row.clicks > previous.clicks : row.elapsed_ms < previous.elapsed_ms)) {
                entries.set(key, { ...row, cps: calculateCps(row.clicks, row.elapsed_ms) })
            }
        }
        return [...entries.values()]
    })

    async function syncPending() {
        if (loading.value || saving.value || !pending.value.length || disposed || ownerKey() !== owner) return
        saving.value = true
        failure.value = ''
        try {
            while (pending.value.length && !disposed && ownerKey() === owner) {
                const { attempt_id, mode, target, clicks, elapsed_ms } = pending.value[0]
                const response = await api.post(apiConfig.cpsResults, {
                    attempt_id, mode, target, clicks, elapsed_ms
                }, { suppressErrorModal: true })
                if (disposed || ownerKey() !== owner) return
                acceptHistory(response)
                pending.value = pending.value.filter((row) => row.attempt_id !== attempt_id)
                updatePendingStorage()
                if (!disposed) toast.addToast({ message: 'Результат CPS сохранён', groupKey: 'cps-saved' })
            }
        } catch (error) {
            failure.value = getApiErrorMessage(error, 'Не удалось сохранить результат. Повторите попытку.')
        } finally {
            saving.value = false
        }
    }

    async function loadHistory() {
        if (loading.value || saving.value) return
        loading.value = true
        failure.value = ''
        try {
            const response = await api.get(apiConfig.cpsResults, { suppressErrorModal: true })
            if (!disposed && ownerKey() === owner) acceptHistory(response)
        } catch (error) {
            failure.value = getApiErrorMessage(error, 'Не удалось загрузить рекорды.')
        } finally {
            loading.value = false
        }
        await syncPending()
    }

    function addResult(result) {
        pending.value.push(result)
        updatePendingStorage()
        void syncPending()
    }

    async function deleteResult(row) {
        if (loading.value || saving.value) return
        await confirmAction({
            title: 'Удалить результат?',
            message: 'Эта попытка и её рекорд будут удалены из истории.',
            variant: 'danger',
            confirmText: 'Удалить',
            action: async () => {
                try {
                    if (row.pending) {
                        pending.value = pending.value.filter((item) => item.attempt_id !== row.attempt_id)
                        updatePendingStorage()
                    } else {
                        acceptHistory(await api.delete(apiConfig.deleteCpsResult(row.id)))
                    }
                    return true
                } catch (error) {
                    useErrorModalStore().openErrorModal(getApiErrorMessage(error, 'Не удалось удалить результат.'))
                    return false
                }
            },
            successMessage: 'Результат удалён'
        })
    }

    async function deleteSelected(rows) {
        const list = Array.isArray(rows) ? rows.filter(Boolean) : []
        if (loading.value || saving.value || !list.length) return
        await confirmAction({
            title: 'Удалить выбранные результаты?',
            message: `Будет удалено попыток: ${list.length}.`,
            variant: 'danger',
            confirmText: 'Удалить',
            action: async () => {
                try {
                    let lastResponse = null
                    for (const row of list) {
                        if (row.pending) {
                            pending.value = pending.value.filter((item) => item.attempt_id !== row.attempt_id)
                            updatePendingStorage()
                        } else {
                            lastResponse = await api.delete(apiConfig.deleteCpsResult(row.id))
                        }
                    }
                    if (lastResponse) acceptHistory(lastResponse)
                    return true
                } catch (error) {
                    useErrorModalStore().openErrorModal(getApiErrorMessage(error, 'Не удалось удалить результаты.'))
                    return false
                }
            },
            successMessage: 'Результаты удалены'
        })
    }

    async function clearHistory() {
        if (loading.value || saving.value) return
        await confirmAction({
            title: 'Очистить историю CPS?',
            message: 'Все попытки и личные рекорды будут удалены.',
            variant: 'danger',
            confirmText: 'Очистить',
            action: async () => {
                try {
                    const response = await api.delete(apiConfig.cpsResults)
                    pending.value = []
                    acceptHistory(response)
                    return true
                } catch (error) {
                    useErrorModalStore().openErrorModal(getApiErrorMessage(error, 'Не удалось очистить историю.'))
                    return false
                }
            },
            successMessage: 'История CPS очищена'
        })
    }

    onMounted(loadHistory)
    onBeforeUnmount(() => { disposed = true })

    return { records, personalBests, loading, saving, failure, pending, addResult, loadHistory, deleteResult, deleteSelected, clearHistory }
}
