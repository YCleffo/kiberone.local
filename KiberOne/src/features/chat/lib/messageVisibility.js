// Register/unregister only the DOM nodes Vue actually mounts or removes.
export const createMessageVisibility = ({ getRoot, getChatId, onVisible }) => {
    const elements = new Set()
    let observer = null

    const disconnect = () => {
        observer?.disconnect()
        observer = null
    }
    const refresh = () => {
        disconnect()
        const root = getRoot()
        const chatId = getChatId()
        if (!root || !chatId || document.hidden || typeof IntersectionObserver === 'undefined') return
        const current = new IntersectionObserver((entries) => {
            if (observer !== current || document.hidden || getChatId() !== chatId) return
            for (const entry of entries) {
                if (entry.isIntersecting && elements.has(entry.target)) {
                    onVisible(Number(entry.target.dataset.messageId))
                }
            }
        }, { root, threshold: 0.1 })
        observer = current
        elements.forEach((element) => current.observe(element))
    }

    return {
        refresh,
        disconnect,
        directive: {
            mounted(element) {
                elements.add(element)
                observer?.observe(element)
            },
            unmounted(element) {
                elements.delete(element)
                observer?.unobserve(element)
            }
        }
    }
}
