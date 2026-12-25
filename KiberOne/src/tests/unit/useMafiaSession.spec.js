import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { mount } from '@vue/test-utils'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { useMafiaSession } from '@/features/mafia/useMafiaSession.js'
import { createRouteMock } from '@/tests/helpers'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: { get: vi.fn(), post: vi.fn() }
}))

let mockAccount = null
vi.mock('@/app/stores/authStore.js', () => ({
    useAuthStore: () => ({ account: mockAccount })
}))

let mockRoute = createRouteMock()
const mockRouter = { replace: vi.fn() }
vi.mock('vue-router', () => ({
    useRoute: () => mockRoute,
    useRouter: () => mockRouter
}))

vi.mock('@/shared/stores/interface/toastStore.js', () => ({
    useToastStore: () => ({ addToast: vi.fn() })
}))

const adminAccount = { id: 5, actor_type: 'staff', role: 'Администратор' }

const stateResponse = (data) => ({
    status: 200,
    headers: {},
    data: { success: true, data }
})

const activeGame = (overrides = {}) => ({
    game_key: 'k1',
    step: 2,
    phase: 'day_vote',
    is_host: true,
    can_cancel: true,
    players: [],
    ...overrides
})

const createSession = () => {
    let session = null
    const wrapper = mount(
        defineComponent({
            setup() {
                session = useMafiaSession()
                return () => h('div')
            }
        })
    )
    return { session, wrapper }
}

const flushPromises = async () => {
    for (let index = 0; index < 20; index += 1) {
        await Promise.resolve()
    }
}

describe('useMafiaSession polling', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        mockAccount = adminAccount
        mockRoute = createRouteMock()
        vi.useFakeTimers()
    })

    afterEach(() => {
        vi.useRealTimers()
    })

    it('stops polling on the format selection screen and does not request list_only first', async () => {
        api.get.mockResolvedValue(
            stateResponse({ group: null, groups: [{ id: 1, name: '5А' }], game: null })
        )
        const { session, wrapper } = createSession()
        await flushPromises()

        // Первый заход — запрос без list_only (проверка auto-resume ведущего),
        // затем существующий flow выбора формата/группы.
        expect(api.get).toHaveBeenCalledTimes(2)
        expect(api.get.mock.calls[0][1].params).toEqual({})
        expect(api.get.mock.calls[1][1].params).toEqual({ list_only: 1 })
        expect(session.game.value).toBeNull()

        await vi.advanceTimersByTimeAsync(30000)
        expect(api.get).toHaveBeenCalledTimes(2)
        wrapper.unmount()
    })

    it('stops polling when the game is finished and resumes after a new lobby is created', async () => {
        api.get.mockResolvedValue(
            stateResponse({
                group: { id: 3, name: '5А' },
                game: activeGame({ phase: 'ended', is_host: true, can_cancel: false }),
                can_create: true
            })
        )
        const { session, wrapper } = createSession()
        await flushPromises()
        expect(api.get).toHaveBeenCalledTimes(1)

        await vi.advanceTimersByTimeAsync(30000)
        expect(api.get).toHaveBeenCalledTimes(1)

        // После создания лобби сервер отдаёт новое состояние: синхронизируем и GET, и POST.
        const lobbyResponse = stateResponse({
            group: { id: 3, name: '5А' },
            game: activeGame({ game_key: 'k2', step: 0, phase: 'lobby' }),
            can_create: true
        })
        api.get.mockResolvedValue(lobbyResponse)
        api.post.mockResolvedValue(lobbyResponse)
        expect(await session.act('create')).toBe(true)
        await flushPromises()
        expect(api.get.mock.calls.at(-1)[1].params).toEqual({ group_id: 3 })

        const callsBefore = api.get.mock.calls.length
        await vi.advanceTimersByTimeAsync(1200)
        expect(api.get.mock.calls.length).toBeGreaterThan(callsBefore)
        wrapper.unmount()
    })

    it('keeps polling a student waiting for the host lobby', async () => {
        mockAccount = { id: 9, actor_type: 'student', role: 'Ученик' }
        api.get.mockResolvedValue(
            stateResponse({ group: { id: 3, name: '5А' }, game: null, can_create: false })
        )
        const { session, wrapper } = createSession()
        await flushPromises()
        expect(api.get.mock.calls[0][1].params).toEqual({})
        expect(session.game.value).toBeNull()

        const callsBefore = api.get.mock.calls.length
        await vi.advanceTimersByTimeAsync(3000)
        expect(api.get.mock.calls.length).toBeGreaterThan(callsBefore)
        wrapper.unmount()
    })
})

describe('useMafiaSession host rejoin', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        mockAccount = adminAccount
        mockRoute = createRouteMock()
        vi.useFakeTimers()
    })

    afterEach(() => {
        vi.useRealTimers()
    })

    it('reopens the host game on the first request and keeps the resolved group', async () => {
        api.get.mockResolvedValue(
            stateResponse({
                group: { id: 3, name: '5А' },
                game: activeGame(),
                can_create: true
            })
        )
        const { session, wrapper } = createSession()
        await flushPromises()

        expect(api.get).toHaveBeenCalledTimes(1)
        expect(api.get.mock.calls[0][1].params).toEqual({})
        expect(session.game.value?.game_key).toBe('k1')

        await vi.advanceTimersByTimeAsync(1200)
        expect(api.get).toHaveBeenCalledTimes(2)
        expect(api.get.mock.calls[1][1].params).toEqual({ group_id: 3 })
        wrapper.unmount()
    })
})

describe('useMafiaSession take_host', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        mockAccount = adminAccount
        mockRoute = createRouteMock()
        api.get.mockResolvedValue(
            stateResponse({
                group: { id: 3, name: '5А' },
                game: activeGame({ is_host: false, can_cancel: false }),
                can_create: true
            })
        )
        vi.useFakeTimers()
    })

    afterEach(() => {
        vi.useRealTimers()
    })

    it('lets a staff admin take over an active game hosted by someone else', async () => {
        const { session, wrapper } = createSession()
        await flushPromises()
        expect(session.canTakeHost.value).toBe(true)

        // После take_host сервер (и последующий поллинг) отдают игру с новым ведущим.
        api.get.mockResolvedValue(
            stateResponse({
                group: { id: 3, name: '5А' },
                game: activeGame({ is_host: true }),
                can_create: true
            })
        )
        api.post.mockResolvedValue(
            stateResponse({
                group: { id: 3, name: '5А' },
                game: activeGame({ is_host: true }),
                can_create: true
            })
        )
        expect(await session.takeHost()).toBe(true)
        expect(api.post).toHaveBeenCalledWith(
            apiConfig.mafiaAction,
            { group_id: 3, game_key: 'k1', step: 2, action: 'take_host' },
            { suppressErrorModal: true }
        )
        await flushPromises()
        expect(session.canTakeHost.value).toBe(false)
        wrapper.unmount()
    })

    it('does not offer take_host to a tutor', async () => {
        mockAccount = { id: 6, actor_type: 'staff', role: 'Тьютор' }
        const { session, wrapper } = createSession()
        await flushPromises()
        expect(session.canTakeHost.value).toBe(false)
        expect(await session.takeHost()).toBe(false)
        expect(api.post).not.toHaveBeenCalled()
        wrapper.unmount()
    })

    it('does not offer take_host for a finished game', async () => {
        api.get.mockResolvedValue(
            stateResponse({
                group: { id: 3, name: '5А' },
                game: activeGame({ is_host: false, phase: 'ended', can_cancel: false }),
                can_create: true
            })
        )
        const { session, wrapper } = createSession()
        await flushPromises()
        expect(session.canTakeHost.value).toBe(false)
        wrapper.unmount()
    })

    it('does not offer take_host to the current host', async () => {
        api.get.mockResolvedValue(
            stateResponse({
                group: { id: 3, name: '5А' },
                game: activeGame({ is_host: true }),
                can_create: true
            })
        )
        const { session, wrapper } = createSession()
        await flushPromises()
        expect(session.canTakeHost.value).toBe(false)
        wrapper.unmount()
    })
})