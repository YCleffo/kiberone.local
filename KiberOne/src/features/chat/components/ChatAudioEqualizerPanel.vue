<script setup>
import { computed, ref } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppSwitch from '@/shared/ui/forms/choices/AppSwitch.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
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
// One single-row strip: all bands side by side, horizontal scroll when the panel is narrow.
const eqBandColumnCount = computed(() => Math.max(1, playerStore.equalizerBands.length))

const EQ_TABS = Object.freeze([
    { value: 'eq', label: 'Эквалайзер' },
    { value: 'tempo', label: 'Темп' },
    { value: 'reverb', label: 'Реверберация' },
    { value: 'processing', label: 'Обработка' }
])
const activeEqTab = ref('eq')
const eqMasterEnabled = computed({
    get: () => Boolean(playerStore.eqEnabled),
    set: (value) => {
        const enabled = Boolean(value)
        playerStore.setEqEnabled(enabled)
        playerStore.setReverbEnabled(enabled)
        if (enabled) {
            playerStore.setEqBandsEnabled(true)
            playerStore.setEqDynamicsEnabled(true)
            playerStore.setEqNormalizeEnabled(true)
        }
    }
})

const MUSICAL_PITCH_PRESETS = Object.freeze([
    { id: 'unison', label: 'Унисон 0', semitone: 0, icon: 'note' },
    { id: 'minor-third', label: 'Минор +3', semitone: 3, icon: 'pitch-minor' },
    { id: 'major-third', label: 'Мажор +4', semitone: 4, icon: 'pitch-major' },
    { id: 'perfect-fifth', label: 'Квинта +7', semitone: 7, icon: 'pitch-fifth' },
    { id: 'octave-up', label: 'Октава +12', semitone: 12, icon: 'pitch-up' },
    { id: 'octave-down', label: 'Октава -12', semitone: -12, icon: 'pitch-down' }
])

const REVERB_PRESETS = Object.freeze([
    { id: 'room', label: 'Комната', decay: 0.8, preDelay: 10, icon: 'reverb-room' },
    { id: 'hall', label: 'Зал', decay: 2.2, preDelay: 25, icon: 'reverb-hall' },
    { id: 'church', label: 'Церковь', decay: 4.5, preDelay: 40, icon: 'reverb-church' },
    { id: 'cathedral', label: 'Собор', decay: 7, preDelay: 60, icon: 'reverb-cathedral' },
    { id: 'tunnel', label: 'Туннель', decay: 3.5, preDelay: 15, icon: 'reverb-tunnel' }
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

const eqPresetIdModel = computed({
    get: () => playerStore.eqSelectedPresetId || '',
    set: (value) => playerStore.applyEqPresetById(value)
})

const presetNameDropdownOpen = ref(false)
const presetNameValue = ref('')
const presetNamePlaceholder = ref('Название пресета')

const eqPresetSelectOptions = computed(() => [
    { value: '', label: 'Выберите пресет' },
    ...(playerStore.eqPresetOptions || [])
])

const selectPreset = (value) => {
    eqPresetIdModel.value = value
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
    <section class="global-eq-panel">
        <header class="global-eq-head">
            <div class="f faic g6">
                <strong>Эквалайзер</strong>
                <AppSwitch
                    v-model="eqMasterEnabled"
                    size="sm"
                    aria-label="Включить или выключить эквалайзер"
                />
            </div>
            <AppButton
                type="button"
                variant="ghost" size="sm" icon-only
                title="Сбросить эквалайзер"
                @click="playerStore.resetEqualizer()"
            >
                <AppIcon name="refresh" size="16" />
            </AppButton>
        </header>

        <div class="global-eq-presets-row">
            <AppSelect
                :model-value="eqPresetIdModel"
                :options="eqPresetSelectOptions"
                :searchable="false"
                :clearable="false"
                placeholder="Выберите пресет"
                aria-label="Пресет эквалайзера"
                class="global-eq-dropdown w-100"
                @update:model-value="selectPreset"
            />
            <AppButton
                type="button"
                variant="ghost" size="sm" icon-only
                :disabled="playerStore.isSavingSettings"
                title="Сохранить пресет"
                @click.stop="onSavePreset"
            >
                <AppIcon name="check" size="16" />
            </AppButton>
            <AppButton
                type="button"
                variant="ghost" size="sm" icon-only
                :disabled="playerStore.isSavingSettings"
                title="Добавить пресет"
                @click.stop="onAddPreset"
            >
                <AppIcon name="chat-add" size="16" />
            </AppButton>
            <AppButton
                type="button"
                variant="ghost" size="sm" icon-only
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
                        :variant="isOpen ? 'primary' : 'ghost'"
                        size="sm"
                        icon-only
                        title="Название пресета"
                    >
                        <AppIcon name="edit" size="16" />
                    </AppButton>
                </template>
                <AppForm class="global-eq-name-form f fdc g6" @submit="submitPresetName">
                    <AppInput
                        id="global-eq-preset-name"
                        v-model="presetNameValue"
                        name="global_eq_preset_name"
                        type="text"
                        maxlength="80"
                        autocomplete="off"
                        :placeholder="presetNamePlaceholder"
                        aria-label="Название пресета"
                        class="w-100"
                    />
                    <div class="f g6">
                        <AppButton
                            type="button"
                            variant="danger"
                            size="sm"
                            icon-only
                            title="Отменить"
                            aria-label="Отменить"
                            class="h-44 w-100"
                            @click.stop="closePresetNameDropdown"
                        >
                            <AppIcon name="close" size="16" />
                        </AppButton>
                        <AppButton
                            type="submit"
                            variant="primary"
                            size="sm"
                            icon-only
                            title="Сохранить"
                            aria-label="Сохранить"
                            class="h-44 w-100"
                        >
                            <AppIcon name="check" size="16" />
                        </AppButton>
                    </div>
                </AppForm>
            </AppDropdown>
        </div>

        <AppTabs
            v-model="activeEqTab"
            :items="EQ_TABS"
            variant="pills"
            size="sm"
            aria-label="Разделы эквалайзера"
            class="global-eq-tabs w-100"
        />

        <section v-if="activeEqTab === 'tempo'" class="global-eq-musician-panel">
            <header class="global-eq-musician-head">
                <strong>Темп и тональность</strong>
                <AppButton
                    type="button"
                    variant="ghost"
                    size="sm"
                    icon-only
                    title="Сбросить темп и тональность"
                    aria-label="Сбросить темп и тональность"
                    @click="resetPlaybackTransform"
                >
                    <AppIcon name="refresh" size="16" />
                </AppButton>
            </header>

            <div class="global-eq-preamp-row">
                <span>Скорость</span>
                <AppNumberInput
                    id="global-eq-playback-rate"
                    name="global_eq_playback_rate"
                    class="global-eq-number w-100"
                    :min="0.5"
                    :max="2"
                    :step="0.01"
                    controls
                    aria-label="Скорость воспроизведения"
                    :model-value="playerStore.playbackRate"
                    @update:model-value="playerStore.setPlaybackRate(asNumber($event, 1))"
                />
            </div>

            <div class="global-eq-preamp-row">
                <span>Тональность</span>
                <AppNumberInput
                    id="global-eq-pitch"
                    name="global_eq_pitch"
                    class="global-eq-number w-100"
                    :min="-12"
                    :max="12"
                    :step="0.1"
                    controls
                    aria-label="Тональность"
                    :model-value="playerStore.pitchSemitone"
                    @update:model-value="playerStore.setPitchSemitone(asNumber($event, 0))"
                />
            </div>

            <div class="global-eq-musician-presets f faic fwrap g6">
                <AppButton
                    v-for="preset in MUSICAL_PITCH_PRESETS"
                    :key="`pitch:${preset.id}`"
                    type="button"
                    size="sm"
                    icon-only
                    :variant="activePitchPresetId === preset.id ? 'primary' : 'ghost'"
                    :title="preset.label"
                    :aria-label="preset.label"
                    @click="applyPitchPreset(preset.semitone)"
                >
                    <AppIcon :name="preset.icon" size="16" />
                </AppButton>
            </div>
        </section>

        <section v-if="activeEqTab === 'reverb'" class="global-eq-musician-panel">
            <header class="global-eq-musician-head">
                <strong>Реверберация</strong>
                <div class="global-eq-musician-head-actions">
                    <AppButton
                        type="button"
                        size="sm"
                        icon-only
                        :variant="playerStore.reverbMode === 'simple' ? 'primary' : 'ghost'"
                        title="Обычный режим"
                        aria-label="Обычный режим"
                        @click="playerStore.setReverbMode('simple')"
                    >
                        <AppIcon name="audio-equalizer" size="16" />
                    </AppButton>
                    <AppButton
                        type="button"
                        size="sm"
                        icon-only
                        :variant="playerStore.reverbMode === 'advanced' ? 'primary' : 'ghost'"
                        title="Продвинутый режим"
                        aria-label="Продвинутый режим"
                        @click="playerStore.setReverbMode('advanced')"
                    >
                        <AppIcon name="settings" size="16" />
                    </AppButton>
                    <AppButton
                        type="button"
                        variant="ghost"
                        size="sm"
                        icon-only
                        title="Сбросить реверберацию"
                        aria-label="Сбросить реверберацию"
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

            <div class="global-eq-preamp-row">
                <span>{{ playerStore.reverbMode === 'simple' ? 'Микс' : 'Сухой | Мокрый' }}</span>
                <AppNumberInput
                    id="global-eq-reverb-dry-wet"
                    name="global_eq_reverb_dry_wet"
                    class="global-eq-number w-100"
                    :min="0"
                    :max="1"
                    :step="0.01"
                    controls
                    aria-label="Микс реверберации"
                    :disabled="!playerStore.reverbEnabled"
                    :model-value="playerStore.reverbDryWet"
                    @update:model-value="playerStore.setReverbDryWet(asNumber($event, 0.15))"
                />
            </div>

            <div v-if="playerStore.reverbMode === 'advanced'" class="global-eq-preamp-row">
                <span>Затухание</span>
                <AppNumberInput
                    id="global-eq-reverb-decay"
                    name="global_eq_reverb_decay"
                    class="global-eq-number w-100"
                    :min="0.1"
                    :max="10"
                    :step="0.1"
                    controls
                    aria-label="Затухание реверберации"
                    :disabled="!playerStore.reverbEnabled"
                    :model-value="playerStore.reverbDecay"
                    @update:model-value="playerStore.setReverbDecay(asNumber($event, 2))"
                />
            </div>

            <div v-if="playerStore.reverbMode === 'advanced'" class="global-eq-preamp-row">
                <span>Преддилей</span>
                <AppNumberInput
                    id="global-eq-reverb-pre-delay"
                    name="global_eq_reverb_pre_delay"
                    class="global-eq-number w-100"
                    :min="0"
                    :max="100"
                    :step="1"
                    controls
                    aria-label="Преддилей реверберации"
                    :disabled="!playerStore.reverbEnabled"
                    :model-value="playerStore.reverbPreDelay"
                    @update:model-value="playerStore.setReverbPreDelay(asNumber($event, 20))"
                />
            </div>

            <div class="global-eq-musician-presets f faic fwrap g6">
                <AppButton
                    v-for="preset in REVERB_PRESETS"
                    :key="`reverb:${preset.id}`"
                    type="button"
                    size="sm"
                    icon-only
                    :variant="
                        playerStore.reverbEnabled &&
                        playerStore.reverbDecay === preset.decay &&
                        playerStore.reverbPreDelay === preset.preDelay
                            ? 'primary'
                            : 'ghost'
                    "
                    :title="preset.label"
                    :aria-label="preset.label"
                    @click="applyReverbPreset(preset)"
                >
                    <AppIcon :name="preset.icon" size="16" />
                </AppButton>
            </div>
        </section>

        <template v-if="activeEqTab === 'eq'">
        <div class="global-eq-preamp-row">
            <span>Преамп</span>
            <AppNumberInput
                id="global-eq-preamp"
                name="global_eq_preamp"
                class="global-eq-number w-100"
                :min="EQ_PREAMP_MIN_DB"
                :max="EQ_PREAMP_MAX_DB"
                step="0.1"
                controls
                aria-label="Преамп эквалайзера"
                :model-value="playerStore.eqPreampDb"
                @update:model-value="playerStore.setEqPreamp(asNumber($event, 0))"
            />
        </div>

        <div
            class="global-eq-bands"
            :style="{ '--global-eq-band-columns': eqBandColumnCount }"
        >
            <AppNumberInput
                v-for="band in playerStore.equalizerBands"
                :key="`global-eq:${band.frequency}`"
                :id="`global-eq-band-${band.index}`"
                :name="`global_eq_band_${band.index}`"
                orientation="vertical"
                :label="band.label"
                :min="EQ_BAND_MIN_DB"
                :max="EQ_BAND_MAX_DB"
                step="0.1"
                controls
                :disabled="!playerStore.eqBandsEnabled"
                :aria-label="`Полоса эквалайзера ${band.label}`"
                :model-value="playerStore.eqBandGains[band.index]"
                @update:model-value="playerStore.setEqBand(band.index, asNumber($event, 0))"
                @contextmenu.prevent.stop="resetBand(band.index)"
            />
        </div>
        </template>

        <div v-if="activeEqTab === 'processing'" class="global-eq-normalization">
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
                    <AppNumberInput
                        id="global-eq-normalization-min"
                        name="global_eq_normalization_min"
                        class="global-eq-number w-100"
                        :min="EQ_NORMALIZATION_TARGET_MIN_DEFAULT"
                        :max="EQ_NORMALIZATION_TARGET_MAX_DEFAULT"
                        step="0.1"
                        controls
                        aria-label="Минимум нормализации"
                        :model-value="playerStore.eqNormalizationTargetMinDb"
                        @update:model-value="
                            playerStore.setEqNormalizationTargetMin(
                                asNumber($event, EQ_NORMALIZATION_TARGET_MIN_DEFAULT)
                            )
                        "
                    />
                    <strong>{{ formatDb(playerStore.eqNormalizationTargetMinDb, true) }}</strong>
                </label>
                <label class="global-eq-target-control">
                    <span>Макс</span>
                    <AppNumberInput
                        id="global-eq-normalization-max"
                        name="global_eq_normalization_max"
                        class="global-eq-number w-100"
                        :min="EQ_NORMALIZATION_TARGET_MIN_DEFAULT"
                        :max="EQ_NORMALIZATION_TARGET_MAX_DEFAULT"
                        step="0.1"
                        controls
                        aria-label="Максимум нормализации"
                        :model-value="playerStore.eqNormalizationTargetMaxDb"
                        @update:model-value="
                            playerStore.setEqNormalizationTargetMax(
                                asNumber($event, EQ_NORMALIZATION_TARGET_MAX_DEFAULT)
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
