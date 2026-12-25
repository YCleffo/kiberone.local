import { isStudentAccount } from '@/shared/lib/roleLabels.js'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { getApiErrorMessage, isSuccessfulResponse, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { useUserStore } from '@/features/student/public/user.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import {
    appendWpmSample,
    buildPromptWords,
    buildWpmChartGeometry,
    calculateTypingStats,
    characterStateClass,
    computeCharacterStates,
    defaultTypingConfig,
    diffInputUpdate,
    generateTypingPrompt,
    splitGraphemes
} from './public/typingEngine.js'

const CONFIG_KEY = 'kiberone.typing.config.v1'
const HISTORY_KEY = 'kiberone.typing.history.v1'
const PENDING_KEY = 'kiberone.typing.pending.v1'

const createAttemptId = () =>
    Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0')
    ).join('')

const loadStoredConfig = () => {
    try {
        const raw = localStorage.getItem(CONFIG_KEY)
        return raw ? defaultTypingConfig(JSON.parse(raw)) : defaultTypingConfig()
    } catch {
        return defaultTypingConfig()
    }
}

const loadStoredHistory = () => {
    try {
        const raw = localStorage.getItem(HISTORY_KEY)
        const parsed = raw ? JSON.parse(raw) : []
        return Array.isArray(parsed) ? parsed.slice(0, 50) : []
    } catch {
        return []
    }
}

const loadStoredPending = () => {
    try {
        const raw = localStorage.getItem(PENDING_KEY)
        const parsed = raw ? JSON.parse(raw) : []
        if (!Array.isArray(parsed)) return []
        return parsed.filter(
            (entry) => entry && typeof entry.attemptId === 'string' && entry.payload
        )
    } catch {
        return []
    }
}

const mapRemoteRecord = (row) => ({
    id: `server-${row.id}`,
    serverId: Number(row.id),
    attemptId: row.attempt_id || null,
    date: row.date,
    wpm: Number(row.wpm || 0),
    rawWpm: Number(row.raw_wpm || 0),
    cpm: Math.round((Number(row.wpm || 0) * 5) / 1),
    accuracy: Number(row.accuracy || 0),
    consistency: Number(row.consistency || 0),
    errors: Number(row.errors || 0),
    corrections: Number(row.corrections || 0),
    elapsedSeconds: Math.round(Number(row.elapsed_ms || 0)) / 1000,
    language: row.language || 'en',
    submode: row.mode || 'time',
    difficulty: 1,
    completedAt: String(row.created_at || '').replace(' ', 'T'),
    wpmSamples: Array.isArray(row.wpm_samples) ? row.wpm_samples : []
})

export function useTypingSession() {
    const userStore = useUserStore()
    const config = ref(loadStoredConfig())
    const showCustomEditor = ref(config.value.submode === 'custom')
    const customTextDraft = ref(config.value.customText)
    const history = ref(loadStoredHistory())

    const promptText = ref('')
    const typedText = ref('')
    const actualGraphemes = ref([])
    const startedAtMs = ref(null)
    const elapsedMs = ref(0)
    const corrections = ref(0)
    const inputErrors = ref(0)
    const isComposing = ref(false)
    const composingText = ref('')
    const hasStartedTyping = ref(false)
    const submittedLocally = ref(false)
    const wpmSamples = ref([])
    const sessionEpoch = ref(0)
    const result = ref(null)
    const monthlyRecord = ref(null)
    const pending = ref(loadStoredPending())
    const pendingSaving = ref(false)
    const saveError = ref('')

    let timer = null
    let elapsedBeforeRun = 0
    let historyVersion = 0
    let lastSampleSecond = 0
    let attemptId = null
    let disposed = false

    const isZen = computed(() => config.value.submode === 'zen')
    const isTimeMode = computed(() => config.value.submode === 'time')
    const isRunning = computed(() => startedAtMs.value !== null && !submittedLocally.value)
    const language = computed(() => config.value.language)
    const expectedGraphemes = computed(() => splitGraphemes(promptText.value, language.value))
    const promptWords = computed(() => buildPromptWords(expectedGraphemes.value))
    const cursorIndex = computed(() => actualGraphemes.value.length)
    const canSubmit = computed(() => cursorIndex.value > 0)
    const characterStates = computed(() =>
        computeCharacterStates(expectedGraphemes.value, actualGraphemes.value)
    )
    const stats = computed(() =>
        calculateTypingStats({
            actualGraphemes: actualGraphemes.value,
            expectedGraphemes: expectedGraphemes.value,
            elapsedMs: isTimeMode.value ? elapsedMs.value : Math.max(elapsedMs.value, 1),
            wpmSamples: wpmSamples.value,
            isZen: isZen.value
        })
    )
    const remainingSeconds = computed(() => {
        if (!isTimeMode.value || config.value.timeLimitSeconds <= 0) return null
        return Math.max(
            0,
            Math.ceil((config.value.timeLimitSeconds * 1000 - elapsedMs.value) / 1000)
        )
    })
    const chartPoints = computed(() =>
        buildWpmChartGeometry(result.value?.wpmSamples || wpmSamples.value)
    )

    const persistHistory = () => {
        try {
            localStorage.setItem(HISTORY_KEY, JSON.stringify(history.value))
        } catch {
            void 0
        }
    }

    const updatePendingStorage = () => {
        try {
            localStorage.setItem(PENDING_KEY, JSON.stringify(pending.value))
        } catch {
            // Сеть ещё может дать ретрай, пока страница открыта.
        }
    }

    const buildSavePayload = (completed) => ({
        attempt_id: completed.attemptId,
        wpm: completed.wpm,
        raw_wpm: completed.rawWpm,
        accuracy: completed.accuracy,
        consistency: completed.consistency,
        errors: completed.errors,
        corrections: completed.corrections,
        elapsed_ms: Math.max(0, Math.round(completed.elapsedSeconds * 1000)),
        mode: completed.submode,
        language: completed.language,
        words: completed.words,
        chars: completed.totalTypedChars,
        wpm_samples: completed.wpmSamples
    })

    const applySavedRecord = (entry, payload) => {
        monthlyRecord.value = payload?.monthly_record ?? null
        const record = payload?.record
        if (!record) return
        const mapped = mapRemoteRecord(record)
        history.value = history.value.map((item) =>
            item.attemptId === entry.attemptId || item.id === entry.localId
                ? {
                      ...item,
                      ...mapped,
                      id: item.id,
                      serverId: mapped.serverId,
                      attemptId: mapped.attemptId || item.attemptId,
                      wpmSamples: item.wpmSamples
                  }
                : item
        )
        persistHistory()
    }

    const removePending = (entryAttemptId) => {
        if (!pending.value.some((entry) => entry.attemptId === entryAttemptId)) return
        pending.value = pending.value.filter((entry) => entry.attemptId !== entryAttemptId)
        updatePendingStorage()
    }

    const queuePending = (completed) => {
        if (pending.value.some((entry) => entry.attemptId === completed.attemptId)) return
        pending.value = [
            ...pending.value,
            {
                attemptId: completed.attemptId,
                localId: completed.id,
                payload: buildSavePayload(completed)
            }
        ]
        updatePendingStorage()
    }

    const saveResult = async (completed) => {
        if (!isStudentAccount(userStore.user) || !completed.attemptId) return
        if (pending.value.some((entry) => entry.attemptId === completed.attemptId)) return
        try {
            const response = await api.post(
                apiConfig.studentTypingResults,
                buildSavePayload(completed),
                { suppressErrorModal: true }
            )
            if (disposed) return
            applySavedRecord(
                { attemptId: completed.attemptId, localId: completed.id },
                unwrapApiData(response)
            )
            if (!pending.value.length) saveError.value = ''
            useToastStore().addToast({ message: 'Результаты сохранены' })
        } catch (error) {
            if (disposed) return
            queuePending(completed)
            saveError.value = getApiErrorMessage(
                error,
                'Не удалось сохранить результат. Повторите попытку.'
            )
        }
    }

    const syncPending = async () => {
        if (
            !isStudentAccount(userStore.user) ||
            pendingSaving.value ||
            disposed ||
            !pending.value.length
        ) {
            return
        }
        pendingSaving.value = true
        saveError.value = ''
        let restored = 0
        try {
            while (pending.value.length && !disposed) {
                const entry = pending.value[0]
                try {
                    const response = await api.post(
                        apiConfig.studentTypingResults,
                        entry.payload,
                        { suppressErrorModal: true }
                    )
                    applySavedRecord(entry, unwrapApiData(response))
                    removePending(entry.attemptId)
                    restored += 1
                } catch (error) {
                    if (error?.response?.status === 409) {
                        // Сервер уже отказал этой попытке (например, результат удалён): ретрай бессмысленен.
                        removePending(entry.attemptId)
                        continue
                    }
                    saveError.value = getApiErrorMessage(
                        error,
                        'Не удалось сохранить результат. Повторите попытку.'
                    )
                    break
                }
            }
        } finally {
            pendingSaving.value = false
        }
        if (restored > 0 && !disposed) {
            useToastStore().addToast({ message: 'Результаты сохранены' })
        }
    }

    const mergeRemoteHistory = (records) => {
        const seenAttemptIds = new Set()
        const merged = []
        for (const item of records.map(mapRemoteRecord)) {
            if (item.attemptId) {
                if (seenAttemptIds.has(item.attemptId)) continue
                seenAttemptIds.add(item.attemptId)
            }
            merged.push(item)
        }
        for (const item of history.value) {
            if (item.serverId) continue
            if (item.attemptId) {
                if (seenAttemptIds.has(item.attemptId)) continue
                seenAttemptIds.add(item.attemptId)
            }
            merged.push(item)
        }
        const completedAtMs = (item) => {
            const parsed = Date.parse(item.completedAt || '')
            return Number.isNaN(parsed) ? 0 : parsed
        }
        merged.sort((a, b) => completedAtMs(b) - completedAtMs(a))
        history.value = merged.slice(0, 50)
        persistHistory()
    }

    const loadRemoteHistory = async () => {
        if (!isStudentAccount(userStore.user)) return
        const version = historyVersion
        try {
            const response = await api.get(apiConfig.studentTypingResults, {
                params: { limit: 60 }
            })
            const payload = unwrapApiData(response)
            const records = Array.isArray(payload?.records) ? payload.records : []
            if (version === historyVersion) mergeRemoteHistory(records)
        } catch {
            // Локальная история остаётся доступной.
        }
        await syncPending()
    }

    const resolveServerId = (item) => {
        if (!item) return 0
        if (Number(item.serverId) > 0) return Number(item.serverId)
        const match = String(item.id || '').match(/^server-(\d+)$/)
        return match ? Number(match[1]) : 0
    }

    const removeHistoryItem = async (item) => {
        if (!item) return { success: false, message: 'Результат не найден.' }
        const serverId = resolveServerId(item)

        if (isStudentAccount(userStore.user) && serverId > 0) {
            try {
                const response = await api.delete(apiConfig.deleteTypingResult(serverId))
                if (!isSuccessfulResponse(response)) {
                    return { success: false, message: 'Не удалось удалить результат.' }
                }
            } catch (error) {
                return {
                    success: false,
                    message: getApiErrorMessage(error, 'Не удалось удалить результат.')
                }
            }
        }

        history.value = history.value.filter((entry) => {
            if (String(entry?.id) !== String(item.id)) {
                if (serverId > 0 && Number(entry?.serverId) === serverId) return false
                return true
            }
            return false
        })
        if (serverId <= 0 && item.attemptId) removePending(item.attemptId)
        persistHistory()
        return { success: true }
    }

    const clearHistory = async () => {
        if (isStudentAccount(userStore.user)) {
            try {
                const response = await api.delete(apiConfig.studentTypingResults)
                if (!isSuccessfulResponse(response)) return false
            } catch {
                return false
            }
        }
        historyVersion++
        history.value = []
        monthlyRecord.value = null
        saveError.value = ''
        pending.value = []
        try {
            localStorage.removeItem(HISTORY_KEY)
            localStorage.removeItem(PENDING_KEY)
        } catch {
            void 0
        }
        return true
    }

    const stopTimer = () => {
        if (timer !== null) {
            window.clearInterval(timer)
            timer = null
        }
    }

    const persistConfig = () => {
        try {
            localStorage.setItem(CONFIG_KEY, JSON.stringify(config.value))
        } catch {
            void 0
        }
    }

    const startClock = () => {
        if (startedAtMs.value !== null || submittedLocally.value) return
        if (attemptId === null) attemptId = createAttemptId()
        elapsedBeforeRun = elapsedMs.value
        startedAtMs.value = Date.now()
        hasStartedTyping.value = true
        stopTimer()
        timer = window.setInterval(tick, 100)
    }

    const activeElapsed = () => startedAtMs.value === null
        ? elapsedMs.value
        : elapsedBeforeRun + Math.max(0, Date.now() - startedAtMs.value)

    const pauseTyping = () => {
        isComposing.value = false
        composingText.value = ''
        if (!isRunning.value) return
        elapsedMs.value = activeElapsed()
        startedAtMs.value = null
        stopTimer()
    }

    const finishTyping = () => {
        if (!hasStartedTyping.value || submittedLocally.value) return
        elapsedMs.value = activeElapsed()
        submittedLocally.value = true
        startedAtMs.value = null
        stopTimer()
        const seconds = Math.max(1, Math.round((elapsedMs.value / 1000) * 100) / 100)

        if (wpmSamples.value.length === 0) {
            wpmSamples.value = [
                {
                    second: 0,
                    wpm: 0,
                    rawWpm: 0,
                    errors: 0
                }
            ]
        }
        wpmSamples.value = appendWpmSample(
            wpmSamples.value,
            {
                second: Math.max(1, Math.round(seconds)),
                wpm: stats.value.wpm,
                rawWpm: stats.value.rawWpm,
                errors: stats.value.errors
            },
            { dedupeSecond: false, limit: Number.MAX_SAFE_INTEGER }
        )

        const completed = {
            id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
            attemptId,
            wpm: stats.value.wpm,
            rawWpm: stats.value.rawWpm,
            cpm: stats.value.cpm,
            accuracy: stats.value.accuracy,
            consistency: stats.value.consistency,
            errors: stats.value.errors,
            corrections: corrections.value,
            totalTypedChars: stats.value.totalTypedChars,
            words: typedText.value.trim().split(/\s+/u).filter(Boolean).length,
            elapsedSeconds: seconds,
            language: language.value,
            submode: config.value.submode,
            difficulty: config.value.difficulty,
            completedAt: new Date().toISOString(),
            wpmSamples: [...wpmSamples.value]
        }
        result.value = completed
        history.value = [completed, ...history.value].slice(0, 50)
        persistHistory()
        monthlyRecord.value = null
        void saveResult(completed)
    }

    const tick = () => {
        if (startedAtMs.value === null || submittedLocally.value) return
        const nowElapsed = activeElapsed()
        elapsedMs.value = nowElapsed
        const currentSecond = Math.floor(nowElapsed / 1000)
        if (currentSecond > lastSampleSecond) {
            lastSampleSecond = currentSecond
            const nextSamples = appendWpmSample(wpmSamples.value, {
                second: currentSecond,
                wpm: stats.value.wpm,
                rawWpm: stats.value.rawWpm,
                errors: stats.value.errors
            })
            if (nextSamples !== wpmSamples.value) wpmSamples.value = nextSamples
        }
        if (isTimeMode.value && nowElapsed >= config.value.timeLimitSeconds * 1000) {
            finishTyping()
        }
    }

    const applyTypedValue = (nextValue) => {
        if (submittedLocally.value) return
        const changed = nextValue !== typedText.value
        const nextGraphemes = splitGraphemes(nextValue, language.value)
        const { correctionsDelta, inputErrorsDelta } = diffInputUpdate(
            actualGraphemes.value,
            nextGraphemes,
            expectedGraphemes.value,
            isZen.value
        )
        corrections.value += correctionsDelta
        inputErrors.value += inputErrorsDelta
        typedText.value = nextValue
        actualGraphemes.value = nextGraphemes
        if (changed && (nextGraphemes.length > 0 || hasStartedTyping.value)) startClock()
        if (
            !isZen.value &&
            !isTimeMode.value &&
            expectedGraphemes.value.length > 0 &&
            nextGraphemes.length >= expectedGraphemes.value.length
        ) {
            finishTyping()
        }
    }

    const onInput = (event) => {
        const target = event.target
        if (isComposing.value || event.isComposing) {
            composingText.value = String(target.value || '').slice(typedText.value.length)
            return
        }
        composingText.value = ''
        applyTypedValue(String(target.value || ''))
    }

    const onCompositionStart = () => {
        isComposing.value = true
    }
    const onCompositionUpdate = (event) => {
        composingText.value = event.data || ''
    }
    const onCompositionEnd = (event) => {
        isComposing.value = false
        composingText.value = ''
        const target = event.target
        if (target) applyTypedValue(String(target.value || ''))
    }

    const resetState = () => {
        stopTimer()
        typedText.value = ''
        actualGraphemes.value = []
        startedAtMs.value = null
        elapsedMs.value = 0
        elapsedBeforeRun = 0
        corrections.value = 0
        inputErrors.value = 0
        hasStartedTyping.value = false
        submittedLocally.value = false
        wpmSamples.value = []
        result.value = null
        monthlyRecord.value = null
        isComposing.value = false
        composingText.value = ''
        lastSampleSecond = 0
        attemptId = null
        sessionEpoch.value += 1
    }

    const restart = (configPatch) => {
        if (configPatch) config.value = defaultTypingConfig({ ...config.value, ...configPatch })
        persistConfig()
        promptText.value = generateTypingPrompt(config.value)
        resetState()
    }

    const updateConfig = (patch) => {
        const next = { ...config.value, ...patch }
        if (patch.submode === 'custom') {
            resetState()
            config.value = defaultTypingConfig(next)
            persistConfig()
            showCustomEditor.value = true
            return
        }
        showCustomEditor.value = false
        config.value = defaultTypingConfig(next)
        restart()
    }

    const applyCustomText = () => {
        const cleaned = customTextDraft.value.trim()
        if (!cleaned) return
        showCustomEditor.value = false
        config.value = defaultTypingConfig({
            ...config.value,
            submode: 'custom',
            customText: cleaned
        })
        restart()
    }

    const repeatPrompt = () => {
        resetState()
    }

    watch(
        () => config.value.customText,
        (value) => {
            customTextDraft.value = value
        }
    )

    promptText.value = generateTypingPrompt(config.value)

    onBeforeUnmount(() => {
        disposed = true
        stopTimer()
    })

    return {
        config,
        showCustomEditor,
        customTextDraft,
        history,
        promptText,
        typedText,
        elapsedMs,
        corrections,
        inputErrors,
        isComposing,
        composingText,
        hasStartedTyping,
        isRunning,
        submittedLocally,
        wpmSamples,
        sessionEpoch,
        result,
        monthlyRecord,
        saveError,
        pendingSaving,
        isZen,
        isTimeMode,
        language,
        expectedGraphemes,
        promptWords,
        cursorIndex,
        canSubmit,
        characterStates,
        characterStateClass,
        stats,
        remainingSeconds,
        chartPoints,
        onInput,
        onCompositionStart,
        onCompositionUpdate,
        onCompositionEnd,
        finishTyping,
        pauseTyping,
        restart,
        repeatPrompt,
        updateConfig,
        applyCustomText,
        loadRemoteHistory,
        retrySave: syncPending,
        removeHistoryItem,
        clearHistory
    }
}
