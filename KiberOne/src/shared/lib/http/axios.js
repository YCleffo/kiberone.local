import axios from 'axios'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { API_BASE_URL } from '@/apiConfig'
import {
    isTimeoutError,
    isNetworkError,
    TIMEOUT_ERROR_MESSAGE,
    NETWORK_ERROR_MESSAGE
} from './apiHelpers.js'

export const API_TIMEOUT_MS = 20000

const api = axios.create({
    baseURL: API_BASE_URL,
    withCredentials: true,
    timeout: API_TIMEOUT_MS,
    headers: {
        'Content-Type': 'application/json'
    }
})

let isHandlingAuthFailure = false

const shouldAttachStudentContext = (config) => {
    return config.withStudentContext === true
}

const clearTrustedAuthSession = (reason) => {
    if (isHandlingAuthFailure) return

    isHandlingAuthFailure = true
    const authStore = useAuthStore()
    authStore.logout({ silent: true, callServer: false, reason }).finally(() => {
        setTimeout(() => {
            isHandlingAuthFailure = false
        }, 1000)
    })
}

// Request interceptor: attach bearer token and explicit student context payload/query.
api.interceptors.request.use(
    (config) => {
        const authStore = useAuthStore()
        const token = authStore.getTokenForRequest()
        if (token) {
            config.headers.Authorization = `Bearer ${token}`
        }
        const isParent = authStore.account?.actor_type === 'parent'
        const selectedChildId = isParent ? authStore.selectedChildId : null
        if (selectedChildId && shouldAttachStudentContext(config)) {
            const method = String(config.method || 'get').toLowerCase()
            if (method === 'get' || method === 'delete') {
                config.params = { ...(config.params || {}), student_id: selectedChildId }
            } else if (config.data instanceof FormData) {
                if (!config.data.has('student_id')) {
                    config.data.append('student_id', selectedChildId)
                }
            } else {
                config.data = { ...(config.data || {}), student_id: selectedChildId }
            }
        }

        if (config.data instanceof FormData && config.headers) {
            delete config.headers['Content-Type']
            delete config.headers['content-type']
        }

        return config
    },
    (error) => Promise.reject(error)
)

// Response interceptor: handle API errors and 401 via single authStore.logout().
api.interceptors.response.use(
    (response) => {
        return response
    },
    (error) => {
        const requestConfig = error?.config || {}
        const suppressErrorModal = Boolean(requestConfig.suppressErrorModal)

        if (!error?.response) {
            const isCancelled =
                error?.code === 'ERR_CANCELED' ||
                error?.name === 'CanceledError' ||
                error?.name === 'AbortError'
            if (isCancelled) {
                return Promise.reject(error)
            }

            const timeout = isTimeoutError(error)
            const normalizedMessage = timeout ? TIMEOUT_ERROR_MESSAGE : NETWORK_ERROR_MESSAGE

            error._normalizedMessage = normalizedMessage
            error._isTimeout = timeout
            error._isNetworkError = !timeout && isNetworkError(error)
            error._retryable = true

            if (!suppressErrorModal) {
                const errorModalStore = useErrorModalStore()
                errorModalStore.openErrorModal(normalizedMessage)
            }

            return Promise.reject(error)
        }

        if (error.response) {
            const status = error.response.status
            const data = error.response.data
            const skipUnauthorizedLogout = Boolean(requestConfig.skipUnauthorizedLogout)
            const errorCode = data?.error?.code || data?.code

            // Normalize the error message from the server response
            const serverMessage =
                data?.error?.message ||
                data?.message ||
                (data?.errors && typeof data.errors === 'object'
                    ? Object.values(data.errors).flat().join(', ')
                    : null)

            if (status === 401 || status === 403) {
                if (skipUnauthorizedLogout) {
                    return Promise.reject(error)
                }

                if (status === 403 && errorCode === 'must_change_password') {
                    const errorModalStore = useErrorModalStore()
                    errorModalStore.openErrorModal(
                        serverMessage || 'Сначала смените временный пароль'
                    )
                    import('@/app/router')
                        .then(({ default: router }) => {
                            if (router.currentRoute.value.name !== 'force-password-change') {
                                router.push({ name: 'force-password-change' })
                            }
                        })
                        .catch(() => {})
                    return Promise.reject(error)
                }

                if (status === 403 && !suppressErrorModal) {
                    const errorModalStore = useErrorModalStore()
                    errorModalStore.openErrorModal(serverMessage || 'Доступ запрещён')
                }

                clearTrustedAuthSession(status === 403 ? 'forbidden' : 'unauthorized')
            } else if (status === 404 && !suppressErrorModal) {
                const errorModalStore = useErrorModalStore()
                errorModalStore.openErrorModal(serverMessage || 'Запрашиваемый ресурс не найден')
            } else if (status === 422) {
                // Validation errors — let the caller handle field-level errors
                // but attach the normalized message for convenience
                if (!error._normalizedMessage) {
                    error._normalizedMessage = serverMessage || 'Ошибка валидации'
                    error._validationErrors = data?.errors || data?.error?.fields || null
                }
            } else if (status === 429 && !suppressErrorModal) {
                const errorModalStore = useErrorModalStore()
                errorModalStore.openErrorModal(
                    serverMessage || 'Слишком много запросов. Попробуйте позже.'
                )
            } else if (status === 500 && !suppressErrorModal) {
                const errorModalStore = useErrorModalStore()
                errorModalStore.openErrorModal(serverMessage || 'Внутренняя ошибка сервера (500)')
            }
        }

        return Promise.reject(error)
    }
)

export const retryRequest = (error, overrides = {}) => {
    const originalConfig = error?.config
    if (!originalConfig) {
        return Promise.reject(error || new Error('Невозможно повторить запрос: нет конфигурации.'))
    }

    const nextConfig = {
        ...originalConfig,
        ...overrides,
        _retried: true
    }

    return api.request(nextConfig)
}

export default api
export {
    isAxiosResponse,
    isApiEnvelope,
    unwrapAxiosResponse,
    unwrapApiEnvelope,
    unwrapApiData,
    isSuccessfulResponse,
    isTimeoutError,
    isNetworkError,
    getApiErrorMessage
} from './apiHelpers.js'
