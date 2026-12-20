import schoolConsole from '@/shared/lib/schoolConsole.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'

export const handleApiError = (error, contextLabel) => {
    if (error && (error.name === 'CanceledError' || error.message === 'canceled')) {
        return
    }
    const toastStore = useToastStore()
    if (error.response) {
        const serverMessage = error.response.data?.message || error.response.data?.error?.message
        const status = error.response.status
        let userFriendlyMsg = `${contextLabel}: `
        if (status === 403) {
            userFriendlyMsg += 'Доступ запрещен'
        } else if (status === 404) {
            userFriendlyMsg += 'Не найдено'
        } else {
            userFriendlyMsg += serverMessage || 'Произошла ошибка на сервере'
        }
        toastStore.addToast({
            groupKey: 'chat-error',
            message: userFriendlyMsg,
            formatMessage: (count) => {
                const extra = Math.max(0, count - 1)
                const suffix = extra > 0 ? ` (+${extra})` : ''
                return `${userFriendlyMsg}${suffix}`
            },
            duration: 2500
        })
        schoolConsole.error(`Ошибка интерфейса чата: ${contextLabel}`, {
            status,
            data: error.response.data
        })
    } else if (error.request) {
        schoolConsole.warn(`Транспортная ошибка чата: ${contextLabel}`, error.message)
        toastStore.addToast({
            groupKey: 'chat-network-error',
            message: `${contextLabel}: нет соединения с сервером`,
            duration: 3500
        })
    } else {
        schoolConsole.error(`Ошибка чата: ${contextLabel}`, error.message)
        toastStore.addToast({
            groupKey: 'chat-client-error',
            message: `${contextLabel}: не удалось выполнить действие`,
            duration: 3500
        })
    }
}
