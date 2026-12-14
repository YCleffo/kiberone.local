import { describe, it, expect, beforeEach, vi } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { authGuard } from '@/features/auth/lib/authGuard.js'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: {
        get: vi.fn(),
        post: vi.fn()
    }
}))

vi.mock('@/app/router', () => ({
    default: {
        replace: vi.fn(),
        push: vi.fn()
    }
}))

describe('session synchronization and guest blocking on legal routes', () => {
    let pinia

    beforeEach(() => {
        pinia = createPinia()
        setActivePinia(pinia)
        localStorage.clear()
        sessionStorage.clear()
        vi.clearAllMocks()
    })

    it('syncs userStore and parentStore when authStore session is set and validated', async () => {
        const authStore = useAuthStore()
        const userStore = useUserStore()
        const parentStore = useParentStore()

        expect(userStore.isAuthenticated).toBe(false)
        expect(parentStore.isAuthenticated).toBe(false)

        authStore.setSession({
            account: {
                id: 42,
                first_name: 'Иван',
                last_name: 'Иванов',
                role: 'Учитель',
                actor_type: 'staff'
            },
            token: 'valid-test-token',
            validated: true
        })

        userStore.syncFromAuthSession()
        parentStore.syncFromAuthSession()

        expect(userStore.isAuthenticated).toBe(true)
        expect(userStore.user?.first_name).toBe('Иван')
        expect(parentStore.isAuthenticated).toBe(false)
    })

    it('syncs parentStore when a parent session is restored', async () => {
        const authStore = useAuthStore()
        const userStore = useUserStore()
        const parentStore = useParentStore()

        authStore.setSession({
            account: {
                id: 99,
                first_name: 'Анна',
                last_name: 'Петрова',
                role: 'parent',
                actor_type: 'parent',
                children: [{ id: 10, name: 'Ребенок' }]
            },
            token: 'parent-test-token',
            children: [{ id: 10, name: 'Ребенок' }],
            selectedChildId: 10,
            validated: true
        })

        userStore.syncFromAuthSession()
        parentStore.syncFromAuthSession()

        expect(parentStore.isAuthenticated).toBe(true)
        expect(parentStore.parent?.first_name).toBe('Анна')
        expect(parentStore.selectedChild?.id).toBe(10)
        expect(userStore.isAuthenticated).toBe(false)
    })

    it('blocks unauthenticated guests from accessing legal routes and redirects to login', async () => {
        const result = await authGuard({ name: 'privacy-policy' })
        expect(result).toEqual({ name: 'login' })
    })

    it('blocks unauthenticated guests from every non-login flow', async () => {
        for (const name of [
            'home',
            'restore-password',
            'parent-register',
            'parent-pending',
            'not-found'
        ]) {
            await expect(authGuard({ name })).resolves.toEqual({ name: 'login' })
        }
    })

    it('allows authenticated users to access legal routes via authGuard', async () => {
        const authStore = useAuthStore()
        authStore.setSession({
            account: {
                id: 50,
                first_name: 'Ольга',
                last_name: 'Сидорова',
                role: 'Ученик',
                actor_type: 'student'
            },
            token: 'student-token',
            validated: true
        })

        const result = await authGuard({ name: 'privacy-policy' })
        expect(result).toBe(true)
    })
})
