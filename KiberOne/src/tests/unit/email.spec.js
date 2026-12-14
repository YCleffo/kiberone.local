import { describe, expect, it } from 'vitest'
import {
    PLACEHOLDER_EMAIL_SUFFIX,
    isPlaceholderEmail
} from '../../shared/lib/email.js'

describe('email helpers', () => {
    it('detects placeholder @kiberone.local addresses', () => {
        expect(isPlaceholderEmail('student-101@kiberone.local')).toBe(true)
        expect(isPlaceholderEmail('  Student.101@KIBERONE.LOCAL  ')).toBe(true)
        expect(PLACEHOLDER_EMAIL_SUFFIX).toBe('@kiberone.local')
    })

    it('returns false for real or empty addresses', () => {
        expect(isPlaceholderEmail('student@example.com')).toBe(false)
        expect(isPlaceholderEmail('student@notkiberone.local')).toBe(false)
        expect(isPlaceholderEmail('@kiberone.local')).toBe(false)
        expect(isPlaceholderEmail('')).toBe(false)
        expect(isPlaceholderEmail(null)).toBe(false)
        expect(isPlaceholderEmail(undefined)).toBe(false)
    })
})
