import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import {
    unwrapApiData,
    isSuccessfulResponse,
    getApiErrorMessage
} from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { useAuthStore } from '@/app/stores/authStore.js'
import { isStudentAccount, roleMapToDb } from '@/features/auth/lib/roleLabels.js'
import {
    extractTotpChallenge,
    isTotpRelatedResponse,
    readTotpErrorMessage
} from '@/features/auth/lib/twoFactor.js'
import { useThemeStore } from '@/app/stores/themeStore.js'

const applyUserModalSettings = (settings) => {
    if (!settings) return
    if (settings.theme) {
        useThemeStore().setTheme(settings.theme)
    }
    import('@/app/stores/interface/modalStore.js').then(({ useModalStore }) => {
        useModalStore().loadSettingsFromObject(settings)
    }).catch(() => {})
}

const showUserSuccessToast = async (...args) => {
    const { useToastStore } = await import('@/app/stores/interface/toastStore.js')
    const [title, message, duration] = args
    const text = ['Успех', 'Успех:', 'Готово'].includes(title) && message ? message : title
    useToastStore().addToast(duration ? { message: text, duration } : { message: text })
}

const openUserErrorModal = async (...args) => {
    const { useErrorModalStore } = await import('@/app/stores/interface/errorModalStore.js')
    useErrorModalStore().openErrorModal(...args)
}

export const useUserStore = defineStore('user', () => {
    const user = ref(null)
    const isAuthenticated = ref(false)
    const sessionId = ref(null)
    const adminGroups = ref([])
    const userId = ref(null)
    const avatar = ref(null)
    const step = ref(1)
    const authStore = useAuthStore()

    const apiMessage = getApiErrorMessage
    const apiErrorMessage = getApiErrorMessage

    const safeReadStoredUser = () => {
        if (!authStore.hasValidatedSession) return null
        const value = localStorage.getItem('loggedInUser')
        if (!value) return null
        try {
            return JSON.parse(value)
        } catch {
            localStorage.removeItem('loggedInUser')
            return null
        }
    }

    const normalizeApiAccount = (apiAccount, legacyUser) => {
        const account = { ...(legacyUser || {}), ...(apiAccount || {}) }
        account.first_name = account.first_name ?? account.firstName ?? ''
        account.last_name = account.last_name ?? account.lastName ?? ''
        account.last_visit = account.last_visit ?? account.lastVisit ?? null
        account.online = account.online ?? account.onLine ?? false
        if (isStudentAccount(account)) {
            account.role = '\u0423\u0447\u0435\u043d\u0438\u043a'
        } else if (account.isSuperAdmin === true || roleMapToDb(account.role) === 'superadmin') {
            account.role = 'superadmin'
            account.isSuperAdmin = true
        } else if (!apiAccount?.role && legacyUser?.role) {
            account.role = legacyUser.role
        }
        account.admin_groups = legacyUser?.admin_groups?.length
            ? legacyUser.admin_groups
            : account.admin_groups || []
        return account
    }

    const applyApiSession = (apiSession) => {
        const apiToken = apiSession.token || null
        const userData = normalizeApiAccount(apiSession.account)

        user.value = userData
        isAuthenticated.value = true
        adminGroups.value = userData.admin_groups
        userId.value = userData.id
        avatar.value = userData.avatar

        localStorage.removeItem('authToken')
        localStorage.removeItem('token')
        localStorage.removeItem('parentToken')
        localStorage.removeItem('loggedInParent')
        localStorage.removeItem('parentChildren')
        localStorage.removeItem('selectedChildId')
        localStorage.setItem('loggedInUser', JSON.stringify(userData))
        authStore.setSession({ account: userData, token: apiToken, validated: true })

        applyUserModalSettings(userData.settings)

        import('@/app/stores/interface/toastStore.js')
            .then(({ useToastStore }) => {
                useToastStore().addToast({
                    message: 'Добро пожаловать, ' + user.value.first_name
                })
            })
            .catch(() => {})
        return userData
    }

    const loginWithLink = async (token) => {
        try {
            const response = await api.post(
                apiConfig.authLinkLoginV1,
                { token },
                { skipUnauthorizedLogout: true, suppressErrorModal: true }
            )
            const apiSession = unwrapApiData(response)
            if (isSuccessfulResponse(response) && apiSession.account) {
                applyApiSession(apiSession)
                return { success: true, account: apiSession.account }
            }
            const message =
                response.data?.error?.message ||
                response.data?.message ||
                'Ссылка для входа недействительна.'
            return { success: false, message }
        } catch (error) {
            const message =
                error.response?.data?.error?.message ||
                error.response?.data?.message ||
                (error.response?.data?.errors &&
                    Object.values(error.response.data.errors).flat().join(', ')) ||
                'Не удалось войти по ссылке. Попросите администратора создать новую.'
            return { success: false, message }
        }
    }

    const login = async (email, password, accountType = 'staff', twoFactor = {}) => {
        const totpCode = String(twoFactor?.totp_code ?? twoFactor?.code ?? '').trim()
        const challengeToken = twoFactor?.challenge_token ? String(twoFactor.challenge_token) : null
        const isRecovery = twoFactor?.recovery === true
        const payload = {
            email,
            password,
            account_type: accountType
        }
        if (totpCode) {
            payload.totp_code = totpCode
            payload.two_factor_code = totpCode
        }
        if (challengeToken) {
            payload.challenge_token = challengeToken
        }
        if (isRecovery && totpCode) {
            payload.recovery_code = totpCode
        }
        try {
            const response = await api.post(apiConfig.authLoginV1, payload, {
                skipUnauthorizedLogout: true
            })
            const totpChallenge = extractTotpChallenge(response)
            if (totpChallenge) {
                return {
                    ...totpChallenge,
                    challengeToken: totpChallenge.challengeToken || challengeToken,
                    isError: Boolean(totpCode)
                }
            }
            if (isTotpRelatedResponse(response)) {
                return {
                    requiresTwoFactor: true,
                    code: 'totp_required',
                    challengeToken,
                    message: readTotpErrorMessage(response),
                    isError: Boolean(totpCode)
                }
            }
            const apiSession = unwrapApiData(response)

            if (isSuccessfulResponse(response) && apiSession.account) {
                applyApiSession(apiSession)
                return true
            } else {
                const message =
                    response.data?.error?.message || response.data?.message || 'Ошибка авторизации'
                await openUserErrorModal(message)
                return false
            }
        } catch (error) {
            if (isTotpRelatedResponse(error)) {
                const totpChallenge = extractTotpChallenge(error)
                return {
                    requiresTwoFactor: true,
                    code: totpChallenge?.code || 'totp_required',
                    challengeToken: totpChallenge?.challengeToken || challengeToken,
                    message: readTotpErrorMessage(error, 'Неверный код подтверждения'),
                    isError: Boolean(totpCode)
                }
            }
            const message =
                error.response?.data?.error?.message ||
                error.response?.data?.message ||
                (error.response?.data?.errors &&
                    Object.values(error.response.data.errors).flat().join(', ')) ||
                'Ошибка авторизации'
            await openUserErrorModal(message)
            throw error
        }
    }

    const resetLocalState = () => {
        user.value = null
        sessionId.value = null
        userId.value = null
        avatar.value = null
        isAuthenticated.value = false
        adminGroups.value = []
        step.value = 1
        resetSettingsSync()
    }

    const logout = async ({ silent = false } = {}) => {
        return authStore.logout({ silent })
    }

    const fetchAdminGroups = async (adminId) => {
        try {
            const response = await api.post(apiConfig.adminGroups, { admin_id: adminId })
            const payload = unwrapApiData(response)
            const groups = Array.isArray(payload) ? payload : payload?.data
            if (Array.isArray(groups)) {
                adminGroups.value = groups.map((group) => ({ ...group }))
                if (user.value) {
                    user.value.admin_groups = [...adminGroups.value]
                    patchStoredUser({ admin_groups: [...adminGroups.value] })
                }
            }
        } catch (error) {
            void error
        }
    }

    const syncFromAuthSession = () => {
        const account = authStore.account
        const actorType = account?.actor_type
        const isUserAccount = actorType === 'staff' || isStudentAccount(account)

        if (!authStore.hasValidatedSession || !isUserAccount) {
            resetLocalState()
            return false
        }

        const userData = normalizeApiAccount(account, safeReadStoredUser())
        user.value = userData
        isAuthenticated.value = true
        adminGroups.value = userData.admin_groups || []
        userId.value = userData.id
        avatar.value = userData.avatar
        localStorage.setItem('loggedInUser', JSON.stringify(userData))

        applyUserModalSettings(userData.settings)
        return true
    }

    const restoreSession = () => syncFromAuthSession()

    const getUser = () =>
        user.value || (authStore.hasValidatedSession ? safeReadStoredUser() : null)

    const refreshCurrentUser = async () => {
        const isValid = await authStore.validateStoredSession({ force: true })
        if (!isValid) {
            if (!authStore.account) {
                resetLocalState()
            }
            return user.value
        }

        syncFromAuthSession()
        return user.value
    }

    const checkAuth = () => syncFromAuthSession()

    const patchStoredUser = (patch) => {
        let userData = {}
        try {
            userData = JSON.parse(localStorage.getItem('loggedInUser')) || {}
        } catch {
            localStorage.removeItem('loggedInUser')
        }
        const nextUserData = { ...userData, ...patch }
        localStorage.setItem('loggedInUser', JSON.stringify(nextUserData))
        return nextUserData
    }

    const patchCurrentUserState = (patch) => {
        if (!patch || typeof patch !== 'object') return
        if (!user.value) user.value = {}
        user.value = { ...user.value, ...patch }
        authStore.patchAccount(patch)
        patchStoredUser(patch)

        if (Object.prototype.hasOwnProperty.call(patch, 'id')) userId.value = patch.id
        if (Object.prototype.hasOwnProperty.call(patch, 'avatar')) avatar.value = patch.avatar
        if (Object.prototype.hasOwnProperty.call(patch, 'admin_groups'))
            adminGroups.value = patch.admin_groups || []
    }

    const isSuccessResponse = (data) => data?.success === true || data?.status === 'success'

    const requestAndPatchUserState = async ({
        url,
        payload = {},
        requestOptions,
        patch = null,
        successMessage = '',
        errorFallback = 'Ошибка обновления',
        errorFormatter = apiMessage,
        onSuccess = null
    }) => {
        let response
        try {
            response = await api.post(url, payload, requestOptions)
        } catch (error) {
            await openUserErrorModal(apiErrorMessage(error, errorFallback))
            throw error
        }

        const data = response.data
        if (!isSuccessResponse(data)) {
            const message = errorFormatter(data, errorFallback)
            await openUserErrorModal(message)
            throw new Error(message)
        }

        const nextPatch = typeof patch === 'function' ? patch(data) : patch
        if (nextPatch) patchCurrentUserState(nextPatch)
        if (typeof onSuccess === 'function') await onSuccess(data)
        if (successMessage) await showUserSuccessToast(successMessage)
        return data
    }

    const updateUser = async (field, value) => {
        return requestAndPatchUserState({
            url: apiConfig.updateUser,
            payload: { [field]: value },
            patch: { [field]: value },
            successMessage: 'Данные успешно обновлены',
            errorFallback: 'Ошибка обновления профиля'
        })
    }

    const updateStudent = async (field, value) => {
        return requestAndPatchUserState({
            url: apiConfig.updateStudentProfile,
            payload: { [field]: value },
            patch: { [field]: value },
            successMessage: 'Данные успешно обновлены',
            errorFallback: 'Ошибка обновления профиля ученика'
        })
    }

    const resolveVersionedAvatar = (avatarUrl) => {
        const cleanUrl = String(avatarUrl || '')
        if (!cleanUrl) return ''
        return cleanUrl.includes('?')
            ? `${cleanUrl}&v=${Date.now()}`
            : `${cleanUrl}?v=${Date.now()}`
    }

    const updateAccountAvatar = async (url, avatarFile) => {
        const formData = new FormData()
        formData.append('avatar', avatarFile, avatarFile?.name || 'avatar.png')

        return requestAndPatchUserState({
            url,
            payload: formData,
            requestOptions: {
                headers: { 'Content-Type': 'multipart/form-data' }
            },
            patch: (data) => ({ avatar: resolveVersionedAvatar(data.avatar) }),
            successMessage: 'Фото профиля обновлено',
            errorFallback: 'Ошибка при обновлении аватарки'
        })
    }

    const updateAvatar = (avatarFile) => updateAccountAvatar(apiConfig.updateUserAvatar, avatarFile)

    const updateStudentAvatar = (avatarFile) =>
        updateAccountAvatar(apiConfig.updateStudentAvatar, avatarFile)

    const updateStudentPassword = async (oldPassword, newPassword) => {
        return requestAndPatchUserState({
            url: apiConfig.updateStudentPassword,
            payload: { oldPassword, newPassword, confirmPassword: newPassword },
            successMessage: 'Пароль успешно обновлён',
            errorFallback: 'Ошибка при обновлении пароля'
        })
    }

    const updatePassword = async (oldPassword, newPassword) => {
        return requestAndPatchUserState({
            url: apiConfig.updatePassword,
            payload: { oldPassword, newPassword, confirmPassword: newPassword },
            successMessage: 'Пароль успешно обновлён',
            errorFallback: 'Ошибка при обновлении пароля'
        })
    }

    const restorePassword = async (payload) => {
        const body = typeof payload === 'string' ? { email: payload } : payload
        const { data } = await api.post(apiConfig.restorePassword, body, {
            skipUnauthorizedLogout: true
        })

        if (data.success || data.status === 'success') {
            await showUserSuccessToast('Проверьте почту')
            return data
        } else {
            const message = apiMessage(data, 'Email не найден')
            await openUserErrorModal(message)
            throw new Error(message)
        }
    }

    const confirmPasswordReset = async ({ token, newPassword, confirmPassword }) => {
        const { data } = await api.post(
            apiConfig.confirmPasswordReset,
            {
                token,
                newPassword,
                confirmPassword
            },
            { skipUnauthorizedLogout: true }
        )

        if (data.success) {
            await showUserSuccessToast('Пароль обновлён')
            return data
        }

        const message = apiMessage(data, 'Не удалось обновить пароль')
        await openUserErrorModal(message)
        throw new Error(message)
    }

    const sendEmailChangeCode = async (url, email) => {
        try {
            const response = await api.post(url, {
                newEmail: email
            })
            if (isSuccessfulResponse(response)) {
                step.value = 2
                await showUserSuccessToast('Код отправлен', 'Проверьте новую почту', 2500)
                return response.data
            } else {
                const message = apiMessage(response.data, 'Ошибка отправки кода')
                await openUserErrorModal(message)
                throw new Error(message)
            }
        } catch (error) {
            await openUserErrorModal(apiErrorMessage(error, 'Ошибка отправки кода'))
            throw error
        }
    }

    const sendConfirmCodeUser = (email) => sendEmailChangeCode(apiConfig.sendConfirmCodeUser, email)

    const sendConfirmCode = (email) => sendEmailChangeCode(apiConfig.sendConfirmCode, email)

    const updateAccountEmail = (url, email, confirmCode) => {
        return requestAndPatchUserState({
            url,
            payload: { newEmail: email, confirmCode },
            patch: { email },
            errorFallback: 'Ошибка email не найден',
            onSuccess: () => {
                step.value = 1
            }
        })
    }

    const updateEmail = (email, confirmCode) =>
        updateAccountEmail(apiConfig.updateEmail, email, confirmCode)

    const updateStudentEmail = (email, confirmCode) =>
        updateAccountEmail(apiConfig.updateStudentEmail, email, confirmCode)

    const updateUserGroups = async (groups) => {
        return requestAndPatchUserState({
            url: apiConfig.updateUsersGroups,
            payload: {
                id: user.value.id,
                groups
            },
            successMessage: 'Группы обновлены',
            errorFallback: 'Ошибка: группы не сохранены',
            onSuccess: async () => {
                await fetchAdminGroups(user.value?.id)
                patchCurrentUserState({ admin_groups: [...adminGroups.value] })
            }
        })
    }

    const updateUserRole = async (role) => {
        return requestAndPatchUserState({
            url: apiConfig.updateUsersRole,
            payload: {
                id: user.value.id,
                role
            },
            patch: { role },
            successMessage: 'Роль обновлена',
            errorFallback: 'Ошибка: роль не сохранена'
        })
    }

    const SETTINGS_DEBOUNCE_MS =
        typeof process !== 'undefined' && process.env?.NODE_ENV === 'test' ? 0 : 600

    let isSavingSettings = false
    let saveSettingsTimer = null
    let pendingSettingsPayload = null
    let pendingResolvers = []
    let lastSavedSettingsSerialized = null

    const resetSettingsSync = () => {
        if (saveSettingsTimer) {
            clearTimeout(saveSettingsTimer)
            saveSettingsTimer = null
        }
        pendingSettingsPayload = null
        isSavingSettings = false
        lastSavedSettingsSerialized = null
        const resolvers = pendingResolvers
        pendingResolvers = []
        resolvers.forEach((r) => r.resolve({ success: false, aborted: true }))
    }

    const flushPendingSettings = async () => {
        if (!user.value?.id) {
            pendingSettingsPayload = null
            const resolvers = pendingResolvers
            pendingResolvers = []
            resolvers.forEach((r) => r.resolve({ success: false }))
            return { success: false }
        }

        if (isSavingSettings) {
            return { success: true, pending: true }
        }

        if (!pendingSettingsPayload) {
            const resolvers = pendingResolvers
            pendingResolvers = []
            resolvers.forEach((r) => r.resolve({ success: true }))
            return { success: true }
        }

        const payloadToSend = { ...pendingSettingsPayload }
        const serialized = JSON.stringify(payloadToSend)

        if (serialized === lastSavedSettingsSerialized) {
            pendingSettingsPayload = null
            const resolvers = pendingResolvers
            pendingResolvers = []
            resolvers.forEach((r) => r.resolve({ success: true, unchanged: true }))
            return { success: true, unchanged: true }
        }

        pendingSettingsPayload = null
        const resolvers = pendingResolvers
        pendingResolvers = []
        isSavingSettings = true

        try {
            const isStudent = isStudentAccount(user.value)
            const url = isStudent ? apiConfig.saveStudentSettings : apiConfig.saveSettings

            const response = await api.post(
                url,
                { settings: payloadToSend },
                { timeout: 15000, skipUnauthorizedLogout: false }
            )

            if (isSuccessResponse(response?.data)) {
                lastSavedSettingsSerialized = serialized
            }
            resolvers.forEach((r) => r.resolve(response?.data))
            return response?.data
        } catch (error) {
            resolvers.forEach((r) => r.resolve({ success: false, error }))
            return { success: false, error }
        } finally {
            isSavingSettings = false
            if (pendingSettingsPayload !== null) {
                if (saveSettingsTimer) clearTimeout(saveSettingsTimer)
                saveSettingsTimer = setTimeout(() => {
                    saveSettingsTimer = null
                    void flushPendingSettings()
                }, 300)
            }
        }
    }

    const saveSettings = async (settings, options = {}) => {
        try {
            if (!user.value?.id) return { success: false }

            let parsedSettings = settings
            if (typeof settings === 'string') {
                try {
                    parsedSettings = JSON.parse(settings)
                } catch {
                    parsedSettings = {}
                }
            }
            if (!parsedSettings || typeof parsedSettings !== 'object') {
                parsedSettings = {}
            }

            let currentSettings = {}
            if (user.value?.settings) {
                try {
                    currentSettings =
                        typeof user.value.settings === 'string'
                            ? JSON.parse(user.value.settings)
                            : user.value.settings
                } catch {
                    currentSettings = {}
                }
            }

            const mergedSettings = { ...currentSettings, ...parsedSettings }
            const serialized = JSON.stringify(mergedSettings)
            patchCurrentUserState({ settings: serialized })

            pendingSettingsPayload = {
                ...(pendingSettingsPayload || {}),
                ...mergedSettings
            }

            if (options?.immediate || SETTINGS_DEBOUNCE_MS === 0) {
                if (saveSettingsTimer) {
                    clearTimeout(saveSettingsTimer)
                    saveSettingsTimer = null
                }
                return flushPendingSettings()
            }

            return new Promise((resolve) => {
                pendingResolvers.push({ resolve })
                if (saveSettingsTimer) {
                    clearTimeout(saveSettingsTimer)
                }
                saveSettingsTimer = setTimeout(() => {
                    saveSettingsTimer = null
                    void flushPendingSettings()
                }, SETTINGS_DEBOUNCE_MS)
            })
        } catch (error) {
            void error
            return { success: false, error }
        }
    }

    const flushSettingsImmediately = () => flushPendingSettings()

    return {
        user,
        step,
        isAuthenticated,
        sessionId,
        adminGroups,
        userId,
        avatar,
        login,
        loginWithLink,
        getUser,
        refreshCurrentUser,
        updateUserRole,
        updateUserGroups,
        restoreSession,
        syncFromAuthSession,
        sendConfirmCode,
        sendConfirmCodeUser,
        updatePassword,
        updateStudentPassword,
        updateAvatar,
        updateStudentAvatar,
        updateEmail,
        updateStudentEmail,
        restorePassword,
        confirmPasswordReset,
        updateUser,
        updateStudent,
        checkAuth,
        fetchAdminGroups,
        saveSettings,
        flushSettingsImmediately,
        resetSettingsSync,
        resetLocalState,
        logout
    }
})
