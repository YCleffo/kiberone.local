import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { CHAT_PAGE_SIZE } from '@/shared/lib/pagination.js'
import { normalizeMessage, unwrapMessageList } from '@/features/chat/lib/messagePayload.js'

export async function fetchChatHistory(chatId, { signal } = {}) {
    if (!chatId || String(chatId).startsWith('draft_')) return []
    const messages = new Map()
    let beforeId = null
    while (true) {
        const response = await api.get(beforeId === null ? apiConfig.getMessages : apiConfig.getMessagesBefore, {
            params: {
                chat_id: chatId,
                limit: CHAT_PAGE_SIZE,
                ...(beforeId === null ? { offset: 0 } : { before_id: beforeId })
            },
            signal
        })
        const page = unwrapMessageList(response.data, null)
        if (!Array.isArray(page)) throw new Error('Не удалось получить историю чата')
        for (const raw of page) messages.set(String(raw.id), normalizeMessage(raw))
        if (page.length < CHAT_PAGE_SIZE) break
        const nextId = Math.min(...page.map((message) => Number(message.id)))
        if (!Number.isFinite(nextId) || nextId <= 0 || (beforeId !== null && nextId >= beforeId)) {
            throw new Error('Не удалось загрузить продолжение истории')
        }
        beforeId = nextId
    }
    return [...messages.values()].sort((a, b) => Number(a.id) - Number(b.id))
}
