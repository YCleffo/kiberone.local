<script setup>
import { computed, ref } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'
import {
    useChatGlobalAudioStore,
    EQ_BAND_MAX_DB,
    EQ_BAND_MIN_DB,
    EQ_PREAMP_MAX_DB,
    EQ_PREAMP_MIN_DB,
    EQ_NORMALIZATION_TARGET_MAX_DEFAULT,
    EQ_NORMALIZATION_TARGET_MIN_DEFAULT
} from '@/features/chat/stores/chatGlobalAudioStore.js'

const playerStore = useChatGlobalAudioStore()

const MUSICAL_PITCH_PRESETS = Object.freeze([
    { id: 'unison', label: 'Унисон 0', semitone: 0 },
    { id: 'minor-third', label: 'Минор +3', semitone: 3 },
    { id: 'major-third', label: 'Мажор +4', semitone: 4 },
    { id: 'perfect-fifth', label: 'Квинта +7', semitone: 7 },
    { id: 'octave-up', label: 'Октава +12', semitone: 12 },
    { id: 'octave-down', label: 'Октава -12', semitone: -12 }
])

const REVERB_PRESETS = Object.freeze([
    { id: 'room', label: 'Комната', decay: 0.8, preDelay: 10 },
    { id: 'hall', label: 'Зал', decay: 2.2, preDelay: 25 },
    { id: 'church', label: 'Церковь', decay: 4.5, preDelay: 40 },
    { id: 'cathedral', label: 'Собор', decay: 7, preDelay: 60 },
    { id: 'tunnel', label: 'Туннель', decay: 3.5, preDelay: 15 }
])

const formatDb = (value, alwaysSign = false) => {
    const numeric = Number(value || 0)
    const rounded = Number.isFinite(numeric) ? Math.round(numeric * 100) / 100 : 0
    const abs = Math.abs(rounded).toFixed(2).replace('.', ',')
    if (rounded === 0) return '0,00'
    if (rounded > 0) return alwaysSign ? `+${abs}` : abs
    return `-${abs}`
}

const asNumber = (value, fallback = 0) => {
    const numeric = Number(value)
    return Number.isFinite(numeric) ? numeric : fallback
}

const playbackRateLabel = computed(
    () =>
        `${Number(playerStore.playbackRate || 1)
            .toFixed(2)
            .replace('.', ',')}x`
)
const playbackPitchLabel = computed(() => {
    const value = Number(playerStore.pitchSemitone || 0)
    const sign = value >= 0 ? '+' : '-'
    return `${sign}${Math.abs(value).toFixed(1).replace('.', ',')} st`
})
const playbackEffectiveRateLabel = computed(() => {
    const rate = Number(playerStore.playbackRate || 1)
    const pitch = Number(playerStore.pitchSemitone || 0)
    const factor = Math.pow(2, pitch / 12)
    return `${Math.max(0.25, Math.min(4, rate * factor))
        .toFixed(2)
        .replace('.', ',')}x`
})
const reverbDryWetLabel = computed(
    () => `${Math.round(Number(playerStore.reverbDryWet || 0) * 100)}%`
)
const reverbDecayLabel = computed(
    () =>
        `${Number(playerStore.reverbDecay || 2)
            .toFixed(1)
            .replace('.', ',')} с`
)
const reverbPreDelayLabel = computed(
    () => `${Math.round(Number(playerStore.reverbPreDelay || 20))} мс`
)

const eqPresetIdModel = computed({
    get: () => playerStore.eqSelectedPresetId || '',
    set: (value) => playerStore.applyEqPresetById(value)
})

const eqDropdownOpen = ref(false)
const presetNameDropdownOpen = ref(false)
const presetNameValue = ref('')
const presetNamePlaceholder = ref('Название пресета')

const eqPresetLabel = computed(() => {
    const options = playerStore.eqPresetOptions
    const found = options.find((p) => p.value === eqPresetIdModel.value)
    return found ? found.label : 'Выберите пресет'
})

const selectPreset = (value) => {
    eqPresetIdModel.value = value
    eqDropdownOpen.value = false
}

const openPresetNameDropdown = (placeholder) => {
    presetNamePlaceholder.value = placeholder
    presetNameValue.value = ''
    presetNameDropdownOpen.value = true
}

const closePresetNameDropdown = () => {
    presetNameDropdownOpen.value = false
    presetNameValue.value = ''
}

const submitPresetName = () => {
    const name = presetNameValue.value.trim()
    if (!name) return
    playerStore.addEqPreset(name)
    closePresetNameDropdown()
}

const activePitchPresetId = computed(() => {
    const pitch = Number(playerStore.pitchSemitone || 0)
    const found = MUSICAL_PITCH_PRESETS.find(
        (item) => Math.abs(Number(item.semitone || 0) - pitch) <= 0.001
    )
    return found?.id || ''
})

const applyPitchPreset = (semitone) => {
    playerStore.setPitchSemitone(asNumber(semitone, 0))
}

const resetPlaybackTransform = () => {
    playerStore.setPlaybackRate(1)
    playerStore.setPitchSemitone(0)
}

const onAddPreset = () => {
    openPresetNameDropdown('Название нового пресета')
}

const onSavePreset = () => {
    const selected = String(playerStore.eqSelectedPresetId || '')
    const isCustom = playerStore.eqCustomPresets.some((item) => item.id === selected)
    if (!isCustom) {
        openPresetNameDropdown('Название пресета')
        return
    }
    playerStore.saveCurrentToSelectedPreset()
}

const onDeleteSelectedPreset = () => {
    const selected = String(playerStore.eqSelectedPresetId || '')
    if (!selected) return
    const isCustom = playerStore.eqCustomPresets.some((item) => item.id === selected)
    if (!isCustom) return
    playerStore.deleteEqPreset(selected)
}

const resetBand = (index) => playerStore.setEqBand(index, 0)
const stepBand = (index, dir) => {
    const current = Number(playerStore.eqBandGains[index] || 0)
    playerStore.setEqBand(index, current + (dir >= 0 ? 0.1 : -0.1))
}

const stepPreamp = (dir) => {
    playerStore.setEqPreamp(Number(playerStore.eqPreampDb || 0) + (dir >= 0 ? 0.1 : -0.1))
}

const stepPlaybackRate = (dir) => {
    playerStore.setPlaybackRate(Number(playerStore.playbackRate || 1) + (dir >= 0 ? 0.02 : -0.02))
}

const stepPitch = (dir) => {
    playerStore.setPitchSemitone(Number(playerStore.pitchSemitone || 0) + (dir >= 0 ? 0.2 : -0.2))
}

const stepReverbDryWet = (dir) => {
    playerStore.setReverbDryWet(Number(playerStore.reverbDryWet || 0) + (dir >= 0 ? 0.02 : -0.02))
}

const stepReverbDecay = (dir) => {
    playerStore.setReverbDecay(Number(playerStore.reverbDecay || 2) + (dir >= 0 ? 0.2 : -0.2))
}

const stepReverbPreDelay = (dir) => {
    playerStore.setReverbPreDelay(Number(playerStore.reverbPreDelay || 20) + (dir >= 0 ? 2 : -2))
}

const applyReverbPreset = (preset) => {
    playerStore.setReverbDecay(preset.decay)
    playerStore.setReverbPreDelay(preset.preDelay)
    if (playerStore.reverbMode === 'simple') playerStore.setReverbMode('advanced')
    if (!playerStore.reverbEnabled) playerStore.setReverbEnabled(true)
}

const resetReverb = () => {
    playerStore.setReverbEnabled(false)
    playerStore.setReverbDryWet(0.15)
    playerStore.setReverbDecay(2)
    playerStore.setReverbPreDelay(20)
    playerStore.setReverbMode('simple')
}
</script>

<template>
    <section class="global-eq-panel scrollbar">
        <header class="global-eq-head">
            <strong>Эквалайзер</strong>
            <AppButton
                type="button"
                class="audio-eq-icon-btn f faic fjcc pointer"
                title="Сбросить эквалайзер"
                @click="playerStore.resetEqualizer()"
            >
                <AppIcon name="refresh" size="16" />
            </AppButton>
        </header>

        <div class="global-eq-presets-row">
            <AppDropdown
                v-model="eqDropdownOpen"
                :absolute="true"
                class="global-eq-dropdown"
                menu-class="global-eq-dropdown-menu"
            >
                <template #header="{ isOpen }">
                    <AppButton type="button" class="global-eq-select pointer f faic fjcsb g6">
                        <span class="text-ellipsis">{{ eqPresetLabel }}</span>
                        <AppIcon
                            name="arrow-down"
                            size="16"
                            class="global-eq-select-icon f-sh"
                            :style="{ transform: isOpen ? 'scaleY(-1)' : 'none' }"
                        />
                    </AppButton>
                </template>
                <div class="global-eq-dropdown-list f fdc g6">
                    <div
                        class="global-eq-preset-option pointer"
                        :class="{ 'is-active': eqPresetIdModel === '' }"
                        @click="selectPreset('')"
                    >
                        Выберите пресет
                    </div>
                    <div
                        v-for="preset in playerStore.eqPresetOptions"
                        :key="`preset:${preset.value}`"
                        class="global-eq-preset-option pointer"
                        :class="{ 'is-active': eqPresetIdModel === preset.value }"
                        @click="selectPreset(preset.value)"
                    >
                        {{ preset.label }}
                    </div>
                </div>
            </AppDropdown>
            <AppButton
                type="button"
                class="audio-eq-icon-btn f faic fjcc pointer"
                :disabled="playerStore.isSavingSettings"
                title="Сохранить пресет"
                @click.stop="onSavePreset"
            >
                <AppIcon name="check" size="16" />
            </AppButton>
            <AppButton
                type="button"
                class="audio-eq-icon-btn f faic fjcc pointer"
                :disabled="playerStore.isSavingSettings"
                title="Добавить пресет"
                @click.stop="onAddPreset"
            >
                <AppIcon name="chat-add" size="16" />
            </AppButton>
            <AppButton
                type="button"
                class="audio-eq-icon-btn f faic fjcc pointer"
                :disabled="playerStore.isSavingSettings"
                title="Удалить выбранный пресет"
                @click="onDeleteSelectedPreset"
            >
                <AppIcon name="trash" size="16" />
            </AppButton>
            <AppDropdown
                v-model="presetNameDropdownOpen"
                :absolute="true"
                class="global-eq-name-dropdown"
                menu-class="global-eq-dropdown-menu global-eq-name-dropdown-menu"
            >
                <template #header="{ isOpen }">
                    <AppButton
                        type="button"
                        class="audio-eq-icon-btn f faic fjcc pointer"
                        :class="{ 'is-active': isOpen }"
                        title="Название пресета"
                    >
                        <AppIcon name="edit" size="16" />
                    </AppButton>
                </template>
                <form class="global-eq-name-form f fdc g6" @submit.prevent="submitPresetName">
                    <input
                        id="global-eq-preset-name"
                        v-model.trim="presetNameValue"
                        name="global_eq_preset_name"
                        type="text"
                        class="input h-44 w-100"
                        maxlength="80"
                        autocomplete="off"
                        :placeholder="presetNamePlaceholder"
                    />
                    <div class="f g6">
                        <AppButton
                            type="button"
                            variant="danger"
                            size="sm"
                            class="h-44 w-100"
                            @click.stop="closePresetNameDropdown"
                        >
                            Отмена
                        </AppButton>
                        <AppButton type="submit" variant="primary" size="sm" class="h-44 w-100">
                            Сохранить
                        </AppButton>
                    </div>
                </form>
            </AppDropdown>
        </div>

        <section class="global-eq-musician-panel">
            <header class="global-eq-musician-head">
                <strong>Темп и тональность</strong>
                <AppButton
                    type="button"
                    class="audio-eq-icon-btn f faic fjcc pointer"
                    title="Сбросить темп и тональность"
                    @click="resetPlaybackTransform"
                >
                    <AppIcon name="refresh" size="16" />
                </AppButton>
            </header>

            <div class="global-eq-musician-bands">
                <label class="global-eq-musician-band">
                    <div class="global-eq-musician-band-head">
                        <span class="global-eq-musician-title">Скорость</span>
                        <span class="global-eq-musician-value">{{ playbackRateLabel }}</span>
                    </div>
                    <div class="global-eq-musician-slider-row">
                        <span class="global-eq-musician-limit">0,50x</span>
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            @click="stepPlaybackRate(-1)"
                        >
                            -
                        </AppButton>
                        <input
                            id="global-eq-playback-rate"
                            name="global_eq_playback_rate"
                            class="global-eq-musician-slider"
                            type="range"
                            min="0.5"
                            max="2"
                            step="0.01"
                            aria-label="Скорость воспроизведения"
                            :value="playerStore.playbackRate"
                            @input="playerStore.setPlaybackRate(asNumber($event.target.value, 1))"
                        />
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            @click="stepPlaybackRate(1)"
                        >
                            +
                        </AppButton>
                        <span class="global-eq-musician-limit">2,00x</span>
                    </div>
                </label>

                <label class="global-eq-musician-band">
                    <div class="global-eq-musician-band-head">
                        <span class="global-eq-musician-title">Тональность</span>
                        <span class="global-eq-musician-value">{{ playbackPitchLabel }}</span>
                    </div>
                    <div class="global-eq-musician-slider-row">
                        <span class="global-eq-musician-limit">-12 st</span>
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            @click="stepPitch(-1)"
                        >
                            -
                        </AppButton>
                        <input
                            id="global-eq-pitch"
                            name="global_eq_pitch"
                            class="global-eq-musician-slider"
                            type="range"
                            min="-12"
                            max="12"
                            step="0.1"
                            aria-label="Тональность"
                            :value="playerStore.pitchSemitone"
                            @input="playerStore.setPitchSemitone(asNumber($event.target.value, 0))"
                        />
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            @click="stepPitch(1)"
                        >
                            +
                        </AppButton>
                        <span class="global-eq-musician-limit">+12 st</span>
                    </div>
                </label>
            </div>

            <div class="global-eq-musician-presets f fw g6">
                <AppButton
                    v-for="preset in MUSICAL_PITCH_PRESETS"
                    :key="`pitch:${preset.id}`"
                    type="button"
                    class="pointer"
                    size="sm"
                    :variant="activePitchPresetId === preset.id ? 'danger' : 'primary'"
                    @click="applyPitchPreset(preset.semitone)"
                >
                    {{ preset.label }}
                </AppButton>
            </div>

            <p class="global-eq-meta-row">
                Итоговая скорость движка: <strong>{{ playbackEffectiveRateLabel }}</strong>
            </p>
        </section>

        <section class="global-eq-musician-panel">
            <header class="global-eq-musician-head">
                <strong>Реверберация</strong>
                <div class="global-eq-musician-head-actions">
                    <div class="global-eq-musician-presets f fw g6">
                        <AppButton
                            type="button"
                            size="sm"
                            class="pointer"
                            :variant="playerStore.reverbMode === 'simple' ? 'danger' : 'primary'"
                            @click="playerStore.setReverbMode('simple')"
                        >
                            Обычный
                        </AppButton>
                        <AppButton
                            type="button"
                            size="sm"
                            class="pointer"
                            :variant="playerStore.reverbMode === 'advanced' ? 'danger' : 'primary'"
                            @click="playerStore.setReverbMode('advanced')"
                        >
                            Продвинутый
                        </AppButton>
                    </div>
                    <AppButton
                        type="button"
                        class="audio-eq-icon-btn f faic fjcc pointer"
                        title="Сбросить реверберацию"
                        @click="resetReverb"
                    >
                        <AppIcon name="refresh" size="16" />
                    </AppButton>
                </div>
            </header>

            <div class="global-eq-check">
                <AppCheckbox
                    id="global-eq-reverb-enabled"
                    :model-value="playerStore.reverbEnabled"
                    stroke-color="var(--main-color)"
                    @update:model-value="playerStore.setReverbEnabled($event)"
                />
                <span>Включить реверберацию</span>
            </div>

            <div class="global-eq-musician-bands">
                <label class="global-eq-musician-band">
                    <div class="global-eq-musician-band-head">
                        <span class="global-eq-musician-title">
                            {{ playerStore.reverbMode === 'simple' ? 'Микс' : 'Сухой | Мокрый' }}
                        </span>
                        <span class="global-eq-musician-value">{{ reverbDryWetLabel }}</span>
                    </div>
                    <div class="global-eq-musician-slider-row">
                        <span class="global-eq-musician-limit">0%</span>
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            :disabled="!playerStore.reverbEnabled"
                            @click="stepReverbDryWet(-1)"
                        >
                            -
                        </AppButton>
                        <input
                            id="global-eq-reverb-dry-wet"
                            name="global_eq_reverb_dry_wet"
                            class="global-eq-musician-slider"
                            type="range"
                            min="0"
                            max="1"
                            step="0.01"
                            aria-label="Микс реверберации"
                            :disabled="!playerStore.reverbEnabled"
                            :value="playerStore.reverbDryWet"
                            @input="
                                playerStore.setReverbDryWet(asNumber($event.target.value, 0.15))
                            "
                        />
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            :disabled="!playerStore.reverbEnabled"
                            @click="stepReverbDryWet(1)"
                        >
                            +
                        </AppButton>
                        <span class="global-eq-musician-limit">100%</span>
                    </div>
                </label>

                <label v-if="playerStore.reverbMode === 'advanced'" class="global-eq-musician-band">
                    <div class="global-eq-musician-band-head">
                        <span class="global-eq-musician-title">Затухание</span>
                        <span class="global-eq-musician-value">{{ reverbDecayLabel }}</span>
                    </div>
                    <div class="global-eq-musician-slider-row">
                        <span class="global-eq-musician-limit">0,1 с</span>
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            :disabled="!playerStore.reverbEnabled"
                            @click="stepReverbDecay(-1)"
                        >
                            -
                        </AppButton>
                        <input
                            id="global-eq-reverb-decay"
                            name="global_eq_reverb_decay"
                            class="global-eq-musician-slider"
                            type="range"
                            min="0.1"
                            max="10"
                            step="0.1"
                            aria-label="Затухание реверберации"
                            :disabled="!playerStore.reverbEnabled"
                            :value="playerStore.reverbDecay"
                            @input="playerStore.setReverbDecay(asNumber($event.target.value, 2))"
                        />
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            :disabled="!playerStore.reverbEnabled"
                            @click="stepReverbDecay(1)"
                        >
                            +
                        </AppButton>
                        <span class="global-eq-musician-limit">10,0 с</span>
                    </div>
                </label>

                <label v-if="playerStore.reverbMode === 'advanced'" class="global-eq-musician-band">
                    <div class="global-eq-musician-band-head">
                        <span class="global-eq-musician-title">Преддилей</span>
                        <span class="global-eq-musician-value">{{ reverbPreDelayLabel }}</span>
                    </div>
                    <div class="global-eq-musician-slider-row">
                        <span class="global-eq-musician-limit">0 мс</span>
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            :disabled="!playerStore.reverbEnabled"
                            @click="stepReverbPreDelay(-1)"
                        >
                            -
                        </AppButton>
                        <input
                            id="global-eq-reverb-pre-delay"
                            name="global_eq_reverb_pre_delay"
                            class="global-eq-musician-slider"
                            type="range"
                            min="0"
                            max="100"
                            step="1"
                            aria-label="Преддилей реверберации"
                            :disabled="!playerStore.reverbEnabled"
                            :value="playerStore.reverbPreDelay"
                            @input="
                                playerStore.setReverbPreDelay(asNumber($event.target.value, 20))
                            "
                        />
                        <AppButton
                            type="button"
                            class="global-eq-musician-step-btn pointer"
                            :disabled="!playerStore.reverbEnabled"
                            @click="stepReverbPreDelay(1)"
                        >
                            +
                        </AppButton>
                        <span class="global-eq-musician-limit">100 мс</span>
                    </div>
                </label>
            </div>

            <div class="global-eq-musician-presets f fw g6">
                <AppButton
                    v-for="preset in REVERB_PRESETS"
                    :key="`reverb:${preset.id}`"
                    type="button"
                    class="pointer"
                    size="sm"
                    :variant="
                        playerStore.reverbEnabled &&
                        playerStore.reverbDecay === preset.decay &&
                        playerStore.reverbPreDelay === preset.preDelay
                            ? 'danger'
                            : 'primary'
                    "
                    @click="applyReverbPreset(preset)"
                >
                    {{ preset.label }}
                </AppButton>
            </div>
        </section>

        <div class="global-eq-preamp-row">
            <span>Преамп</span>
            <AppButton
                type="button"
                class="global-eq-musician-step-btn pointer"
                @click="stepPreamp(-1)"
            >
                -
            </AppButton>
            <input
                id="global-eq-preamp"
                name="global_eq_preamp"
                class="global-eq-preamp-slider"
                type="range"
                :min="EQ_PREAMP_MIN_DB"
                :max="EQ_PREAMP_MAX_DB"
                step="0.1"
                :value="playerStore.eqPreampDb"
                aria-label="Преамп эквалайзера"
                @input="playerStore.setEqPreamp(asNumber($event.target.value, 0))"
            />
            <AppButton
                type="button"
                class="global-eq-musician-step-btn pointer"
                @click="stepPreamp(1)"
            >
                +
            </AppButton>
            <strong>{{ formatDb(playerStore.eqPreampDb, true) }} дБ</strong>
        </div>

        <div
            class="global-eq-bands f-sh g12 scrollbar"
            :style="{ '--global-eq-band-count': playerStore.equalizerBands.length }"
        >
            <div
                v-for="band in playerStore.equalizerBands"
                :key="`global-eq:${band.frequency}`"
                class="global-eq-band"
                :class="{ 'is-disabled': !playerStore.eqBandsEnabled }"
                @contextmenu.prevent.stop="resetBand(band.index)"
            >
                <div class="global-eq-band-header">
                    <span class="global-eq-band-value">{{
                        formatDb(playerStore.eqBandGains[band.index], true)
                    }}</span>
                </div>
                <AppButton
                    type="button"
                    class="global-eq-band-step-btn pointer"
                    :disabled="!playerStore.eqBandsEnabled"
                    @click.stop="stepBand(band.index, 1)"
                >
                    +
                </AppButton>
                <div class="global-eq-band-slider-wrap">
                    <input
                        :id="`global-eq-band-${band.index}`"
                        :name="`global_eq_band_${band.index}`"
                        class="global-eq-band-slider"
                        type="range"
                        orient="vertical"
                        :min="EQ_BAND_MIN_DB"
                        :max="EQ_BAND_MAX_DB"
                        step="0.1"
                        :disabled="!playerStore.eqBandsEnabled"
                        :aria-label="`Полоса эквалайзера ${band.label}`"
                        :value="playerStore.eqBandGains[band.index]"
                        @input="playerStore.setEqBand(band.index, asNumber($event.target.value, 0))"
                    />
                </div>
                <AppButton
                    type="button"
                    class="global-eq-band-step-btn pointer"
                    :disabled="!playerStore.eqBandsEnabled"
                    @click.stop="stepBand(band.index, -1)"
                >
                    -
                </AppButton>
                <span class="global-eq-band-label">{{ band.label }}</span>
            </div>
        </div>

        <div class="global-eq-normalization">
            <div class="global-eq-processing-toggles">
                <div class="global-eq-check">
                    <AppCheckbox
                        id="global-eq-enabled"
                        :model-value="playerStore.eqEnabled"
                        stroke-color="var(--main-color)"
                        @update:model-value="playerStore.setEqEnabled($event)"
                    />
                    <span>Эквалайзер (вся обработка)</span>
                </div>
                <div class="global-eq-check" :class="{ 'is-disabled': !playerStore.eqEnabled }">
                    <AppCheckbox
                        id="global-eq-bands-enabled"
                        :model-value="playerStore.eqBandsEnabled"
                        stroke-color="var(--main-color)"
                        @update:model-value="
                            playerStore.eqEnabled && playerStore.setEqBandsEnabled($event)
                        "
                    />
                    <span>Полосы эквалайзера</span>
                </div>
                <div class="global-eq-check" :class="{ 'is-disabled': !playerStore.eqEnabled }">
                    <AppCheckbox
                        id="global-eq-dynamics-enabled"
                        :model-value="playerStore.eqDynamicsEnabled"
                        stroke-color="var(--main-color)"
                        @update:model-value="
                            playerStore.eqEnabled && playerStore.setEqDynamicsEnabled($event)
                        "
                    />
                    <span>Динамика и антиклиппинг</span>
                </div>
                <div class="global-eq-check" :class="{ 'is-disabled': !playerStore.eqEnabled }">
                    <AppCheckbox
                        id="global-eq-normalize-enabled"
                        :model-value="playerStore.eqNormalizeEnabled"
                        stroke-color="var(--main-color)"
                        @update:model-value="
                            playerStore.eqEnabled && playerStore.setEqNormalizeEnabled($event)
                        "
                    />
                    <span>Нормализация по амплитуде</span>
                </div>
            </div>

            <p class="global-eq-meta-row">
                Текущее значение:
                <strong
                    >{{ formatDb(playerStore.eqCurrentCompensationDb, true) }} дБ / x{{
                        playerStore.eqNormalizationMultiplier.toFixed(2).replace('.', ',')
                    }}</strong
                >
            </p>
            <p class="global-eq-meta-row">
                Антиклиппинг предусиления:
                <strong>{{ formatDb(playerStore.eqSafetyCompensationDb, true) }} дБ</strong>
            </p>
            <p class="global-eq-meta-row">
                Целевой уровень громкости:
                <strong>{{ formatDb(playerStore.eqTargetLoudnessDb, true) }} дБ</strong>
            </p>

            <div class="global-eq-target-row">
                <div class="global-eq-target-head">
                    <span class="global-eq-target-title">Целевой диапазон нормализации</span>
                </div>
                <div class="global-eq-target-limits" aria-hidden="true">
                    <span>{{ formatDb(EQ_NORMALIZATION_TARGET_MIN_DEFAULT, true) }}</span>
                    <span>{{ formatDb(EQ_NORMALIZATION_TARGET_MAX_DEFAULT, true) }}</span>
                </div>
                <label class="global-eq-target-control">
                    <span>Мин</span>
                    <input
                        id="global-eq-normalization-min"
                        name="global_eq_normalization_min"
                        class="global-eq-preamp-slider"
                        type="range"
                        :min="EQ_NORMALIZATION_TARGET_MIN_DEFAULT"
                        :max="EQ_NORMALIZATION_TARGET_MAX_DEFAULT"
                        step="0.1"
                        aria-label="Минимум нормализации"
                        :value="playerStore.eqNormalizationTargetMinDb"
                        @input="
                            playerStore.setEqNormalizationTargetMin(
                                asNumber($event.target.value, EQ_NORMALIZATION_TARGET_MIN_DEFAULT)
                            )
                        "
                    />
                    <strong>{{ formatDb(playerStore.eqNormalizationTargetMinDb, true) }}</strong>
                </label>
                <label class="global-eq-target-control">
                    <span>Макс</span>
                    <input
                        id="global-eq-normalization-max"
                        name="global_eq_normalization_max"
                        class="global-eq-preamp-slider"
                        type="range"
                        :min="EQ_NORMALIZATION_TARGET_MIN_DEFAULT"
                        :max="EQ_NORMALIZATION_TARGET_MAX_DEFAULT"
                        step="0.1"
                        aria-label="Максимум нормализации"
                        :value="playerStore.eqNormalizationTargetMaxDb"
                        @input="
                            playerStore.setEqNormalizationTargetMax(
                                asNumber($event.target.value, EQ_NORMALIZATION_TARGET_MAX_DEFAULT)
                            )
                        "
                    />
                    <strong>{{ formatDb(playerStore.eqNormalizationTargetMaxDb, true) }}</strong>
                </label>
            </div>

            <p class="global-eq-meta-row">
                Текущая компрессия:
                <strong>
                    {{ formatDb(playerStore.eqRealtimeCompressionDb, true) }}
                    дБ/x
                    {{ playerStore.eqNormalizationMultiplier.toFixed(2).replace('.', ',') }}
                </strong>
            </p>
        </div>
    </section>
</template>
