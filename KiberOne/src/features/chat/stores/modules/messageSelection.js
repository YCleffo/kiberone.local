export function useMessageSelection({ messages, parkedSelections }) {
    const toggleSelection = (messageId) => {
        const id = Number(messageId)
        if (!Number.isFinite(id)) return
        const message = messages.value.find((msg) => Number(msg.id) === id)
        if (message && !message._pending && !message._failed) {
            message.isSelected = !message.isSelected
            message.selectionAnimationIndex = message.isSelected ? 0 : null
        }
    }

    const resetSelection = () => {
        parkedSelections.clear()
        messages.value.forEach((msg) => {
            msg.isSelected = false
            msg.selectionAnimationIndex = null
        })
    }

    const setDynamicRangeSelection = (startMessageId, endMessageId, gesture = null) => {
        const startId = Number(startMessageId)
        const endId = Number(endMessageId)
        if (!Number.isFinite(startId) || !Number.isFinite(endId)) return
        if (!gesture) {
            const ids = new Set(messages.value.map((message) => Number(message.id)))
            if (!ids.has(startId) || !ids.has(endId)) return
            parkedSelections.clear()
        }

        const from = Math.min(startId, endId)
        const to = Math.max(startId, endId)
        const baseline = gesture?.baseline || new Map()
        const select = gesture?.select ?? true
        const inRange = (id) => id >= from && id <= to
        const shouldSelect = (id) => inRange(id) ? select : baseline.has(id)
        const loadedIds = new Set()

        for (const msg of messages.value) {
            const id = Number(msg.id)
            loadedIds.add(id)
            if (!Number.isFinite(id) || msg._pending || msg._failed) continue
            const selected = shouldSelect(id)
            if (msg.isSelected !== selected) {
                msg.isSelected = selected
                msg.selectionAnimationIndex = selected ? 0 : null
            }
        }

        // A virtual history page may have been trimmed while the gesture is active.
        for (const [key, msg] of parkedSelections) {
            if (!shouldSelect(Number(key))) parkedSelections.delete(key)
            else msg.isSelected = true
        }
        for (const [id, msg] of baseline) {
            if (!loadedIds.has(id) && shouldSelect(id) && !parkedSelections.has(String(id))) {
                parkedSelections.set(String(id), { ...msg, isSelected: true, selectionAnimationIndex: 0 })
            }
        }
    }

    return {
        toggleSelection,
        resetSelection,
        setDynamicRangeSelection
    }
}
