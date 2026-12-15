<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import TypingStage from './TypingStage.vue'
import TypingKeyboard from './TypingKeyboard.vue'
import { useTypingSession } from './useTypingSession.js'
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
        }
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
        <nav class="typing-tabs f faic g4" role="tablist" aria-label="Разделы тренажёра печати">
            <button
                type="button"
                role="tab"
                class="typing-tab"
                :class="{ 'typing-tab--active': activeTab === 'typing' }"
                :aria-selected="activeTab === 'typing'"
                @click="setTab('typing')"
            >
                <AppIcon name="keyboard" size="18" />
                <span>Печать</span>
            </button>
            <button
                type="button"
                role="tab"
                class="typing-tab"
                :class="{ 'typing-tab--active': activeTab === 'records' }"
                :aria-selected="activeTab === 'records'"
                @click="setTab('records')"
            >
                <AppIcon name="task" size="18" />
                <span>Рекорды и статистика</span>
            </button>
        </nav>

        <template v-if="activeTab === 'typing'">
            <section class="typing-trainer__toolbar">
                <div class="typing-trainer__row f faic g8 fw">
                    <div class="typing-trainer__segmented f faic g4">
                        <button
                            v-for="mode in modes"
                            :key="mode.value"
                            type="button"
                            class="typing-pill"
                            :class="{ 'typing-pill--active': config.submode === mode.value }"
                            :aria-pressed="config.submode === mode.value"
                            @click="updateMode(mode.value)"
                        >
                            {{ mode.label }}
                        </button>
                    </div>

                    <div
                        v-if="config.submode === 'time'"
                        class="typing-trainer__segmented f faic g4"
                    >
                        <button
                            v-for="value in timeLimits"
                            :key="value"
                            type="button"
                            class="typing-pill"
                            :class="{ 'typing-pill--active': config.timeLimitSeconds === value }"
                            :aria-pressed="config.timeLimitSeconds === value"
                            @click="updateConfigValue({ timeLimitSeconds: value })"
                        >
                            {{ value }}с
                        </button>
                    </div>

                    <div
                        v-if="config.submode === 'words'"
                        class="typing-trainer__segmented f faic g4"
                    >
                        <button
                            v-for="value in wordCounts"
                            :key="value"
                            type="button"
                            class="typing-pill"
                            :class="{ 'typing-pill--active': config.wordCount === value }"
                            :aria-pressed="config.wordCount === value"
                            @click="updateConfigValue({ wordCount: value })"
                        >
                            {{ value }}
                        </button>
                    </div>

                    <div v-if="!isCodeMode" class="typing-trainer__segmented f faic g4">
                        <button
                            v-for="lang in languageOptions"
                            :key="lang.value"
                            type="button"
                            class="typing-pill"
                            :class="{ 'typing-pill--active': config.language === lang.value }"
                            :aria-pressed="config.language === lang.value"
                            @click="updateConfigValue({ language: lang.value })"
                        >
                            {{ lang.label }}
                        </button>
                    </div>

                    <button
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
                    </button>

                    <button
                        type="button"
                        class="typing-trainer__restart typing-trainer__restart--toolbar f faic g6"
                        title="Начать заново"
                        aria-label="Начать заново"
                        @click="restartSame"
                    >
                        <AppIcon name="reset-icon" size="16" />
                        <span>Заново</span>
                    </button>
                </div>

                <div
                    v-if="['time', 'words', 'python', 'js'].includes(config.submode)"
                    class="typing-trainer__row f faic g8 fw"
                >
                    <template v-if="['time', 'words'].includes(config.submode)">
                        <button
                            type="button"
                            class="typing-pill typing-pill--outline"
                            :class="{ 'typing-pill--active': config.punctuation }"
                            :aria-pressed="config.punctuation"
                            @click="updateConfigValue({ punctuation: !config.punctuation })"
                        >
                            Пунктуация
                        </button>
                        <button
                            type="button"
                            class="typing-pill typing-pill--outline"
                            :class="{ 'typing-pill--active': config.numbers }"
                            :aria-pressed="config.numbers"
                            @click="updateConfigValue({ numbers: !config.numbers })"
                        >
                            Цифры
                        </button>
                        <span class="typing-trainer__divider" />
                    </template>
                    <button
                        v-for="level in TYPING_DIFFICULTIES"
                        :key="level"
                        type="button"
                        class="typing-pill typing-pill--outline"
                        :class="{ 'typing-pill--active': config.difficulty === level }"
                        :aria-pressed="config.difficulty === level"
                        @click="updateConfigValue({ difficulty: level })"
                    >
                        Уровень {{ level }}
                    </button>
                </div>

                <div v-if="showCustomEditor" class="typing-trainer__custom">
                    <textarea
                        id="typing-custom-text"
                        v-model="customTextDraft"
                        name="typing-custom-text"
                        autocomplete="off"
                        class="typing-trainer__custom-input scrollbar"
                        rows="3"
                        maxlength="3000"
                        placeholder="Вставьте или напишите свой текст для тренировки..."
                    />
                    <button
                        type="button"
                        class="typing-trainer__primary-btn"
                        :disabled="!customTextDraft.trim()"
                        @click="applyCustom"
                    >
                        Применить текст
                    </button>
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
                                  ? 'Время начнёт идти после первого нажатия клавиши. Esc / кнопка сброса — новый текст.'
                                  : config.submode === 'keys'
                                    ? 'Режим обучения клавишам: смотри на подсвеченную клавишу, для заглавных используй Shift и следи за Caps Lock.'
                                    : isCodeMode
                                      ? 'Режим написания кода: клавиатура показывает английскую раскладку, уровень меняет сложность сниппета.'
                                      : 'Ввод завершится автоматически, когда текст будет набран полностью.'
                        }}
                    </p>
                    <button
                        v-if="isZen || submittedLocally"
                        type="button"
                        class="typing-trainer__primary-btn"
                        :disabled="!canSubmit"
                        @click="finishTyping"
                    >
                        Завершить
                    </button>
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
                        <button
                            type="button"
                            class="typing-trainer__secondary-btn"
                            @click="restartSame"
                        >
                            Ещё раз
                        </button>
                        <button
                            type="button"
                            class="typing-trainer__primary-btn"
                            @click="restartNew"
                        >
                            Новый текст
                        </button>
                    </div>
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
                        <button
                            v-if="history.length"
                            type="button"
                            class="typing-trainer__secondary-btn"
                            @click="clearHistory"
                        >
                            Очистить
                        </button>
                        <button
                            type="button"
                            class="typing-trainer__primary-btn"
                            @click="setTab('typing')"
                        >
                            К печати
                        </button>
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

                    <div class="typing-history__table-wrap scrollbar">
                        <table class="typing-history__table">
                            <thead>
                                <tr>
                                    <th>WPM</th>
                                    <th>Точность</th>
                                    <th>Режим</th>
                                    <th>Язык</th>
                                    <th>Время</th>
                                    <th>Дата</th>
                                    <th>Действия</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="item in history.slice(0, 50)" :key="item.id">
                                    <td>
                                        <strong>{{ Math.round(item.wpm) }}</strong>
                                    </td>
                                    <td>{{ Math.round(item.accuracy) }}%</td>
                                    <td>{{ modeLabels[item.submode] || item.submode }}</td>
                                    <td>{{ String(item.language || '').toUpperCase() }}</td>
                                    <td>{{ formatTime(item.elapsedSeconds) }}</td>
                                    <td>{{ formatHistoryDate(item.completedAt) }}</td>
                                    <td>
                                        <AppButton
                                            type="button"
                                            variant="danger"
                                            icon-only
                                            class="typing-history__delete"
                                            title="Удалить результат"
                                            aria-label="Удалить результат"
                                            hint-u="Удалить результат"
                                            @click="handleRemoveHistoryItem(item)"
                                        >
                                            <AppIcon
                                                name="trash"
                                                size="16"
                                                color="var(--white)"
                                            />
                                        </AppButton>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>

                <div v-else class="typing-records__empty f fdc faic fjcc g10">
                    <p>
                        Пока нет рекордов. Начните первую разминку — результат сразу появится здесь.
                    </p>
                    <button
                        type="button"
                        class="typing-trainer__primary-btn"
                        @click="setTab('typing')"
                    >
                        Начать печатать
                    </button>
                </div>
            </section>
        </template>
    </div>
</template>

<style scoped>
.typing-trainer {
    display: flex;
    flex-direction: column;
    gap: 16px;
    width: 100%;
    max-width: none;
    min-height: 100%;
    margin: 0;
    padding: 14px 16px 24px;
    color: var(--text-primary);
}

.typing-tabs {
    align-self: flex-start;
    padding: 4px;
    border-radius: var(--border-radius-14);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.typing-tab {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 36px;
    padding: 0 14px;
    border: none;
    border-radius: var(--border-radius-10);
    background: var(--transparent);
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    font-weight: 600;
    cursor: pointer;
    transition:
        background-color var(--motion-duration-fast) var(--motion-ease-standard),
        color var(--motion-duration-fast) var(--motion-ease-standard);
}

.typing-tab:hover {
    color: var(--interactive-color);
    background: var(--surface-hover);
}

.typing-tab--active {
    background: var(--accent-color);
    color: var(--text-on-accent);
}

.typing-records {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 18px 20px;
    border-radius: 18px;
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.typing-records__head h2 {
    margin-top: 2px;
    font-size: var(--font-size-20);
    font-weight: 700;
    color: var(--text-primary);
}

.typing-records__cards {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}

.typing-records__card {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 14px 16px;
    border-radius: var(--border-radius-14);
    background: var(--surface-control);
}

.typing-records__card-label {
    font-size: var(--font-size-12);
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.typing-records__card strong {
    font-size: var(--font-size-24);
    font-weight: 700;
    color: var(--interactive-color);
}

.typing-records__empty {
    padding: 28px 16px;
    text-align: center;
    border-radius: var(--border-radius-14);
    background: var(--surface-control);
    color: var(--text-secondary);
    font-size: var(--font-size-14);
}

.typing-trainer__restart,
.typing-trainer__secondary-btn,
.typing-trainer__primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 40px;
    padding: 0 18px;
    border: none;
    border-radius: var(--border-radius-12);
    font-weight: 600;
    font-size: var(--font-size-14);
    cursor: pointer;
    transition:
        background-color var(--motion-duration-fast) var(--motion-ease-standard),
        color var(--motion-duration-fast) var(--motion-ease-standard),
        transform var(--motion-duration-fast) var(--motion-ease-standard);
}

.typing-trainer__restart,
.typing-trainer__secondary-btn {
    background: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--border-color-input);
}

.typing-trainer__restart--toolbar {
    margin-left: auto;
    height: 38px;
    padding: 0 14px;
}

.typing-trainer__icon-toggle {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 36px;
    border: none;
    border-radius: var(--border-radius-10);
    background: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--border-color-input);
    cursor: pointer;
    transition:
        background-color var(--motion-duration-fast) var(--motion-ease-standard),
        box-shadow var(--motion-duration-fast) var(--motion-ease-standard),
        opacity var(--motion-duration-fast) var(--motion-ease-standard);
}

.typing-trainer__icon-toggle.is-active {
    background: var(--surface-selected);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
}

.typing-trainer__icon-toggle.is-off {
    opacity: 0.72;
}

.typing-trainer__icon-toggle.is-off::after {
    content: '';
    position: absolute;
    width: 22px;
    height: 2px;
    border-radius: 2px;
    background: currentColor;
    transform: rotate(-45deg);
}

.typing-trainer__restart:hover,
.typing-trainer__secondary-btn:hover {
    background: var(--surface-hover);
}

.typing-trainer__primary-btn {
    background: var(--accent-color);
    color: var(--text-on-accent);
}

.typing-trainer__primary-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.typing-trainer__toolbar {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 12px 14px;
    border-radius: var(--border-radius-16);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.typing-trainer__segmented {
    flex-wrap: wrap;
    padding: 3px;
    border-radius: var(--border-radius-12);
    background: var(--surface-subtle);
}

.typing-pill {
    height: 32px;
    padding: 0 12px;
    border: none;
    border-radius: 9px;
    background: var(--transparent);
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    font-weight: 500;
    cursor: pointer;
    transition:
        background-color var(--motion-duration-fast) var(--motion-ease-standard),
        color var(--motion-duration-fast) var(--motion-ease-standard);
}

.typing-pill:hover {
    color: var(--interactive-color);
    background: var(--surface-hover);
}

.typing-pill--active {
    background: var(--accent-color);
    color: var(--text-on-accent);
}

.typing-pill--outline {
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-input);
}

.typing-pill--outline.typing-pill--active {
    background: var(--surface-selected);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
}

.typing-trainer__divider {
    width: 1px;
    height: 22px;
    margin: 0 4px;
    background: var(--divider-color);
}

.typing-trainer__custom {
    display: flex;
    align-items: flex-end;
    gap: 10px;
    flex-wrap: wrap;
}

.typing-trainer__custom-input {
    flex: 1 1 280px;
    min-height: 76px;
    padding: 10px 12px;
    border-radius: var(--border-radius-12);
    box-shadow: inset 0 0 0 1px var(--border-color-input);
    background: var(--surface-control);
    color: var(--text-primary);
    resize: vertical;
    font-size: var(--font-size-14);
    line-height: 1.5;
}

.typing-trainer__stage-wrap {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.typing-trainer__stage-actions {
    flex-wrap: wrap;
}

.typing-trainer__hint {
    color: var(--text-muted);
    font-size: var(--font-size-13);
    line-height: 1.4;
}

.typing-result {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 18px 20px;
    border-radius: 18px;
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.typing-result__eyebrow {
    font-size: var(--font-size-11);
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--text-muted);
}

.typing-result__head h2 {
    margin-top: 2px;
    font-size: var(--font-size-18);
    font-weight: 700;
    color: var(--text-primary);
}

.typing-result__actions {
    flex-wrap: wrap;
}

.typing-result__grid {
    display: grid;
    grid-template-columns: minmax(140px, 1.2fr) repeat(4, minmax(0, 1fr));
    gap: 12px;
    align-items: stretch;
}

.typing-result__main {
    display: flex;
    flex-direction: column;
    justify-content: center;
    padding: 16px 18px;
    border-radius: var(--border-radius-16);
    background: var(--surface-selected);
    color: var(--interactive-color);
}

.typing-result__big {
    font-size: 46px;
    line-height: 1;
    font-weight: 800;
}

.typing-result__unit {
    margin-top: 4px;
    font-size: var(--font-size-13);
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.typing-result__stat {
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 4px;
    padding: 12px 14px;
    border-radius: var(--border-radius-14);
    background: var(--surface-control);
}

.typing-result__stat-label {
    font-size: var(--font-size-12);
    color: var(--text-muted);
}

.typing-result__stat strong {
    font-size: 19px;
    font-weight: 700;
    color: var(--text-primary);
}

.typing-result__chart {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 12px 10px 8px;
    border-radius: var(--border-radius-14);
    background: var(--surface-control);
}

.typing-result__chart svg {
    width: 100%;
    height: auto;
    overflow: visible;
}

.typing-chart__axis {
    stroke: var(--divider-color);
    stroke-width: 1;
}

.typing-chart__wpm {
    stroke: var(--interactive-color);
    stroke-width: 3;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.typing-chart__raw {
    stroke: var(--text-muted);
    stroke-width: 2;
    stroke-dasharray: 5 5;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.typing-result__legend {
    justify-content: flex-end;
    font-size: var(--font-size-12);
    color: var(--text-secondary);
}

.typing-legend {
    display: inline-block;
    width: 16px;
    height: 3px;
    margin-right: 5px;
    border-radius: 2px;
    vertical-align: middle;
}

.typing-legend--wpm {
    background: var(--interactive-color);
}

.typing-legend--raw {
    background: var(--text-muted);
}

.typing-history__chart {
    padding: 8px 10px;
}

.typing-history__table-wrap {
    overflow-x: auto;
}

.typing-history__table {
    width: 100%;
    border-collapse: collapse;
    font-size: var(--font-size-13);
    color: var(--text-secondary);
}

.typing-history__table th {
    padding: 8px 10px;
    text-align: left;
    font-size: var(--font-size-11);
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--text-muted);
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.typing-history__table td {
    padding: 9px 10px;
    box-shadow: inset 0 -1px 0 var(--divider-color);
    white-space: nowrap;
}

.typing-history__table tbody tr:last-child td {
    box-shadow: none;
}

.typing-history__table td strong {
    color: var(--interactive-color);
    font-weight: 700;
}

.typing-history__delete {
    --icon-button-size: 32px;
}

@media (max-width: 1040px) {
    .typing-trainer {
        padding: 16px;
    }

    .typing-records__cards {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .typing-result__grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .typing-result__main {
        grid-column: 1 / -1;
        flex-direction: row;
        align-items: baseline;
        gap: 8px;
    }
}

@media (max-width: 768px) {
    .typing-trainer {
        padding: 12px 10px 24px;
    }
}
</style>
