import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig.js'

const ROOM_POLL_MS = 2500
const LOBBY_POLL_MS = 5000

/**
 * Сессия Gartic Phone: загрузка состояния, поллинг (в комнате ~2.5 c,
 * в лобби ~5 c) с паузой при скрытой вкладке и остановкой при unmount,
 * вызовы действий. Действие возвращает snapshot игры либо бросает ошибку
 * с русским сообщением; сетевые ошибки poll-запросов показаны в pollError.
 */
export function useGarticSession() {
    const state = ref(null)
    const loading = ref(true)
    const pollError = ref('')
    const actionError = ref('')
    const pending = ref(false)
    const activeGameId = ref(0)

    const myGame = computed(() => state.value?.my_game ?? null)
    const game = computed(() => state.value?.game ?? myGame.value)
    const lobbies = computed(() => state.value?.lobbies ?? [])
    const recentGames = computed(() => state.value?.recent_games ?? [])

    let timer = null
    let controller = null
    let disposed = false

    function stopPolling() {
        if (timer !== null) {
            clearTimeout(timer)
            timer = null
        }
    }

    function schedulePoll() {
        stopPolling()
        if (disposed || pending.value || document.hidden) return
        timer = setTimeout(() => void refresh(), game.value ? ROOM_POLL_MS : LOBBY_POLL_MS)
    }

    function syncActiveGame() {
        if (!activeGameId.value && myGame.value?.id) activeGameId.value = myGame.value.id
    }

    async function refresh() {
        if (disposed || controller || pending.value) return
        stopPolling()
        const request = new AbortController()
        controller = request
        const gameId = activeGameId.value
        try {
            const response = await api.get(
                apiConfig.gamesGarticState(gameId > 0 ? { game_id: gameId } : undefined),
                { signal: request.signal, suppressErrorModal: true }
            )
            if (disposed || request.signal.aborted) return
            state.value = unwrapApiData(response, null)
            pollError.value = ''
            syncActiveGame()
        } catch (error) {
            if (disposed || request.signal.aborted) return
            if (error?.response?.status === 404 && gameId > 0) {
                // Игры больше нет (например, все игроки вышли) — возвращаемся в лобби.
                activeGameId.value = 0
                if (state.value) {
                    state.value = { ...state.value, my_game: null, game: null }
                }
                pollError.value = ''
            } else {
                pollError.value = getApiErrorMessage(error, 'Не удалось обновить состояние игры.')
            }
        } finally {
            if (controller === request) controller = null
            if (!disposed) {
                loading.value = false
                schedulePoll()
            }
        }
    }

    function applySnapshot(snapshot, { left = false } = {}) {
        if (left) {
            activeGameId.value = 0
            if (state.value) {
                state.value = { ...state.value, my_game: null, game: null }
            }
            return
        }
        if (!snapshot?.id) return
        activeGameId.value = snapshot.id
        if (state.value) {
            state.value = {
                ...state.value,
                my_game: snapshot.status === 'finished' ? null : snapshot,
                game: snapshot
            }
        }
    }

    /**
     * Выполняет действие. Успех: возвращает snapshot игры.
     * Ошибка: бросает Error с русским сообщением и пишет его в actionError.
     */
    async function act(action, fields = {}) {
        if (pending.value) {
            throw new Error('Подождите окончания предыдущего действия.')
        }
        stopPolling()
        controller?.abort()
        controller = null
        pending.value = true
        actionError.value = ''
        try {
            const response = await api.post(
                apiConfig.gamesGarticAction(),
                { action, ...fields },
                { suppressErrorModal: true }
            )
            if (disposed) return null
            const snapshot = unwrapApiData(response, null)
            applySnapshot(snapshot, { left: action === 'leave' })
            pollError.value = ''
            return snapshot
        } catch (error) {
            const message = getApiErrorMessage(error, 'Не удалось выполнить действие.')
            if (!disposed) actionError.value = message
            throw new Error(message, { cause: error })
        } finally {
            pending.value = false
            if (!disposed) void refresh()
        }
    }

    function dismissActionError() {
        actionError.value = ''
    }

    function onVisibilityChange() {
        if (document.hidden) {
            stopPolling()
            return
        }
        if (!disposed && !controller && !pending.value) void refresh()
    }

    onMounted(() => {
        document.addEventListener('visibilitychange', onVisibilityChange)
        void refresh()
    })

    onBeforeUnmount(() => {
        disposed = true
        stopPolling()
        controller?.abort()
        controller = null
        document.removeEventListener('visibilitychange', onVisibilityChange)
    })

    return {
        state,
        game,
        myGame,
        lobbies,
        recentGames,
        loading,
        pollError,
        actionError,
        pending,
        activeGameId,
        refresh,
        act,
        dismissActionError
    }
}