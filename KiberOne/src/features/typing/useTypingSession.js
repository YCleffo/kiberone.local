import { isStudentAccount } from '@/shared/lib/roleLabels.js'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import api from '@/shared/lib/http/axios.js'
import { getApiErrorMessage, isSuccessfulResponse, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'
import { useUserStore } from '@/features/student/public/user.js'
import { useToastStore } from '@/app/stores/interface/toastStore.js'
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
} from './typingEngine.js'

const CONFIG_KEY = 'kiberone.typing.config.v1'
const HISTORY_KEY = 'kiberone.typing.history.v1'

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

const mapRemoteRecord = (row) => ({
    id: `server-${row.id}`,
    serverId: Number(row.id),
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

    let timer = null
    let historyVersion = 0
    let lastSampleSecond = 0

    const isZen = computed(() => config.value.submode === 'zen')
    const isTimeMode = computed(() => config.value.submode === 'time')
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

    const persistStudentResult = async (completed) => {
        if (!isStudentAccount(userStore.user)) return
        try {
            const response = await api.post(apiConfig.studentTypingResults, {
                wpm: completed.wpm,
                raw_wpm: completed.rawWpm,
                accuracy: completed.accuracy,
                consistency: completed.consistency,
                errors: completed.errors,
                corrections: completed.corrections,
                elapsed_ms: Math.max(0, Math.round(completed.elapsedSeconds * 1000)),
                mode: completed.submode,
                language: completed.language,
                words: promptText.value.split(/\s+/u).filter(Boolean).length,
                chars: completed.totalTypedChars,
                wpm_samples: completed.wpmSamples
            })
            const payload = unwrapApiData(response)
            monthlyRecord.value = payload?.monthly_record ?? null
            const record = payload?.record
            if (record) {
                const mapped = mapRemoteRecord(record)
                history.value = history.value.map((item) =>
                    item.id === completed.id
                        ? {
                              ...item,
                              ...mapped,
                              id: item.id,
                              serverId: mapped.serverId,
                              wpmSamples: item.wpmSamples
                          }
                        : item
                )
                try {
                    localStorage.setItem(HISTORY_KEY, JSON.stringify(history.value))
                } catch {
                    void 0
                }
            }
            useToastStore().addToast({ message: 'Результаты сохранены' })
        } catch {
            // Не блокируем разминку, если сеть временно недоступна.
        }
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
            if (version !== historyVersion) return
            if (records.length > 0) {
                history.value = records.map(mapRemoteRecord)
                try {
                    localStorage.setItem(HISTORY_KEY, JSON.stringify(history.value))
                } catch {
                    void 0
                }
            }
        } catch {
            // Локальная история остаётся доступной.
        }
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
        try {
            localStorage.setItem(HISTORY_KEY, JSON.stringify(history.value))
        } catch {
            void 0
        }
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
        try {
            localStorage.removeItem(HISTORY_KEY)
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
        startedAtMs.value = Date.now()
        hasStartedTyping.value = true
        stopTimer()
        timer = window.setInterval(tick, 100)
    }

    const finishTyping = () => {
        if (!canSubmit.value || submittedLocally.value) return
        submittedLocally.value = true
        stopTimer()
        const seconds = startedAtMs.value
            ? Math.max(1, Math.round(((Date.now() - startedAtMs.value) / 1000) * 100) / 100)
            : Math.max(1, Math.round((elapsedMs.value / 1000) * 100) / 100)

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
            wpm: stats.value.wpm,
            rawWpm: stats.value.rawWpm,
            cpm: stats.value.cpm,
            accuracy: stats.value.accuracy,
            consistency: stats.value.consistency,
            errors: stats.value.errors,
            corrections: corrections.value,
            totalTypedChars: stats.value.totalTypedChars,
            elapsedSeconds: seconds,
            language: language.value,
            submode: config.value.submode,
            difficulty: config.value.difficulty,
            completedAt: new Date().toISOString(),
            wpmSamples: [...wpmSamples.value]
        }
        result.value = completed
        history.value = [completed, ...history.value].slice(0, 50)
        try {
            localStorage.setItem(HISTORY_KEY, JSON.stringify(history.value))
        } catch {
            void 0
        }
        monthlyRecord.value = null
        void persistStudentResult(completed)
    }

    const tick = () => {
        if (startedAtMs.value === null || submittedLocally.value) return
        const nowElapsed = Date.now() - startedAtMs.value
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
        if (nextGraphemes.length > 0) startClock()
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

    onBeforeUnmount(stopTimer)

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
        submittedLocally,
        wpmSamples,
        sessionEpoch,
        result,
        monthlyRecord,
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
        restart,
        repeatPrompt,
        updateConfig,
        applyCustomText,
        loadRemoteHistory,
        removeHistoryItem,
        clearHistory
    }
}
