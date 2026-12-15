import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import router from '@/app/router'

const LEGACY_AUTH_LOCAL_STORAGE_KEYS = ['authToken', 'token', 'parentToken']

const AUTH_SESSION_TOKEN_KEY = 'kiberone:auth:session'
const AUTH_SESSION_TOKEN_TTL_MS = 12 * 60 * 60 * 1000

const AUTH_LOCAL_STORAGE_KEYS = [
    ...LEGACY_AUTH_LOCAL_STORAGE_KEYS,
    'loggedInUser',
    'loggedInParent',
    'parentChildren',
    'selectedChildId',
    'sessionId',
    'notified_calendar_tasks'
]

const AUTH_SESSION_STORAGE_KEYS = [AUTH_SESSION_TOKEN_KEY, 'showWelcomeModal', 'welcomeMessage']

const ACCOUNT_SESSION_STORAGE_PREFIXES = ['draft:chat:', 'draft:homework:', 'draft:grade:']

const parseStoredJson = (key, fallback = null) => {
    const value = localStorage.getItem(key)
    if (!value) return fallback

    try {
        return JSON.parse(value)
    } catch {
        localStorage.removeItem(key)
        return fallback
    }
}

const hasPresentationSessionCache = () =>
    Boolean(localStorage.getItem('loggedInUser')) || Boolean(localStorage.getItem('loggedInParent'))

const normalizeAccountForPresentation = (accountData = null) => {
    if (!accountData) return null

    const normalized = { ...accountData }
    normalized.first_name = normalized.first_name ?? normalized.firstName ?? ''
    normalized.last_name = normalized.last_name ?? normalized.lastName ?? ''
    normalized.last_visit = normalized.last_visit ?? normalized.lastVisit ?? null
    normalized.online = normalized.online ?? normalized.onLine ?? false
    if (normalized.actor_type === 'student' || normalized.role === 'student') {
        normalized.actor_type = 'student'
        normalized.role = '\u0423\u0447\u0435\u043d\u0438\u043a'
    }

    if (normalized.actor_type === 'parent') {
        normalized.role = 'parent'
    }

    return normalized
}

const selectChildId = (childrenData = [], preferredChildId = null) => {
    const preferred = preferredChildId ? String(preferredChildId) : null
    const match = preferred ? childrenData.find((child) => String(child?.id) === preferred) : null

    return match?.id ?? childrenData[0]?.id ?? null
}

const writePresentationState = (accountData, childrenData, childId) => {
    if (!accountData) return

    if (accountData.actor_type === 'parent') {
        localStorage.setItem('loggedInParent', JSON.stringify(accountData))
        localStorage.removeItem('loggedInUser')
        localStorage.removeItem('sessionId')
        localStorage.setItem('parentChildren', JSON.stringify(childrenData))
        if (childId) {
            localStorage.setItem('selectedChildId', childId)
        } else {
            localStorage.removeItem('selectedChildId')
        }
        return
    }

    localStorage.setItem('loggedInUser', JSON.stringify(accountData))
    localStorage.removeItem('loggedInParent')
    localStorage.removeItem('parentChildren')
    localStorage.removeItem('selectedChildId')
}

const removeStorageKeys = (storage, keys) => {
    if (!storage) return
    keys.forEach((key) => storage.removeItem(key))
}

const removeLegacyBearerStorage = () => {
    removeStorageKeys(localStorage, LEGACY_AUTH_LOCAL_STORAGE_KEYS)
}

const readTrustedSessionToken = () => {
    const value = sessionStorage.getItem(AUTH_SESSION_TOKEN_KEY)
    if (!value) return null

    try {
        const payload = JSON.parse(value)
        if (
            !payload ||
            typeof payload.token !== 'string' ||
            !payload.token ||
            Number(payload.expiresAt) <= Date.now()
        ) {
            sessionStorage.removeItem(AUTH_SESSION_TOKEN_KEY)
            return null
        }

        return payload.token
    } catch {
        sessionStorage.removeItem(AUTH_SESSION_TOKEN_KEY)
        return null
    }
}

const writeTrustedSessionToken = (tokenData) => {
    removeLegacyBearerStorage()
    sessionStorage.setItem(
        AUTH_SESSION_TOKEN_KEY,
        JSON.stringify({
            token: tokenData,
            savedAt: Date.now(),
            expiresAt: Date.now() + AUTH_SESSION_TOKEN_TTL_MS
        })
    )
}

const clearTrustedSessionToken = () => {
    sessionStorage.removeItem(AUTH_SESSION_TOKEN_KEY)
    removeLegacyBearerStorage()
}

const removeStoragePrefixes = (storage, prefixes) => {
    if (!storage || typeof storage.length !== 'number' || typeof storage.key !== 'function') return

    const keys = []
    for (let index = 0; index < storage.length; index += 1) {
        const key = storage.key(index)
        if (key && prefixes.some((prefix) => key.startsWith(prefix))) {
            keys.push(key)
        }
    }

    keys.forEach((key) => storage.removeItem(key))
}

const clearAccountScopedStorage = () => {
    removeStorageKeys(localStorage, AUTH_LOCAL_STORAGE_KEYS)
    removeStorageKeys(sessionStorage, AUTH_SESSION_STORAGE_KEYS)
    removeStoragePrefixes(sessionStorage, ACCOUNT_SESSION_STORAGE_PREFIXES)
}

const resetStoreAction = async (loader, exportName, methods) => {
    try {
        const module = await loader()
        const useStore = module?.[exportName]
        if (typeof useStore !== 'function') return

        const store = useStore()
        for (const method of methods) {
            if (typeof store?.[method] === 'function') {
                store[method]()
                return
            }
        }
    } catch (error) {
        void error
    }
}

export const useAuthStore = defineStore('auth', () => {
    const account = ref(null)
    const token = ref(null)
    const children = ref([])
    const selectedChildId = ref(null)
    const hasValidatedSession = ref(false)
    const isValidatingSession = ref(false)
    const sessionValidationError = ref(null)
    const activeSessionsCount = ref(1)
    const mustChangePassword = computed(() => account.value?.mustChangePassword === true)
    let validationPromise = null
    let logoutPromise = null

    const setSession = ({
        account: accountData = null,
        token: tokenData = null,
        children: childrenData = [],
        selectedChildId: childId = null,
        validated = false
    } = {}) => {
        account.value = accountData
        token.value = tokenData
        children.value = Array.isArray(childrenData) ? childrenData : []
        selectedChildId.value = childId

        if (tokenData) {
            writeTrustedSessionToken(tokenData)
        } else {
            clearTrustedSessionToken()
        }

        if (validated) {
            hasValidatedSession.value = true
            sessionValidationError.value = null
        }
    }

    const patchAccount = (patch) => {
        if (!account.value || !patch || typeof patch !== 'object') return false
        account.value = { ...account.value, ...patch }
        return true
    }

    const restoreSession = () => {
        // Presentation cache stays untrusted until /api/v1/auth/me confirms the session.
        removeLegacyBearerStorage()
        token.value = readTrustedSessionToken()
        account.value = null
        children.value = []
        selectedChildId.value = localStorage.getItem('selectedChildId')

        // Чистим битый JSON сразу, но не используем его для авторизации/роутинга.
        parseStoredJson('loggedInParent')
        parseStoredJson('loggedInUser')
        parseStoredJson('parentChildren', [])
    }

    const clearSession = () => {
        account.value = null
        token.value = null
        children.value = []
        selectedChildId.value = null
        hasValidatedSession.value = true
        isValidatingSession.value = false
        sessionValidationError.value = null
        clearAccountScopedStorage()
    }

    const setSelectedChildId = (childId = null) => {
        selectedChildId.value = childId || null

        if (childId) {
            localStorage.setItem('selectedChildId', childId)
        } else {
            localStorage.removeItem('selectedChildId')
        }
    }

    const getToken = () => {
        if (token.value) return token.value

        const restoredToken = readTrustedSessionToken()
        if (restoredToken) {
            token.value = restoredToken
        }
        return restoredToken
    }

    const getTokenForRequest = () => getToken()

    const syncDependentStores = async () => {
        try {
            const [{ useUserStore }, { useParentStore }] = await Promise.all([
                import('@/features/student/stores/userStore.js'),
                import('@/features/parent/stores/parentStore.js')
            ])
            useUserStore()?.syncFromAuthSession?.()
            useParentStore()?.syncFromAuthSession?.()
        } catch {
            // ignore
        }
    }

    const validateStoredSession = async ({ force = false } = {}) => {
        if (!hasValidatedSession.value || force) {
            restoreSession()
        } else if (!token.value) {
            token.value = readTrustedSessionToken()
        }

        const currentToken = getToken()
        const canValidateCookieSession = !currentToken && hasPresentationSessionCache()
        if (!currentToken && !canValidateCookieSession) {
            clearSession()
            return false
        }

        if (hasValidatedSession.value && !force) {
            await syncDependentStores()
            return Boolean(account.value)
        }

        if (validationPromise) {
            return validationPromise
        }

        isValidatingSession.value = true
        sessionValidationError.value = null

        validationPromise = (async () => {
            try {
                const response = await api.get(apiConfig.authMeV1, { skipUnauthorizedLogout: true })
                const data = response.data?.data || {}
                const normalizedAccount = normalizeAccountForPresentation(data.account)

                if (!normalizedAccount) {
                    throw new Error('API session response has no account')
                }

                const childrenData = Array.isArray(normalizedAccount.children)
                    ? normalizedAccount.children
                    : children.value
                const childId = selectChildId(childrenData, selectedChildId.value)

                writePresentationState(normalizedAccount, childrenData, childId)
                setSession({
                    account: normalizedAccount,
                    token: data.token || currentToken,
                    children: childrenData,
                    selectedChildId: childId,
                    validated: true
                })
                await syncDependentStores()

                return true
            } catch (error) {
                if (error?.response?.status === 401 || error?.response?.status === 403) {
                    const reason = error.response.status === 403 ? 'forbidden' : 'unauthorized'
                    await logout({ silent: true, callServer: false, reason })
                    return false
                }

                hasValidatedSession.value = false
                sessionValidationError.value = error
                return false
            } finally {
                isValidatingSession.value = false
                validationPromise = null
            }
        })()

        return validationPromise
    }

    const resetAccountScopedStores = async () => {
        await resetStoreAction(
            () => import('@/features/chat/stores/chatStore.js'),
            'useChatStore',
            ['resetStore']
        )
        await resetStoreAction(
            () => import('@/features/student/stores/userStore.js'),
            'useUserStore',
            ['resetLocalState']
        )
        await resetStoreAction(
            () => import('@/features/parent/stores/parentStore.js'),
            'useParentStore',
            ['resetLocalState']
        )
        await resetStoreAction(
            () => import('@/features/staff/stores/groupsStore.js'),
            'useGroupsStore',
            ['resetLocalState']
        )
        await resetStoreAction(
            () => import('@/features/staff/stores/studentDirectoryStore.js'),
            'useStudentDirectoryStore',
            ['resetLocalState']
        )
        await resetStoreAction(
            () => import('@/features/staff/stores/modulesStore.js'),
            'useModulesStore',
            ['resetLocalState']
        )
        await resetStoreAction(
            () => import('@/features/staff/stores/attendanceStore.js'),
            'useAttendanceStore',
            ['resetLocalState']
        )
        await resetStoreAction(
            () => import('@/features/homework/stores/homeworkStore.js'),
            'useHomeworkStore',
            ['resetLocalState']
        )
        await resetStoreAction(
            () => import('@/features/staff/stores/taskStore.js'),
            'useTaskStore',
            ['resetLocalState']
        )
        await resetStoreAction(
            () => import('@/features/chat/stores/chatGlobalAudioStore.js'),
            'useChatGlobalAudioStore',
            ['resetOnLogout', 'close']
        )
        await resetStoreAction(
            () => import('@/app/stores/interface/toastStore.js'),
            'useToastStore',
            ['resetStore']
        )
    }

    const stopChatSessionBeforeLogout = async () => {
        try {
            const { useChatStore } = await import('@/features/chat/stores/chatStore.js')
            const chatStore = useChatStore()

            chatStore.stopPresenceTracking?.()
        } catch (error) {
            void error
        }
    }

    const performLogout = async ({ silent = false, callServer = true, reason = 'manual' } = {}) => {
        await stopChatSessionBeforeLogout()

        try {
            if (callServer && (getToken() || account.value || hasPresentationSessionCache())) {
                await api.post(apiConfig.authLogoutV1, {}, { skipUnauthorizedLogout: true })
            }
        } catch (error) {
            void error
        } finally {
            await resetAccountScopedStores()
            clearSession()

            try {
                const { useModalStore } = await import('@/app/stores/interface/modalStore.js')
                useModalStore().resetOnLogout()
            } catch (error) {
                void error
            }

            try {
                await router.replace({ name: 'login' })
            } catch (error) {
                void error
            }

            if (!silent && reason === 'manual') {
                try {
                    const { useSuccessModalStore } =
                        await import('@/app/stores/interface/successModalStore.js')
                    useSuccessModalStore().opensuccessModal('Выход успешно выполнен')
                } catch (error) {
                    void error
                }
            }
        }
    }

    const logout = (options = {}) => {
        if (logoutPromise) {
            return logoutPromise
        }

        logoutPromise = performLogout(options).finally(() => {
            logoutPromise = null
        })

        return logoutPromise
    }

    const bootstrap = () => validateStoredSession()

    restoreSession()

    return {
        account,
        token,
        children,
        selectedChildId,
        hasValidatedSession,
        isValidatingSession,
        sessionValidationError,
        activeSessionsCount,
        mustChangePassword,
        setSession,
        patchAccount,
        restoreSession,
        bootstrap,
        validateStoredSession,
        clearSession,
        setSelectedChildId,
        getToken,
        getTokenForRequest,
        logout
    }
})
