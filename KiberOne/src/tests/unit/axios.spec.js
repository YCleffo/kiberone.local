import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createStorageMock } from '@/tests/helpers'

const mockState = vi.hoisted(() => {
    const state = {
        requestFulfilled: null,
        responseFulfilled: null,
        responseRejected: null,
        logout: vi.fn(() => Promise.resolve()),
        getTokenForRequest: vi.fn(() => 'session-token'),
        openErrorModal: vi.fn(),
        create: vi.fn(),
        request: vi.fn(() => Promise.resolve({ data: { success: true } }))
    }

    state.instance = {
        request: state.request,
        interceptors: {
            request: {
                use: vi.fn((fulfilled, rejected) => {
                    state.requestFulfilled = fulfilled
                    state.requestRejected = rejected
                })
            },
            response: {
                use: vi.fn((fulfilled, rejected) => {
                    state.responseFulfilled = fulfilled
                    state.responseRejected = rejected
                })
            }
        }
    }
    state.create.mockReturnValue(state.instance)
    return state
})

vi.mock('axios', () => ({
    default: {
        create: mockState.create
    }
}))

vi.mock('@/app/stores/authStore.js', () => ({
    useAuthStore: () => ({
        account: null,
        selectedChildId: null,
        getTokenForRequest: mockState.getTokenForRequest,
        logout: mockState.logout
    })
}))

vi.mock('@/app/stores/interface/errorModalStore.js', () => ({
    useErrorModalStore: () => ({
        openErrorModal: mockState.openErrorModal
    })
}))

describe('axios auth interceptors', () => {
    beforeEach(async () => {
        vi.resetModules()
        Object.defineProperty(globalThis, 'localStorage', {
            value: createStorageMock(),
            configurable: true
        })
        mockState.requestFulfilled = null
        mockState.responseFulfilled = null
        mockState.responseRejected = null
        mockState.logout.mockClear()
        mockState.getTokenForRequest.mockReset()
        mockState.getTokenForRequest.mockReturnValue('session-token')
        mockState.openErrorModal.mockClear()
        mockState.create.mockClear()
        mockState.request.mockClear()
        mockState.create.mockReturnValue(mockState.instance)
        await import('../../shared/lib/http/axios')
    })

    it('attaches bearer from authStore instead of localStorage', () => {
        localStorage.setItem('authToken', 'legacy-local-token')

        const config = mockState.requestFulfilled({ headers: {} })

        expect(mockState.getTokenForRequest).toHaveBeenCalledTimes(1)
        expect(config.headers.Authorization).toBe('Bearer session-token')
    })

    it('enables credentialed requests for HttpOnly API session cookies', () => {
        expect(mockState.create).toHaveBeenCalledWith(
            expect.objectContaining({
                withCredentials: true
            })
        )
    })

    it('configures a 20000 ms request timeout', () => {
        expect(mockState.create).toHaveBeenCalledWith(
            expect.objectContaining({
                timeout: 20000
            })
        )
    })

    it('normalizes timeout errors, shows a friendly modal, and does not logout', async () => {
        const error = {
            code: 'ECONNABORTED',
            message: 'timeout of 20000ms exceeded',
            config: {}
        }

        await expect(mockState.responseRejected(error)).rejects.toBe(error)

        expect(error._isTimeout).toBe(true)
        expect(error._isNetworkError).toBe(false)
        expect(error._retryable).toBe(true)
        expect(error._normalizedMessage).toContain('Превышено время ожидания')
        expect(mockState.openErrorModal).toHaveBeenCalledWith(error._normalizedMessage)
        expect(mockState.logout).not.toHaveBeenCalled()
    })

    it('normalizes network errors without triggering 401 logout', async () => {
        const error = {
            code: 'ERR_NETWORK',
            message: 'Network Error',
            config: {}
        }

        await expect(mockState.responseRejected(error)).rejects.toBe(error)

        expect(error._isTimeout).toBe(false)
        expect(error._isNetworkError).toBe(true)
        expect(error._retryable).toBe(true)
        expect(error._normalizedMessage).toContain('Не удалось подключиться')
        expect(mockState.openErrorModal).toHaveBeenCalledWith(error._normalizedMessage)
        expect(mockState.logout).not.toHaveBeenCalled()
    })

    it('respects suppressErrorModal for timeout errors', async () => {
        const error = {
            code: 'ECONNABORTED',
            message: 'timeout of 20000ms exceeded',
            config: { suppressErrorModal: true }
        }

        await expect(mockState.responseRejected(error)).rejects.toBe(error)

        expect(error._isTimeout).toBe(true)
        expect(error._normalizedMessage).toBeTruthy()
        expect(mockState.openErrorModal).not.toHaveBeenCalled()
        expect(mockState.logout).not.toHaveBeenCalled()
    })

    it('repeats the original request through retryRequest helper', async () => {
        const { retryRequest } = await import('../../shared/lib/http/axios')
        const error = {
            config: {
                url: '/api/v1/test',
                method: 'get',
                headers: { Authorization: 'Bearer token' }
            }
        }

        await retryRequest(error)
        expect(mockState.request).toHaveBeenCalledWith(
            expect.objectContaining({
                url: '/api/v1/test',
                method: 'get',
                _retried: true
            })
        )

        await retryRequest(error, { timeout: 5000 })
        expect(mockState.request).toHaveBeenLastCalledWith(
            expect.objectContaining({
                timeout: 5000,
                _retried: true
            })
        )
    })

    it('sends canonical JSON bodies without legacy encryption wrapper', () => {
        const payload = { email: 'student@example.com', password: 'secret' }

        const config = mockState.requestFulfilled({
            headers: {},
            method: 'post',
            data: payload
        })

        expect(config.data).toEqual(payload)
        expect(config.data).not.toHaveProperty('encrypted')
        expect(config.data).not.toHaveProperty('ciphertext')
    })

    it('keeps canonical JSON responses unchanged', () => {
        const response = {
            data: {
                success: true,
                data: { id: 123 }
            }
        }

        const result = mockState.responseFulfilled(response)

        expect(result).toBe(response)
        expect(result.data).toEqual({ success: true, data: { id: 123 } })
    })

    it('does not decrypt legacy encrypted error envelopes', async () => {
        const legacyEnvelope = {
            encrypted: true,
            iv: 'legacy-iv',
            ciphertext: 'legacy-ciphertext'
        }
        const error = {
            config: {},
            response: {
                status: 422,
                data: legacyEnvelope
            }
        }

        await expect(mockState.responseRejected(error)).rejects.toBe(error)

        expect(error.response.data).toBe(legacyEnvelope)
    })

    it('clears trusted session on 403 responses', async () => {
        const error = {
            config: {},
            response: {
                status: 403,
                data: { message: 'Доступ запрещён' }
            }
        }

        await expect(mockState.responseRejected(error)).rejects.toBe(error)

        expect(mockState.openErrorModal).toHaveBeenCalledWith('Доступ запрещён')
        expect(mockState.logout).toHaveBeenCalledWith({
            silent: true,
            callServer: false,
            reason: 'forbidden'
        })
    })

    it('keeps explicit auth endpoints in control of skipped 401/403 responses', async () => {
        const error = {
            config: { skipUnauthorizedLogout: true },
            response: {
                status: 403,
                data: { message: 'Доступ запрещён' }
            }
        }

        await expect(mockState.responseRejected(error)).rejects.toBe(error)

        expect(mockState.openErrorModal).not.toHaveBeenCalled()
        expect(mockState.logout).not.toHaveBeenCalled()
    })
})
