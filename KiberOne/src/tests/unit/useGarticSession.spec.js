import { mount } from '@vue/test-utils'
import { defineComponent } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import api from '@/shared/lib/http/axios.js'
import { useGarticSession } from '@/features/gartic/composables/useGarticSession.js'

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

const makeSnapshot = (overrides = {}) => ({
    id: 7,
    mode: 'normal',
    mode_label: 'Обычный',
    status: 'lobby',
    is_open: true,
    current_step: 0,
    server_time: '2026-12-22 12:00:00',
    host: { actor_type: 'student', actor_id: 1 },
    players: [],
    steps: [
        { type: 'write', label: 'Напишите предложение', time_limit: 80 },
        { type: 'draw', label: 'Нарисуйте по описанию', time_limit: 100 },
        { type: 'guess', label: 'Угадайте, что нарисовано', time_limit: 60 }
    ],
    is_host: true,
    my_active_task: null,
    can_start: true,
    tasks: [],
    reveal: null,
    ...overrides
})

const makeState = (overrides = {}) => ({
    server_time: '2026-12-22 12:00:00',
    lobbies: [],
    my_game: null,
    game: null,
    ...overrides
})

const ok = (data) => ({ data, status: 200, headers: {}, config: {} })
const stateResponse = (state) => ok({ success: true, data: state })

describe('useGarticSession', () => {
    let wrapper = null
    let session = null
    let hidden = false

    const mountSession = () => {
        wrapper = mount(
            defineComponent({
                setup() {
                    session = useGarticSession()
                    return () => null
                }
            })
        )
        return session
    }

    beforeEach(() => {
        vi.useFakeTimers()
        hidden = false
        vi.spyOn(document, 'hidden', 'get').mockImplementation(() => hidden)
        vi.clearAllMocks()
        api.get.mockResolvedValue(stateResponse(makeState()))
        api.post.mockResolvedValue(ok({ success: true, data: makeSnapshot() }))
    })

    afterEach(() => {
        wrapper?.unmount()
        wrapper = null
        session = null
        vi.restoreAllMocks()
        vi.useRealTimers()
    })

    it('загружает состояние и сразу возвращается в активную игру через my_game', async () => {
        api.get.mockResolvedValue(
            stateResponse(
                makeState({
                    my_game: makeSnapshot({ status: 'playing', current_step: 1 })
                })
            )
        )
        mountSession()
        await vi.advanceTimersByTimeAsync(0)

        expect(session.loading.value).toBe(false)
        expect(session.myGame.value.id).toBe(7)
        expect(session.game.value.status).toBe('playing')
        expect(api.get).toHaveBeenCalledTimes(1)
        expect(api.get.mock.calls[0][0]).toContain('/api/v1/games/gartic')

        // В комнате поллинг ~2.5 c и уже с game_id активной игры.
        await vi.advanceTimersByTimeAsync(2500)
        expect(api.get).toHaveBeenCalledTimes(2)
        expect(api.get.mock.calls[1][0]).toContain('game_id=7')
    });

    it('в лобби поллинг идёт каждые ~5 секунд', async () => {
        mountSession()
        await vi.advanceTimersByTimeAsync(0)
        expect(api.get).toHaveBeenCalledTimes(1)

        await vi.advanceTimersByTimeAsync(2500)
        expect(api.get).toHaveBeenCalledTimes(1)

        await vi.advanceTimersByTimeAsync(2500)
        expect(api.get).toHaveBeenCalledTimes(2)
        expect(api.get.mock.calls[1][0]).not.toContain('game_id')
    });

    it('ставит поллинг на паузу при скрытой вкладке и возобновляет его', async () => {
        mountSession()
        await vi.advanceTimersByTimeAsync(0)
        expect(api.get).toHaveBeenCalledTimes(1)

        hidden = true
        document.dispatchEvent(new Event('visibilitychange'))
        await vi.advanceTimersByTimeAsync(60000)
        expect(api.get).toHaveBeenCalledTimes(1)

        hidden = false
        document.dispatchEvent(new Event('visibilitychange'))
        await vi.advanceTimersByTimeAsync(0)
        expect(api.get).toHaveBeenCalledTimes(2)

        await vi.advanceTimersByTimeAsync(5000)
        expect(api.get).toHaveBeenCalledTimes(3)
    });

    it('останавливает поллинг при unmount', async () => {
        mountSession()
        await vi.advanceTimersByTimeAsync(0)
        expect(api.get).toHaveBeenCalledTimes(1)

        wrapper.unmount()
        wrapper = null
        await vi.advanceTimersByTimeAsync(60000)
        expect(api.get).toHaveBeenCalledTimes(1)
    });

    it('отдаёт список лобби из состояния', async () => {
        const lobbies = [
            {
                id: 1,
                mode: 'normal',
                mode_label: 'Обычный',
                is_open: true,
                players_count: 2,
                min_players: 3,
                max_players: 16,
                can_join: true,
                is_mine: false
            }
        ]
        api.get.mockResolvedValue(stateResponse(makeState({ lobbies })))
        mountSession()
        await vi.advanceTimersByTimeAsync(0)
        expect(session.lobbies.value).toEqual(lobbies)
    });

    it('показывает ошибку сети в pollError и продолжает поллинг', async () => {
        api.get.mockRejectedValueOnce(new Error('boom'))
        mountSession()
        await vi.advanceTimersByTimeAsync(0)
        expect(session.pollError.value).toBe('boom')

        await vi.advanceTimersByTimeAsync(5000)
        expect(api.get).toHaveBeenCalledTimes(2)
        expect(session.pollError.value).toBe('')
    });

    it('возвращается в лобби, если активная игра исчезла (404)', async () => {
        api.get
            .mockResolvedValueOnce(stateResponse(makeState({ my_game: makeSnapshot() })))
            .mockRejectedValueOnce({
                response: { status: 404, data: { message: 'Игра не найдена.' } }
            })
            .mockResolvedValue(stateResponse(makeState()))
        mountSession()
        await vi.advanceTimersByTimeAsync(0)
        expect(session.myGame.value?.id).toBe(7)

        await vi.advanceTimersByTimeAsync(2500)
        expect(session.myGame.value).toBeNull()
        expect(session.game.value).toBeNull()
        expect(session.pollError.value).toBe('')

        await vi.advanceTimersByTimeAsync(5000)
        expect(api.get).toHaveBeenCalledTimes(3)
        expect(api.get.mock.calls[2][0]).not.toContain('game_id')
    });

    it('act отправляет действие и возвращает snapshot игры', async () => {
        const playing = makeSnapshot({ status: 'playing' })
        api.post.mockResolvedValue(ok({ success: true, data: playing }))
        api.get.mockResolvedValue(stateResponse(makeState({ my_game: playing })))
        mountSession()
        await vi.advanceTimersByTimeAsync(0)

        const result = await session.act('start', { game_id: 7 })
        expect(result.id).toBe(7)
        expect(api.post).toHaveBeenCalledTimes(1)
        const [url, body] = api.post.mock.calls[0]
        expect(url).toContain('/api/v1/games/gartic/action')
        expect(body).toEqual({ action: 'start', game_id: 7 })
        expect(session.game.value.status).toBe('playing')
        expect(session.pending.value).toBe(false)
    });

    it('act бросает ошибку с сообщением сервера и пишет её в actionError', async () => {
        api.post.mockRejectedValue({
            response: {
                status: 409,
                data: {
                    success: false,
                    error: { code: 'conflict', message: 'Время ещё не вышло.' }
                }
            }
        })
        mountSession()
        await vi.advanceTimersByTimeAsync(0)

        await expect(
            session.act('skip', { game_id: 7, task_id: 3 })
        ).rejects.toThrow('Время ещё не вышло.')
        expect(session.actionError.value).toBe('Время ещё не вышло.')
        expect(session.pending.value).toBe(false)
    });

    it('leave очищает активную игру и возвращает пользователя в лобби', async () => {
        api.get.mockResolvedValue(
            stateResponse(makeState({ my_game: makeSnapshot({ status: 'playing' }) }))
        )
        mountSession()
        await vi.advanceTimersByTimeAsync(0)
        expect(session.game.value?.id).toBe(7)

        api.post.mockResolvedValue(ok({ success: true, data: makeSnapshot() }))
        api.get.mockResolvedValue(stateResponse(makeState()))
        const snapshot = await session.act('leave', { game_id: 7 })
        expect(snapshot.id).toBe(7)
        expect(session.game.value).toBeNull()
        expect(session.myGame.value).toBeNull()
    });
})