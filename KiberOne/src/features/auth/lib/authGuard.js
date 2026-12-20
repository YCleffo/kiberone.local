import { useAuthStore } from '@/app/stores/authStore.js'
import { isAdminRole, isStudentAccount } from '@/shared/lib/roleLabels.js'

const LEGAL_ROUTE_NAMES = [
    'privacy-policy',
    'user-agreement',
    'personal-data-consent',
    'cookie-policy',
    'notifications-consent'
]

export const createAuthGuard = (getAuthStore) => async (to) => {
    const authStore = getAuthStore()
    const isSessionValid = await authStore.validateStoredSession()

    if (!isSessionValid || !authStore.account) {
        return { name: 'login' }
    }

    if (authStore.mustChangePassword && to.name !== 'force-password-change') {
        return { name: 'force-password-change' }
    }

    if (authStore.mustChangePassword && to.name === 'force-password-change') {
        return true
    }

    if (authStore.account.actor_type === 'parent') {
        if (
            ![
                'parent-home',
                'homework-parent',
                'progress',
                'notifications',
                ...LEGAL_ROUTE_NAMES
            ].includes(to.name)
        ) {
            return { name: 'parent-home' }
        }
        return true
    }

    const role = authStore.account.role

    if (
        isStudentAccount(authStore.account) &&
        ![
            'student-home',
            'cyberon',
            'chat',
            'lk-student',
            'homework-student',
            'typing',
            'cps',
            'quiz',
            'mafia',
            'progress',
            'notifications',
            'settings',
            ...LEGAL_ROUTE_NAMES
        ].includes(to.name)
    ) {
        return { name: 'student-home' }
    }

    const isStaffAdmin =
        authStore.account?.actor_type === 'staff' && isAdminRole(authStore.account?.role || role)

    if ((to.name === 'administration' || to.meta?.requiresAdmin) && !isStaffAdmin) {
        return { name: 'lk' }
    }

    return true
}

export const authGuard = createAuthGuard(useAuthStore)

export async function resolveAuthenticatedLogin(authStore) {
    const valid = await authStore.validateStoredSession()
    if (!valid || !authStore.account) return undefined
    if (authStore.mustChangePassword) return { name: 'force-password-change' }
    if (authStore.account.actor_type === 'parent') return { name: 'parent-home' }
    return { name: isStudentAccount(authStore.account) ? 'student-home' : 'home' }
}
