import { reactive, readonly } from 'vue'
import { useToastStore } from '@/app/stores/interface/toastStore.js'

const state = reactive({
    isOpen: false,
    title: 'Подтверждение',
    message: '',
    variant: 'danger',
    confirmText: 'Подтвердить',
    cancelText: 'Отмена',
    loading: false,
    queueCount: 0,
    resolve: null,
    actionHandler: null,
    cancelHandler: null
})

const defaultConfirmText = (variant) => {
    return variant === 'danger' ? 'Удалить' : 'Подтвердить'
}

const confirmQueue = []
let activeItem = null

function enqueueConfirm(options, isAction) {
    if (typeof options === 'string') {
        options = { message: options }
    }

    return new Promise((resolve, reject) => {
        const item = {
            options: { ...options },
            isAction,
            resolve,
            reject
        }

        confirmQueue.push(item)
        state.queueCount = confirmQueue.length

        if (!activeItem) {
            showNextConfirm()
        }
    })
}

function showNextConfirm() {
    if (confirmQueue.length === 0) {
        activeItem = null
        state.isOpen = false
        state.loading = false
        state.actionHandler = null
        state.cancelHandler = null
        state.resolve = null
        state.queueCount = 0
        return
    }

    activeItem = confirmQueue.shift()
    state.queueCount = confirmQueue.length
    const { options, isAction, resolve, reject } = activeItem

    state.title = options.title ?? 'Подтверждение'
    state.message = options.message ?? ''
    state.variant = options.variant ?? 'danger'
    state.confirmText = options.confirmText ?? defaultConfirmText(state.variant)
    state.cancelText = options.cancelText ?? 'Отмена'
    state.loading = false
    state.isOpen = true

    if (isAction && typeof options.action === 'function') {
        state.resolve = null
        state.actionHandler = async () => {
            try {
                state.loading = true
                const result = await options.action()

                if (result === false) {
                    cleanupAndShowNext()
                    resolve(false)
                    return
                }

                cleanupAndShowNext()

                if (options.successMessage) {
                    const msg =
                        typeof options.successMessage === 'function'
                            ? options.successMessage(result)
                            : options.successMessage
                    try {
                        const title = options.successTitle ?? 'Готово'
                        const message = ['Успех', 'Успех:', 'Готово'].includes(title) ? msg : title
                        useToastStore().addToast({ message })
                    } catch {
                        // Pinia store not initialized or available
                    }
                }

                resolve(result !== undefined ? result : true)
            } catch (error) {
                cleanupAndShowNext()
                reject(error)
            }
        }

        state.cancelHandler = () => {
            cleanupAndShowNext()
            resolve(false)
        }
    } else {
        state.actionHandler = null
        state.cancelHandler = null
        state.resolve = resolve
    }
}

function cleanupAndShowNext() {
    activeItem = null
    state.loading = false
    state.actionHandler = null
    state.cancelHandler = null
    state.resolve = null

    if (confirmQueue.length > 0) {
        showNextConfirm()
    } else {
        state.isOpen = false
        state.queueCount = 0
    }
}

const handleConfirm = async () => {
    if (state.loading) return

    if (state.actionHandler) {
        await state.actionHandler()
        return
    }

    if (activeItem && activeItem.resolve) {
        const resolve = activeItem.resolve
        cleanupAndShowNext()
        resolve(true)
        return
    }

    cleanupAndShowNext()
}

const handleCancel = () => {
    if (state.loading) return

    if (state.cancelHandler) {
        state.cancelHandler()
        return
    }

    if (activeItem && activeItem.resolve) {
        const resolve = activeItem.resolve
        cleanupAndShowNext()
        resolve(false)
        return
    }

    cleanupAndShowNext()
}

function cancelAll() {
    if (state.loading) return

    if (activeItem && activeItem.resolve) {
        activeItem.resolve(false)
    }

    while (confirmQueue.length > 0) {
        const item = confirmQueue.shift()
        item.resolve(false)
    }

    cleanupAndShowNext()
}

function resetConfirmQueue() {
    activeItem = null
    confirmQueue.length = 0
    state.isOpen = false
    state.loading = false
    state.actionHandler = null
    state.cancelHandler = null
    state.resolve = null
    state.queueCount = 0
}

export function useConfirm() {
    const confirm = (options = {}) => {
        return enqueueConfirm(options, false)
    }

    const confirmFn = confirm
    confirmFn.confirm = confirm
    confirmFn.confirmAction = confirmAction
    confirmFn.state = readonly(state)
    confirmFn.handleConfirm = handleConfirm
    confirmFn.handleCancel = handleCancel
    confirmFn.cancelAll = cancelAll
    confirmFn.resetConfirmQueue = resetConfirmQueue

    return confirmFn
}

export async function confirmAction(options = {}) {
    if (typeof options === 'string') {
        options = { message: options }
    }

    if (typeof options.action !== 'function') {
        return enqueueConfirm(options, false)
    }

    return enqueueConfirm(options, true)
}
