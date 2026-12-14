import { vi } from 'vitest'
import { ref } from 'vue'

export const createRouteMock = (overrides = {}) => ({
    name: 'home',
    path: '/',
    params: {},
    query: {},
    hash: '',
    fullPath: '/',
    matched: [],
    meta: {},
    ...overrides
})

export const createRouterMock = (overrides = {}) => {
    const currentRoute = ref(createRouteMock(overrides?.currentRoute))

    return {
        currentRoute,
        push: vi.fn(() => Promise.resolve()),
        replace: vi.fn(() => Promise.resolve()),
        go: vi.fn(),
        back: vi.fn(),
        forward: vi.fn(),
        beforeEach: vi.fn(),
        afterEach: vi.fn(),
        isReady: vi.fn(() => Promise.resolve()),
        resolve: vi.fn((to) => ({ href: String(to) })),
        ...overrides
    }
}
