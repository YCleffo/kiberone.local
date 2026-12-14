import { vi } from 'vitest'

export const createStorageMock = () => {
    const storage = new Map()

    return {
        getItem: vi.fn((key) => (storage.has(key) ? storage.get(key) : null)),
        setItem: vi.fn((key, value) => storage.set(key, String(value))),
        removeItem: vi.fn((key) => storage.delete(key)),
        clear: vi.fn(() => storage.clear()),
        key: vi.fn((index) => Array.from(storage.keys())[index] ?? null),
        values: vi.fn(() => Array.from(storage.values())),
        get length() {
            return storage.size
        }
    }
}
