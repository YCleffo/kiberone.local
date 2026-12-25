import { isStudentAccount, roleMapToDb } from '@/shared/lib/roleLabels.js'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'

import {
    LEGACY_AUTH_LOCAL_STORAGE_KEYS,
    AUTH_SESSION_TOKEN_KEY,
    removeLegacyBearerStorage,
    readTrustedSessionToken,
    writeTrustedSessionToken,
    clearTrustedSessionToken
} from '@/shared/lib/http/sessionToken.js'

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
    if (isStudentAccount(normalized)) {
        normalized.actor_type = 'student'
        normalized.role = '\u0423\u0447\u0435\u043d\u0438\u043a'
    }

    if (
        normalized.actor_type === 'staff' &&
        (normalized.isSuperAdmin === true || roleMapToDb(normalized.role) === 'superadmin')
    ) {
        normalized.role = 'superadmin'
        normalized.isSuperAdmin = true
    }
    normalized.admin_groups = normalized.admin_groups || []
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
    let sessionRevision = 0

    const setSession = ({
        account: accountData = null,
        token: tokenData = null,
        children: childrenData = [],
        selectedChildId: childId = null,
        validated = false
    } = {}) => {
        sessionRevision++
        account.value = normalizeAccountForPresentation(accountData)
        token.value = tokenData
        children.value =
            account.value?.actor_type === 'parent' && Array.isArray(childrenData)
                ? childrenData
                : []
        selectedChildId.value =
            account.value?.actor_type === 'parent' ? selectChildId(children.value, childId) : null
        if (validated && account.value && Object.prototype.hasOwnProperty.call(account.value, 'settings')) {
            useUiPreferencesStore().loadAccountSettings(account.value.settings)
        }
        hasValidatedSession.value = validated
        if (validated && account.value)
            writePresentationState(account.value, children.value, selectedChildId.value)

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
        writePresentationState(account.value, children.value, selectedChildId.value)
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
        sessionRevision++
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
        selectedChildId.value =
            childId && children.value.some((child) => String(child.id) === String(childId))
                ? childId
                : null

        if (selectedChildId.value) {
            localStorage.setItem('selectedChildId', selectedChildId.value)
        } else {
            localStorage.removeItem('selectedChildId')
        }
    }

    const setChildren = (childrenData) => {
        if (account.value?.actor_type !== 'parent') return
        children.value = Array.isArray(childrenData) ? childrenData : []
        selectedChildId.value = selectChildId(children.value, selectedChildId.value)
        account.value = { ...account.value, children: children.value }
        writePresentationState(account.value, children.value, selectedChildId.value)
    }

    const setActiveSessionsCount = (count) => {
        const numeric = Number(count)
        activeSessionsCount.value =
            Number.isFinite(numeric) && numeric > 0 ? Math.floor(numeric) : 0
    }

    const getToken = () => {
        token.value = readTrustedSessionToken()
        return token.value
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

    const validateStoredSession = async ({ force = false, preserveSettings = false } = {}) => {
        if (logoutPromise) return false
        if (validationPromise) return validationPromise
        if (!hasValidatedSession.value) {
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

        isValidatingSession.value = true
        sessionValidationError.value = null

        const revision = sessionRevision
        const settingsAtRequest = account.value?.settings
        validationPromise = (async () => {
            try {
                const response = await api.get(apiConfig.authMeV1, { skipUnauthorizedLogout: true })
                if (revision !== sessionRevision) return false
                const data = response.data?.data || {}
                const normalizedAccount = normalizeAccountForPresentation(data.account)

                if (!normalizedAccount) {
                    throw new Error('API session response has no account')
                }

                if (account.value?.actor_type === normalizedAccount.actor_type &&
                    account.value?.id === normalizedAccount.id &&
                    account.value?.settings !== undefined &&
                    (preserveSettings || account.value.settings !== settingsAtRequest)) {
                    normalizedAccount.settings = account.value.settings
                }

                const childrenData = Array.isArray(normalizedAccount.children)
                    ? normalizedAccount.children
                    : children.value
                const childId = selectChildId(childrenData, selectedChildId.value)

                setSession({
                    account: normalizedAccount,
                    token: data.token || currentToken,
                    children: childrenData,
                    selectedChildId: childId,
                    validated: true
                })
                await syncDependentStores()

                return Boolean(account.value && hasValidatedSession.value)
            } catch (error) {
                if (revision !== sessionRevision) return false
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
            () => import('@/shared/stores/interface/toastStore.js'),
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
            clearSession()
            await resetAccountScopedStores()

            try {
                const { useModalStore } = await import('@/shared/stores/interface/modalStore.js')
                useModalStore().resetOnLogout()
            } catch (error) {
                void error
            }

            try {
                const { default: router } = await import('@/app/router')
                await router.replace({ name: 'login' })
            } catch (error) {
                void error
            }

            if (!silent && reason === 'manual') {
                try {
                    const { useToastStore } = await import('@/shared/stores/interface/toastStore.js')
                    useToastStore().addToast({ message: 'Выход успешно выполнен' })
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

        sessionRevision++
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
        setChildren,
        setActiveSessionsCount,
        getToken,
        getTokenForRequest,
        logout
    }
})
