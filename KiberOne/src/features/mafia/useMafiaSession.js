import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import api from '@/shared/lib/http/axios.js'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { isAdminRole } from '@/shared/lib/roleLabels.js'
import apiConfig from '@/apiConfig.js'

const FINISHED_PHASES = ['ended', 'cancelled']

export function useMafiaSession() {
    const route = useRoute()
    const router = useRouter()
    const auth = useAuthStore()
    const successMessages = {
        create: 'Лобби создано',
        start: 'Игра началась',
        cancel: 'Игра закрыта',
        vote: 'Выбор принят',
        advance: 'Ход завершён',
        take_host: 'Теперь игру ведёте вы'
    }
    const isStaff = computed(() => auth.account?.actor_type === 'staff')
    const hosted = computed(() => isStaff.value && route.query.mode === 'host')
    const snapshot = ref(null)
    const loading = ref(true)
    const pollError = ref('')
    const actionError = ref('')
    const pending = ref(false)
    const group = computed(() => snapshot.value?.group || null)
    const game = computed(() => snapshot.value?.game || null)
    const gameFinished = computed(() => FINISHED_PHASES.includes(game.value?.phase))
    const canTakeHost = computed(
        () =>
            isStaff.value &&
            isAdminRole(auth.account?.role) &&
            !hosted.value &&
            Boolean(game.value) &&
            !game.value.is_host &&
            !gameFinished.value
    )
    let timer = null
    let controller = null
    let generation = 0
    let disposed = false
    let rejoinProbed = false

    function schedulePoll() {
        clearTimeout(timer)
        if (disposed || pending.value) return
        // Нет живой партии: завершённая игра или экран выбора — поллинг не нужен.
        if (gameFinished.value) return
        if (snapshot.value && !game.value && !group.value) return
        const delay = document.hidden ? 5000 : game.value ? 1200 : 3000
        timer = setTimeout(refresh, delay)
    }

    function requestParams() {
        if (!isStaff.value) return {}
        if (hosted.value) return { mode: 'host' }
        if (route.query.choose === '1') return { list_only: 1 }
        // Первый заход без выбранной группы: просим состояние без list_only,
        // чтобы ведущий вернулся к своей активной партии (auto-resume на бэке).
        if (!route.query.group && !rejoinProbed) return {}
        const groupId = Number(route.query.group || group.value?.id || 0)
        return groupId > 0 ? { group_id: groupId } : { list_only: 1 }
    }

    async function refresh() {
        if (disposed || controller || pending.value) return
        clearTimeout(timer)
        const requestGeneration = generation
        const probing =
            isStaff.value &&
            !hosted.value &&
            !rejoinProbed &&
            !route.query.group &&
            route.query.choose !== '1'
        const request = new AbortController()
        controller = request
        let needsListOnlyFallback = false
        try {
            const response = await api.get(apiConfig.mafiaState, {
                params: requestParams(),
                signal: request.signal,
                suppressErrorModal: true
            })
            if (requestGeneration === generation && !disposed) {
                if (probing) rejoinProbed = true
                const data = unwrapApiData(response)
                if (probing && !data?.game) {
                    // Активной партии для ведущего нет — переходим к выбору формата/группы.
                    needsListOnlyFallback = true
                } else {
                    snapshot.value = data
                    pollError.value = ''
                }
            }
        } catch (error) {
            if (requestGeneration === generation && !disposed && !request.signal.aborted) {
                pollError.value = getApiErrorMessage(error, 'Не удалось обновить игру.')
                if ([403, 404].includes(error.response?.status)) snapshot.value = null
            }
        } finally {
            if (controller === request) controller = null
            if (requestGeneration === generation && !disposed) {
                loading.value = false
                if (needsListOnlyFallback) void refresh()
                else schedulePoll()
            }
        }
    }

    async function act(action, fields = {}) {
        if (pending.value || (!group.value && !hosted.value) || pollError.value) return false
        const requestGeneration = generation
        const currentGame = game.value
        clearTimeout(timer)
        controller?.abort()
        controller = null
        pending.value = true
        actionError.value = ''
        try {
            const response = await api.post(apiConfig.mafiaAction, {
                ...(hosted.value ? { mode: 'host', revision: currentGame?.revision } : { group_id: group.value.id }),
                game_key: currentGame?.game_key,
                step: currentGame?.step,
                action,
                ...fields
            }, { suppressErrorModal: true })
            if (requestGeneration === generation && !disposed) {
                snapshot.value = unwrapApiData(response)
                pollError.value = ''
                const message = action === 'ready'
                    ? (fields.ready ? 'Готовность подтверждена' : 'Готовность отменена')
                    : successMessages[action]
                if (message) {
                    useToastStore().addToast({ message, groupKey: ['vote', 'advance'].includes(action) ? `mafia-${action}` : undefined })
                }
            }
            return true
        } catch (error) {
            if (requestGeneration === generation && !disposed) {
                actionError.value = getApiErrorMessage(error, 'Не удалось выполнить действие.')
            }
            return false
        } finally {
            pending.value = false
            if (!disposed) void refresh()
        }
    }

    const chooseGroup = id => router.replace({ name: 'mafia', query: { group: String(id) } })
    const chooseAnotherGroup = () => router.replace({ name: 'mafia', query: { choose: '1' } })
    const chooseHosted = () => router.replace({ name: 'mafia', query: { mode: 'host' } })

    async function takeHost() {
        if (!canTakeHost.value) return false
        return act('take_host')
    }

    function restartPolling() {
        generation += 1
        rejoinProbed = false
        clearTimeout(timer)
        controller?.abort()
        controller = null
        snapshot.value = null
        loading.value = true
        pollError.value = ''
        actionError.value = ''
        void refresh()
    }

    function onVisibilityChange() {
        if (!document.hidden) void refresh()
    }

    watch(() => [route.query.group, route.query.choose, route.query.mode, auth.account?.id], restartPolling)
    onMounted(() => {
        document.addEventListener('visibilitychange', onVisibilityChange)
        void refresh()
    })
    onBeforeUnmount(() => {
        disposed = true
        clearTimeout(timer)
        controller?.abort()
        document.removeEventListener('visibilitychange', onVisibilityChange)
    })

    return {
        isStaff,
        hosted,
        snapshot,
        group,
        game,
        loading,
        pollError,
        actionError,
        pending,
        canTakeHost,
        act,
        refresh,
        takeHost,
        chooseGroup,
        chooseAnotherGroup,
        chooseHosted
    }
}
