export async function openDirectChat(chatStore, router, companion, { replace = false } = {}) {
    if (!companion?.id) return

    const existing = chatStore.chats.find(
        (chat) => chat.type === 'dialog' && Number(chat.companion_id) === Number(companion.id)
    )
    const chat = existing || {
        id: `draft_${companion.id}`,
        is_draft: true,
        type: 'dialog',
        name: `${companion.first_name || ''} ${companion.last_name || ''}`.trim(),
        icon: companion.avatar || null,
        unread_count: 0,
        companion_id: companion.id,
        permissions: companion.permissions,
        companion: {
            id: companion.id,
            first_name: companion.first_name || '',
            last_name: companion.last_name || '',
            avatar: companion.avatar || null,
            email: companion.email || null,
            chat_role: companion.chat_role || null
        }
    }

    const origin = router.currentRoute?.value
    if (String(chatStore.currentChat?.id || '') !== String(chat.id)) {
        await chatStore.setCurrentChat(chat)
    }
    if (router.currentRoute?.value !== origin) return
    if (replace || String(router.currentRoute?.value?.params?.chatId || '') !== String(chat.id)) {
        const location = { name: 'chat', params: { chatId: String(chat.id) } }
        await (replace ? router.replace(location) : router.push(location))
    }
}
