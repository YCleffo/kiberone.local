import { afterEach, describe, expect, it } from 'vitest'
import {
    clearUnsavedChanges,
    hasUnsavedChanges,
    registerUnsavedChanges
} from '@/shared/lib/unsavedChanges.js'

describe('unsavedChanges registry', () => {
    afterEach(() => clearUnsavedChanges())

    it('tracks dirty entries and unregisters them', () => {
        let dirty = false
        const unregister = registerUnsavedChanges(() => dirty)
        expect(hasUnsavedChanges()).toBe(false)
        dirty = true
        expect(hasUnsavedChanges()).toBe(true)
        unregister()
        expect(hasUnsavedChanges()).toBe(false)
    })

    it('ignores clean entries and broken getters', () => {
        registerUnsavedChanges(() => false)
        registerUnsavedChanges(() => { throw new Error('broken') })
        expect(hasUnsavedChanges()).toBe(false)
    })
})
