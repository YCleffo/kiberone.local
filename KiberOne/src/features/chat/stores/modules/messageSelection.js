export function useMessageSelection({ messages, getSelectedMessages, parkedSelections }) {
    const toggleSelection = (messageId) => {
        const id = Number(messageId)
        if (!Number.isFinite(id)) return
        const message = messages.value.find((msg) => Number(msg.id) === id)
        if (message) {
            message.isSelected = !message.isSelected
            message.selectionAnimationIndex = message.isSelected ? 0 : null
            if (getSelectedMessages.value.length < 2) {
                resetSelection()
            }
        }
    }

    const resetSelection = () => {
        parkedSelections.clear()
        messages.value.forEach((msg) => {
            msg.isSelected = false
            msg.selectionAnimationIndex = null
        })
    }

    const setDynamicRangeSelection = (startMessageId, endMessageId) => {
        const startId = Number(startMessageId)
        const endId = Number(endMessageId)
        if (!Number.isFinite(startId) || !Number.isFinite(endId)) return

        const startIndex = messages.value.findIndex((msg) => Number(msg.id) === startId)
        const endIndex = messages.value.findIndex((msg) => Number(msg.id) === endId)
        if (startIndex === -1 || endIndex === -1) return

        parkedSelections.clear()
        const from = Math.min(startIndex, endIndex)
        const to = Math.max(startIndex, endIndex)

        messages.value.forEach((msg, index) => {
            const isInRange = index >= from && index <= to
            msg.isSelected = isInRange
            msg.selectionAnimationIndex = isInRange ? Math.abs(index - startIndex) : null
        })

        if (getSelectedMessages.value.length < 2) {
            resetSelection()
        }
    }

    return {
        toggleSelection,
        resetSelection,
        setDynamicRangeSelection
    }
}
