<script setup>
import { computed } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppSwitch from '@/shared/ui/forms/choices/AppSwitch.vue'
import AudioEffectKnob from './AudioEffectKnob.vue'
import AudioEqualizerCanvas from './AudioEqualizerCanvas.vue'
import { useChatGlobalAudioStore } from '@/features/chat/stores/chatGlobalAudioStore.js'
import {
    AUDIO_EFFECT_PARAMETERS,
    COMPRESSOR_PARAMETERS,
    EQ_BAND_MAX_DB,
    EQ_BAND_MIN_DB
} from '@/features/chat/stores/audioEqualizerSettings.js'

const playerStore = useChatGlobalAudioStore()
const formatNumber = (value, digits = 1) => Number(value).toFixed(digits).replace('.', ',')
const formatDb = (value) => `${value > 0 ? '+' : ''}${formatNumber(value)} дБ`
const formatMs = (value) => `${formatNumber(value, 0)} мс`

const controls = [
    { key: 'eqPreampDb', label: 'Преамп', setter: 'setEqPreamp', format: formatDb, effect: 'eqEnabled' },
    { key: 'playbackRate', label: 'Скорость', setter: 'setPlaybackRate', format: (value) => `${formatNumber(value, 2)}×` },
    { key: 'pitchSemitone', label: 'Тональность', setter: 'setPitchSemitone', format: (value) => `${value > 0 ? '+' : ''}${formatNumber(value)} пт` },
    { key: 'reverbDryWet', label: 'Микс', setter: 'setReverbDryWet', format: (value) => `${Math.round(value * 100)}%`, effect: 'reverbEnabled' },
    { key: 'reverbDecay', label: 'Затухание', setter: 'setReverbDecay', format: (value) => `${formatNumber(value)} с`, effect: 'reverbEnabled', advanced: true },
    { key: 'reverbPreDelay', label: 'Задержка', setter: 'setReverbPreDelay', format: formatMs, effect: 'reverbEnabled', advanced: true },
    { key: 'eqNormalizationTargetMinDb', label: 'Норм. минимум', setter: 'setEqNormalizationTargetMin', format: formatDb, effect: 'eqNormalizeEnabled', advanced: true },
    { key: 'eqNormalizationTargetMaxDb', label: 'Норм. максимум', setter: 'setEqNormalizationTargetMax', format: formatDb, effect: 'eqNormalizeEnabled', advanced: true }
]

const compressorControls = [
    { key: 'threshold', label: 'Порог', format: formatDb },
    { key: 'knee', label: 'Колено', format: formatDb },
    { key: 'ratio', label: 'Степень', format: (value) => `${formatNumber(value)}:1` },
    { key: 'attack', label: 'Атака', format: formatMs },
    { key: 'release', label: 'Релиз', format: formatMs }
]

const visibleControls = computed(() => controls.filter((control) => !control.advanced || playerStore.eqAdvanced))
const isDisabled = (control) => Boolean(control.effect && (!playerStore.eqEnabled || !playerStore[control.effect]))
</script>

<template>
    <section class="global-eq-panel g6">
        <header class="global-eq-head f fjcsb faic g6 fw">
            <AppSwitch
                label="Обработка звука"
                size="sm"
                :model-value="playerStore.eqEnabled"
                @update:model-value="playerStore.setEqEnabled"
            />
            <div class="global-eq-head-actions f faic fw">
                <AppSwitch
                    label="Эквалайзер"
                    size="sm"
                    :model-value="playerStore.eqBandsEnabled"
                    :disabled="!playerStore.eqEnabled"
                    @update:model-value="playerStore.setEqBandsEnabled"
                />
                <AppButton
                    variant="ghost"
                    size="sm"
                    icon-only
                    icon="refresh"
                    icon-size="14"
                    hint-u="Сбросить полосы эквалайзера"
                    aria-label="Сбросить полосы эквалайзера"
                    @click="playerStore.resetEqBands()"
                />
            </div>
            <div class="global-eq-head-actions f faic fw">
                <AppSwitch
                    label="Расширенный"
                    size="sm"
                    :model-value="playerStore.eqAdvanced"
                    @update:model-value="playerStore.setEqAdvanced"
                />
                <AppButton
                    variant="ghost"
                    size="sm"
                    icon-only
                    icon="refresh"
                    icon-size="16"
                    hint-u="Сбросить настройки звука"
                    aria-label="Сбросить настройки звука"
                    @click="playerStore.resetEqualizer()"
                />
            </div>
        </header>

        <AudioEqualizerCanvas
            :bands="playerStore.equalizerBands"
            :model-value="playerStore.eqBandGains"
            :min="EQ_BAND_MIN_DB"
            :max="EQ_BAND_MAX_DB"
            :disabled="!playerStore.eqEnabled || !playerStore.eqBandsEnabled"
            @update:model-value="playerStore.setEqBands"
        />

        <div class="global-eq-effects f faic fw fjcsb">
            <AppSwitch
                label="Реверберация"
                size="sm"
                :model-value="playerStore.reverbEnabled"
                :disabled="!playerStore.eqEnabled"
                @update:model-value="playerStore.setReverbEnabled"
            />
            <AppSwitch
                label="Компрессия"
                size="sm"
                :model-value="playerStore.eqDynamicsEnabled"
                :disabled="!playerStore.eqEnabled"
                @update:model-value="playerStore.setEqDynamicsEnabled"
            />
            <AppSwitch
                label="Нормализация"
                size="sm"
                :model-value="playerStore.eqNormalizeEnabled"
                :disabled="!playerStore.eqEnabled"
                @update:model-value="playerStore.setEqNormalizeEnabled"
            />
        </div>

        <div class="global-eq-knobs g6">
            <AudioEffectKnob
                v-for="control in visibleControls"
                :key="control.key"
                :label="control.label"
                :model-value="playerStore[control.key]"
                :min="AUDIO_EFFECT_PARAMETERS[control.key].min"
                :max="AUDIO_EFFECT_PARAMETERS[control.key].max"
                :step="AUDIO_EFFECT_PARAMETERS[control.key].step"
                :default-value="AUDIO_EFFECT_PARAMETERS[control.key].default"
                :display-value="control.format(playerStore[control.key])"
                :disabled="isDisabled(control)"
                @update:model-value="playerStore[control.setter]($event)"
            />
        </div>

        <div v-if="playerStore.eqAdvanced" class="global-eq-knobs global-eq-compressor g6" role="group" aria-label="Параметры компрессии">
            <AudioEffectKnob
                v-for="control in compressorControls"
                :key="control.key"
                :label="control.label"
                :model-value="playerStore.compressorSettings[control.key]"
                :min="COMPRESSOR_PARAMETERS[control.key].min"
                :max="COMPRESSOR_PARAMETERS[control.key].max"
                :step="COMPRESSOR_PARAMETERS[control.key].step"
                :default-value="COMPRESSOR_PARAMETERS[control.key].default"
                :display-value="control.format(playerStore.compressorSettings[control.key])"
                :disabled="!playerStore.eqEnabled || !playerStore.eqDynamicsEnabled"
                @update:model-value="playerStore.setCompressorSetting(control.key, $event)"
            />
        </div>

        <div class="global-eq-stats f faic fw fjcsb">
            <span>Компрессия <strong>{{ formatDb(playerStore.eqRealtimeCompressionDb) }}</strong></span>
            <span>Нормализация <strong>{{ formatDb(playerStore.eqCurrentCompensationDb) }}</strong></span>
            <span v-if="playerStore.eqAdvanced">Антиклиппинг <strong>{{ formatDb(playerStore.eqSafetyCompensationDb) }}</strong></span>
            <span>Усиление <strong>{{ formatDb(playerStore.eqTargetLoudnessDb) }}</strong></span>
            <span v-if="playerStore.pitchSemitone">Факт. скорость <strong>{{ formatNumber(playerStore.effectivePlaybackRate, 2) }}×</strong></span>
        </div>
    </section>
</template>
