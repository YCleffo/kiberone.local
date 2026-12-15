<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { detector, haptic } from '@/shared/lib/directives/vVibrate.js'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'

// Detection state
const deviceInfo = ref(detector.info)
const copySuccess = ref(false)

// Master Custom Pattern State (initialized with the user's favorite pattern!)
const defaultPattern = [1, 40, 1, 24, 1, 12, 1]
const patternSteps = ref([...defaultPattern])
const livePreview = ref(true)
const lastSentCode = ref('')
const lastTriggered = ref(null)
let liveThrottleTimer = null
let activeBrakeTimer = null

onMounted(() => {
    deviceInfo.value = detector.info
    // Pause global background button listeners on the calibration stand
    haptic.pause()
    lastSentCode.value = `navigator.vibrate([${patternSteps.value.join(', ')}])`
})

onUnmounted(() => {
    clearBrakeTimer()
    haptic.resume()
})

function clearBrakeTimer() {
    if (activeBrakeTimer) {
        clearTimeout(activeBrakeTimer)
        activeBrakeTimer = null
    }
}

// Helpers for steps
function isImpulse(idx) {
    return idx % 2 === 0
}

function getStepTitle(idx) {
    const num = Math.floor(idx / 2) + 1
    return isImpulse(idx) ? `⚡ Импульс #${num}` : `⏸️ Пауза #${num}`
}

const totalDuration = computed(() => {
    return patternSteps.value.reduce((sum, ms) => sum + (Number(ms) || 0), 0)
})

const impulsesCount = computed(() => {
    return patternSteps.value.filter((_, idx) => isImpulse(idx)).length
})

const pausesCount = computed(() => {
    return patternSteps.value.filter((_, idx) => !isImpulse(idx)).length
})

// Play the active custom pattern
function playCurrentPattern() {
    if (typeof navigator === 'undefined' || !navigator.vibrate) return
    clearBrakeTimer()

    const pat = patternSteps.value.map((v) => Math.max(1, Math.round(Number(v) || 1)))
    try {
        navigator.vibrate(pat)
        const codeStr = `navigator.vibrate([${pat.join(', ')}])`
        lastSentCode.value = codeStr
        lastTriggered.value = {
            name: `Паттерн (${pat.length} элементов)`,
            duration: `Всего: ${totalDuration.value} мс`,
            delay: `[${pat.join(', ')}]`,
            type: 'Интерактивный конструктор',
            time: new Date().toLocaleTimeString()
        }
    } catch (e) {
        lastSentCode.value = `Ошибка: ${e.message}`
    }
}

function triggerLivePreview() {
    if (!livePreview.value) return
    if (liveThrottleTimer) return
    liveThrottleTimer = setTimeout(() => {
        liveThrottleTimer = null
        playCurrentPattern()
    }, 60)
}

function changeStep(idx, delta) {
    const current = Number(patternSteps.value[idx]) || 0
    const nextVal = Math.max(1, current + delta)
    patternSteps.value[idx] = nextVal
    triggerLivePreview()
}

function onStepInput(idx, val) {
    const num = Math.max(1, Math.round(Number(val) || 1))
    patternSteps.value[idx] = num
    triggerLivePreview()
}

function addStepPair() {
    if (patternSteps.value.length === 0) {
        patternSteps.value.push(1)
        return
    }
    const lastIsImpulse = isImpulse(patternSteps.value.length - 1)
    if (lastIsImpulse) {
        patternSteps.value.push(20) // pause 20ms
        patternSteps.value.push(1) // impulse 1ms
    } else {
        patternSteps.value.push(1) // impulse 1ms
        patternSteps.value.push(20) // pause 20ms
    }
    triggerLivePreview()
}

function addSingleStep() {
    if (patternSteps.value.length === 0) {
        patternSteps.value.push(1)
    } else {
        const nextIsPause = isImpulse(patternSteps.value.length - 1)
        patternSteps.value.push(nextIsPause ? 20 : 1)
    }
    triggerLivePreview()
}

function removeStep(idx) {
    if (patternSteps.value.length <= 1) return
    patternSteps.value.splice(idx, 1)
    triggerLivePreview()
}

function resetPattern() {
    patternSteps.value = [...defaultPattern]
    playCurrentPattern()
}

function copyCode() {
    const code = `navigator.vibrate([${patternSteps.value.join(', ')}])`
    navigator.clipboard?.writeText(code).then(() => {
        copySuccess.value = true
        setTimeout(() => {
            copySuccess.value = false
        }, 2000)
    })
}

// Preset Animations Library
const hapticAnimations = [
    {
        id: 'precharge',
        name: '⚡ Разгон со стопом на 1мс',
        desc: 'Набор оборотов и резкий сухой 1мс срез (взвод механизма)',
        pattern: [1, 40, 1, 24, 1, 12, 1]
    },
    {
        id: 'crescendo',
        name: '📈 Плавный разгон (Крещендо)',
        desc: 'Моторчик плавно набирает силу за счет сокращения пауз',
        pattern: [1, 45, 1, 32, 1, 20, 2, 10, 3]
    },
    {
        id: 'decrescendo',
        name: '📉 Мягкое затухание (Декащендо)',
        desc: 'Плавное растворение энергии в ладони без дребезга',
        pattern: [3, 8, 2, 16, 1, 28, 1, 45]
    },
    {
        id: 'heartbeat',
        name: '💓 Живое сердцебиение',
        desc: 'Анатомический двойной систолический толчок',
        pattern: [2, 60, 4, 180, 2, 60, 4]
    },
    {
        id: 'bounce',
        name: '🎾 Резиновый отскок',
        desc: 'Эффект натяжения и эластичного отскока (rubber-band)',
        pattern: [2, 18, 1, 35, 1]
    },
    {
        id: 'dial',
        name: '⚙️ Тактильная шестерня (3 тика)',
        desc: 'Микро-щелчки зубьев колесика прокрутки',
        pattern: [1, 35, 1, 35, 1]
    }
]

function playPreset(anim) {
    if (typeof navigator === 'undefined' || !navigator.vibrate) return
    clearBrakeTimer()

    try {
        navigator.vibrate(anim.pattern)
        const codeStr = `navigator.vibrate([${anim.pattern.join(', ')}])`
        lastSentCode.value = `${codeStr} // ${anim.desc}`
        lastTriggered.value = {
            name: anim.name,
            duration: `Всего: ${anim.pattern.reduce((a, b) => a + b, 0)} мс`,
            delay: `[${anim.pattern.join(', ')}]`,
            type: anim.desc,
            time: new Date().toLocaleTimeString()
        }
    } catch (e) {
        lastSentCode.value = `Ошибка: ${e.message}`
    }
}

function loadIntoBuilder(anim) {
    patternSteps.value = [...anim.pattern]
    playCurrentPattern()
}

// ----------------------------------------------------------------------------
// Audio Haptic Driver (Web Audio sub-bass mechanical pulse)
// ----------------------------------------------------------------------------
class AudioHapticDriver {
    constructor() {
        this._ctx = null
    }

    _getContext() {
        if (typeof window === 'undefined') return null
        if (!this._ctx) {
            const AudioCtx = window.AudioContext || window.webkitAudioContext
            if (AudioCtx) {
                this._ctx = new AudioCtx()
            }
        }
        if (this._ctx && this._ctx.state === 'suspended') {
            this._ctx.resume().catch(() => {})
        }
        return this._ctx
    }

    play(power = 0.03, freq = 75, duration = 0.008) {
        const ctx = this._getContext()
        if (!ctx) return false

        try {
            const now = ctx.currentTime
            const osc = ctx.createOscillator()
            const gain = ctx.createGain()

            osc.type = 'sine'
            osc.frequency.setValueAtTime(freq, now)
            osc.frequency.exponentialRampToValueAtTime(35, now + duration)

            gain.gain.setValueAtTime(0.0001, now)
            gain.gain.exponentialRampToValueAtTime(power, now + 0.0015)
            gain.gain.exponentialRampToValueAtTime(0.0001, now + duration)

            osc.connect(gain)
            gain.connect(ctx.destination)

            osc.start(now)
            osc.stop(now + duration + 0.003)
            return true
        } catch {
            return false
        }
    }
}

const audioHaptic = new AudioHapticDriver()
const audioPower = ref(0.03) // 3% default
const audioFreq = ref(75) // 75 Hz

function playAudioClick(powerOverride = null) {
    const p = powerOverride !== null ? powerOverride : audioPower.value
    audioHaptic.play(p, audioFreq.value, 0.008)
    const pct = Math.round(p * 100)
    lastSentCode.value = `audioHaptic.play(${p}, ${audioFreq.value}Hz) // Web Audio ${pct}% мощности`
    lastTriggered.value = {
        name: `🔊 Акустический клик (${pct}% силы)`,
        duration: '8 мс',
        delay: `${audioFreq.value} Гц`,
        type: 'Web Audio Sub-bass Haptic',
        time: new Date().toLocaleTimeString()
    }
}

function playChokedMotor(pauseMs) {
    if (typeof navigator === 'undefined' || !navigator.vibrate) return
    clearBrakeTimer()

    const pattern = pauseMs === 0 ? [1] : [1, pauseMs, 1]
    try {
        navigator.vibrate(pattern)
        const codeStr = `navigator.vibrate([${pattern.join(', ')}])`
        lastSentCode.value = `${codeStr} // Задавленный моторчик`
        lastTriggered.value = {
            name:
                pauseMs === 0 ? '⚡ Сырой 1мс (без глушения)' : `⚡ Задавленный [1, ${pauseMs}, 1]`,
            duration: `${pattern.reduce((a, b) => a + b, 0)} мс`,
            delay: `Пауза ${pauseMs} мс`,
            type: pauseMs === 0 ? 'Сырой импульс' : 'Встречный фазовый удар',
            time: new Date().toLocaleTimeString()
        }
    } catch (e) {
        lastSentCode.value = `Ошибка: ${e.message}`
    }
}
</script>

<template>
    <div class="haptic-lab-container" data-vibrate-ignore="true">
        <div class="scrollbar h-100">
            <header class="card status-bar">
                <div class="f faic fjcsb flex-wrap g8">
                    <div class="f faic g8">
                        <span class="status-dot active" />
                        <strong>{{ deviceInfo.family }}</strong>
                        <span class="badge-brand">{{
                            deviceInfo.isXiaomi ? 'Xiaomi / MIUI' : deviceInfo.family
                        }}</span>
                    </div>
                    <div class="status-meta">
                        <span
                            >vibrate: <b>{{ deviceInfo.hasVibrator ? 'Да' : 'Нет' }}</b></span
                        >
                    </div>
                </div>
            </header>

            <main class="card main-station-card">
                <div class="f faic fjcsb flex-wrap g10 station-header">
                    <div>
                        <h1 class="station-title">Конструктор паттернов вибрации</h1>
                        <p class="station-subtitle">
                            Настройка импульсов и пауз кнопками + / - для создания плавных анимаций
                        </p>
                    </div>
                    <div class="live-badge pointer f faic g6" @click="livePreview = !livePreview">
                        <span @click.stop>
                            <AppCheckbox
                                id="vibration-live-preview-check"
                                name="vibration_live_preview"
                                :model-value="livePreview"
                                aria-label="Live preview"
                                @update:model-value="livePreview = $event"
                            />
                        </span>
                        <span>⚡ <b>Live preview</b> (вибрация при клике + / -)</span>
                    </div>
                </div>

                <AppButton
                    type="button"
                    class="mobile-test-btn f fdc faic fjcc g6"
                    data-vibrate-ignore="true"
                    @click="playCurrentPattern"
                >
                    <span class="btn-main-text">💥 ВОСПРОИЗВЕСТИ ПАТТЕРН</span>
                    <span class="btn-sub-text">
                        Всего: {{ totalDuration }} мс ({{ impulsesCount }} имп. /
                        {{ pausesCount }} пауз)
                    </span>
                </AppButton>

                <div class="code-banner f faic fjcsb flex-wrap g8">
                    <div class="f faic g6 flex-wrap">
                        <span class="banner-badge">Код паттерна:</span>
                        <code class="banner-code">[{{ patternSteps.join(', ') }}]</code>
                    </div>
                    <AppButton
                        type="button"
                        class="copy-btn"
                        data-vibrate-ignore="true"
                        @click="copyCode"
                    >
                        {{ copySuccess ? '✓ Скопировано' : '📋 Скопировать код' }}
                    </AppButton>
                </div>

                <div class="builder-actions f faic flex-wrap g8">
                    <AppButton type="button" class="act-btn btn-add-pair" @click="addStepPair">
                        ➕ Пауза + Импульс
                    </AppButton>
                    <AppButton type="button" class="act-btn" @click="addSingleStep">
                        ➕ Добавить 1 шаг
                    </AppButton>
                    <AppButton type="button" class="act-btn btn-reset" @click="resetPattern">
                        ↺ Сброс к [1, 40, 1, 24, 1, 12, 1]
                    </AppButton>
                </div>

                <div class="steps-list f fdc g8">
                    <div
                        v-for="(step, idx) in patternSteps"
                        :key="idx"
                        class="step-card"
                        :class="{ 'step-impulse': isImpulse(idx), 'step-pause': !isImpulse(idx) }"
                    >
                        <div class="step-card-header f faic fjcsb">
                            <div class="f faic g6">
                                <span class="step-num-circle if-center">{{ idx + 1 }}</span>
                                <strong class="step-title">{{ getStepTitle(idx) }}</strong>
                            </div>
                            <AppButton
                                v-if="patternSteps.length > 1"
                                type="button"
                                class="step-delete-btn"
                                title="Удалить этот шаг"
                                @click="removeStep(idx)"
                            >
                                ✕
                            </AppButton>
                        </div>

                        <div class="step-controls f faic fjcsb g6">
                            <div class="f faic g4">
                                <AppButton
                                    type="button"
                                    class="ctrl-btn sub-btn if-center"
                                    title="Минус 5 мс"
                                    @click="changeStep(idx, -5)"
                                >
                                    -5
                                </AppButton>
                                <AppButton
                                    type="button"
                                    class="ctrl-btn main-btn if-center"
                                    title="Минус 1 мс"
                                    @click="changeStep(idx, -1)"
                                >
                                    -1
                                </AppButton>
                            </div>

                            <div class="step-val-display f faic g4">
                                <AppNumberInput
                                    :id="`vibration-step-input-${idx}`"
                                    :name="`vibration_step_${idx}`"
                                    :model-value="step"
                                    :min="1"
                                    :maxlength="4"
                                    placeholder="1"
                                    class="step-num-input"
                                    aria-label="Длительность шага"
                                    @update:model-value="onStepInput(idx, $event)"
                                />
                                <span class="step-unit">мс</span>
                            </div>

                            <div class="f faic g4">
                                <AppButton
                                    type="button"
                                    class="ctrl-btn main-btn if-center"
                                    title="Плюс 1 мс"
                                    @click="changeStep(idx, 1)"
                                >
                                    +1
                                </AppButton>
                                <AppButton
                                    type="button"
                                    class="ctrl-btn sub-btn if-center"
                                    title="Плюс 5 мс"
                                    @click="changeStep(idx, 5)"
                                >
                                    +5
                                </AppButton>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="lastTriggered" class="result-card">
                    <div class="f faic fjcsb flex-wrap g6">
                        <div>
                            <span class="result-hint">РЕЗУЛЬТАТ:</span>
                            <strong class="result-val">{{ lastTriggered.name }}</strong>
                        </div>
                        <span class="result-time">{{ lastTriggered.time }}</span>
                    </div>
                    <div class="code-box">
                        <code>{{ lastSentCode }}</code>
                    </div>
                </div>
            </main>

            <section class="card muffling-card">
                <div class="anim-header">
                    <h2 class="anim-title">
                        🔇 Приглушение 1мс: Задавленный моторчик vs Акустический щелчок
                    </h2>
                    <p class="anim-subtitle">
                        Два реальных способа сделать отклик мягче минимального 1мс импульса мотора
                    </p>
                </div>

                <div class="muffle-block">
                    <div class="f faic fjcsb flex-wrap g6 muffle-block-header">
                        <strong class="muffle-block-title"
                            >⚡ Вариант 1: Задавленный моторчик (Встречный фазовый удар)</strong
                        >
                        <span class="muffle-tag">navigator.vibrate</span>
                    </div>
                    <p class="muffle-desc">
                        Второй микро-импульс 1мс бьёт маховик навстречу через N мс, приглушая разгон
                        до появления дребезга:
                    </p>
                    <div class="muffle-btn-grid">
                        <AppButton
                            type="button"
                            class="choke-btn choke-raw f fdc faic g6"
                            @click="playChokedMotor(0)"
                        >
                            <strong>[1]</strong>
                            <small>Сырой 1мс (без глушения)</small>
                        </AppButton>
                        <AppButton
                            type="button"
                            class="choke-btn f fdc faic g6"
                            @click="playChokedMotor(5)"
                        >
                            <strong>[1, 5, 1]</strong>
                            <small>Глушение 5мс (быстрое)</small>
                        </AppButton>
                        <AppButton
                            type="button"
                            class="choke-btn highlight f fdc faic g6"
                            @click="playChokedMotor(8)"
                        >
                            <strong>[1, 8, 1]</strong>
                            <small>Глушение 8мс (оптимально)</small>
                        </AppButton>
                        <AppButton
                            type="button"
                            class="choke-btn f fdc faic g6"
                            @click="playChokedMotor(12)"
                        >
                            <strong>[1, 12, 1]</strong>
                            <small>Глушение 12мс</small>
                        </AppButton>
                        <AppButton
                            type="button"
                            class="choke-btn f fdc faic g6"
                            @click="playChokedMotor(16)"
                        >
                            <strong>[1, 16, 1]</strong>
                            <small>Противофаза 16мс</small>
                        </AppButton>
                    </div>
                </div>

                <div class="muffle-block audio-muffle-block">
                    <div class="f faic fjcsb flex-wrap g6 muffle-block-header">
                        <strong class="muffle-block-title"
                            >🔊 Вариант 2: Акустико-механический щелчок (Web Audio)</strong
                        >
                        <span class="muffle-tag audio-tag">Плавная сила: 1% — 20%</span>
                    </div>
                    <p class="muffle-desc">
                        Магнит нижнего динамика толкает корпус телефона низкочастотным импульсом (75
                        Гц). Звук почти неслышен, а в руку отдаёт бархатный щелчок шторки:
                    </p>

                    <div class="audio-controls-row f faic fjcsb flex-wrap g8">
                        <div class="f faic g8 flex-1">
                            <span class="audio-slider-label"
                                >Сила: <b>{{ Math.round(audioPower * 100) }}%</b></span
                            >
                            <AppSlider
                                id="vibration-audio-power-range"
                                name="vibration_audio_power"
                                min="0.01"
                                max="0.20"
                                step="0.01"
                                v-model.number="audioPower"
                                class="audio-range"
                                aria-label="Сила звука"
                                @input="playAudioClick()"
                            />
                        </div>
                        <AppButton type="button" class="audio-test-btn" @click="playAudioClick()">
                            🔊 Проверить щелчок
                        </AppButton>
                    </div>

                    <div class="audio-presets f faic flex-wrap g6">
                        <AppButton
                            type="button"
                            class="audio-preset-chip"
                            @click="playAudioClick(0.01)"
                        >
                            1% (Шепот)
                        </AppButton>
                        <AppButton
                            type="button"
                            class="audio-preset-chip active-preset"
                            @click="playAudioClick(0.03)"
                        >
                            3% (Шторка Android)
                        </AppButton>
                        <AppButton
                            type="button"
                            class="audio-preset-chip"
                            @click="playAudioClick(0.06)"
                        >
                            6% (Мягкий клик)
                        </AppButton>
                        <AppButton
                            type="button"
                            class="audio-preset-chip"
                            @click="playAudioClick(0.12)"
                        >
                            12% (Плотный клик)
                        </AppButton>
                    </div>
                </div>
            </section>

            <section class="card animations-card">
                <div class="anim-header">
                    <h2 class="anim-title">🎬 Готовые тактильные анимации</h2>
                    <p class="anim-subtitle">
                        Нажмите «Тест» для проверки или «Загрузить в конструктор» для редактирования
                        шагов
                    </p>
                </div>

                <div class="anim-grid">
                    <div v-for="anim in hapticAnimations" :key="anim.id" class="anim-item f fdc g6">
                        <div class="f faic fjcsb g6">
                            <strong class="anim-item-name">{{ anim.name }}</strong>
                        </div>
                        <p class="anim-item-desc">{{ anim.desc }}</p>
                        <code class="anim-item-code">[{{ anim.pattern.join(', ') }}]</code>

                        <div class="anim-btn-row f faic g6">
                            <AppButton
                                type="button"
                                class="anim-action-btn btn-play"
                                @click="playPreset(anim)"
                            >
                                ▶ Тест
                            </AppButton>
                            <AppButton
                                type="button"
                                class="anim-action-btn btn-load"
                                title="Открыть этот паттерн в конструкторе выше"
                                @click="loadIntoBuilder(anim)"
                            >
                                ✏️ Загрузить в конструктор
                            </AppButton>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
<style scoped>
.haptic-lab-container {
    max-width: 680px;
    margin: 0 auto;
    padding: var(--padding-12) var(--padding-12) var(--padding-60);
    font-family: var(--kiberone-font-family);
    color: var(--text-primary);
    box-sizing: border-box;
}

.scrollbar {
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
}

.card {
    background: var(--surface-primary);
    border-radius: var(--ui-radius);
    box-shadow:
        inset 0 0 0 1px var(--shadow-soft),
        0 4px 20px var(--shadow-soft);
}

.status-bar {
    padding: var(--padding-12) var(--padding-12);
    margin-bottom: 12px;
    font-size: 13px;
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.status-dot {
    width: 8px;
    height: 8px;
    border-radius: 100%;
    background: var(--status-success);
    box-shadow: 0 0 6px var(--status-success);
}

.badge-brand {
    background: var(--surface-subtle);
    color: var(--interactive-color);
    font-size: 11px;
    font-weight: 700;
    padding: var(--padding-6) var(--padding-6);
    border-radius: var(--ui-radius);
}

.status-meta {
    font-size: 12px;
    color: var(--text-secondary);
}

.main-station-card {
    padding: var(--padding-12) var(--padding-12);
    box-shadow:
        inset 0 0 0 2px var(--main-color),
        0 8px 30px var(--main-color-mutted-1);
}

.station-header {
    padding-bottom: var(--padding-12);
    margin-bottom: 14px;
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.station-title {
    font-size: 20px;
    font-weight: 800;
    margin: 0;
    color: var(--interactive-color);
    letter-spacing: -0.01em;
}

.station-subtitle {
    font-size: 12px;
    color: var(--text-secondary);
    margin: 3px 0 0;
}

.live-badge {
    background: var(--main-color-mutted-1);
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    font-size: 12px;
    color: var(--interactive-color);
    align-items: center;
    gap: var(--gap-6);
    user-select: none;
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-3);
}

.mobile-test-btn {
    width: 100%;
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: linear-gradient(135deg, var(--main-color) 0%, var(--main-color) 100%);
    color: var(--text-on-accent);
    cursor: pointer;
    box-shadow: 0 6px 20px var(--main-color-mutted-4);
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: var(--gap-6);
    margin-bottom: 14px;
    transition:
        transform var(--motion-duration-instant) var(--motion-ease-standard),
        box-shadow var(--motion-duration-instant) var(--motion-ease-standard);
    user-select: none;
}

.mobile-test-btn:active {
    transform: scale(0.98);
    box-shadow: 0 2px 10px var(--main-color-mutted-3);
}

.btn-main-text {
    font-size: 17px;
    font-weight: 800;
    letter-spacing: 0.02em;
}

.btn-sub-text {
    font-size: 12px;
    font-weight: 500;
    opacity: 0.95;
    font-family: monospace;
}

.code-banner {
    background: var(--code-surface);
    border-radius: var(--ui-radius);
    padding: var(--padding-12) var(--padding-12);
    margin-bottom: 14px;
    color: var(--code-text);
}

.banner-badge {
    font-size: 11px;
    font-weight: 700;
    color: var(--text-secondary);
}

.banner-code {
    font-family: monospace;
    font-size: 13px;
    font-weight: 700;
    color: var(--code-accent);
    word-break: break-all;
}

.copy-btn {
    padding: var(--padding-6) var(--padding-12);
    font-size: 11px;
    font-weight: 600;
    background: var(--white-mutted-1);
    color: var(--text-on-accent);
    border-radius: var(--ui-radius);
    cursor: pointer;
    transition: background var(--motion-duration-quick) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--white-mutted-3);
}

.copy-btn:hover {
    background: var(--white-mutted-2);
}

.builder-actions {
    margin-bottom: 14px;
}

.act-btn {
    padding: var(--padding-6) var(--padding-12);
    font-size: 12px;
    font-weight: 700;
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--text-primary);
    cursor: pointer;
    transition: all var(--motion-duration-fast) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.act-btn:hover {
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--main-color);
}

.btn-add-pair {
    background: var(--surface-subtle);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--focus-ring-color);
}

.btn-add-pair:hover {
    background: var(--surface-hover);
}

.btn-reset {
    color: var(--text-secondary);
}

.steps-list {
    margin-bottom: 14px;
}

.step-card {
    border-radius: var(--ui-radius);
    padding: var(--padding-12) var(--padding-12);
    transition: transform var(--motion-duration-instant) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.step-impulse {
    background: var(--status-success-mutted-2);
    box-shadow: inset 0 0 0 1px var(--status-success-mutted-2);
}

.step-pause {
    background: var(--status-warning-mutted);
    box-shadow: inset 0 0 0 1px var(--status-warning-mutted);
}

.step-card-header {
    margin-bottom: 8px;
}

.step-num-circle {
    width: 18px;
    height: 18px;
    border-radius: 100%;
    background: var(--text-secondary);
    color: var(--text-on-accent);
    font-size: 10px;
    font-weight: 800;
    align-items: center;
    justify-content: center;
}

.step-impulse .step-num-circle {
    background: var(--status-success);
    color: var(--text-on-success);
}

.step-pause .step-num-circle {
    background: var(--status-warning);
    color: var(--text-on-warning);
}

.step-title {
    font-size: 13px;
    font-weight: 700;
}

.step-impulse .step-title {
    color: var(--status-success-text);
}

.step-pause .step-title {
    color: var(--status-warning-text);
}

.step-delete-btn {
    background: var(--transparent);
    color: var(--text-secondary);
    font-size: 14px;
    cursor: pointer;
    padding: var(--padding-6) var(--padding-6);
    border-radius: var(--ui-radius);
}

.step-delete-btn:hover {
    color: var(--status-danger-text);
    background: var(--status-danger-mutted-45);
}

.ctrl-btn {
    width: 38px;
    height: 38px;
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    font-size: 13px;
    font-weight: 800;
    color: var(--text-primary);
    cursor: pointer;
    align-items: center;
    justify-content: center;
    transition: all var(--motion-duration-instant) var(--motion-ease-standard);
    user-select: none;
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.ctrl-btn:active {
    transform: scale(0.92);
    background: var(--divider-color);
}

.ctrl-btn.main-btn {
    background: var(--surface-primary);
    font-size: 14px;
    box-shadow: inset 0 0 0 1px var(--text-secondary);
}

.ctrl-btn.sub-btn {
    background: var(--surface-subtle);
    color: var(--text-secondary);
    font-size: 11px;
}

.step-val-display {
    background: var(--surface-primary);
    border-radius: var(--ui-radius);
    padding: var(--padding-6) var(--padding-6);
    box-shadow: inset 0 0 0 2px var(--text-secondary);
}

.step-impulse .step-val-display {
    box-shadow: inset 0 0 0 1px var(--status-success);
}

.step-pause .step-val-display {
    box-shadow: inset 0 0 0 1px var(--status-warning);
}

.step-num-input {
    width: 55px;
    font-size: 16px;
    font-weight: 800;
    font-family: monospace;
    text-align: center;
    outline: none;
    color: var(--text-primary);
    background: var(--transparent);
}

.step-unit {
    font-size: 12px;
    font-weight: 700;
    color: var(--text-secondary);
}

.result-card {
    padding: var(--padding-12) var(--padding-12);
    background: var(--code-surface);
    border-radius: var(--ui-radius);
    color: var(--code-text);
}

.result-hint {
    font-size: 10px;
    color: var(--text-secondary);
    font-weight: 700;
    margin-right: 6px;
}

.result-val {
    font-size: 13px;
    color: var(--code-accent);
    font-family: monospace;
}

.result-time {
    font-size: 11px;
    color: var(--text-secondary);
}

.code-box {
    margin-top: 6px;
    font-family: monospace;
    font-size: 11px;
    color: var(--code-accent);
    word-break: break-all;
}

.animations-card {
    margin-top: 16px;
    padding: var(--padding-12);
}

.anim-header {
    margin-bottom: 14px;
}

.anim-title {
    font-size: 17px;
    font-weight: 800;
    margin: 0;
    color: var(--text-primary);
}

.anim-subtitle {
    font-size: 12px;
    color: var(--text-secondary);
    margin: 3px 0 0;
}

.anim-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: var(--gap-12);
}

.anim-item {
    background: var(--surface-subtle);
    border-radius: var(--ui-radius);
    padding: var(--padding-12);
    flex-direction: column;
    gap: var(--gap-6);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.anim-item-name {
    font-size: 14px;
    color: var(--text-primary);
}

.anim-item-desc {
    font-size: 11px;
    color: var(--text-secondary);
    margin: 0;
    line-height: 1.35;
}

.anim-item-code {
    font-size: 11px;
    color: var(--interactive-color);
    background: var(--main-color-mutted-1);
    padding: var(--padding-6) var(--padding-6);
    border-radius: var(--ui-radius);
    align-self: flex-start;
    font-family: monospace;
}

.anim-btn-row {
    margin-top: 4px;
}

.anim-action-btn {
    padding: var(--padding-6) var(--padding-12);
    font-size: 11px;
    font-weight: 700;
    border-radius: var(--ui-radius);
    cursor: pointer;
    transition: all var(--motion-duration-fast) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--transparent);
}

.btn-play {
    background: var(--main-color);
    color: var(--text-on-accent);
}

.btn-play:hover {
    background: var(--main-color);
}

.btn-load {
    background: var(--surface-subtle);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.btn-load:hover {
    background: var(--divider-color);
    box-shadow: inset 0 0 0 1px var(--text-secondary);
}

.muffling-card {
    margin-top: 16px;
    padding: var(--padding-12);
    box-shadow:
        inset 0 0 0 2px var(--main-color),
        0 6px 24px var(--main-color-mutted-1);
}

.muffle-block {
    background: var(--surface-subtle);
    border-radius: var(--ui-radius);
    padding: var(--padding-12);
    margin-bottom: 12px;
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-7);
}

.audio-muffle-block {
    background: var(--status-success-mutted-2);
    margin-bottom: 0;
    box-shadow: inset 0 0 0 1px var(--status-success);
}

.muffle-block-header {
    margin-bottom: 6px;
}

.muffle-block-title {
    font-size: 13px;
    color: var(--text-primary);
}

.muffle-tag {
    font-size: 10px;
    font-weight: 700;
    font-family: monospace;
    padding: var(--padding-6) var(--padding-6);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--interactive-color);
}

.audio-tag {
    background: var(--status-success-mutted-2);
    color: var(--status-success-text);
}

.muffle-desc {
    font-size: 11px;
    color: var(--text-secondary);
    margin: 0 0 10px;
    line-height: 1.35;
}

.muffle-btn-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
    gap: var(--gap-6);
}

.choke-btn {
    padding: var(--padding-12) var(--padding-6);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    cursor: pointer;
    text-align: center;
    flex-direction: column;
    align-items: center;
    gap: var(--gap-6);
    transition: all var(--motion-duration-fast) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--focus-ring-color);
}

.choke-btn strong {
    font-size: 13px;
    color: var(--interactive-color);
    font-family: monospace;
}

.choke-btn small {
    font-size: 10px;
    color: var(--text-secondary);
}

.choke-btn:hover {
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--main-color);
}

.choke-btn:active {
    transform: scale(0.95);
}

.choke-btn.highlight {
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--main-color);
}

.choke-btn.choke-raw {
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--divider-color);
}

.choke-btn.choke-raw strong {
    color: var(--text-secondary);
}

.audio-controls-row {
    margin-bottom: 10px;
}

.audio-slider-label {
    font-size: 12px;
    font-weight: 700;
    color: var(--status-success-text);
    min-width: 70px;
}

.audio-range {
    width: 100%;
    height: 10px;
    accent-color: var(--status-success);
    cursor: pointer;
}

.audio-test-btn {
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--status-success);
    color: var(--text-on-success);
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    box-shadow: 0 2px 8px var(--status-success-mutted-2);
    transition: all var(--motion-duration-fast) var(--motion-ease-standard);
}

.audio-test-btn:active {
    transform: scale(0.96);
}

.audio-presets {
    gap: var(--gap-6);
}

.audio-preset-chip {
    padding: var(--padding-6) var(--padding-12);
    font-size: 11px;
    font-weight: 700;
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--status-success-text);
    cursor: pointer;
    transition: all var(--motion-duration-instant) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--status-success-mutted-2);
}

.audio-preset-chip:hover {
    background: var(--status-success-mutted-2);
}

.audio-preset-chip:active,
.audio-preset-chip.active-preset {
    background: var(--status-success);
    color: var(--text-on-success);
    box-shadow: inset 0 0 0 1px var(--status-success);
}
</style>
