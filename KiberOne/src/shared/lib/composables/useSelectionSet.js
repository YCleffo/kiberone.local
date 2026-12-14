import { computed, ref, unref } from 'vue'

const resolveSource = (source) => {
    if (typeof source === 'function') return source()
    return unref(source)
}

const normalizeIds = (ids) => (Array.isArray(ids) ? ids : []).map(String)

export function useSelectionSet(source = [], options = {}) {
    const getId = options.getId || ((item) => item?.id ?? item)
    const selectedIds = ref(new Set(normalizeIds(resolveSource(options.initialSelected))))

    const items = computed(() => {
        const resolved = resolveSource(source)
        return Array.isArray(resolved) ? resolved : []
    })

    const getItemId = (item) => String(getId(item))

    const selectedItems = computed(() =>
        items.value.filter((item) => selectedIds.value.has(getItemId(item)))
    )
    const selectedItem = computed(() => selectedItems.value[0] || null)
    const selectedCount = computed(() => selectedIds.value.size)
    const hasSelection = computed(() => selectedIds.value.size > 0)
    const isAllSelected = computed(
        () =>
            items.value.length > 0 &&
            items.value.every((item) => selectedIds.value.has(getItemId(item)))
    )

    const notifyChange = () => {
        if (typeof options.onChange === 'function') {
            options.onChange([...selectedIds.value], selectedItems.value)
        }
    }

    const setSelectedIds = (ids, config = {}) => {
        selectedIds.value = new Set(normalizeIds(ids))
        if (config.notify !== false) notifyChange()
    }

    const isSelected = (item) => selectedIds.value.has(getItemId(item))

    const clearSelection = (config = {}) => {
        selectedIds.value = new Set()
        if (config.notify !== false) notifyChange()
    }

    const toggleSelect = (item) => {
        const id = getItemId(item)
        const next = new Set(selectedIds.value)
        if (next.has(id)) {
            next.delete(id)
        } else {
            next.add(id)
        }
        selectedIds.value = next
        notifyChange()
    }

    const selectSingle = (item) => {
        selectedIds.value = new Set([getItemId(item)])
        notifyChange()
    }

    const selectAll = (targetItems = items.value, config = {}) => {
        const next = config.merge === true ? new Set(selectedIds.value) : new Set()
        targetItems.forEach((item) => next.add(getItemId(item)))
        selectedIds.value = next
        notifyChange()
    }

    const deselectAll = (targetItems = items.value) => {
        const next = new Set(selectedIds.value)
        targetItems.forEach((item) => next.delete(getItemId(item)))
        selectedIds.value = next
        notifyChange()
    }

    const toggleSelectAll = (targetItems = items.value, config = {}) => {
        const targetList = Array.isArray(targetItems) ? targetItems : []
        const allTargetSelected =
            targetList.length > 0 &&
            targetList.every((item) => selectedIds.value.has(getItemId(item)))

        if (allTargetSelected) {
            deselectAll(targetList)
            return
        }

        selectAll(targetList, config)
    }

    const selectRange = (targetItems, fromId, toItem, config = {}) => {
        const targetList = Array.isArray(targetItems) ? targetItems : []
        const normalizedFromId = String(fromId)
        const toId = getItemId(toItem)
        const fromIndex = targetList.findIndex((item) => getItemId(item) === normalizedFromId)
        const toIndex = targetList.findIndex((item) => getItemId(item) === toId)

        if (fromIndex === -1 || toIndex === -1) {
            selectSingle(toItem)
            return
        }

        const start = Math.min(fromIndex, toIndex)
        const end = Math.max(fromIndex, toIndex)
        const next = config.merge === false ? new Set() : new Set(selectedIds.value)

        for (let index = start; index <= end; index++) {
            next.add(getItemId(targetList[index]))
        }

        selectedIds.value = next
        notifyChange()
    }

    return {
        selectedIds,
        selectedItems,
        selectedItem,
        selectedCount,
        hasSelection,
        isAllSelected,
        getItemId,
        isSelected,
        setSelectedIds,
        clearSelection,
        toggleSelect,
        selectSingle,
        selectAll,
        deselectAll,
        toggleSelectAll,
        selectRange
    }
}
