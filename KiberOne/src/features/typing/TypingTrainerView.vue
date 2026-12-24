<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import '@/features/games/public/GameUi.css'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import TypingStage from './TypingStage.vue'
import TypingKeyboard from './TypingKeyboard.vue'
import TypingRecordsPanel from './components/TypingRecordsPanel.vue'
import { useTypingSession } from './useTypingSession.js'
import { useTypingPointerGuard } from './useTypingPointerGuard.js'
import {
    TYPING_DIFFICULTIES,
    TYPING_SUBMODES,
    TYPING_SUBMODE_LABELS,
    TYPING_TIME_LIMITS,
    TYPING_WORD_COUNTS,
    formatTypingSeconds as formatTime
} from './public/typingEngine.js'

const {
    config,
    showCustomEditor,
    customTextDraft,
    history,
    typedText,
    inputErrors,
    isComposing,
    composingText,
    hasStartedTyping,
    isRunning,
    submittedLocally,
    sessionEpoch,
    result,
    saveError,
    pendingSaving,
    isZen,
    language,
    expectedGraphemes,
    promptWords,
    cursorIndex,
    canSubmit,
    remainingSeconds,
    characterStates,
    chartPoints,
    monthlyRecord,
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
    retrySave,
    removeHistoryItem,
    clearHistory
} = useTypingSession()

const errorModalStore = useErrorModalStore()

const mobileSettingsOpen = ref(false)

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

const handleRemoveHistoryItems = async (items) => {
    const list = Array.isArray(items) ? items.filter(Boolean) : []
    if (!list.length) return
    await confirmAction({
        title: 'Удалить выбранные результаты?',
        message: `Будет удалено результатов: ${list.length}.`,
        variant: 'danger',
        confirmText: 'Удалить',
        action: async () => {
            let failed = false
            for (const item of list) {
                const result = await removeHistoryItem(item)
                if (!result?.success) failed = true
            }
            if (failed) {
                errorModalStore.openErrorModal(
                    'Не удалось удалить часть результатов. Попробуйте ещё раз.'
                )
                return false
            }
            return true
        },
        successMessage: 'Результаты тренировки удалены'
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
    activeTab.value === 'typing' && isRunning.value && !showCustomEditor.value
)
const { enabled: pointerGuardEnabled, active: pointerGuardActive, toggle: togglePointerGuard } =
    useTypingPointerGuard(typingInProgress, sessionEpoch, pauseSession)
const togglePointerProtection = () => {
    togglePointerGuard()
    focusStage()
}
const pressedCodes = ref([])
const capsLockOn = ref(false)
const expectedChar = computed(() => expectedGraphemes.value[cursorIndex.value] ?? '')
const isCodeMode = computed(() => ['python', 'js'].includes(config.value.submode))
const keyboardLanguage = computed(() => (isCodeMode.value ? 'en' : language.value))

const modes = computed(() =>
    TYPING_SUBMODES.map((value) => ({
        value,
        label: TYPING_SUBMODE_LABELS[value] || value
    }))
)

const languageOptions = [
    { value: 'en', label: 'EN' },
    { value: 'ru', label: 'RU' }
]

const timeLimitItems = TYPING_TIME_LIMITS.map((value) => ({ value, label: `${value}с` }))
const wordCountItems = TYPING_WORD_COUNTS.map((value) => ({ value, label: String(value) }))
const difficultyItems = TYPING_DIFFICULTIES.map((level) => ({ value: level, label: `Уровень ${level}` }))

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
    if (window.matchMedia?.('(pointer: coarse)').matches) return
    requestAnimationFrame(() => {
        if (activeTab.value !== 'typing' || showCustomEditor.value || result.value) return
        stageRef.value?.focusInput?.()
    })
}

function pauseSession() {
    pauseTyping()
    stageRef.value?.blurInput?.()
    pressedCodes.value = []
}

const trainerTabs = [
    { value: 'typing', label: 'Печать', icon: 'keyboard' },
    { value: 'records', label: 'Рекорды и статистика', icon: 'task' }
]

const setTab = (tab) => {
    activeTab.value = tab === 'records' ? 'records' : 'typing'
    if (activeTab.value === 'records') {
        pauseSession()
        void loadRemoteHistory()
    } else {
        focusStage()
    }
}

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

const selectTimeLimit = (value) => updateConfigValue({ timeLimitSeconds: value })
const selectWordCount = (value) => updateConfigValue({ wordCount: value })
const selectDifficulty = (value) => updateConfigValue({ difficulty: value })
const selectLanguage = (value) => updateConfigValue({ language: value })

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

const handleWindowBlur = () => {
    pressedCodes.value = []
    if (typingInProgress.value) pauseSession()
}

onMounted(() => {
    window.addEventListener('keydown', handleKeyDown)
    window.addEventListener('keyup', handleKeyUp)
    window.addEventListener('blur', handleWindowBlur)
    void loadRemoteHistory()
    focusStage()
})

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeyDown)
    window.removeEventListener('keyup', handleKeyUp)
    window.removeEventListener('blur', handleWindowBlur)
})
</script>

<template>
    <div class="game-view f fdc" :class="{ 'app-table-scroll-region': activeTab === 'records' }">
        <div v-if="saveError" class="typing-trainer__save-error f faic fjcsb g12" role="alert">
            <span>{{ saveError }}</span>
            <AppButton
                type="button"
                variant="secondary"
                :disabled="pendingSaving"
                @click="retrySave"
            >
                {{ pendingSaving ? 'Сохраняем…' : 'Повторить сохранение' }}
            </AppButton>
        </div>

        <div class="f faic fjcsb g12 fw">
            <AppTabs
                :model-value="activeTab"
                :items="trainerTabs"
                variant="pills"
                aria-label="Разделы тренажёра печати"
                class="typing-tabs"
                @update:model-value="setTab"
            />
            <AppButton
                type="button"
                class="typing-trainer__settings-toggle"
                :class="{ 'is-active': mobileSettingsOpen }"
                :aria-expanded="mobileSettingsOpen"
                aria-label="Настройки тренировки"
                title="Настройки тренировки"
                @click="mobileSettingsOpen = !mobileSettingsOpen"
            >
                <AppIcon name="settings" size="20" />
            </AppButton>
        </div>

        <template v-if="activeTab === 'typing'">
            <section
                class="typing-trainer__toolbar f fdc g12"
                :class="{ 'typing-trainer__toolbar--open': mobileSettingsOpen }"
            >
                <div class="typing-trainer__row f faic g8 fw">
                    <AppTabs
                        :model-value="config.submode"
                        :items="modes"
                        variant="pills"
                        aria-label="Режим печати"
                        @update:model-value="updateMode"
                    />

                    <AppTabs
                        v-if="config.submode === 'time'"
                        :model-value="config.timeLimitSeconds"
                        :items="timeLimitItems"
                        variant="pills"
                        aria-label="Длительность тренировки"
                        @update:model-value="selectTimeLimit"
                    />

                    <AppTabs
                        v-if="config.submode === 'words'"
                        :model-value="config.wordCount"
                        :items="wordCountItems"
                        variant="pills"
                        aria-label="Количество слов"
                        @update:model-value="selectWordCount"
                    />

                    <AppTabs
                        v-if="!isCodeMode"
                        :model-value="config.language"
                        :items="languageOptions"
                        variant="pills"
                        aria-label="Язык текста"
                        @update:model-value="selectLanguage"
                    />

                    <AppButton
                        type="button"
                        class="typing-trainer__icon-toggle if faic fjcc"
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
                        class="typing-trainer__icon-toggle if faic fjcc"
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
                        variant="secondary"
                        class="typing-trainer__toolbar-restart"
                        icon="reset-icon"
                        :icon-size="16"
                        title="Начать заново"
                        aria-label="Начать заново"
                        @click="restartSame"
                    >
                        Заново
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
                    <AppTabs
                        :model-value="config.difficulty"
                        :items="difficultyItems"
                        variant="pills"
                        aria-label="Уровень сложности"
                        @update:model-value="selectDifficulty"
                    />
                </div>

                <div v-if="showCustomEditor" class="typing-trainer__custom f falie g12">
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
                        variant="primary"
                        :disabled="!customTextDraft.trim()"
                        @click="applyCustom"
                    >
                        Применить текст
                    </AppButton>
                </div>
            </section>

            <section v-if="!result && !showCustomEditor" class="typing-trainer__stage-wrap f fdc g12">
                <TypingStage
                    ref="stageRef"
                    :typed-text="typedText"
                    :prompt-words="promptWords"
                    :character-states="characterStates"
                    :cursor-index="cursorIndex"
                    :is-zen="isZen"
                    :language="language"
                    :has-started-typing="hasStartedTyping"
                    :is-running="isRunning"
                    :submitted-locally="submittedLocally"
                    :session-epoch="sessionEpoch"
                    :is-composing="isComposing"
                    :composing-text="composingText"
                    @input="onInput"
                    @composition-start="onCompositionStart"
                    @composition-update="onCompositionUpdate"
                    @composition-end="onCompositionEnd"
                    @pause="pauseTyping"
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
                        <span v-if="pointerGuardActive"> Esc — пауза и возврат управления мышью.</span>
                    </p>
                    <div class="typing-trainer__stage-meta f faic">
                        <span
                            v-show="hasStartedTyping && !submittedLocally && inputErrors > 0"
                            class="typing-trainer__timer"
                            aria-label="Ошибки, допущенные во время печати"
                        >
                            Ошибок: {{ inputErrors }}
                        </span>
                        <span
                            v-show="remainingSeconds !== null"
                            class="typing-trainer__timer"
                            aria-label="Осталось времени"
                        >
                            {{ formatTime(remainingSeconds ?? 0) }}
                        </span>
                        <AppButton
                            v-show="isZen || submittedLocally"
                            type="button"
                            variant="primary"
                            :disabled="!canSubmit"
                            @click="finishTyping"
                        >
                            Завершить
                        </AppButton>
                    </div>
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

            <section v-else-if="result" class="typing-result f fdc">
                <div class="typing-result__head f faic fjcsb g12">
                    <div>
                        <span class="typing-result__eyebrow">Результат</span>
                        <h2>{{ resultTitle }}</h2>
                    </div>
                    <div class="typing-result__actions f faic g8">
                        <AppButton type="button" variant="secondary" @click="restartSame">
                            Ещё раз
                        </AppButton>
                        <AppButton type="button" variant="primary" @click="restartNew">
                            Новый текст
                        </AppButton>
                    </div>
                </div>

                <div v-if="monthlyRecordBanner" class="typing-result__record f" role="status">
                    <strong class="typing-result__record-title">Вы побили рекорд!</strong>
                    <span class="typing-result__record-stats">
                        Рекорд месяца: {{ monthlyRecordBanner.previous }} → {{ monthlyRecordBanner.current }} WPM
                        (+{{ monthlyRecordBanner.delta }} WPM{{ monthlyRecordBanner.percent }})
                    </span>
                </div>

                <div class="typing-result__grid g12">
                    <div class="typing-result__main f fdc fjcc">
                        <span class="typing-result__big">{{ Math.round(result.wpm) }}</span>
                        <span class="typing-result__unit">WPM</span>
                    </div>
                    <div class="typing-result__stat f fdc fjcc g4">
                        <span class="typing-result__stat-label">Точность</span>
                        <strong>{{ Math.round(result.accuracy) }}%</strong>
                    </div>
                    <div class="typing-result__stat f fdc fjcc g4">
                        <span class="typing-result__stat-label">Сырая скорость</span>
                        <strong>{{ Math.round(result.rawWpm) }} WPM</strong>
                    </div>
                    <div class="typing-result__stat f fdc fjcc g4">
                        <span class="typing-result__stat-label">Символы/мин</span>
                        <strong>{{ result.cpm }}</strong>
                    </div>
                    <div class="typing-result__stat f fdc fjcc g4">
                        <span class="typing-result__stat-label">Стабильность</span>
                        <strong>{{ Math.round(result.consistency) }}%</strong>
                    </div>
                    <div class="typing-result__stat f fdc fjcc g4">
                        <span class="typing-result__stat-label">Время</span>
                        <strong>{{ formatTime(result.elapsedSeconds) }}</strong>
                    </div>
                    <div class="typing-result__stat f fdc fjcc g4">
                        <span class="typing-result__stat-label">Ошибки / исправления</span>
                        <strong>{{ result.errors }} / {{ result.corrections }}</strong>
                    </div>
                </div>

                <div v-if="chartPoints" class="typing-result__chart f fdc">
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
                    <div class="typing-result__legend f faic fjce g12">
                        <span><i class="typing-legend typing-legend--wpm" /> WPM</span>
                        <span><i class="typing-legend typing-legend--raw" /> Сырая</span>
                    </div>
                </div>
            </section>
        </template>

        <template v-else>
            <TypingRecordsPanel
                :history="history"
                @clear="handleClearHistory"
                @back="setTab('typing')"
                @remove-row="handleRemoveHistoryItem"
                @remove-rows="handleRemoveHistoryItems"
            />
        </template>
    </div>
</template>
<style scoped src="./TypingTrainerView-scoped.css"></style>
