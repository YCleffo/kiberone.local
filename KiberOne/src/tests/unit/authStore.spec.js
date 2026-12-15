import { describe, it, expect, beforeEach, vi } from 'vitest'
import { createStorageMock, setupTestPinia } from '@/tests/helpers'

const mocks = vi.hoisted(() => ({
    routerReplace: vi.fn(),
    stopPresenceTracking: vi.fn(),
    resetStore: vi.fn(),
    resetUser: vi.fn(),
    resetParent: vi.fn(),
    resetGroups: vi.fn(),
    resetStudentDirectory: vi.fn(),
    resetModules: vi.fn(),
    resetAttendance: vi.fn(),
    resetHomework: vi.fn(),
    resetTask: vi.fn(),
    resetAudio: vi.fn(),
    resetToast: vi.fn(),
    resetOnLogout: vi.fn(),
    openSuccessModal: vi.fn()
}))

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

vi.mock('@/app/router', () => ({
    default: {
        replace: mocks.routerReplace
    }
}))

vi.mock('@/features/chat/stores/chatStore.js', () => ({
    useChatStore: () => ({
        stopPresenceTracking: mocks.stopPresenceTracking,
        resetStore: mocks.resetStore
    })
}))

vi.mock('@/features/student/stores/userStore.js', () => ({
    useUserStore: () => ({
        resetLocalState: mocks.resetUser
    })
}))

vi.mock('@/features/parent/stores/parentStore.js', () => ({
    useParentStore: () => ({
        resetLocalState: mocks.resetParent
    })
}))

vi.mock('@/features/staff/stores/groupsStore.js', () => ({
    useGroupsStore: () => ({
        resetLocalState: mocks.resetGroups
    })
}))

vi.mock('@/features/staff/stores/studentDirectoryStore.js', () => ({
    useStudentDirectoryStore: () => ({
        resetLocalState: mocks.resetStudentDirectory
    })
}))

vi.mock('@/features/staff/stores/modulesStore.js', () => ({
    useModulesStore: () => ({
        resetLocalState: mocks.resetModules
    })
}))

vi.mock('@/features/staff/stores/attendanceStore.js', () => ({
    useAttendanceStore: () => ({
        resetLocalState: mocks.resetAttendance
    })
}))

vi.mock('@/features/homework/stores/homeworkStore.js', () => ({
    useHomeworkStore: () => ({
        resetLocalState: mocks.resetHomework
    })
}))

vi.mock('@/features/staff/stores/taskStore.js', () => ({
    useTaskStore: () => ({
        resetLocalState: mocks.resetTask
    })
}))

vi.mock('@/features/chat/stores/chatGlobalAudioStore.js', () => ({
    useChatGlobalAudioStore: () => ({
        resetOnLogout: mocks.resetAudio
    })
}))

vi.mock('@/app/stores/interface/toastStore.js', () => ({
    useToastStore: () => ({
        resetStore: mocks.resetToast
    })
}))

vi.mock('@/app/stores/interface/modalStore.js', () => ({
    useModalStore: () => ({
        resetOnLogout: mocks.resetOnLogout
    })
}))

vi.mock('@/app/stores/interface/successModalStore.js', () => ({
    useSuccessModalStore: () => ({
        opensuccessModal: mocks.openSuccessModal
    })
}))

import api from '@/shared/lib/http/axios.js'
import { useAuthStore } from '@/app/stores/authStore.js'

const seedTrustedToken = (value = 'stored-token') => {
    const store = useAuthStore()
    store.setSession({ token: value })
    return store
}

describe('authStore session validation', () => {
    beforeEach(() => {
        Object.defineProperty(globalThis, 'localStorage', {
            value: createStorageMock(),
            configurable: true
        })
        Object.defineProperty(globalThis, 'sessionStorage', {
            value: createStorageMock(),
            configurable: true
        })
        setupTestPinia()
        vi.clearAllMocks()
    })

    it('keeps optimistic account settings available during route synchronization', () => {
        const store = useAuthStore()
        store.setSession({
            account: { id: 7, settings: JSON.stringify({ theme: 'light' }) },
            validated: true
        })

        expect(store.patchAccount({ settings: JSON.stringify({ theme: 'dark' }) })).toBe(true)
        expect(JSON.parse(store.account.settings).theme).toBe('dark')
    })

    it('validates a stored API session through auth/me', async () => {
        const store = seedTrustedToken()

        api.get.mockResolvedValue({
            data: {
                success: true,
                data: {
                    account: {
                        actor_type: 'student',
                        id: 7,
                        first_name: 'Student',
                        role: 'student'
                    }
                }
            }
        })

        await expect(store.validateStoredSession()).resolves.toBe(true)

        expect(api.get).toHaveBeenCalledWith(expect.stringContaining('/api/v1/auth/me'), {
            skipUnauthorizedLogout: true
        })
        expect(store.hasValidatedSession).toBe(true)
        expect(store.token).toBe('stored-token')
        expect(store.account.role).toBe('\u0423\u0447\u0435\u043d\u0438\u043a')
        expect(localStorage.getItem('authToken')).toBeNull()
        expect(JSON.parse(localStorage.getItem('loggedInUser')).id).toBe(7)
    })

    it('validates an HttpOnly cookie session without a readable bearer token', async () => {
        localStorage.setItem('loggedInUser', JSON.stringify({ id: 7 }))
        const store = useAuthStore()

        api.get.mockResolvedValue({
            data: {
                success: true,
                data: {
                    account: {
                        actor_type: 'student',
                        id: 7,
                        first_name: 'Student',
                        role: 'student'
                    }
                }
            }
        })

        await expect(store.validateStoredSession()).resolves.toBe(true)

        expect(api.get).toHaveBeenCalledWith(expect.stringContaining('/api/v1/auth/me'), {
            skipUnauthorizedLogout: true
        })
        expect(store.getTokenForRequest()).toBeNull()
        expect(store.account.id).toBe(7)
        expect(store.hasValidatedSession).toBe(true)
    })

    it('clears local state when auth/me returns 401', async () => {
        const store = seedTrustedToken()
        localStorage.setItem('loggedInUser', JSON.stringify({ id: 7 }))

        api.get.mockRejectedValue({ response: { status: 401 } })

        await expect(store.validateStoredSession()).resolves.toBe(false)

        expect(localStorage.getItem('authToken')).toBeNull()
        expect(localStorage.getItem('loggedInUser')).toBeNull()
        expect(store.getTokenForRequest()).toBeNull()
        expect(mocks.resetStore).toHaveBeenCalledTimes(1)
        expect(mocks.resetUser).toHaveBeenCalledTimes(1)
        expect(mocks.resetParent).toHaveBeenCalledTimes(1)
        expect(mocks.routerReplace).toHaveBeenCalledWith({ name: 'login' })
        expect(store.hasValidatedSession).toBe(true)
    })

    it('keeps the trusted session token on network errors without marking it valid', async () => {
        const networkError = new Error('Network unavailable')
        const store = seedTrustedToken()

        api.get.mockRejectedValue(networkError)

        await expect(store.validateStoredSession()).resolves.toBe(false)

        expect(localStorage.getItem('authToken')).toBeNull()
        expect(store.getTokenForRequest()).toBe('stored-token')
        expect(store.hasValidatedSession).toBe(false)
        expect(store.sessionValidationError).toBe(networkError)
    })

    it('logs out through the API, clears local state, disconnects chat and redirects', async () => {
        const store = seedTrustedToken()
        localStorage.setItem('authToken', 'stored-token')
        localStorage.setItem('token', 'legacy-token')
        localStorage.setItem('parentToken', 'legacy-parent-token')
        localStorage.setItem('loggedInUser', JSON.stringify({ id: 7 }))
        localStorage.setItem('sessionId', 'session-id')
        localStorage.setItem('notified_calendar_tasks', '[1]')
        sessionStorage.setItem('showWelcomeModal', 'true')
        sessionStorage.setItem('draft:chat:student:7:10', 'hello')
        api.post.mockResolvedValue({ data: { success: true } })

        await store.logout()

        expect(api.post).toHaveBeenCalledWith(
            expect.stringContaining('/api/v1/auth/logout'),
            {},
            { skipUnauthorizedLogout: true }
        )
        expect(mocks.stopPresenceTracking).toHaveBeenCalledTimes(1)
        expect(mocks.resetStore).toHaveBeenCalledTimes(1)
        expect(mocks.resetUser).toHaveBeenCalledTimes(1)
        expect(mocks.resetParent).toHaveBeenCalledTimes(1)
        expect(mocks.resetGroups).toHaveBeenCalledTimes(1)
        expect(mocks.resetStudentDirectory).toHaveBeenCalledTimes(1)
        expect(mocks.resetModules).toHaveBeenCalledTimes(1)
        expect(mocks.resetAttendance).toHaveBeenCalledTimes(1)
        expect(mocks.resetHomework).toHaveBeenCalledTimes(1)
        expect(mocks.resetTask).toHaveBeenCalledTimes(1)
        expect(mocks.resetAudio).toHaveBeenCalledTimes(1)
        expect(mocks.resetToast).toHaveBeenCalledTimes(1)
        expect(mocks.resetOnLogout).toHaveBeenCalledTimes(1)
        expect(mocks.routerReplace).toHaveBeenCalledWith({ name: 'login' })
        expect(mocks.openSuccessModal).toHaveBeenCalledWith('Выход успешно выполнен')
        expect(localStorage.getItem('authToken')).toBeNull()
        expect(localStorage.getItem('token')).toBeNull()
        expect(localStorage.getItem('parentToken')).toBeNull()
        expect(localStorage.getItem('loggedInUser')).toBeNull()
        expect(localStorage.getItem('sessionId')).toBeNull()
        expect(localStorage.getItem('notified_calendar_tasks')).toBeNull()
        expect(sessionStorage.getItem('showWelcomeModal')).toBeNull()
        expect(sessionStorage.getItem('draft:chat:student:7:10')).toBeNull()
        expect(store.token).toBeNull()
        expect(store.getTokenForRequest()).toBeNull()
        expect(store.account).toBeNull()
    })

    it('still clears locally when the server logout request fails', async () => {
        const store = seedTrustedToken()
        localStorage.setItem('authToken', 'stored-token')
        localStorage.setItem('loggedInUser', JSON.stringify({ id: 7 }))
        api.post.mockRejectedValue(new Error('server unavailable'))

        await store.logout({ silent: true })

        expect(api.post).toHaveBeenCalledTimes(1)
        expect(mocks.resetStore).toHaveBeenCalledTimes(1)
        expect(mocks.routerReplace).toHaveBeenCalledWith({ name: 'login' })
        expect(mocks.openSuccessModal).not.toHaveBeenCalled()
        expect(localStorage.getItem('authToken')).toBeNull()
        expect(localStorage.getItem('loggedInUser')).toBeNull()
        expect(store.getTokenForRequest()).toBeNull()
    })

    it('does not call the server during local-only logout', async () => {
        const store = seedTrustedToken()
        localStorage.setItem('authToken', 'stored-token')

        await store.logout({ silent: true, callServer: false, reason: 'unauthorized' })

        expect(api.post).not.toHaveBeenCalled()
        expect(mocks.resetStore).toHaveBeenCalledTimes(1)
        expect(mocks.routerReplace).toHaveBeenCalledWith({ name: 'login' })
        expect(localStorage.getItem('authToken')).toBeNull()
        expect(store.getTokenForRequest()).toBeNull()
    })

    it('restores a parent session with children and selectedChildId', async () => {
        const parentData = {
            id: 99,
            first_name: 'Parent',
            actor_type: 'parent',
            children: [{ id: 10 }, { id: 11 }]
        }
        const store = seedTrustedToken('parent-token')
        localStorage.setItem('loggedInParent', JSON.stringify(parentData))
        localStorage.setItem('parentChildren', JSON.stringify([{ id: 10 }, { id: 11 }]))
        localStorage.setItem('selectedChildId', '11')

        api.get.mockResolvedValue({
            data: {
                success: true,
                data: {
                    account: { ...parentData, children: [{ id: 10 }, { id: 11 }] }
                }
            }
        })

        await store.validateStoredSession()

        expect(store.account.actor_type).toBe('parent')
        expect(store.children).toHaveLength(2)
        expect(store.selectedChildId).toBe(11)
    })

    it('clears stale selectedChildId when switching from parent to staff', async () => {
        const store = seedTrustedToken('staff-token')
        localStorage.setItem('selectedChildId', '11')

        api.get.mockResolvedValue({
            data: {
                success: true,
                data: {
                    account: {
                        id: 5,
                        first_name: 'Admin',
                        actor_type: 'staff',
                        role: 'Администратор'
                    }
                }
            }
        })

        await store.validateStoredSession()

        expect(store.account.actor_type).toBe('staff')
        expect(store.selectedChildId).toBeNull()
        expect(localStorage.getItem('selectedChildId')).toBeNull()
    })

    it('never stores a fake "api-session" sessionId', async () => {
        const store = seedTrustedToken()
        localStorage.setItem('loggedInUser', JSON.stringify({ id: 7 }))

        api.get.mockResolvedValue({
            data: {
                success: true,
                data: {
                    account: {
                        id: 7,
                        first_name: 'User',
                        actor_type: 'staff',
                        role: 'Администратор'
                    }
                }
            }
        })

        await store.validateStoredSession()

        expect(localStorage.getItem('sessionId')).not.toBe('api-session')
        expect(store.hasValidatedSession).toBe(true)
    })

    it('does not bootstrap from legacy localStorage bearer keys', async () => {
        localStorage.setItem('authToken', 'legacy-token')
        localStorage.setItem('token', 'legacy-staff-token')
        localStorage.setItem('parentToken', 'legacy-parent-token')
        localStorage.setItem('loggedInUser', JSON.stringify({ id: 7 }))
        api.get.mockRejectedValue({ response: { status: 401 } })

        const store = useAuthStore()

        await expect(store.validateStoredSession()).resolves.toBe(false)

        expect(api.get).toHaveBeenCalledWith(expect.stringContaining('/api/v1/auth/me'), {
            skipUnauthorizedLogout: true
        })
        expect(store.getTokenForRequest()).toBeNull()
        expect(localStorage.getItem('authToken')).toBeNull()
        expect(localStorage.getItem('token')).toBeNull()
        expect(localStorage.getItem('parentToken')).toBeNull()
        expect(localStorage.getItem('loggedInUser')).toBeNull()
    })

    it('stores trusted bearer tokens outside localStorage', () => {
        localStorage.setItem('authToken', 'legacy-token')

        const store = useAuthStore()
        store.setSession({ token: 'fresh-token' })

        expect(store.getTokenForRequest()).toBe('fresh-token')
        expect(localStorage.getItem('authToken')).toBeNull()
        expect(localStorage.getItem('token')).toBeNull()
        expect(localStorage.getItem('parentToken')).toBeNull()
    })

    it('calls server logout for cookie sessions without a readable bearer token', async () => {
        localStorage.setItem('loggedInUser', JSON.stringify({ id: 7 }))
        const store = useAuthStore()
        store.setSession({
            account: { id: 7, actor_type: 'student' },
            token: null,
            validated: true
        })
        api.post.mockResolvedValue({ data: { success: true } })

        await store.logout({ silent: true })

        expect(api.post).toHaveBeenCalledWith(
            expect.stringContaining('/api/v1/auth/logout'),
            {},
            { skipUnauthorizedLogout: true }
        )
        expect(store.getTokenForRequest()).toBeNull()
        expect(localStorage.getItem('loggedInUser')).toBeNull()
    })
})
