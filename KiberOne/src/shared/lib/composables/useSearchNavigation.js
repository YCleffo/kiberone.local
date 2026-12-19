import { useRouter } from 'vue-router'
import { getSearchResultIcon, getSearchResultLabel } from '@/app/search/searchResultMeta.js'

/**
 * Returns theme color associated with a search entity type.
 * @param {string} type
 * @returns {string} CSS color expression
 */
export function getSearchResultTypeColor(type) {
    const map = {
        student: 'var(--interactive-color)',
        parent: 'var(--main-color)',
        group: 'var(--main-color)',
        homework: 'var(--main-color)',
        admin: 'var(--main-color)',
        task: 'var(--main-color)',
        note: 'var(--main-color)',
        module: 'var(--main-color)'
    }
    return map[type] || 'var(--main-color)'
}

/**
 * Composable for handling navigation and quick actions from search results.
 *
 * @param {Object} [options]
 * @param {import('vue-router').Router} [options.router]
 * @param {Function} [options.onSelect] Optional callback invoked after navigation (e.g. close spotlight)
 */
export function useSearchNavigation(options = {}) {
    const router = options.router || useRouter()

    const selectResult = (result, onDone) => {
        if (!result) return

        if (result.type === 'student' || result.type === 'parent' || result.type === 'note') {
            const studentId = result.type === 'parent' ? result.id : result.student_id || result.id
            router.push({ name: 'students', query: { studentId } })
        } else if (result.type === 'group') {
            router.push({ name: 'group', query: { id: result.id } })
        } else if (result.type === 'homework') {
            router.push({ name: 'homework-tutor', query: { id: result.id } })
        } else if (result.type === 'admin') {
            router.push({ name: 'staff-profile', params: { staffId: result.id } })
        } else if (result.type === 'task') {
            router.push({ name: 'home', query: { task_id: result.id } })
        } else if (result.type === 'module') {
            router.push({ name: 'module', query: { id: result.id } })
        }

        if (typeof onDone === 'function') {
            onDone(result)
        } else if (typeof options.onSelect === 'function') {
            options.onSelect(result)
        }
    }

    const quickAction = (item, action, onDone) => {
        if (!item) return

        if (action === 'chat') {
            const userId = item.type === 'parent' ? item.id : item.student_id || item.id
            router.push({ name: 'chat-profile', params: { userId } })
            if (typeof onDone === 'function') {
                onDone(item, action)
            } else if (typeof options.onSelect === 'function') {
                options.onSelect(item, action)
            }
        } else if (action === 'call') {
            if (item.phone) {
                window.location.href = `tel:${item.phone}`
            }
        }
    }

    return {
        selectResult,
        quickAction,
        getIconForType: getSearchResultIcon,
        getTypeLabel: getSearchResultLabel,
        getTypeColor: getSearchResultTypeColor
    }
}
