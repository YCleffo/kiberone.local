import { describe, expect, it } from 'vitest'
import { normalizeRouterBase } from '../../app/router/index'

describe('normalizeRouterBase', () => {
    it('falls back to root for undefined-like values', () => {
        expect(normalizeRouterBase(undefined)).toBe('/')
        expect(normalizeRouterBase('undefined')).toBe('/')
        expect(normalizeRouterBase('undefined/')).toBe('/')
        expect(normalizeRouterBase('/undefined/')).toBe('/')
    })

    it('normalizes valid path bases', () => {
        expect(normalizeRouterBase('/cabinet')).toBe('/cabinet/')
        expect(normalizeRouterBase('cabinet/')).toBe('/cabinet/')
        expect(normalizeRouterBase('https://kiberone.local:5180/app/')).toBe('/app/')
    })
})
