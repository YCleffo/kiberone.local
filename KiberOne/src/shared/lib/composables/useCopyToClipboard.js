import { onScopeDispose, ref } from 'vue'
import { copyToClipboard } from '@/shared/lib/clipboard.js'

export function useCopyToClipboard({ duration = 2000 } = {}) {
    const feedback = ref('')
    let timer = null
    let revision = 0

    const clear = () => {
        revision++
        clearTimeout(timer)
        timer = null
        feedback.value = ''
    }

    const copy = async (text, successFeedback = 'Скопировано', failureFeedback = '') => {
        const current = ++revision
        const copied = await copyToClipboard(text)
        if (current !== revision) return false
        clearTimeout(timer)
        feedback.value = copied ? successFeedback : failureFeedback
        if (duration > 0) timer = setTimeout(clear, duration)
        return copied
    }

    onScopeDispose(clear)
    return { feedback, copy, clear }
}
