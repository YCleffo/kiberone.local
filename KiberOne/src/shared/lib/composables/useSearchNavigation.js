import { useRouter } from 'vue-router'

/**
 * Returns theme color associated with a search entity type.
 * @param {string} type
 * @returns {string} CSS color expression
 */
export function getSearchResultTypeColor(type) {
    return type === 'student' ? 'var(--interactive-color)' : 'var(--main-color)'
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

    const selectResult = (result) => {
        if (!result) return

        if (result.type === 'student' || (result.type === 'parent' && result.student_id)) {
            const studentId = result.student_id || result.id
            router.push({ name: 'students', query: { studentId } })
        } else if (result.type === 'parent') {
            router.push({ name: 'administration-parents', query: { parentId: result.id } })
        } else if (result.type === 'group') {
            router.push({ name: 'group', query: { group: result.id } })
        } else if (result.type === 'homework') {
            router.push({ name: 'homework-tutor', query: { id: result.id } })
        } else if (result.type === 'admin') {
            router.push({ name: 'staff-profile', params: { staffId: result.id } })
        } else if (result.type === 'task') {
            router.push({ name: 'home', query: { task_id: result.id } })
        } else if (result.type === 'module') {
            router.push({ name: 'module', query: { tab: 'catalog', catalogId: result.id } })
        } else {
            return
        }

        options.onSelect?.(result)
    }

    const openChat = (item) => {
        if (!item?.chat_user_id) return
        router.push({ name: 'chat', query: { to: item.chat_user_id } })
        options.onSelect?.(item)
    }

    return {
        selectResult,
        openChat
    }
}
