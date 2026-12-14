import { confirmAction } from '@/shared/lib/composables/useConfirm.js'

const entries = new Map()
let sequence = 0
let promptOpen = false

export function registerUnsavedChanges(isDirty, options = {}) {
    if (typeof isDirty !== 'function') return () => {}
    const id = ++sequence
    entries.set(id, {
        isDirty,
        title: options.title || 'Несохранённые изменения',
        message:
            options.message ||
            'У вас есть несохранённые изменения. Вы уверены, что хотите уйти без сохранения?'
    })
    return () => entries.delete(id)
}

export function getDirtyEntries() {
    const dirty = []
    for (const entry of entries.values()) {
        try {
            if (entry.isDirty()) dirty.push(entry)
        } catch {
            // Ignore broken dirty getters from unmounting components
        }
    }
    return dirty
}

export function hasUnsavedChanges() {
    return getDirtyEntries().length > 0
}

export async function confirmDiscardUnsavedChanges() {
    const dirty = getDirtyEntries()
    if (dirty.length === 0) return true
    if (promptOpen) return false
    promptOpen = true
    try {
        const entry = dirty[0]
        const confirmed = await confirmAction({
            title: entry.title || 'Несохранённые изменения',
            message: entry.message,
            variant: 'warning',
            confirmText: 'Выйти',
            cancelText: 'Остаться',
            action: () => true
        })
        return confirmed === true
    } finally {
        promptOpen = false
    }
}

export function clearUnsavedChanges() {
    entries.clear()
}
