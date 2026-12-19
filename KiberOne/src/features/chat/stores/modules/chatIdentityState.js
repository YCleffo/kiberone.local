let chatIdentityUserId = null

export function setChatIdentityUserId(userId) {
    const normalized = Number(userId)
    chatIdentityUserId =
        Number.isFinite(normalized) && normalized > 0 ? normalized : null
}

export function getChatIdentityUserId() {
    return chatIdentityUserId
}

export function resetChatIdentityUserId() {
    chatIdentityUserId = null
}
