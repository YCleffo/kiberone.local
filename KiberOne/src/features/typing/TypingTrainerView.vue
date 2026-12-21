<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import TypingStage from './TypingStage.vue'
import TypingKeyboard from './TypingKeyboard.vue'
import { useTypingSession } from './useTypingSession.js'
import { useTypingPointerGuard } from './useTypingPointerGuard.js'
import {
    buildWpmChartGeometry,
    TYPING_DIFFICULTIES,
    TYPING_SUBMODES,
    TYPING_TIME_LIMITS,
    TYPING_WORD_COUNTS
} from './typingEngine.js'

const {
    config,
    showCustomEditor,
    customTextDraft,
    history,
    typedText,
    isComposing,
    composingText,
    hasStartedTyping,
    submittedLocally,
    sessionEpoch,
    result,
    isZen,
    language,
    expectedGraphemes,
    promptWords,
    cursorIndex,
    canSubmit,
    characterStates,
    chartPoints,
    monthlyRecord,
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
} = useTypingSession()

const errorModalStore = useErrorModalStore()

const handleRemoveHistoryItem = async (item) => {
    await confirmAction({
        title: 'Удалить результат?',
        message: 'Результат тренировки будет удалён из истории.',
        variant: 'danger',
        confirmText: 'Удалить',
        action: async () => {
            const result = await removeHistoryItem(item)
            if (!result?.success) {
                errorModalStore.openErrorModal(
                    result?.message || 'Не удалось удалить результат.'
                )
                return false
            }
            return true
        },
        successMessage: 'Результат тренировки удалён'
    })
}

const handleClearHistory = async () => {
    await confirmAction({
        title: 'Очистить историю тренировок?',
        message: 'Все результаты тренировок будут удалены без возможности восстановления.',
        variant: 'danger',
        confirmText: 'Очистить историю',
        action: async () => {
            if (!(await clearHistory())) {
                errorModalStore.openErrorModal('Не удалось очистить историю тренировок. Попробуйте ещё раз.')
                return false
            }
            return true
        },
        successMessage: 'История тренировок очищена.'
    })
}

const stageRef = ref(null)
const showKeyboard = ref(
    (() => {
        try {
            return localStorage.getItem('kiberone.typing.keyboard.v1') !== 'off'
        } catch {
            return true
        }
    })()
)
const toggleKeyboard = () => {
    showKeyboard.value = !showKeyboard.value
    try {
        localStorage.setItem('kiberone.typing.keyboard.v1', showKeyboard.value ? 'on' : 'off')
    } catch {
        void 0
    }
}
const activeTab = ref('typing')
const typingInProgress = computed(() =>
    activeTab.value === 'typing' && hasStartedTyping.value && !submittedLocally.value && !showCustomEditor.value
)
const { enabled: pointerGuardEnabled, active: pointerGuardActive, toggle: togglePointerGuard } =
    useTypingPointerGuard(typingInProgress, sessionEpoch)
const togglePointerProtection = () => {
    togglePointerGuard()
    focusStage()
}
const pressedCodes = ref([])
const capsLockOn = ref(false)
const expectedChar = computed(() => expectedGraphemes.value[cursorIndex.value] ?? '')
const isCodeMode = computed(() => ['python', 'js'].includes(config.value.submode))
const keyboardLanguage = computed(() => (isCodeMode.value ? 'en' : language.value))
const historyChartPoints = computed(() => {
    if (history.value.length < 2) return null
    const samples = [...history.value]
        .slice(0, 30)
        .reverse()
        .map((item, index) => ({
            second: index + 1,
            wpm: Number(item.wpm || 0),
            rawWpm: Number(item.rawWpm || item.wpm || 0),
            errors: Number(item.errors || 0)
        }))
    return buildWpmChartGeometry(samples)
})

const modeLabels = {
    time: 'Время',
    words: 'Слова',
    quote: 'Текст',
    zen: 'Zen',
    keys: 'Клавиши',
    python: 'Python',
    js: 'JS',
    custom: 'Свой текст'
}

const timeLimits = TYPING_TIME_LIMITS
const wordCounts = TYPING_WORD_COUNTS

const modes = computed(() =>
    TYPING_SUBMODES.map((value) => ({
        value,
        label: modeLabels[value] || value
    }))
)

const languageOptions = [
    { value: 'en', label: 'EN' },
    { value: 'ru', label: 'RU' }
]

const formatTime = (seconds) => {
    const safe = Math.max(0, Number(seconds) || 0)
    const minutes = Math.floor(safe / 60)
    const remainder = Math.round(safe % 60)
    return minutes > 0 ? `${minutes}:${String(remainder).padStart(2, '0')}` : `${remainder}с`
}

const resultTitle = computed(() => {
    if (!result.value) return ''
    const labels = {
        time: `Время · ${config.value.timeLimitSeconds}с`,
        words: `Слова · ${config.value.wordCount}`,
        quote: 'Текст',
        zen: 'Zen',
        keys: 'Обучение клавишам',
        python: `Python · уровень ${config.value.difficulty}`,
        js: `JS · уровень ${config.value.difficulty}`,
        custom: 'Свой текст'
    }
    return `${labels[config.value.submode] || ''} · ${config.value.language.toUpperCase()}`
})

const monthlyRecordBanner = computed(() => {
    const info = monthlyRecord.value
    if (!info || !info.is_last_lesson || !info.broken) {
        return null
    }

    const previous = Math.round(Number(info.previous_best) || 0)
    const current = Math.round(Number(info.current_wpm) || 0)
    const delta = Math.round(Number(info.delta) || 0)
    const percent =
        info.delta_percent === null || info.delta_percent === undefined
            ? ''
            : `, +${Number(info.delta_percent)}%`

    return { previous, current, delta, percent }
})

const restartSame = () => {
    repeatPrompt()
    focusStage()
}

const restartNew = () => {
    restart()
    focusStage()
}

const focusStage = () => {
    requestAnimationFrame(() => {
        stageRef.value?.focusInput?.()
    })
}

const trainerTabs = [
    { value: 'typing', label: 'Печать', icon: 'keyboard' },
    { value: 'records', label: 'Рекорды и статистика', icon: 'task' }
]

const setTab = (tab) => {
    activeTab.value = tab === 'records' ? 'records' : 'typing'
    if (activeTab.value === 'records') {
        void loadRemoteHistory()
    } else {
        focusStage()
    }
}

const recordsSummary = computed(() => {
    const items = history.value || []
    if (items.length === 0) {
        return { total: 0, bestWpm: 0, bestAccuracy: 0, avgWpm: 0, bestConsistency: 0 }
    }
    const bestWpm = Math.max(...items.map((item) => Number(item.wpm) || 0))
    const bestAccuracy = Math.max(...items.map((item) => Number(item.accuracy) || 0))
    const bestConsistency = Math.max(...items.map((item) => Number(item.consistency) || 0))
    const avgWpm = Math.round(
        items.reduce((sum, item) => sum + (Number(item.wpm) || 0), 0) / items.length
    )
    return { total: items.length, bestWpm, bestAccuracy, avgWpm, bestConsistency }
})

const applyCustom = () => {
    applyCustomText()
    focusStage()
}

const updateMode = (mode) => {
    updateConfig({ submode: mode })
    focusStage()
}

const updateConfigValue = (patch) => {
    updateConfig(patch)
    focusStage()
}

const formatHistoryDate = (iso) => {
    try {
        return new Date(iso).toLocaleString('ru-RU', {
            day: '2-digit',
            month: '2-digit',
            hour: '2-digit',
            minute: '2-digit'
        })
    } catch {
        return ''
    }
}

const historyColumns = [
    { key: 'wpm', label: 'WPM', width: '0.6fr', minWidth: 56 },
    { key: 'accuracy', label: 'Точность', width: '0.8fr', minWidth: 78 },
    { key: 'modeLabel', label: 'Режим', width: '1fr', minWidth: 96 },
    { key: 'languageLabel', label: 'Язык', width: '0.6fr', minWidth: 56 },
    { key: 'timeLabel', label: 'Время', width: '0.7fr', minWidth: 64 },
    { key: 'dateLabel', label: 'Дата', width: '1.4fr', minWidth: 128 },
    { key: 'actions', label: 'Действия', width: '0.6fr', minWidth: 76, align: 'center' }
]

const historyRows = computed(() =>
    history.value.slice(0, 50).map((item) => ({
        ...item,
        modeLabel: modeLabels[item.submode] || item.submode,
        languageLabel: String(item.language || '').toUpperCase(),
        timeLabel: formatTime(item.elapsedSeconds),
        dateLabel: formatHistoryDate(item.completedAt)
    }))
)

const handleKeyDown = (event) => {
    const code = event.code || ''
    if (code && !pressedCodes.value.includes(code)) {
        pressedCodes.value = [...pressedCodes.value, code]
    }
    if (typeof event.getModifierState === 'function') {
        capsLockOn.value = event.getModifierState('CapsLock')
    }
}

const handleKeyUp = (event) => {
    const code = event.code || ''
    pressedCodes.value = pressedCodes.value.filter((item) => item !== code)
    if (typeof event.getModifierState === 'function') {
        capsLockOn.value = event.getModifierState('CapsLock')
    }
}

const resetPressedKeys = () => {
    pressedCodes.value = []
}

onMounted(async () => {
    window.addEventListener('keydown', handleKeyDown)
    window.addEventListener('keyup', handleKeyUp)
    window.addEventListener('blur', resetPressedKeys)
    await loadRemoteHistory()
    focusStage()
})

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeyDown)
    window.removeEventListener('keyup', handleKeyUp)
    window.removeEventListener('blur', resetPressedKeys)
})
</script>

<template>
    <div class="typing-trainer">
        <div class="f faic fjcsb g12 fw">
            <AppTabs
                :model-value="activeTab"
                :items="trainerTabs"
                variant="pills"
                aria-label="Разделы тренажёра печати"
                class="typing-tabs"
                @update:model-value="setTab"
            />
            <AppButton to="/cps" variant="outline" size="sm" icon="cursor-on" :icon-size="20">
                Тест скорости кликов
            </AppButton>
        </div>

        <template v-if="activeTab === 'typing'">
            <section class="typing-trainer__toolbar">
                <div class="typing-trainer__row f faic g8 fw">
                    <div class="typing-trainer__segmented f faic g4">
                        <AppButton
                            v-for="mode in modes"
                            :key="mode.value"
                            type="button"
                            class="app-chip app-chip--selectable"
                            :class="{ 'app-chip--active': config.submode === mode.value }"
                            :aria-pressed="config.submode === mode.value"
                            @click="updateMode(mode.value)"
                        >
                            {{ mode.label }}
                        </AppButton>
                    </div>

                    <div
                        v-if="config.submode === 'time'"
                        class="typing-trainer__segmented f faic g4"
                    >
                        <AppButton
                            v-for="value in timeLimits"
                            :key="value"
                            type="button"
                            class="app-chip app-chip--selectable"
                            :class="{ 'app-chip--active': config.timeLimitSeconds === value }"
                            :aria-pressed="config.timeLimitSeconds === value"
                            @click="updateConfigValue({ timeLimitSeconds: value })"
                        >
                            {{ value }}с
                        </AppButton>
                    </div>

                    <div
                        v-if="config.submode === 'words'"
                        class="typing-trainer__segmented f faic g4"
                    >
                        <AppButton
                            v-for="value in wordCounts"
                            :key="value"
                            type="button"
                            class="app-chip app-chip--selectable"
                            :class="{ 'app-chip--active': config.wordCount === value }"
                            :aria-pressed="config.wordCount === value"
                            @click="updateConfigValue({ wordCount: value })"
                        >
                            {{ value }}
                        </AppButton>
                    </div>

                    <div v-if="!isCodeMode" class="typing-trainer__segmented f faic g4">
                        <AppButton
                            v-for="lang in languageOptions"
                            :key="lang.value"
                            type="button"
                            class="app-chip app-chip--selectable"
                            :class="{ 'app-chip--active': config.language === lang.value }"
                            :aria-pressed="config.language === lang.value"
                            @click="updateConfigValue({ language: lang.value })"
                        >
                            {{ lang.label }}
                        </AppButton>
                    </div>

                    <AppButton
                        type="button"
                        class="typing-trainer__icon-toggle"
                        :class="{
                            'is-active': showKeyboard,
                            'is-off': !showKeyboard
                        }"
                        :aria-pressed="showKeyboard"
                        :aria-label="showKeyboard ? 'Скрыть клавиатуру' : 'Показать клавиатуру'"
                        :title="showKeyboard ? 'Скрыть клавиатуру' : 'Показать клавиатуру'"
                        @click="toggleKeyboard"
                    >
                        <AppIcon name="keyboard" size="20" />
                    </AppButton>

                    <AppButton
                        type="button"
                        class="typing-trainer__icon-toggle"
                        :class="{ 'is-active': pointerGuardEnabled, 'is-off': !pointerGuardEnabled }"
                        :aria-pressed="pointerGuardEnabled"
                        aria-label="Игнорировать мышь во время печати"
                        :title="pointerGuardEnabled ? 'Мышь отключена при печати · Esc для выхода' : 'Игнорировать мышь во время печати'"
                        @click="togglePointerProtection"
                    >
                        <AppIcon :name="pointerGuardEnabled ? 'cursor-off' : 'cursor-on'" size="20" />
                    </AppButton>

                    <AppButton
                        type="button"
                        class="typing-trainer__restart typing-trainer__restart--toolbar f faic g6"
                        title="Начать заново"
                        aria-label="Начать заново"
                        @click="restartSame"
                    >
                        <AppIcon name="reset-icon" size="16" />
                        <span>Заново</span>
                    </AppButton>
                </div>

                <div
                    v-if="['time', 'words', 'python', 'js'].includes(config.submode)"
                    class="typing-trainer__row f faic g8 fw"
                >
                    <template v-if="['time', 'words'].includes(config.submode)">
                        <AppButton
                            type="button"
                            class="app-chip app-chip--selectable app-chip--outline"
                            :class="{ 'app-chip--active': config.punctuation }"
                            :aria-pressed="config.punctuation"
                            @click="updateConfigValue({ punctuation: !config.punctuation })"
                        >
                            Пунктуация
                        </AppButton>
                        <AppButton
                            type="button"
                            class="app-chip app-chip--selectable app-chip--outline"
                            :class="{ 'app-chip--active': config.numbers }"
                            :aria-pressed="config.numbers"
                            @click="updateConfigValue({ numbers: !config.numbers })"
                        >
                            Цифры
                        </AppButton>
                        <span class="typing-trainer__divider" />
                    </template>
                    <div
                        class="typing-trainer__segmented typing-trainer__levels-tabs f faic g4"
                        role="tablist"
                        aria-label="Уровень сложности"
                    >
                        <AppButton
                            v-for="level in TYPING_DIFFICULTIES"
                            :key="level"
                            type="button"
                            role="tab"
                            class="app-chip app-chip--selectable"
                            :class="{ 'app-chip--active': config.difficulty === level }"
                            :aria-selected="config.difficulty === level"
                            @click="updateConfigValue({ difficulty: level })"
                        >
                            Уровень {{ level }}
                        </AppButton>
                    </div>
                </div>

                <div v-if="showCustomEditor" class="typing-trainer__custom">
                    <AppTextarea
                        id="typing-custom-text"
                        v-model="customTextDraft"
                        name="typing-custom-text"
                        autocomplete="off"
                        textarea-class="typing-trainer__custom-input scrollbar"
                        class="typing-trainer__custom-textarea w-100"
                        rows="3"
                        maxlength="3000"
                        placeholder="Вставьте или напишите свой текст для тренировки..."
                        aria-label="Свой текст для тренировки"
                    />
                    <AppButton
                        type="button"
                        class="typing-trainer__primary-btn"
                        :disabled="!customTextDraft.trim()"
                        @click="applyCustom"
                    >
                        Применить текст
                    </AppButton>
                </div>
            </section>

            <section v-if="!result" class="typing-trainer__stage-wrap">
                <TypingStage
                    ref="stageRef"
                    :typed-text="typedText"
                    :prompt-words="promptWords"
                    :character-states="characterStates"
                    :cursor-index="cursorIndex"
                    :is-zen="isZen"
                    :language="language"
                    :has-started-typing="hasStartedTyping"
                    :submitted-locally="submittedLocally"
                    :session-epoch="sessionEpoch"
                    :is-composing="isComposing"
                    :composing-text="composingText"
                    @input="onInput"
                    @composition-start="onCompositionStart"
                    @composition-update="onCompositionUpdate"
                    @composition-end="onCompositionEnd"
                />

                <div class="typing-trainer__stage-actions f faic fjcsb g12">
                    <p class="typing-trainer__hint">
                        {{
                            isZen
                                ? 'Пишите свободно. Когда закончите — нажмите «Завершить».'
                                : config.submode === 'time'
                                  ? 'Время начнёт идти после первого нажатия клавиши.'
                                  : config.submode === 'keys'
                                    ? 'Режим обучения клавишам: смотри на подсвеченную клавишу, для заглавных используй Shift и следи за Caps Lock.'
                                    : isCodeMode
                                      ? 'Режим написания кода: клавиатура показывает английскую раскладку, уровень меняет сложность сниппета.'
                                      : 'Ввод завершится автоматически, когда текст будет набран полностью.'
                        }}
                        <span v-if="pointerGuardActive">Мышь не влияет на тренировку. Esc — вернуть управление мышью.</span>
                        <span v-else>Нажмите вне текста или Esc, чтобы выйти из фокуса.</span>
                    </p>
                    <AppButton
                        v-if="isZen || submittedLocally"
                        type="button"
                        class="typing-trainer__primary-btn"
                        :disabled="!canSubmit"
                        @click="finishTyping"
                    >
                        Завершить
                    </AppButton>
                </div>

                <TypingKeyboard
                    v-if="showKeyboard"
                    :language="keyboardLanguage"
                    :expected-char="expectedChar"
                    :pressed-codes="pressedCodes"
                    :caps-lock="capsLockOn"
                    :is-learn-mode="config.submode === 'keys'"
                />
            </section>

            <section v-else class="typing-result">
                <div class="typing-result__head f faic fjcsb g12">
                    <div>
                        <span class="typing-result__eyebrow">Результат</span>
                        <h2>{{ resultTitle }}</h2>
                    </div>
                    <div class="typing-result__actions f faic g8">
                        <AppButton
                            type="button"
                            class="typing-trainer__secondary-btn"
                            @click="restartSame"
                        >
                            Ещё раз
                        </AppButton>
                        <AppButton
                            type="button"
                            class="typing-trainer__primary-btn"
                            @click="restartNew"
                        >
                            Новый текст
                        </AppButton>
                    </div>
                </div>

                <div v-if="monthlyRecordBanner" class="typing-result__record" role="status">
                    <strong class="typing-result__record-title">Вы побили рекорд!</strong>
                    <span class="typing-result__record-stats">
                        Рекорд месяца: {{ monthlyRecordBanner.previous }} → {{ monthlyRecordBanner.current }} WPM
                        (+{{ monthlyRecordBanner.delta }} WPM{{ monthlyRecordBanner.percent }})
                    </span>
                </div>

                <div class="typing-result__grid">
                    <div class="typing-result__main">
                        <span class="typing-result__big">{{ Math.round(result.wpm) }}</span>
                        <span class="typing-result__unit">WPM</span>
                    </div>
                    <div class="typing-result__stat">
                        <span class="typing-result__stat-label">Точность</span>
                        <strong>{{ Math.round(result.accuracy) }}%</strong>
                    </div>
                    <div class="typing-result__stat">
                        <span class="typing-result__stat-label">Сырая скорость</span>
                        <strong>{{ Math.round(result.rawWpm) }} WPM</strong>
                    </div>
                    <div class="typing-result__stat">
                        <span class="typing-result__stat-label">Символы/мин</span>
                        <strong>{{ result.cpm }}</strong>
                    </div>
                    <div class="typing-result__stat">
                        <span class="typing-result__stat-label">Стабильность</span>
                        <strong>{{ Math.round(result.consistency) }}%</strong>
                    </div>
                    <div class="typing-result__stat">
                        <span class="typing-result__stat-label">Время</span>
                        <strong>{{ formatTime(result.elapsedSeconds) }}</strong>
                    </div>
                    <div class="typing-result__stat">
                        <span class="typing-result__stat-label">Ошибки / исправления</span>
                        <strong>{{ result.errors }} / {{ result.corrections }}</strong>
                    </div>
                </div>

                <div v-if="chartPoints" class="typing-result__chart">
                    <svg viewBox="0 0 600 165" role="img" aria-label="График скорости печати">
                        <line x1="20" y1="145" x2="580" y2="145" class="typing-chart__axis" />
                        <polyline
                            :points="chartPoints.rawPolyline"
                            class="typing-chart__raw"
                            fill="none"
                        />
                        <polyline
                            :points="chartPoints.wpmPolyline"
                            class="typing-chart__wpm"
                            fill="none"
                        />
                    </svg>
                    <div class="typing-result__legend f faic g12">
                        <span><i class="typing-legend typing-legend--wpm" /> WPM</span>
                        <span><i class="typing-legend typing-legend--raw" /> Сырая</span>
                    </div>
                </div>
            </section>
        </template>

        <template v-else>
            <section class="typing-records">
                <div class="typing-records__head f faic fjcsb g12 fw">
                    <div>
                        <span class="typing-result__eyebrow">Статистика</span>
                        <h2>Мои рекорды и график</h2>
                    </div>
                    <div class="f faic g8">
                        <AppButton
                            v-if="history.length"
                            type="button"
                            class="typing-trainer__secondary-btn"
                            @click="handleClearHistory"
                        >
                            Очистить историю
                        </AppButton>
                        <AppButton
                            type="button"
                            class="typing-trainer__primary-btn"
                            @click="setTab('typing')"
                        >
                            К печати
                        </AppButton>
                    </div>
                </div>

                <template v-if="history.length">
                    <div class="typing-records__cards">
                        <div class="typing-records__card">
                            <span class="typing-records__card-label">Лучший WPM</span>
                            <strong>{{ Math.round(recordsSummary.bestWpm) }}</strong>
                        </div>
                        <div class="typing-records__card">
                            <span class="typing-records__card-label">Лучшая точность</span>
                            <strong>{{ Math.round(recordsSummary.bestAccuracy) }}%</strong>
                        </div>
                        <div class="typing-records__card">
                            <span class="typing-records__card-label">Средняя скорость</span>
                            <strong>{{ recordsSummary.avgWpm }} WPM</strong>
                        </div>
                        <div class="typing-records__card">
                            <span class="typing-records__card-label">Сессий всего</span>
                            <strong>{{ recordsSummary.total }}</strong>
                        </div>
                    </div>

                    <div
                        v-if="historyChartPoints"
                        class="typing-result__chart typing-history__chart"
                    >
                        <svg viewBox="0 0 600 165" role="img" aria-label="График рекордов">
                            <line x1="20" y1="145" x2="580" y2="145" class="typing-chart__axis" />
                            <polyline
                                :points="historyChartPoints.rawPolyline"
                                class="typing-chart__raw"
                                fill="none"
                            />
                            <polyline
                                :points="historyChartPoints.wpmPolyline"
                                class="typing-chart__wpm"
                                fill="none"
                            />
                        </svg>
                        <div class="typing-result__legend f faic g12">
                            <span><i class="typing-legend typing-legend--wpm" /> WPM</span>
                            <span><i class="typing-legend typing-legend--raw" /> Сырая</span>
                        </div>
                    </div>

                    <AppDataTable
                        class="typing-history__table-wrap"
                        :columns="historyColumns"
                        :rows="historyRows"
                        row-key="id"
                    >
                        <template #cell-wpm="{ row }">
                            <strong>{{ Math.round(row.wpm) }}</strong>
                        </template>
                        <template #cell-accuracy="{ row }">
                            {{ Math.round(row.accuracy) }}%
                        </template>
                        <template #cell-actions="{ row }">
                            <AppButton
                                type="button"
                                variant="danger"
                                icon-only
                                class="typing-history__delete"
                                title="Удалить результат"
                                aria-label="Удалить результат"
                                hint-u="Удалить результат"
                                @click="handleRemoveHistoryItem(row)"
                            >
                                <AppIcon name="trash" size="16" color="var(--white)" />
                            </AppButton>
                        </template>
                    </AppDataTable>
                </template>

                <div v-else class="typing-records__empty f fdc faic fjcc g10">
                    <p>
                        Пока нет рекордов. Начните первую разминку — результат сразу появится здесь.
                    </p>
                    <AppButton
                        type="button"
                        class="typing-trainer__primary-btn"
                        @click="setTab('typing')"
                    >
                        Начать печатать
                    </AppButton>
                </div>
            </section>
        </template>
    </div>
</template>

<style scoped src="./TypingTrainerView-scoped.css"></style>
