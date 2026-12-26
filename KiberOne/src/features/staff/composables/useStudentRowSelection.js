import { ref, watch } from 'vue'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import { usePageActions } from '@/shared/ui/navigation/stores/quickActionsStore.js'

export function useStudentRowSelection(rows, { id, order, enabled = () => true }) {
    const selection = useSelectionSet(rows)
    const selectionMode = ref(false)

    const clearSelection = () => {
        selection.clearSelection({ notify: false })
        selectionMode.value = false
    }

    const available = () => enabled() && rows.value.length > 0
    watch(available, visible => {
        if (!visible) clearSelection()
    })

    usePageActions(
        {
            id: id + '-selection',
            order,
            icon: 'check',
            label: 'Выделить',
            get hidden() {
                return !available() || selectionMode.value
            },
            action: () => { selectionMode.value = true }
        },
        {
            id: id + '-select-all',
            order: order + 1,
            icon: 'check-double',
            label: 'Выбрать всех',
            get hidden() {
                return !available() || !selectionMode.value || selection.isAllSelected.value
            },
            action: () => selection.selectAll()
        },
        {
            id: id + '-clear-selection',
            order: order + 2,
            icon: 'reset-icon',
            label: 'Снять выделение',
            get hidden() {
                return !selectionMode.value
            },
            action: clearSelection
        }
    )

    return { selection, selectionMode, clearSelection }
}
