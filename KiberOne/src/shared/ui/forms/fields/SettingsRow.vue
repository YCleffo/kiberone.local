<script setup>
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppSwitch from '@/shared/ui/forms/choices/AppSwitch.vue'
import AppNumberInput from '@/shared/ui/forms/fields/AppNumberInput.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppTooltip from '@/shared/ui/feedback/messaging/AppTooltip.vue'

const props = defineProps({
    label: { type: String, required: true },
    description: { type: String, default: '' },
    type: { type: String, default: 'switch' }, // switch, slider, picker, number, button, tabs, custom
    checked: { type: Boolean, default: false },
    disabled: Boolean,
    value: { type: [String, Number], default: '' },
    min: { type: Number, default: 0 },
    max: { type: Number, default: 100 },
    step: { type: [Number, String], default: 1 },
    valueLabel: { type: String, default: '' },
    progressStyle: { type: [String, Object], default: null },
    buttonText: { type: String, default: '' },
    icon: { type: String, default: '' },
    resettable: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
    options: { type: Array, default: () => [] }
})

const emit = defineEmits(['click', 'change', 'update:checked', 'update:value', 'action', 'reset'])

const rootClass = computed(() => {
    return [
        'settings-row',
        {
            pointer: ['switch', 'picker', 'color', 'number', 'slider'].includes(props.type),
            'slider-row-layout': props.type === 'slider',
            'slider-row-layout--compact': props.type === 'slider' && props.compact,
            'settings-row--tabs': props.type === 'tabs'
        }
    ]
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
    if (props.disabled) return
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
    } else if (props.type === 'number' || props.type === 'slider') {
        if (!e.target.closest('button, input, a')) {
            e.currentTarget.querySelector('input')?.focus()
        }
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
    <AppButton
        v-if="type === 'button'"
        variant="primary"
        size="md"
        class="w-100 g12"
        :aria-label="buttonText || label"
        :hint-u="description || undefined"
        @click="onButtonClick"
    >
        <span>{{ buttonText || label }}</span>
        <slot name="button-icon">
            <AppIcon v-if="icon" :name="icon" />
        </slot>
    </AppButton>
    <div v-else class="f faic fjcsb g12" :class="rootClass" @click="onRootClick">
        <template v-if="type === 'slider'">
            <div class="settings-slider-header f fjcsb faic w-100">
                <div class="settings-info">
                    <span class="settings-label-row f faic g6">
                        <span class="settings-label">{{ label }}</span>
                        <AppTooltip v-if="description" :text="description" size="sm">
                            <span
                                class="settings-help-icon if faic fjcc u__s"
                                aria-hidden="true"
                                @click.stop
                            >?</span>
                        </AppTooltip>
                    </span>
                </div>
                <div class="settings-slider-value-group f faic g6">
                    <AppButton
                        type="button"
                        class="settings-reset-icon-btn settings-reset-icon-btn--inline f faic fjcc"
                        :class="{ 'settings-reset-icon-btn--hidden': !resettable }"
                        :disabled="!resettable"
                        :aria-hidden="!resettable ? true : undefined"
                        title="Сбросить по умолчанию"
                        aria-label="Сбросить по умолчанию"
                        @click="onResetClick"
                    >
                        <AppIcon name="refresh" size="16" />
                    </AppButton>
                    <span class="settings-value-label">{{ valueLabel }}</span>
                </div>
            </div>
            <div class="slider-container w-100">
                <AppSlider
                    :id="fieldBaseId"
                    :name="fieldName"
                    class="settings-slider-input w-100"
                    :model-value="value"
                    :min="min"
                    :max="max"
                    :step="step"
                    :aria-label="label"
                    @input="onSliderInput"
                    @change="onSliderChange"
                    :style="progressStyle"
                />
            </div>
        </template>

        <template v-else>
            <div class="settings-info">
                <span class="settings-label-row f faic g6">
                    <span class="settings-label">{{ label }}</span>
                    <AppTooltip v-if="description" :text="description" size="sm">
                        <span
                            class="settings-help-icon if faic fjcc u__s"
                            aria-hidden="true"
                            @click.stop
                        >?</span>
                    </AppTooltip>
                </span>
            </div>

            <div class="settings-right f faic fjce g6">
                <Transition v-if="resettable" name="fade">
                    <AppButton
                        type="button"
                        class="settings-reset-icon-btn f faic fjcc"
                        title="Сбросить по умолчанию"
                        aria-label="Сбросить по умолчанию"
                        @click="onResetClick"
                    >
                        <AppIcon name="refresh" size="16" />
                    </AppButton>
                </Transition>
                <slot name="right">
                    <template v-if="type === 'switch'">
                        <AppSwitch
                            :model-value="checked"
                            :disabled="disabled"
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
                            class="custom-color-row-trigger f faic g6 pointer u__s"
                            @click="onColorClick"
                        >
                            <span class="color-value-text-lbl">{{ value }}</span>
                            <div
                                class="color-trigger-btn relative f faic fjcc"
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
                        <div class="mobile-only-picker-link f faic g6 u__s">
                            <span class="current-value">{{ value }}</span>
                            <slot name="picker-icon">
                                <AppIcon :name="icon || 'arrow-down'" class="chevron-right" />
                            </slot>
                        </div>
                    </template>

                    <template v-else-if="type === 'tabs'">
                        <AppTabs
                            :model-value="value"
                            :items="options"
                            variant="pills"
                            size="sm"
                            class="settings-tabs-control"
                            @update:model-value="emit('update:value', $event)"
                        />
                    </template>

                    <template v-else>
                        <slot />
                    </template>
                </slot>
            </div>
        </template>
    </div>
</template>
<style scoped>
.custom-color-row-trigger {
    padding: var(--padding-2) var(--padding-6);
    border-radius: var(--ui-radius);
    transition: background-color var(--motion-duration-standard);
}

.color-value-text-lbl {
    font-size: var(--font-size-12);
    font-weight: 500;
    color: var(--interactive-color);
    font-family: monospace;
}

.color-trigger-btn {
    width: 32px;
    height: 32px;
    border-radius: 100%;
    box-shadow:
        0 0 0 2px var(--outline-color, var(--focus-ring-color)) inset,
        0 2px 8px var(--black-solid-mutted-15);
    transition:
        transform var(--motion-duration-standard),
        box-shadow var(--motion-duration-standard);
}

.color-trigger-inner-dot {
    width: 6px;
    height: 6px;
    border-radius: 100%;
    opacity: 0.7;
    transition: transform var(--motion-duration-standard);
}

.settings-label-row {
    min-width: 0;
}

.settings-label-row .tooltip-container,
.settings-help-icon {
    cursor: default;
}

.settings-help-icon {
    width: 16px;
    height: 16px;
    flex: 0 0 16px;
    border-radius: 100%;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-4);
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-11);
    font-weight: 700;
    line-height: 1;
    transition:
        background-color var(--motion-duration-quick),
        color var(--motion-duration-quick),
        box-shadow var(--motion-duration-quick);
}

.settings-help-icon:hover {
    background-color: var(--surface-control);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-7);
}

.settings-row :deep(.app-number-input) {
    --number-control-height: calc(var(--control-height-medium) - var(--padding-4));
}

.settings-row :deep(.app-number-input--controlled) {
    --ui-radius: var(--settings-inner-radius);
}

.settings-row :deep(.btn:not(.settings-reset-icon-btn)) {
    height: calc(var(--control-height-medium) - var(--padding-4)) !important;
    min-height: calc(var(--control-height-medium) - var(--padding-4)) !important;
}

.settings-row {
    --settings-inner-radius: max(0px, calc(var(--ui-radius) - var(--padding-2)));
    position: relative !important;
}

.settings-row :deep(.app-number-input input:not(:disabled)) {
    cursor: text;
}

.settings-row.slider-row-layout {
    flex-direction: column !important;
    align-items: stretch !important;
    gap: var(--gap-12) !important;
}

.settings-slider-header {
    position: relative;
}

.settings-row.slider-row-layout--compact {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) minmax(120px, 200px);
    align-items: center !important;
    gap: var(--gap-6) var(--gap-12) !important;
    padding-right: var(--padding-24);
}

.settings-row.slider-row-layout--compact .settings-slider-header {
    grid-column: 1;
    grid-row: 1;
    min-width: 0;
}

.settings-row.slider-row-layout--compact .slider-container {
    grid-column: 2;
    grid-row: 1;
    width: 100% !important;
}

.settings-right {
    position: relative;
    flex-shrink: 1;
    min-width: 0;
    max-width: 55%;
}

.settings-right :deep(.app-number-input-area) {
    flex: 0 1 220px;
    width: 220px;
    min-width: 0;
}

.settings-right :deep(.app-number-input--controlled) {
    width: 100%;
    margin-left: 0;
}

.settings-slider-header .settings-reset-icon-btn--inline,
.settings-right .settings-reset-icon-btn {
    position: relative;
    right: auto;
    top: auto;
    transform: none;
}

.settings-row--tabs .settings-right {
    flex: 0 1 300px;
    width: 100%;
    max-width: 55%;
}

.settings-tabs-control {
    width: 100%;
}

@container page (max-width: 768px) {
    .settings-row.slider-row-layout--compact {
        grid-template-columns: minmax(0, 1fr);
        padding-block: var(--padding-6) !important;
    }

    .settings-row.slider-row-layout--compact .slider-container {
        grid-column: 1;
        grid-row: 2;
    }

    .settings-row--tabs {
        flex-wrap: wrap;
    }

    .settings-row--tabs .settings-right {
        flex: 1 1 100%;
        max-width: 100%;
    }
}

.settings-right .settings-reset-icon-btn:active {
    background-color: var(--surface-control);
}

.settings-row:not(.slider-row-layout) {
    padding-right: var(--padding-24);
}

.settings-slider-value-group {
    flex-shrink: 0;
    min-width: 0;
}

.settings-value-label {
    display: inline-block;
    min-width: 44px;
    font-size: var(--font-size-12);
    font-weight: 600;
    color: var(--interactive-color);
    text-align: right;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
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
    border-radius: 100%;
    background-color: var(--surface-control);
    color: var(--interactive-color);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--motion-duration-standard) var(--motion-ease-standard),
        opacity var(--motion-duration-standard) var(--motion-ease-standard);
    flex-shrink: 0;
    z-index: 2;
}

.settings-reset-icon-btn--hidden {
    visibility: hidden;
}

.settings-reset-icon-btn:active {
    background-color: var(--surface-control);
}
</style>
