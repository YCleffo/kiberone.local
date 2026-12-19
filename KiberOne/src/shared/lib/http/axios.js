import axios from 'axios'
import { API_BASE_URL } from '@/apiConfig'
import {
    isTimeoutError,
    isNetworkError,
    TIMEOUT_ERROR_MESSAGE,
    NETWORK_ERROR_MESSAGE
} from './apiHelpers.js'

const API_TIMEOUT_MS = 20000

const api = axios.create({
    baseURL: API_BASE_URL,
    withCredentials: true,
    timeout: API_TIMEOUT_MS,
    headers: {
        'Content-Type': 'application/json'
    }
})

let isHandlingAuthFailure = false

const getTrustedRequestToken = () => {
    try {
        const payload = JSON.parse(sessionStorage.getItem('kiberone:auth:session') || 'null')
        if (
            payload &&
            typeof payload.token === 'string' &&
            payload.token &&
            Number(payload.expiresAt) > Date.now()
        ) {
            return payload.token
        }
    } catch {
        return null
    }
    return null
}

const getPresentationParentContext = () => {
    try {
        const account = JSON.parse(localStorage.getItem('loggedInParent') || 'null')
        if (!account || account.actor_type !== 'parent') return null
        const childId = localStorage.getItem('selectedChildId')
        return childId ? String(childId) : null
    } catch {
        return null
    }
}

const openHttpErrorModal = (message) => {
    import('@/app/stores/interface/errorModalStore.js')
        .then(({ useErrorModalStore }) => {
            useErrorModalStore().openErrorModal(message)
        })
        .catch(() => {})
}

const shouldAttachStudentContext = (config) => {
    return config.withStudentContext === true
}

const clearTrustedAuthSession = (reason) => {
    if (isHandlingAuthFailure) return

    isHandlingAuthFailure = true
    import('@/app/stores/authStore.js')
        .then(({ useAuthStore }) => {
            const authStore = useAuthStore()
            return authStore.logout({ silent: true, callServer: false, reason })
        })
        .catch(() => {})
        .finally(() => {
            setTimeout(() => {
                isHandlingAuthFailure = false
            }, 1000)
        })
}

// Request interceptor: attach bearer token and explicit student context payload/query.
api.interceptors.request.use(
    (config) => {
        const token = getTrustedRequestToken()
        if (token) {
            config.headers.Authorization = `Bearer ${token}`
        }
        const selectedChildId = getPresentationParentContext()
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
                openHttpErrorModal(normalizedMessage)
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
                    openHttpErrorModal(serverMessage || 'Сначала смените временный пароль')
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
                    openHttpErrorModal(serverMessage || 'Доступ запрещён')
                }

                clearTrustedAuthSession(status === 403 ? 'forbidden' : 'unauthorized')
            } else if (status === 404 && !suppressErrorModal) {
                openHttpErrorModal(serverMessage || 'Запрашиваемый ресурс не найден')
            } else if (status === 422) {
                // Validation errors — let the caller handle field-level errors
                // but attach the normalized message for convenience
                if (!error._normalizedMessage) {
                    error._normalizedMessage = serverMessage || 'Ошибка валидации'
                    error._validationErrors = data?.errors || data?.error?.fields || null
                }
            } else if (status === 429 && !suppressErrorModal) {
                openHttpErrorModal(serverMessage || 'Слишком много запросов. Попробуйте позже.')
            } else if (status === 500 && !suppressErrorModal) {
                openHttpErrorModal(serverMessage || 'Внутренняя ошибка сервера (500)')
            }
        }

        return Promise.reject(error)
    }
)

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
