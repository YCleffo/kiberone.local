import { nextTick, onMounted, onUnmounted, ref } from 'vue'

const APP_QUICK_ACTIONS_TARGET = '#app-quick-actions'
const APP_FLOATING_PAGINATION_TARGET = '#app-floating-pagination'

export function useFloatingActionsTarget() {
    const isFloatingActionsReady = ref(false)
    let floatingActionsReadyRaf = null

    const syncFloatingActionsReady = () => {
        isFloatingActionsReady.value = Boolean(
            document.querySelector(APP_FLOATING_PAGINATION_TARGET)
        )

        if (!isFloatingActionsReady.value) {
            floatingActionsReadyRaf = requestAnimationFrame(syncFloatingActionsReady)
        }
    }

    onMounted(async () => {
        await nextTick()
        syncFloatingActionsReady()
    })

    onUnmounted(() => {
        isFloatingActionsReady.value = false

        if (floatingActionsReadyRaf) {
            cancelAnimationFrame(floatingActionsReadyRaf)
            floatingActionsReadyRaf = null
        }
    })

    return {
        isFloatingActionsReady,
        floatingActionsTarget: APP_QUICK_ACTIONS_TARGET,
        floatingPaginationTarget: APP_FLOATING_PAGINATION_TARGET
    }
}
