import { describe, expect, it } from 'vitest'
import {
    extractTotpChallenge,
    isTotpRelatedResponse,
    readTotpErrorMessage
} from '@/features/auth/lib/twoFactor.js'

describe('twoFactor helpers', () => {
    it('extracts challenge token from error and data envelopes', () => {
        const fromError = extractTotpChallenge({
            response: {
                data: {
                    success: false,
                    error: {
                        code: 'totp_required',
                        message: 'Введите код',
                        challengeToken: 'challenge-1'
                    }
                }
            }
        })
        expect(fromError).toEqual({
            requiresTwoFactor: true,
            code: 'totp_required',
            challengeToken: 'challenge-1',
            message: 'Введите код'
        })

        const fromData = extractTotpChallenge({
            success: true,
            twoFactorRequired: true,
            data: { challenge_token: 'challenge-2' }
        })
        expect(fromData.challengeToken).toBe('challenge-2')
        expect(fromData.requiresTwoFactor).toBe(true)

        const fromTopLevel = extractTotpChallenge({
            code: 'totp_required',
            challengeToken: 'challenge-3'
        })
        expect(fromTopLevel.challengeToken).toBe('challenge-3')
    })

    it('supports backend HTTP 200 totp_required response envelope', () => {
        const body = {
            success: false,
            error: { code: 'totp_required', message: 'Введите код двухфакторной аутентификации' },
            challengeToken: 'token-top',
            challenge_token: 'token-top',
            twoFactorRequired: true,
            two_factor_required: true,
            data: {
                twoFactorRequired: true,
                two_factor_required: true,
                challengeToken: 'token-top',
                challenge_token: 'token-top',
                expiresIn: 300
            }
        }
        const response = { status: 200, data: body }
        const challenge = extractTotpChallenge(response)
        expect(challenge.requiresTwoFactor).toBe(true)
        expect(challenge.challengeToken).toBe('token-top')
        expect(challenge.code).toBe('totp_required')
    })

    it('detects invalid totp error responses', () => {
        const invalid = {
            response: {
                data: {
                    success: false,
                    error: { code: 'invalid_totp_code', message: 'Неверный код' }
                }
            }
        }
        expect(extractTotpChallenge(invalid)).toBeNull()
        expect(isTotpRelatedResponse(invalid)).toBe(true)
        expect(readTotpErrorMessage(invalid, 'fallback')).toBe('Неверный код')
    })

    it('returns null for normal auth failure', () => {
        const normal = {
            response: { data: { success: false, error: { code: 'invalid_credentials' } } }
        }
        expect(extractTotpChallenge(normal)).toBeNull()
        expect(isTotpRelatedResponse(normal)).toBe(false)
    })
})
