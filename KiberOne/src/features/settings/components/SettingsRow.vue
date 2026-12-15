<script setup>
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppSwitch from '@/shared/ui/forms/choices/AppSwitch.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'

const props = defineProps({
    label: { type: String, required: true },
    description: { type: String, default: '' },
    type: { type: String, default: 'switch' }, // switch, slider, picker, number, button, custom
    checked: { type: Boolean, default: false },
    value: { type: [String, Number], default: '' },
    min: { type: Number, default: 0 },
    max: { type: Number, default: 100 },
    step: { type: [Number, String], default: 1 },
    valueLabel: { type: String, default: '' },
    progressStyle: { type: [String, Object], default: null },
    buttonText: { type: String, default: '' },
    icon: { type: String, default: '' },
    resettable: { type: Boolean, default: false }
})

const emit = defineEmits(['click', 'change', 'update:checked', 'update:value', 'action', 'reset'])

const rootClass = computed(() => {
    return ['settings-row', { 'slider-row-layout': props.type === 'slider' }]
})

const checkboxId = computed(() => {
    return 'setting-check-' + props.label.replace(/\s+/g, '-').replace(/[^\p{L}0-9_-]/gu, '')
})
const fieldBaseId = computed(() => {
    const safe = props.label.replace(/\s+/g, '-').replace(/[^\p{L}0-9_-]/gu, '') || 'setting'
    return `setting-field-${safe}`
})
const fieldName = computed(() => fieldBaseId.value.replace(/-/g, '_'))

const onRootClick = (e) => {
    if (props.type === 'switch') {
        if (
            e.target.closest('.switch') ||
            e.target.closest('.app-switch') ||
            e.target.closest('.app-switch-wrapper') ||
            e.target.closest('.checkbox-wrapper') ||
            e.target.closest('button') ||
            e.target.closest('input')
        ) {
            emit('click', e)
            return
        }
        emit('update:checked', !props.checked)
        emit('change', !props.checked)
    } else if (props.type === 'picker' || props.type === 'color') {
        emit('action', e)
    }
    emit('click', e)
}
const onSliderInput = (e) => {
    const v = Number(e.target.value)
    emit('update:value', v)
}
const onSliderChange = (e) => {
    emit('change', e)
}
const onNumberInput = (value) => {
    emit('update:value', value)
    emit('change', value)
}
const onButtonClick = (e) => {
    e.stopPropagation()
    emit('action', e)
}
const onColorClick = (e) => {
    e.stopPropagation()
    emit('action', e)
}
const onResetClick = (e) => {
    e.stopPropagation()
    emit('reset', e)
}
const getContrastColor = (hexColor) => {
    if (!hexColor || typeof hexColor !== 'string') return '#ffffff'
    const cleanHex = hexColor.replace('#', '')
    if (cleanHex.length !== 6) return '#ffffff'
    const r = parseInt(cleanHex.substring(0, 2), 16)
    const g = parseInt(cleanHex.substring(2, 4), 16)
    const b = parseInt(cleanHex.substring(4, 6), 16)
    const yiq = (r * 299 + g * 587 + b * 114) / 1000
    return yiq >= 128 ? '#000000' : '#ffffff'
}
</script>

<template>
    <div :class="rootClass" @click="onRootClick">
        <template v-if="type === 'slider'">
            <div class="settings-slider-header f fjcsb faic w-100">
                <div class="settings-info">
                    <span class="settings-label">{{ label }}</span>
                    <span v-if="description || $slots.description" class="settings-description">
                        <slot name="description">{{ description }}</slot>
                    </span>
                </div>
                <div class="f faic">
                    <span class="settings-value-label">{{ valueLabel }}</span>
                    <Transition v-if="resettable" name="fade">
                        <AppButton
                            type="button"
                            class="settings-reset-icon-btn pointer f faic fjcc"
                            title="Сбросить по умолчанию"
                            aria-label="Сбросить по умолчанию"
                            @click="onResetClick"
                        >
                            <AppIcon name="refresh" size="16" />
                        </AppButton>
                    </Transition>
                </div>
            </div>
            <div class="slider-container w-100">
                <input
                    :id="fieldBaseId"
                    :name="fieldName"
                    class="settings-slider-input w-100"
                    type="range"
                    :min="min"
                    :max="max"
                    :step="step"
                    :value="value"
                    :aria-label="label"
                    @input="onSliderInput"
                    @change="onSliderChange"
                    :style="progressStyle"
                />
            </div>
        </template>

        <template v-else>
            <div class="settings-info">
                <span class="settings-label">{{ label }}</span>
                <span v-if="description || $slots.description" class="settings-description">
                    <slot name="description">{{ description }}</slot>
                </span>
            </div>

            <div class="settings-right">
                <slot name="right">
                    <template v-if="type === 'switch'">
                        <AppSwitch
                            :model-value="checked"
                            :id="checkboxId"
                            :name="fieldName"
                            :aria-label="label"
                            @update:model-value="emit('update:checked', $event)"
                            @change="emit('change', $event)"
                        />
                    </template>

                    <template v-else-if="type === 'number'">
                        <AppNumberInput
                            :id="fieldBaseId"
                            :name="fieldName"
                            :model-value="value"
                            :min="min"
                            :max="max"
                            :step="step"
                            :aria-label="label"
                            placeholder="Значение"
                            controls
                            @update:model-value="onNumberInput"
                        />
                    </template>

                    <template v-else-if="type === 'color'">
                        <div
                            class="custom-color-row-trigger f faic g6 pointer"
                            @click="onColorClick"
                        >
                            <span class="color-value-text-lbl">{{ value }}</span>
                            <div
                                class="color-trigger-btn relative"
                                :style="{ backgroundColor: value }"
                            >
                                <span
                                    class="color-trigger-inner-dot"
                                    :style="{ backgroundColor: getContrastColor(value) }"
                                />
                            </div>
                        </div>
                    </template>

                    <template v-else-if="type === 'picker'">
                        <div class="mobile-only-picker-link f faic g6">
                            <span class="current-value">{{ value }}</span>
                            <slot name="picker-icon">
                                <AppIcon :name="icon || 'arrow-down'" class="chevron-right" />
                            </slot>
                        </div>
                    </template>

                    <template v-else-if="type === 'button'">
                        <AppButton variant="primary" class="f faic fjcc g12" @click="onButtonClick">
                            <span v-if="buttonText">{{ buttonText }}</span>
                            <slot name="button-icon">
                                <AppIcon v-if="icon" :name="icon" />
                            </slot>
                        </AppButton>
                    </template>

                    <template v-else>
                        <slot />
                    </template>
                </slot>
                <Transition v-if="resettable" name="fade">
                    <AppButton
                        type="button"
                        class="settings-reset-icon-btn pointer f faic fjcc"
                        title="Сбросить по умолчанию"
                        aria-label="Сбросить по умолчанию"
                        @click="onResetClick"
                    >
                        <AppIcon name="refresh" size="16" />
                    </AppButton>
                </Transition>
            </div>
        </template>
    </div>
</template>
<style scoped>
.custom-color-row-trigger {
    padding: var(--padding-6) var(--padding-6);
    border-radius: 8px;
    transition: background-color var(--motion-duration-standard);
}

.custom-color-row-trigger:hover {
    background-color: var(--main-color-mutted-1);
}

.color-value-text-lbl {
    font-size: 12px;
    font-weight: 500;
    color: var(--blue__white);
    font-family: monospace;
}

.color-trigger-btn {
    width: 32px;
    height: 32px;
    border-radius: var(--border-radius-50);
    box-shadow:
        0 0 0 2px var(--outline-color, var(--focus-ring-color)) inset,
        0 2px 8px var(--black-solid-mutted-15);
    transition:
        transform var(--motion-duration-standard),
        box-shadow var(--motion-duration-standard);
    display: flex;
    align-items: center;
    justify-content: center;
}

.custom-color-row-trigger:hover .color-trigger-btn {
    transform: scale(1.1);
    box-shadow: 0 0 0 1px var(--blue__white) inset;
}

.color-trigger-inner-dot {
    width: 6px;
    height: 6px;
    border-radius: var(--border-radius-50);
    opacity: 0.7;
    transition: transform var(--motion-duration-standard);
}

.custom-color-row-trigger:hover .color-trigger-inner-dot {
    transform: scale(1.2);
}

.settings-row {
    position: relative !important;
    display: flex !important;
    flex-direction: row !important;
    justify-content: space-between !important;
    align-items: center !important;
    gap: var(--gap-12) !important;
}

.settings-row.slider-row-layout {
    flex-direction: column !important;
    align-items: stretch !important;
    gap: var(--gap-12) !important;
}

.settings-slider-header {
    position: relative;
    padding-right: 28px;
}

.settings-right {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: var(--gap-12);
    flex-shrink: 1;
    min-width: 0;
    max-width: 55%;
}

.settings-right .settings-reset-icon-btn {
    position: relative;
    right: auto;
    top: auto;
    transform: none;
}

.settings-right .settings-reset-icon-btn:hover {
    background-color: var(--main-color-mutted-2);
}

.settings-right .settings-reset-icon-btn:active {
    background-color: var(--main-color-mutted-2);
}

.settings-row:not(.slider-row-layout) {
    padding-right: var(--padding-24);
}

.settings-value-label {
    font-size: 12px;
    font-weight: 600;
    color: var(--blue__white);
}

.mobile-only-picker-link {
    cursor: pointer;
}

.settings-slider-input {
    width: 100%;
}

.settings-reset-icon-btn {
    position: absolute;
    right: 0;
    top: 50%;
    transform: translateY(-50%);
    width: 26px;
    height: 26px;
    border-radius: var(--border-radius-50);
    background-color: var(--main-color-mutted-1);
    color: var(--interactive-color);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--motion-duration-standard) var(--motion-ease-standard),
        opacity var(--motion-duration-standard) var(--motion-ease-standard);
    flex-shrink: 0;
    z-index: 2;
}

.settings-reset-icon-btn:hover {
    background-color: var(--main-color-mutted-2);
}

.settings-reset-icon-btn:active {
    background-color: var(--main-color-mutted-2);
}
</style>
