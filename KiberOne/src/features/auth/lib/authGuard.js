import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { isAdminRole, isStudentAccount } from './roleLabels'

const LEGAL_ROUTE_NAMES = [
    'privacy-policy',
    'user-agreement',
    'personal-data-consent',
    'cookie-policy',
    'notifications-consent'
]

export const authGuard = async (to) => {
    const authStore = useAuthStore()
    const userStore = useUserStore()
    const parentStore = useParentStore()
    const isSessionValid = await authStore.validateStoredSession()

    userStore.syncFromAuthSession()
    parentStore.syncFromAuthSession()

    if (!isSessionValid || (!userStore.isAuthenticated && !parentStore.isAuthenticated)) {
        return { name: 'login' }
    }

    if (authStore.mustChangePassword && to.name !== 'force-password-change') {
        return { name: 'force-password-change' }
    }

    if (authStore.mustChangePassword && to.name === 'force-password-change') {
        return true
    }

    if (parentStore.isAuthenticated) {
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

    const role = userStore.user?.role

    if (
        isStudentAccount(userStore.user) &&
        ![
            'student-home',
            'cyberon',
            'chat',
            'lk-student',
            'homework-student',
            'typing',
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
