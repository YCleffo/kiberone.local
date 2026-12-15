/**
 * Known protocol status strings that denote success or failure.
 */
const PROTOCOL_SUCCESS_STATUSES = new Set(['success', 'ok'])
const PROTOCOL_ERROR_STATUSES = new Set(['error', 'fail', 'failed'])

export const TIMEOUT_ERROR_MESSAGE =
    'Превышено время ожидания ответа сервера. Проверьте подключение и попробуйте ещё раз.'
export const NETWORK_ERROR_MESSAGE =
    'Не удалось подключиться к серверу. Проверьте подключение и попробуйте ещё раз.'

/**
 * Checks whether an error is caused by a request timeout.
 *
 * @param {any} error
 * @returns {boolean}
 */
export function isTimeoutError(error) {
    if (!error || typeof error !== 'object') return false
    if (error._isTimeout === true) return true

    const code = String(error.code || '').toUpperCase()
    if (code === 'ECONNABORTED' || code === 'ETIMEDOUT') return true

    if (error.response) return false
    return /timeout|timed out/i.test(String(error.message || ''))
}

/**
 * Checks whether an error is a network error (no HTTP response received).
 *
 * @param {any} error
 * @returns {boolean}
 */
export function isNetworkError(error) {
    if (!error || typeof error !== 'object') return false
    if (error._isNetworkError === true) return true
    if (error.response || isTimeoutError(error)) return false

    const code = String(error.code || '').toUpperCase()
    if (code === 'ERR_NETWORK') return true
    if (error.isAxiosError === true && !error.response) return true
    return Boolean(error.request) && /network/i.test(String(error.message || ''))
}

/**
 * Standard property keys present on API transport envelopes.
 */
const API_ENVELOPE_METADATA_KEYS = new Set([
    'data',
    'meta',
    'links',
    'total',
    'page',
    'pageSize',
    'totalPages',
    'pagination',
    'headers',
    'error',
    'message',
    'success',
    'status'
])

/**
 * Common domain keys that indicate an object is a business entity rather than an envelope/response wrapper.
 */
const DOMAIN_DISQUALIFYING_KEYS = new Set([
    'id',
    'uuid',
    'user_id',
    'student_id',
    'chat_id',
    'group_id',
    'name',
    'title',
    'first_name',
    'last_name',
    'description',
    'email',
    'role',
    'type',
    'created_at',
    'updated_at'
])

/**
 * Checks whether a value looks like an Axios response object.
 *
 * @param {any} value
 * @returns {boolean}
 */
export function isAxiosResponse(value) {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return false
    }

    if (!('data' in value)) {
        return false
    }

    // A real Axios response object has status (number) and at least one Axios trait
    const hasStatusNumber = typeof value.status === 'number'
    const hasAxiosTraits =
        'headers' in value || 'config' in value || 'request' in value || 'statusText' in value

    if (hasStatusNumber && hasAxiosTraits) {
        return true
    }

    return false
}

/**
 * Checks whether an object is a recognized API transport envelope,
 * e.g. `{ success: true, data: ... }`, `{ status: 200, data: ... }`,
 * or a Laravel resource wrapper `{ data: ... }`.
 * Domain objects with their own `data` property return false.
 *
 * @param {any} value
 * @returns {boolean}
 */
export function isApiEnvelope(value) {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return false
    }

    if (!('data' in value)) {
        return false
    }

    // If it contains obvious domain identifiers, it's a domain entity, not an envelope wrapper
    const keys = Object.keys(value)
    for (const key of keys) {
        if (DOMAIN_DISQUALIFYING_KEYS.has(key)) {
            return false
        }
    }

    // 1. Explicit boolean success indicator: { success: true/false, data: ... }
    if ('success' in value && typeof value.success === 'boolean') {
        return true
    }

    // 2. Protocol status code or string
    if ('status' in value) {
        if (typeof value.status === 'number' && value.status >= 100 && value.status < 600) {
            return true
        }
        if (typeof value.status === 'string') {
            const s = value.status.toLowerCase().trim()
            if (PROTOCOL_SUCCESS_STATUSES.has(s) || PROTOCOL_ERROR_STATUSES.has(s)) {
                return true
            }
            // Domain statuses like 'Активный', 'Pending' disqualify it from being an envelope
            return false
        }
    }

    // 3. Envelope containing only transport / pagination metadata keys (e.g. { data: [...], meta: ... })
    if (keys.length > 0 && keys.every((k) => API_ENVELOPE_METADATA_KEYS.has(k))) {
        return true
    }

    return false
}

/**
 * Unwraps the transport layer of an Axios response.
 * ONLY extracts `response.data`; NEVER unpacks inner payload or second-level `.data`.
 *
 * @param {any} response - Axios response object
 * @param {any} [fallback={}] - Fallback if data is null/undefined or input is empty
 * @returns {any} `response.data` or fallback
 */
export function unwrapAxiosResponse(response, fallback = {}) {
    if (response === null || response === undefined) {
        return fallback
    }

    if (isAxiosResponse(response)) {
        return response.data !== null && response.data !== undefined ? response.data : fallback
    }

    return response
}

/**
 * Unwraps a known API envelope `{ success: true, data: ... }` or `{ data: ... }`.
 * If the input is a recognized API envelope, extracts its `data`.
 * Domain objects with their own `data` property are preserved as-is.
 *
 * @param {any} payload - API payload or envelope
 * @param {any} [fallback={}] - Fallback if data is null/undefined
 * @returns {any} Unwrapped payload or original payload
 */
export function unwrapApiEnvelope(payload, fallback = {}) {
    if (payload === null || payload === undefined) {
        return fallback
    }

    if (isApiEnvelope(payload)) {
        return payload.data !== null && payload.data !== undefined ? payload.data : fallback
    }

    return payload
}

/**
 * Safely unwraps API data from an Axios response or API response envelope.
 * Safely chains `unwrapAxiosResponse` and `unwrapApiEnvelope`:
 * 1. Unpacks Axios response transport layer (`response.data`).
 * 2. If the resulting payload is a recognized API envelope, unpacks its `envelope.data`.
 * 3. Domain objects with their own `data` field are NEVER accidentally unwrapped.
 *
 * @param {any} responseOrPayload - Axios response or response body
 * @param {any} [fallback={}] - Value to return if data cannot be extracted
 * @returns {any} Unwrapped data or fallback
 */
export function unwrapApiData(responseOrPayload, fallback = {}) {
    if (responseOrPayload === null || responseOrPayload === undefined) {
        return fallback
    }

    if (typeof responseOrPayload !== 'object') {
        return responseOrPayload
    }

    // Step 1: Unwrap Axios response if input is an Axios response or test mock wrapper
    let current = responseOrPayload
    if (isAxiosResponse(current)) {
        current = current.data
        if (current === null || current === undefined) {
            return fallback
        }
    } else if (
        // Unit test mock pattern for Axios: plain object whose ONLY key is 'data'
        // and whose value is an object or array (not a primitive)
        'data' in current &&
        !Array.isArray(current) &&
        Object.keys(current).length === 1 &&
        typeof current.data === 'object' &&
        current.data !== null
    ) {
        current = current.data
    }

    // Step 2: Unwrap API envelope if resulting payload is a recognized envelope
    if (isApiEnvelope(current)) {
        current = current.data
    }

    return current !== null && current !== undefined ? current : fallback
}

/**
 * Checks whether an API response indicates success.
 * Handles HTTP status codes and envelope fields (`success`, `status`).
 * Does NOT treat domain status values like 'Активный', 'Pending' as an error!
 *
 * @param {any} responseOrPayload - Axios response or payload object
 * @returns {boolean} True if successful, false otherwise
 */
export function isSuccessfulResponse(responseOrPayload) {
    if (!responseOrPayload) return false

    let body = responseOrPayload

    if (typeof responseOrPayload === 'object' && !Array.isArray(responseOrPayload)) {
        if (isAxiosResponse(responseOrPayload)) {
            if (typeof responseOrPayload.status === 'number') {
                if (responseOrPayload.status < 200 || responseOrPayload.status >= 300) {
                    return false
                }
            }
            body = responseOrPayload.data
        } else if (
            typeof responseOrPayload.status === 'number' &&
            responseOrPayload.status >= 100 &&
            responseOrPayload.status < 600
        ) {
            if (responseOrPayload.status < 200 || responseOrPayload.status >= 300) {
                return false
            }
            if ('data' in responseOrPayload) {
                body = responseOrPayload.data
            }
        } else if (
            'data' in responseOrPayload &&
            responseOrPayload.data &&
            typeof responseOrPayload.data === 'object' &&
            !('id' in responseOrPayload)
        ) {
            body = responseOrPayload.data
        }
    }

    if (body === null || body === undefined) {
        return false
    }

    if (typeof body === 'object') {
        // Explicit boolean success flag
        if ('success' in body && typeof body.success === 'boolean') {
            return body.success
        }

        // Status field: only treat as response success/failure if it's a known API response protocol status
        if ('status' in body) {
            if (typeof body.status === 'number') {
                return body.status >= 200 && body.status < 300
            }
            if (typeof body.status === 'string') {
                const s = body.status.toLowerCase().trim()
                if (PROTOCOL_SUCCESS_STATUSES.has(s)) {
                    return true
                }
                if (PROTOCOL_ERROR_STATUSES.has(s)) {
                    return false
                }
                // Any domain status like 'Активный', 'Pending', 'Active' is not a protocol failure
                return true
            }
        }
    }

    return true
}

/**
 * Normalizes and extracts human-readable error message from an API error or response.
 *
 * @param {any} errorOrResponse - Axios error, Axios response, error payload, or Error object
 * @param {string} [fallback='Произошла ошибка'] - Fallback message
 * @returns {string} Human-readable error message
 */
export function getApiErrorMessage(errorOrResponse, fallback = 'Произошла ошибка') {
    if (!errorOrResponse) return fallback

    if (typeof errorOrResponse === 'string') {
        return errorOrResponse.trim() || fallback
    }

    if (errorOrResponse._normalizedMessage) {
        return String(errorOrResponse._normalizedMessage)
    }

    const errorCode = String(errorOrResponse?.code || '').toUpperCase()
    if (
        errorOrResponse._isTimeout === true ||
        errorCode === 'ECONNABORTED' ||
        errorCode === 'ETIMEDOUT'
    ) {
        return TIMEOUT_ERROR_MESSAGE
    }

    if (errorOrResponse._isNetworkError === true || errorCode === 'ERR_NETWORK') {
        return NETWORK_ERROR_MESSAGE
    }

    // Find payload data: could be error.response?.data, error.data, response.data, or direct object
    const data =
        errorOrResponse?.response?.data ||
        errorOrResponse?.data ||
        (typeof errorOrResponse === 'object' &&
        !(
            'message' in errorOrResponse &&
            !('error' in errorOrResponse) &&
            !('errors' in errorOrResponse)
        )
            ? errorOrResponse
            : null)

    if (data && typeof data === 'object') {
        if (typeof data.error === 'string' && data.error.trim()) {
            return data.error.trim()
        }
        if (data.error && typeof data.error === 'object' && data.error.message) {
            return String(data.error.message)
        }
        if (data.message && typeof data.message === 'string' && data.message.trim()) {
            return data.message.trim()
        }
        if (data.errors && typeof data.errors === 'object') {
            const errList = Array.isArray(data.errors)
                ? data.errors
                : Object.values(data.errors).flat()
            const joined = errList
                .filter(Boolean)
                .map((e) => (typeof e === 'object' ? e.message || JSON.stringify(e) : String(e)))
                .join(', ')
            if (joined) return joined
        }
        if (data.data && typeof data.data === 'object' && data.data.message) {
            return String(data.data.message)
        }
    }

    if (
        errorOrResponse.message &&
        typeof errorOrResponse.message === 'string' &&
        errorOrResponse.message.trim()
    ) {
        return errorOrResponse.message.trim()
    }

    return fallback
}
