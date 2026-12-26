import { defineStore } from 'pinia'
import { computed, ref, onBeforeUnmount, onMounted } from 'vue'

export function usePageActions(...actions) {
    const store = useQuickActionsStore()
    onMounted(() => actions.forEach(store.registerAction))
    onBeforeUnmount(() => actions.forEach(action => store.unregisterAction(action.id)))
}

/**
 * Реестр действий страницы для единой кнопки быстрых действий (AppQuickActions).
 * Страницы регистрируют свои действия (иконка + подпись), а сложное действие
 * может открыть подменю через `children` — функцию, возвращающую пункты.
 * Пункт: { id, icon, label, danger, order, action(item), children?, hidden? }
 */
export const useQuickActionsStore = defineStore('quickActions', () => {
    const actions = ref([])

    const registerAction = (action) => {
        if (!action?.id) return
        const index = actions.value.findIndex(item => item.id === action.id)
        if (index >= 0) actions.value[index] = action
        else actions.value = [...actions.value, action]
    }

    const unregisterAction = (id) => {
        actions.value = actions.value.filter(item => item.id !== id)
    }

    const unregisterAll = () => {
        actions.value = []
    }

    const sortedActions = computed(() =>
        [...actions.value]
            .filter(action => action && !action.hidden)
            .sort((a, b) => (a.order ?? 0) - (b.order ?? 0))
    )

    return {
        actions,
        registerAction,
        unregisterAction,
        unregisterAll,
        sortedActions
    }
})