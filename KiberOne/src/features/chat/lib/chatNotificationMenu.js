export function getChatNotificationMenuItems(store, chatId) {
    const settings = store.getSettings(chatId)
    if (store.isChatMuted(chatId)) {
        return [
            { label: store.getStatusLabel(chatId) || 'Нет', disabled: true, icon: 'bell' },
            { label: 'Включить', icon: 'check', action: () => store.enableNotifications(chatId) }
        ]
    }
    return [
        { label: 'Со звуком', icon: settings.soundEnabled ? 'check' : 'bell', action: () => store.setSoundEnabled(chatId, true) },
        { label: 'Без звука', icon: settings.soundEnabled ? 'bell' : 'check', action: () => store.setSoundEnabled(chatId, false) },
        ...[['15 минут', 15], ['1 час', 60], ['8 часов', 480], ['1 день', 1440]].map(([label, minutes]) => ({
            label: 'Пауза · ' + label, icon: 'clock', action: () => store.muteFor(chatId, minutes * 60000)
        })),
        { label: 'Отключить', icon: 'clock-off', action: () => store.disableNotifications(chatId) }
    ]
}
