import { ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import { createDeduplicatedLoader } from '../../features/staff/lib/deduplicateRequest.js'

describe('createDeduplicatedLoader', () => {
    it('caches a successfully loaded empty collection', async () => {
        const target = ref([])
        const fetcher = vi.fn().mockResolvedValue([])
        const load = createDeduplicatedLoader(target, fetcher)

        await expect(load()).resolves.toEqual([])
        await expect(load()).resolves.toEqual([])

        expect(fetcher).toHaveBeenCalledTimes(1)
    })

    it('deduplicates concurrent requests', async () => {
        const target = ref([])
        let resolveRequest
        const fetcher = vi.fn(
            () =>
                new Promise((resolve) => {
                    resolveRequest = resolve
                })
        )
        const load = createDeduplicatedLoader(target, fetcher)

        const firstRequest = load()
        const secondRequest = load()
        resolveRequest([{ id: 1 }])

        await expect(Promise.all([firstRequest, secondRequest])).resolves.toEqual([
            [{ id: 1 }],
            [{ id: 1 }]
        ])
        expect(fetcher).toHaveBeenCalledTimes(1)
    })

    it('reloads cached data when force is enabled', async () => {
        const target = ref([])
        const fetcher = vi
            .fn()
            .mockResolvedValueOnce([{ id: 1 }])
            .mockResolvedValueOnce([{ id: 2 }])
        const load = createDeduplicatedLoader(target, fetcher)

        await expect(load()).resolves.toEqual([{ id: 1 }])
        await expect(load(true)).resolves.toEqual([{ id: 2 }])

        expect(fetcher).toHaveBeenCalledTimes(2)
        expect(target.value).toEqual([{ id: 2 }])
    })

    it('propagates an error and permits a later retry', async () => {
        const target = ref([])
        const requestError = new Error('API unavailable')
        const fetcher = vi
            .fn()
            .mockRejectedValueOnce(requestError)
            .mockResolvedValueOnce([{ id: 3 }])
        const load = createDeduplicatedLoader(target, fetcher)

        await expect(load()).rejects.toBe(requestError)
        await expect(load()).resolves.toEqual([{ id: 3 }])

        expect(fetcher).toHaveBeenCalledTimes(2)
    })
})
