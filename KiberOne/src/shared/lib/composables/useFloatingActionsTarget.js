import { nextTick, onMounted, onUnmounted, ref } from 'vue'

export const APP_FLOATING_ACTIONS_TARGET = '#app-floating-actions'
export const APP_FLOATING_PAGINATION_TARGET = '#app-floating-pagination'

export function useFloatingActionsTarget() {
    const isFloatingActionsReady = ref(false)
    let floatingActionsReadyRaf = null

    const syncFloatingActionsReady = () => {
        isFloatingActionsReady.value = Boolean(
            document.querySelector(APP_FLOATING_ACTIONS_TARGET) &&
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
        floatingActionsTarget: APP_FLOATING_ACTIONS_TARGET,
        floatingPaginationTarget: APP_FLOATING_PAGINATION_TARGET
    }
}
