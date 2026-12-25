import { effectScope, ref } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { resolveAuthenticatedLogin } from '@/features/auth/lib/authGuard.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'
import { useSelectAsyncSearch } from '@/shared/ui/forms/choices/useSelectAsyncSearch.js'
import api from '@/shared/lib/http/axios.js'

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
    sessionStorage.clear()
    vi.clearAllMocks()
})
afterEach(() => vi.useRealTimers())

describe('architecture boundaries', () => {
    it('projects the same validated session into both account stores and keeps child selection consistent', () => {
        const auth = useAuthStore()
        const user = useUserStore()
        const parent = useParentStore()
        auth.setSession({
            account: { id: 5, actor_type: 'staff', first_name: 'Staff' },
            validated: true
        })
        expect(user.user.id).toBe(5)
        expect(parent.parent).toBeNull()
        auth.patchAccount({ first_name: 'Updated' })
        expect(user.user.first_name).toBe('Updated')
        expect(JSON.parse(localStorage.getItem('loggedInUser')).first_name).toBe('Updated')
        auth.setSession({
            account: { id: 6, actor_type: 'parent' },
            children: [{ id: 7 }, { id: 8 }],
            validated: true
        })
        expect(user.isAuthenticated).toBe(false)
        expect(parent.selectedChild.id).toBe(7)
        auth.setSelectedChildId(8)
        expect(parent.selectedChild.id).toBe(8)
        auth.setChildren([{ id: 9 }])
        expect(parent.children).toEqual([{ id: 9 }])
        expect(parent.selectedChild.id).toBe(9)
        expect(localStorage.getItem('selectedChildId')).toBe('9')
        expect(localStorage.getItem('loggedInUser')).toBeNull()
        auth.clearSession()
        expect(parent.isAuthenticated).toBe(false)
        expect(parent.children).toEqual([])
    })

    it('does not redirect a login route back to a protected route while logout is in progress', async () => {
        expect(await resolveAuthenticatedLogin({
            validateStoredSession: async () => false,
            account: { actor_type: 'staff' }, hasValidatedSession: true
        })).toBeUndefined()
    })

    it('does not restore an outdated API session after the account has been cleared', async () => {
        const auth = useAuthStore()
        auth.setSession({ token: 'test-token' })
        let complete
        api.get.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    complete = resolve
                })
        )
        const pending = auth.validateStoredSession()
        const concurrent = auth.validateStoredSession()
        auth.clearSession()
        complete({
            data: { data: { account: { id: 1, actor_type: 'staff' }, token: 'stale-token' } }
        })
        expect(await pending).toBe(false)
        expect(await concurrent).toBe(false)
        expect(auth.account).toBeNull()
        expect(auth.getTokenForRequest()).toBeNull()
        expect(api.get).toHaveBeenCalledTimes(1)
    })

    it('shares preference state through the existing modal interface without resetting it on logout', () => {
        const ui = useUiPreferencesStore()
        const modal = useModalStore()
        ui.setAndPersistSetting('itemsPerPage', 25, { sync: false })
        expect(modal.itemsPerPage).toBe(25)
        modal.uiScale = 110
        expect(ui.uiScale).toBe(110)
        modal.openModal('Test', {})
        modal.resetOnLogout()
        expect(modal.isModalVisible).toBe(false)
        expect(ui.itemsPerPage).toBe(25)
    })

    it('ignores a previous remote select result while the next query is still debouncing', async () => {
        vi.useFakeTimers()
        const resolves = []
        const searchTerm = ref('first')
        const scope = effectScope()
        const onResults = vi.fn()
        const search = scope.run(() =>
            useSelectAsyncSearch({
                props: {
                    asyncSearch: () => new Promise((resolve) => resolves.push(resolve)),
                    debounceMs: 100
                },
                searchTerm,
                onResults
            })
        )
        search.scheduleAsyncSearch()
        await vi.advanceTimersByTimeAsync(100)
        searchTerm.value = 'second'
        search.scheduleAsyncSearch()
        resolves[0]([{ value: 1, label: 'old' }])
        await Promise.resolve()
        expect(search.remoteOptions.value).toEqual([])
        await vi.advanceTimersByTimeAsync(100)
        resolves[1]([{ value: 2, label: 'new' }])
        await Promise.resolve()
        expect(search.remoteOptions.value[0].value).toBe(2)
        scope.stop()
    })
})
