import { describe, expect, it } from 'vitest'
import {
    isAxiosResponse,
    isApiEnvelope,
    unwrapAxiosResponse,
    unwrapApiEnvelope,
    unwrapApiData,
    isSuccessfulResponse,
    isTimeoutError,
    isNetworkError,
    getApiErrorMessage,
    TIMEOUT_ERROR_MESSAGE,
    NETWORK_ERROR_MESSAGE
} from '../../shared/lib/http/apiHelpers.js'

describe('apiHelpers.js', () => {
    describe('isAxiosResponse', () => {
        it('identifies Axios response correctly', () => {
            const res = {
                status: 200,
                headers: {},
                data: { test: true }
            }
            expect(isAxiosResponse(res)).toBe(true)
        })

        it('returns false for plain objects or domain payloads', () => {
            expect(isAxiosResponse({ data: 'hello' })).toBe(false)
            expect(isAxiosResponse({ status: 200, data: 'hello' })).toBe(false)
            expect(isAxiosResponse({ status: 'Активный', data: {} })).toBe(false)
            expect(isAxiosResponse(null)).toBe(false)
            expect(isAxiosResponse('string')).toBe(false)
        })
    })

    describe('isApiEnvelope', () => {
        it('detects envelopes with success boolean', () => {
            expect(isApiEnvelope({ success: true, data: [1, 2] })).toBe(true)
            expect(isApiEnvelope({ success: false, data: null })).toBe(true)
        })

        it('detects envelopes with HTTP status code or status string', () => {
            expect(isApiEnvelope({ status: 200, data: { name: 'Ok' } })).toBe(true)
            expect(isApiEnvelope({ status: 'success', data: { name: 'Ok' } })).toBe(true)
            expect(isApiEnvelope({ status: 'ok', data: { name: 'Ok' } })).toBe(true)
        })

        it('rejects domain objects with status like "Активный" having data', () => {
            expect(isApiEnvelope({ status: 'Активный', data: { bytes: 123 } })).toBe(false)
            expect(isApiEnvelope({ status: 'Pending', data: [1] })).toBe(false)
        })
    })

    describe('unwrapAxiosResponse', () => {
        it('unwraps data from Axios response', () => {
            const response = {
                status: 200,
                headers: {},
                data: { payload: 'hello' }
            }
            expect(unwrapAxiosResponse(response)).toEqual({ payload: 'hello' })
        })

        it('returns raw payload if not an Axios response', () => {
            const payload = { id: 1, name: 'Alice' }
            expect(unwrapAxiosResponse(payload)).toBe(payload)
        })

        it('returns fallback if response is null or data is missing', () => {
            expect(unwrapAxiosResponse(null, 'default')).toBe('default')
            expect(unwrapAxiosResponse({ status: 200, headers: {}, data: null }, 'default')).toBe(
                'default'
            )
        })

        it('does NOT unwrap second-level data from response.data', () => {
            const nested = {
                status: 200,
                headers: {},
                data: {
                    data: { id: 1, value: 'inside' }
                }
            }
            // unwrapAxiosResponse must ONLY peel off the Axios layer, leaving the envelope intact
            expect(unwrapAxiosResponse(nested)).toEqual({
                data: { id: 1, value: 'inside' }
            })
        })
    })

    describe('unwrapApiEnvelope', () => {
        it('unwraps data from API envelope', () => {
            expect(unwrapApiEnvelope({ success: true, data: { user: 'Bob' } })).toEqual({
                user: 'Bob'
            })
            expect(unwrapApiEnvelope({ status: 200, data: [1, 2] })).toEqual([1, 2])
            expect(unwrapApiEnvelope({ data: { count: 5 } })).toEqual({ count: 5 })
        })

        it('leaves domain object with data field untouched', () => {
            const domainRecord = { id: 10, status: 'Активный', data: { payload: 'keep-intact' } }
            expect(unwrapApiEnvelope(domainRecord)).toBe(domainRecord)
            expect(unwrapApiEnvelope(domainRecord).data).toEqual({ payload: 'keep-intact' })
        })

        it('leaves domain object with name and data untouched', () => {
            const fileItem = { id: 'f-1', name: 'report.pdf', data: 'binary_data_stream' }
            expect(unwrapApiEnvelope(fileItem)).toBe(fileItem)
            expect(unwrapApiEnvelope(fileItem).data).toBe('binary_data_stream')
        })
    })

    describe('unwrapApiData', () => {
        it('unwraps nested data from Axios response (response.data.data) with standard envelope', () => {
            const response = {
                status: 200,
                headers: {},
                data: {
                    success: true,
                    data: { id: 1, name: 'Item' }
                }
            }
            expect(unwrapApiData(response)).toEqual({ id: 1, name: 'Item' })
        })

        it('unwraps flat data from Axios response (response.data)', () => {
            const response = {
                status: 200,
                headers: {},
                data: { id: 2, title: 'Direct' }
            }
            expect(unwrapApiData(response)).toEqual({ id: 2, title: 'Direct' })
        })

        it('does NOT accidentally unwrap domain object with own data property inside Axios response', () => {
            const domainObject = {
                id: 42,
                title: 'Report with binary data',
                status: 'Активный',
                data: { rawBytes: '0x123456' }
            }
            const response = {
                status: 200,
                headers: {},
                data: domainObject
            }

            const result = unwrapApiData(response)
            expect(result).toEqual(domainObject)
            expect(result.data).toEqual({ rawBytes: '0x123456' })
            expect(result.status).toBe('Активный')
        })

        it('does NOT accidentally unwrap domain object when passed directly as payload', () => {
            const domainObject = {
                id: 99,
                status: 'Активный',
                data: { custom: true }
            }
            expect(unwrapApiData(domainObject)).toEqual(domainObject)
        })

        it('does NOT unpack domain object data when wrapped inside a standard success envelope', () => {
            const domainObject = {
                id: 55,
                title: 'Widget with data',
                status: 'Активный',
                data: { secret: 'do-not-lose' }
            }
            const response = {
                status: 200,
                headers: {},
                data: {
                    success: true,
                    data: domainObject
                }
            }
            const result = unwrapApiData(response)
            expect(result).toEqual(domainObject)
            expect(result.data).toEqual({ secret: 'do-not-lose' })
        })

        it('unwraps array payload from Axios response', () => {
            const response = {
                status: 200,
                headers: {},
                data: {
                    success: true,
                    data: [1, 2, 3]
                }
            }
            expect(unwrapApiData(response)).toEqual([1, 2, 3])
        })

        it('unwraps direct response body envelope with .data', () => {
            const payload = { success: true, data: { status: 'active' } }
            expect(unwrapApiData(payload)).toEqual({ status: 'active' })
        })

        it('unwraps plain data when passed directly', () => {
            const payload = { users: ['Alice', 'Bob'] }
            expect(unwrapApiData(payload)).toEqual({ users: ['Alice', 'Bob'] })
        })

        it('returns fallback for null or undefined input', () => {
            expect(unwrapApiData(null)).toEqual({})
            expect(unwrapApiData(undefined)).toEqual({})
            expect(unwrapApiData(null, [])).toEqual([])
        })

        it('returns fallback when response.data is null or undefined', () => {
            expect(unwrapApiData({ status: 200, headers: {}, data: null }, null)).toBeNull()
            expect(unwrapApiData({ status: 200, headers: {}, data: undefined }, 'default')).toBe(
                'default'
            )
        })
    })

    describe('isSuccessfulResponse', () => {
        it('returns true for 200 OK Axios response with success: true', () => {
            expect(
                isSuccessfulResponse({ status: 200, headers: {}, data: { success: true } })
            ).toBe(true)
        })

        it('returns false for Axios response with HTTP error status', () => {
            expect(
                isSuccessfulResponse({ status: 400, headers: {}, data: { success: true } })
            ).toBe(false)
            expect(isSuccessfulResponse({ status: 500, headers: {}, data: {} })).toBe(false)
        })

        it('returns false when body has success: false even on HTTP 200', () => {
            expect(
                isSuccessfulResponse({ status: 200, headers: {}, data: { success: false } })
            ).toBe(false)
            expect(isSuccessfulResponse({ success: false })).toBe(false)
        })

        it('returns true for status: "success" or "ok"', () => {
            expect(isSuccessfulResponse({ status: 'success' })).toBe(true)
            expect(isSuccessfulResponse({ status: 'SUCCESS' })).toBe(true)
            expect(isSuccessfulResponse({ status: 'ok' })).toBe(true)
            expect(isSuccessfulResponse({ data: { status: 'success' } })).toBe(true)
        })

        it('returns false for status: "error" or "fail"', () => {
            expect(isSuccessfulResponse({ status: 'error' })).toBe(false)
            expect(isSuccessfulResponse({ data: { status: 'failed' } })).toBe(false)
            expect(isSuccessfulResponse({ data: { status: 'fail' } })).toBe(false)
        })

        it('does NOT treat domain status like "Активный" or "Pending" as error', () => {
            expect(isSuccessfulResponse({ id: 1, status: 'Активный' })).toBe(true)
            expect(isSuccessfulResponse({ id: 2, status: 'Pending' })).toBe(true)
            expect(isSuccessfulResponse({ id: 3, status: 'Completed' })).toBe(true)
            expect(isSuccessfulResponse({ id: 4, status: 'Заблокирован' })).toBe(true)
            expect(isSuccessfulResponse({ id: 5, status: 'Черновик' })).toBe(true)
            expect(isSuccessfulResponse({ id: 6, status: 'Архив' })).toBe(true)
            expect(isSuccessfulResponse({ id: 7, status: 'active' })).toBe(true)
            expect(
                isSuccessfulResponse({ status: 200, headers: {}, data: { status: 'Активный' } })
            ).toBe(true)
            expect(
                isSuccessfulResponse({ status: 200, headers: {}, data: { status: 'Заблокирован' } })
            ).toBe(true)
        })

        it('returns false for null, undefined, or empty input', () => {
            expect(isSuccessfulResponse(null)).toBe(false)
            expect(isSuccessfulResponse(undefined)).toBe(false)
            expect(isSuccessfulResponse('')).toBe(false)
        })
    })

    describe('timeout and network error helpers', () => {
        it('detects timeout errors by code, flag, or message', () => {
            expect(isTimeoutError({ code: 'ECONNABORTED' })).toBe(true)
            expect(isTimeoutError({ code: 'ETIMEDOUT' })).toBe(true)
            expect(isTimeoutError({ _isTimeout: true })).toBe(true)
            expect(isTimeoutError({ message: 'timeout of 20000ms exceeded' })).toBe(true)
            expect(isTimeoutError({ code: 'ERR_NETWORK', message: 'Network Error' })).toBe(false)
        })

        it('detects network errors without a response', () => {
            expect(isNetworkError({ code: 'ERR_NETWORK' })).toBe(true)
            expect(isNetworkError({ isAxiosError: true })).toBe(true)
            expect(isNetworkError({ response: { status: 500 } })).toBe(false)
            expect(isNetworkError({ code: 'ECONNABORTED' })).toBe(false)
        })

        it('returns friendly messages for normalized timeout and network errors', () => {
            expect(getApiErrorMessage({ code: 'ECONNABORTED' })).toBe(TIMEOUT_ERROR_MESSAGE)
            expect(getApiErrorMessage({ _isTimeout: true })).toBe(TIMEOUT_ERROR_MESSAGE)
            expect(getApiErrorMessage({ _isNetworkError: true })).toBe(NETWORK_ERROR_MESSAGE)
            expect(getApiErrorMessage({ code: 'ERR_NETWORK' })).toBe(NETWORK_ERROR_MESSAGE)
        })
    })

    describe('getApiErrorMessage', () => {
        it('returns string input directly', () => {
            expect(getApiErrorMessage('Пользователь не найден')).toBe('Пользователь не найден')
        })

        it('prefers _normalizedMessage if present', () => {
            const err = {
                _normalizedMessage: 'Нормализованная ошибка',
                response: { data: { message: 'Игнорируемое сообщение' } }
            }
            expect(getApiErrorMessage(err)).toBe('Нормализованная ошибка')
        })

        it('extracts message from error.response.data.error.message', () => {
            const err = {
                response: {
                    data: {
                        error: { message: 'Неверный токен' }
                    }
                }
            }
            expect(getApiErrorMessage(err)).toBe('Неверный токен')
        })

        it('extracts message from error.response.data.message', () => {
            const err = {
                response: {
                    data: {
                        message: 'Доступ запрещён'
                    }
                }
            }
            expect(getApiErrorMessage(err)).toBe('Доступ запрещён')
        })

        it('extracts message from response envelope data directly', () => {
            const res = {
                data: {
                    error: { message: 'Ошибка операции' }
                }
            }
            expect(getApiErrorMessage(res)).toBe('Ошибка операции')
        })

        it('formats validation errors array/object from response.data.errors', () => {
            const err = {
                response: {
                    data: {
                        errors: {
                            email: ['Неверный формат email'],
                            phone: ['Телефон уже занят']
                        }
                    }
                }
            }
            expect(getApiErrorMessage(err)).toBe('Неверный формат email, Телефон уже занят')
        })

        it('falls back to JS Error.message', () => {
            const err = new Error('Network Timeout')
            expect(getApiErrorMessage(err)).toBe('Network Timeout')
        })

        it('uses fallback message when no message could be parsed', () => {
            expect(getApiErrorMessage(null, 'По умолчанию')).toBe('По умолчанию')
            expect(getApiErrorMessage({}, 'Запасной текст')).toBe('Запасной текст')
            expect(getApiErrorMessage({ response: { data: {} } }, 'Запасной текст')).toBe(
                'Запасной текст'
            )
        })
    })
})
