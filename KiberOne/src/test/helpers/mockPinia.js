import { vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

export const setupTestPinia = (pinia = createPinia()) => {
    setActivePinia(pinia)
    return pinia
}

export const createModalStoreMock = (overrides = {}) => ({
    openModal: vi.fn(),
    closeModal: vi.fn(),
    openPreview: vi.fn(),
    setNotificationDuration: vi.fn(),
    setTransitionSpeed: vi.fn(),
    toggleSetting: vi.fn(),
    syncWithDatabase: vi.fn(),
    saveStateToLocalStorage: vi.fn(),
    ...overrides
})

export const createSuccessModalStoreMock = (overrides = {}) => ({
    opensuccessModal: vi.fn(),
    closesuccessModal: vi.fn(),
    ...overrides
})

export const createErrorModalStoreMock = (overrides = {}) => ({
    openErrorModal: vi.fn(),
    closeErrorModal: vi.fn(),
    ...overrides
})

export const createToastStoreMock = (overrides = {}) => ({
    addToast: vi.fn(),
    removeToast: vi.fn(),
    ...overrides
})
