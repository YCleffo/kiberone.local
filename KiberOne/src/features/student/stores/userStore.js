import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import {
    unwrapApiData,
    isSuccessfulResponse,
    getApiErrorMessage
} from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { withProfileAvatar } from '@/shared/lib/http/profilePayload.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { isStudentAccount } from '@/shared/lib/roleLabels.js'
import {
    extractTotpChallenge,
    isTotpRelatedResponse,
    readTotpErrorMessage
} from '@/shared/lib/twoFactor.js'
import { useThemeStore } from '@/app/stores/themeStore.js'

const applyUserModalSettings = (settings) => {
    if (!settings) return
    if (settings.theme) {
        useThemeStore().setTheme(settings.theme)
    }
    import('@/app/stores/interface/uiPreferencesStore.js')
        .then(({ useUiPreferencesStore }) => {
            useUiPreferencesStore().loadSettingsFromObject(settings)
        })
        .catch(() => {})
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
    const authStore = useAuthStore()
    const user = computed(() => {
        const account = authStore.account
        return authStore.hasValidatedSession &&
            (account?.actor_type === 'staff' || isStudentAccount(account))
            ? account
            : null
    })
    const isAuthenticated = computed(() => Boolean(user.value))
    const sessionId = ref(null)
    const adminGroups = computed(() => user.value?.admin_groups || [])
    const userId = computed(() => user.value?.id ?? null)
    const avatar = computed(() => user.value?.avatar ?? null)
    const step = ref(1)

    const apiMessage = getApiErrorMessage
    const apiErrorMessage = getApiErrorMessage

    const applyApiSession = (apiSession) => {
        const apiToken = apiSession.token || null
        authStore.setSession({ account: apiSession.account, token: apiToken, validated: true })
        const userData = user.value

        applyUserModalSettings(userData.settings)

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
        sessionId.value = null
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
                authStore.patchAccount({ admin_groups: groups.map((group) => ({ ...group })) })
            }
        } catch (error) {
            void error
        }
    }

    const syncFromAuthSession = () => {
        if (!user.value) {
            resetLocalState()
            return false
        }
        applyUserModalSettings(user.value.settings)
        return true
    }

    const restoreSession = () => syncFromAuthSession()
    const getUser = () => user.value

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

    const patchCurrentUserState = (patch) => authStore.patchAccount(patch)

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

    const ownProfileEndpoints = () => {
        if (authStore.account?.actor_type === 'parent') {
            return {
                profile: apiConfig.updateParentProfile,
                code: apiConfig.sendConfirmCodeParent,
                email: apiConfig.updateParentEmail,
                password: apiConfig.updateParentPassword
            }
        }
        if (isStudentAccount(authStore.account)) {
            return {
                profile: apiConfig.updateStudentProfile,
                code: apiConfig.sendConfirmCodeUser,
                email: apiConfig.updateStudentEmail,
                password: apiConfig.updateStudentPassword
            }
        }
        return {
            profile: apiConfig.updateUser,
            code: apiConfig.sendConfirmCode,
            email: apiConfig.updateEmail,
            password: apiConfig.updatePassword
        }
    }

    const updateOwnProfile = (fields, avatarFile) => requestAndPatchUserState({
        url: ownProfileEndpoints().profile,
        payload: withProfileAvatar(fields, avatarFile),
        patch: (data) => {
            const result = unwrapApiData(data)
            return {
                ...fields,
                ...(result.avatar ? { avatar: resolveVersionedAvatar(result.avatar) } : {})
            }
        },
        successMessage: 'Профиль обновлён',
        errorFallback: 'Не удалось сохранить профиль'
    })

    const sendOwnEmailCode = (email) => sendEmailChangeCode(ownProfileEndpoints().code, email)
    const updateOwnEmail = async (email, code) => {
        const result = await updateAccountEmail(ownProfileEndpoints().email, email, code)
        await showUserSuccessToast('Электронная почта обновлена')
        return result
    }
    const updateOwnPassword = (oldPassword, newPassword) => requestAndPatchUserState({
        url: ownProfileEndpoints().password,
        payload: { oldPassword, newPassword, confirmPassword: newPassword },
        successMessage: 'Пароль успешно обновлён',
        errorFallback: 'Не удалось обновить пароль'
    })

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

    let settingsSyncRevision = 0
    let isSavingSettings = false
    let saveSettingsTimer = null
    let pendingSettingsPayload = null
    let pendingResolvers = []
    let lastSavedSettingsSerialized = null

    const resetSettingsSync = () => {
        settingsSyncRevision++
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
        const revision = settingsSyncRevision

        try {
            const isStudent = isStudentAccount(user.value)
            const url = isStudent ? apiConfig.saveStudentSettings : apiConfig.saveSettings

            const response = await api.post(
                url,
                { settings: payloadToSend },
                { timeout: 15000, skipUnauthorizedLogout: false }
            )

            if (revision !== settingsSyncRevision) {
                const result = { success: false, aborted: true }
                resolvers.forEach((r) => r.resolve(result))
                return result
            }
            if (isSuccessResponse(response?.data)) {
                lastSavedSettingsSerialized = serialized
                const { useToastStore } = await import('@/app/stores/interface/toastStore.js')
                useToastStore().addToast({ message: 'Настройки сохранены', groupKey: 'settings-saved' })
            }
            resolvers.forEach((r) => r.resolve(response?.data))
            return response?.data
        } catch (error) {
            resolvers.forEach((r) => r.resolve({ success: false, error }))
            return { success: false, error }
        } finally {
            if (revision === settingsSyncRevision) {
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
        updateOwnProfile,
        sendOwnEmailCode,
        updateOwnEmail,
        updateOwnPassword,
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
