import { defineStore } from 'pinia'
import { computed } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/app/stores/authStore.js'
import {
    extractTotpChallenge,
    isTotpRelatedResponse,
    readTotpErrorMessage
} from '@/shared/lib/twoFactor.js'

export const useParentStore = defineStore('parent', () => {
    const router = useRouter()
    const errorModalStore = useErrorModalStore()
    const authStore = useAuthStore()
    const parent = computed(() =>
        authStore.hasValidatedSession && authStore.account?.actor_type === 'parent'
            ? authStore.account
            : null
    )
    const isAuthenticated = computed(() => Boolean(parent.value))
    const children = computed(() => (parent.value ? authStore.children : []))
    const token = computed(() => (parent.value ? authStore.token : null))
    const selectedChild = computed(
        () =>
            children.value.find(
                (child) => String(child.id) === String(authStore.selectedChildId)
            ) || null
    )

    const login = async (email, password, twoFactor = {}) => {
        const totpCode = String(twoFactor?.totp_code ?? twoFactor?.code ?? '').trim()
        const challengeToken = twoFactor?.challenge_token ? String(twoFactor.challenge_token) : null
        const isRecovery = twoFactor?.recovery === true
        const payload = { email, password, account_type: 'parent' }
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
            const apiSession = response.data?.data || {}

            if (response.data.success && apiSession.account) {
                const apiToken = apiSession.token || null
                const parentData = { ...apiSession.account, actor_type: 'parent' }
                const childrenData = Array.isArray(parentData.children) ? parentData.children : []

                authStore.setSession({
                    account: { ...parentData, actor_type: 'parent' },
                    token: apiToken,
                    children: childrenData,
                    selectedChildId: childrenData[0]?.id || null,
                    validated: true
                })

                if (
                    ['blocked', 'rejected'].includes(
                        String(parent.value.status || '').toLowerCase()
                    )
                ) {
                    errorModalStore.openErrorModal('Доступ для этого родителя заблокирован')
                    await authStore.logout({ silent: true })
                    return false
                }

                if (parent.value.status === 'pending') {
                    router.push({ name: 'parent-pending' })
                } else {
                    router.push({ name: 'parent-home' })
                }
                return true
            } else {
                const message = response.data.message || 'Ошибка авторизации'
                errorModalStore.openErrorModal(message)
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
            const message = error.response?.data?.message || 'Ошибка авторизации'
            errorModalStore.openErrorModal(message)
            throw error
        }
    }

    const resetLocalState = () => {}

    const logout = async ({ silent = false } = {}) => {
        return authStore.logout({ silent })
    }

    const setSelectedChild = (child) => {
        if (child) {
            authStore.setSelectedChildId(child.id)
        } else {
            authStore.setSelectedChildId(null)
        }

        import('@/features/chat/public/chat.js')
            .then(({ useChatStore }) => {
                const chatStore = useChatStore()
                chatStore.fetchChats()
            })
            .catch((err) => {
                void err
            })

        import('@/features/homework/public/homework.js')
            .then(({ useHomeworkStore }) => {
                const homeworkStore = useHomeworkStore()
                homeworkStore.fetchHomeworks()
            })
            .catch((err) => {
                void err
            })
    }

    const syncFromAuthSession = () => isAuthenticated.value

    const fetchChildren = async (options = {}) => {
        const response = await api.get(apiConfig.parentChildData, options)
        const payload = response.data?.data || response.data || {}
        if (!response.data?.success)
            throw new Error(payload.message || response.data?.error?.message || '')
        authStore.setChildren(Array.isArray(payload.children) ? payload.children : [])
        return children.value
    }

    const restoreSession = () => syncFromAuthSession()

    return {
        parent,
        children,
        isAuthenticated,
        token,
        selectedChild,
        login,
        logout,
        resetLocalState,
        restoreSession,
        syncFromAuthSession,
        setSelectedChild,
        fetchChildren
    }
})
