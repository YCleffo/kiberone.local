import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/app/stores/authStore.js'
import {
    extractTotpChallenge,
    isTotpRelatedResponse,
    readTotpErrorMessage
} from '@/features/auth/lib/twoFactor.js'

export const useParentStore = defineStore('parent', () => {
    const router = useRouter()
    const parent = ref(null)
    const children = ref([])
    const isAuthenticated = ref(false)
    const token = ref(null)
    const selectedChild = ref(null)

    const errorModalStore = useErrorModalStore()
    const authStore = useAuthStore()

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

                parent.value = parentData
                children.value = childrenData
                isAuthenticated.value = true
                token.value = apiToken
                selectedChild.value = childrenData[0] || null

                localStorage.removeItem('authToken')
                localStorage.removeItem('token')
                localStorage.removeItem('parentToken')
                localStorage.removeItem('loggedInUser')
                localStorage.removeItem('sessionId')
                localStorage.setItem('loggedInParent', JSON.stringify(parentData))
                localStorage.setItem('parentChildren', JSON.stringify(childrenData))
                if (selectedChild.value) {
                    localStorage.setItem('selectedChildId', selectedChild.value.id)
                }
                authStore.setSession({
                    account: { ...parentData, actor_type: 'parent' },
                    token: apiToken,
                    children: childrenData,
                    selectedChildId: selectedChild.value?.id || null,
                    validated: true
                })

                const { useToastStore } = await import('@/app/stores/interface/toastStore.js')
                useToastStore().addToast({
                    message: 'Добро пожаловать, ' + parent.value.first_name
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

    const resetLocalState = () => {
        parent.value = null
        children.value = []
        isAuthenticated.value = false
        token.value = null
        selectedChild.value = null
    }

    const logout = async ({ silent = false } = {}) => {
        return authStore.logout({ silent })
    }

    const setSelectedChild = (child) => {
        selectedChild.value = child
        if (child) {
            authStore.setSelectedChildId(child.id)
        } else {
            authStore.setSelectedChildId(null)
        }

        import('@/features/chat/stores/chatStore.js')
            .then(({ useChatStore }) => {
                const chatStore = useChatStore()
                chatStore.fetchChats()
            })
            .catch((err) => {
                void err
            })

        import('@/features/homework/stores/homeworkStore.js')
            .then(({ useHomeworkStore }) => {
                const homeworkStore = useHomeworkStore()
                homeworkStore.fetchHomeworks()
            })
            .catch((err) => {
                void err
            })
    }

    const syncFromAuthSession = () => {
        const account = authStore.account
        if (!authStore.hasValidatedSession || account?.actor_type !== 'parent') {
            resetLocalState()
            return false
        }

        parent.value = { ...account, actor_type: 'parent' }
        children.value = Array.isArray(authStore.children) ? authStore.children : []
        token.value = authStore.token
        isAuthenticated.value = true
        selectedChild.value =
            children.value.find((c) => String(c.id) === String(authStore.selectedChildId)) ||
            children.value[0] ||
            null
        return true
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
        setSelectedChild
    }
})
