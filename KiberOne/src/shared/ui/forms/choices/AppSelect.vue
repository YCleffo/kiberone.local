<script setup>
import { useSelectInteraction } from './useSelectInteraction.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    modelValue: {
        type: [Array, String, Number, Boolean, Object],
        default: undefined
    },
    options: {
        type: Array,
        default: () => []
    },
    name: {
        type: String,
        default: ''
    },
    id: {
        type: String,
        default: ''
    },
    placeholder: {
        type: String,
        default: ''
    },
    ariaLabel: {
        type: String,
        default: ''
    },
    multiple: {
        type: Boolean,
        default: false
    },
    disabled: {
        type: Boolean,
        default: false
    },
    searchable: {
        type: Boolean,
        default: true
    },
    clearable: {
        type: Boolean,
        default: false
    },
    closeOnSelect: {
        type: Boolean,
        default: false
    },
    keepOpenOnSelect: {
        type: Boolean,
        default: false
    },
    keepOpenOnDialog: {
        type: Boolean,
        default: false
    },
    closeOnHoverLeave: {
        type: Boolean,
        default: false
    },
    closeOnHoverLeaveDelayMs: {
        type: Number,
        default: 500
    },
    tags: {
        type: Boolean,
        default: false
    },
    asyncSearch: {
        type: Function,
        default: null
    },
    minSearchLength: {
        type: Number,
        default: 0
    },
    debounceMs: {
        type: Number,
        default: 180
    },
    searchPlaceholder: {
        type: String,
        default: 'Поиск...'
    },
    loadingText: {
        type: String,
        default: 'Загрузка...'
    },
    noResultsText: {
        type: String,
        default: 'Ничего не найдено'
    },
    minWidth: {
        type: Number,
        default: 0
    },
    dropdownMaxHeight: {
        type: Number,
        default: 300
    },
    openUp: {
        type: Boolean,
        default: false
    },
    dropdownOffset: {
        type: Number,
        default: 4
    },
    dropdownClass: {
        type: String,
        default: ''
    },
    showArrow: {
        type: Boolean,
        default: true
    },
    trackBy: {
        type: String,
        default: ''
    },
    emptyValue: {
        type: [String, Number, Boolean, Object],
        default: ''
    },
    label: {
        type: String,
        default: ''
    },
    error: {
        type: String,
        default: ''
    },
    hint: {
        type: String,
        default: ''
    },
    wrapperClass: {
        type: [String, Array, Object],
        default: ''
    },
    compact: {
        type: Boolean,
        default: false
    },
    showBack: {
        type: Boolean,
        default: false
    },
    backLabel: {
        type: String,
        default: 'Назад'
    }
})

const emit = defineEmits([
    'update:modelValue',
    'change',
    'open',
    'close',
    'search',
    'create-tag',
    'back'
])

const {
    effectivePlaceholder, selectId, listboxId, searchInputId, errorId, hintId, rootRef,
    triggerRef, dropdownRef, listRef, searchInputRef, isMounted, isOpen, highlightedIndex,
    searchTerm, asyncLoading, asyncError, dropdownStyle, valueKey, isSameValue, serializeValue,
    selectedValues, selectedOptions, singleSelectedOption, hasSelection, displayOptions,
    activeDescendantId, listMaxHeight, isObscuredByDialog, clearSelection, closeDropdown, onRootPointerEnter,
    onRootPointerLeave, onDropdownPointerEnter, onDropdownPointerLeave, openDropdown,
    toggleDropdown, selectOption, removeValue, onOptionMouseEnter, onTriggerKeydown,
    onTriggerFocus, onTriggerBlur, handleBack
} = useSelectInteraction({
    props, emit
})

defineExpose({
    openDropdown,
    closeDropdown,
    isOpen
})
</script>

<template>
    <div
        :class="[
            label || error || hint || $slots.label || $slots.error || $slots.hint
                ? 'f fdc g6 falis w-100 app-select-wrapper'
                : 'app-select-container',
            { 'has-error': !!error, 'is-disabled': disabled },
            wrapperClass
        ]"
    >
        <label v-if="label || $slots.label" :for="selectId" class="app-select-label">
            <slot name="label">{{ label }}</slot>
        </label>

        <div
            ref="rootRef"
            class="app-select"
            :class="[
                label || error || hint || $slots.label ? 'w-100' : '',
                {
                    'is-open': isOpen,
                    'is-disabled': disabled,
                    'is-multiple': multiple,
                    'is-compact': compact
                }
            ]"
        >
            <input
                v-if="name && !multiple"
                type="hidden"
                :id="`${name}-hidden`"
                :name="name"
                :value="serializeValue(modelValue === undefined ? emptyValue : modelValue)"
            />
            <template v-if="name && multiple">
                <input
                    v-for="(value, index) in selectedValues"
                    :key="`hidden:${index}:${valueKey(value)}`"
                    type="hidden"
                    :id="`${name}-hidden-${index}`"
                    :name="name"
                    :value="serializeValue(value)"
                />
            </template>

            <div
                :id="selectId"
                ref="triggerRef"
                class="app-select-trigger"
                role="combobox"
                :tabindex="disabled ? -1 : 0"
                :aria-label="
                    ariaLabel ||
                    (compact
                        ? singleSelectedOption?.label || effectivePlaceholder
                        : effectivePlaceholder) ||
                    'Выбор'
                "
                :title="
                    compact ? singleSelectedOption?.label || effectivePlaceholder : undefined
                "
                :aria-expanded="isOpen ? 'true' : 'false'"
                :aria-controls="listboxId"
                :aria-haspopup="'listbox'"
                :aria-disabled="disabled ? 'true' : 'false'"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="error ? errorId : hint ? hintId : undefined"
                :aria-activedescendant="activeDescendantId"
                @click="toggleDropdown"
                @keydown="onTriggerKeydown"
                @focus="onTriggerFocus"
                @blur="onTriggerBlur"
                @pointerenter="onRootPointerEnter"
                @pointerleave="onRootPointerLeave"
            >
                <span v-if="compact" class="app-select-compact-icon if faic fjcc">
                    <AppIcon name="list" :size="20" color="currentColor" />
                </span>

                <span v-else-if="multiple" class="app-select-values">
                    <template v-if="selectedOptions.length">
                        <span
                            v-for="(option, index) in selectedOptions"
                            :key="`tag:${index}:${valueKey(option.value)}`"
                            class="app-select-chip"
                        >
                            <slot
                                name="tag"
                                :option="option.raw"
                                :remove="() => removeValue(option.value)"
                            >
                                <span class="app-select-chip-label">{{ option.label }}</span>
                            </slot>
                            <AppButton
                                type="button"
                                class="app-select-chip-remove"
                                :aria-label="`Убрать ${option.label}`"
                                @click.stop="removeValue(option.value)"
                            >
                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                    <use href="#icon-close" />
                                </svg>
                            </AppButton>
                        </span>
                    </template>
                    <span v-else class="app-select-placeholder">{{ effectivePlaceholder }}</span>
                </span>

                <span v-else class="app-select-single">
                    <slot
                        v-if="singleSelectedOption"
                        name="selected"
                        :option="singleSelectedOption.raw"
                        :value="singleSelectedOption.value"
                    >
                        {{ singleSelectedOption.label }}
                    </slot>
                    <span v-else class="app-select-placeholder">{{ effectivePlaceholder }}</span>
                </span>

                <span class="app-select-actions">
                    <AppButton
                        v-if="!compact && clearable && hasSelection && !disabled"
                        type="button"
                        class="app-select-clear"
                        @click.stop="clearSelection"
                    >
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <use href="#icon-close" />
                        </svg>
                    </AppButton>
                    <span
                        v-if="showArrow"
                        class="app-select-arrow"
                        :class="{ 'is-open': isOpen }"
                        aria-hidden="true"
                    >
                        <svg viewBox="0 0 24 24">
                            <use href="#icon-arrow-down" />
                        </svg>
                    </span>
                </span>
            </div>

            <Teleport to="body" :disabled="!isMounted">
                <Transition name="k-scale">
                    <section
                        v-if="isOpen"
                        ref="dropdownRef"
                        class="app-select-dropdown"
                        :class="[dropdownClass, { 'is-obscured': isObscuredByDialog }]"
                        :style="dropdownStyle"
                        :inert="isObscuredByDialog || undefined"
                        :aria-hidden="isObscuredByDialog || undefined"
                        @wheel.stop
                        @pointerenter="onDropdownPointerEnter"
                        @pointerleave="onDropdownPointerLeave"
                        @focusout="keepOpenOnSelect && onTriggerBlur($event)"
                        @keydown.esc="keepOpenOnSelect && onTriggerKeydown($event)"
                    >
                        <div v-if="searchable" class="app-select-search">
                            <input
                                :id="searchInputId"
                                ref="searchInputRef"
                                v-model="searchTerm"
                                :name="`${searchInputId}_search`"
                                type="search"
                                :placeholder="searchPlaceholder"
                                autocomplete="off"
                                :aria-label="searchPlaceholder || 'Поиск'"
                                :aria-controls="listboxId"
                                @keydown="onTriggerKeydown"
                            />
                        </div>

                        <ul
                            :id="listboxId"
                            ref="listRef"
                            class="app-select-list scrollbar"
                            :style="{ maxHeight: listMaxHeight }"
                            role="listbox"
                            :aria-labelledby="selectId"
                            :aria-multiselectable="multiple ? 'true' : undefined"
                        >
                            <li
                                v-if="showBack"
                                class="app-select-option app-select-option--back f faic g12"
                                role="option"
                                aria-selected="false"
                                @mousedown.prevent
                                @click.stop="handleBack"
                            >
                                <AppIcon
                                    name="arrow-down"
                                    :size="18"
                                    color="currentColor"
                                    class="rotate-90"
                                />
                                <span>{{ backLabel }}</span>
                            </li>
                            <li v-if="asyncLoading" class="app-select-message">
                                <slot name="loading">{{ loadingText }}</slot>
                            </li>
                            <li v-else-if="asyncError" class="app-select-message is-error">
                                {{ asyncError }}
                            </li>
                            <li v-else-if="displayOptions.length === 0" class="app-select-message">
                                <slot name="empty">{{ noResultsText }}</slot>
                            </li>
                            <li
                                v-for="(option, index) in displayOptions"
                                :id="`${selectId}-option-${index}`"
                                :key="`option:${index}:${valueKey(option.value)}:${option.isCreateTag ? 'create' : 'raw'}`"
                                :data-option-index="index"
                                class="app-select-option"
                                :class="{
                                    'is-highlighted': index === highlightedIndex,
                                    'is-selected': selectedValues.some((row) =>
                                        isSameValue(row, option.value)
                                    ),
                                    'is-disabled': option.disabled,
                                    'is-create': option.isCreateTag
                                }"
                                role="option"
                                :aria-selected="
                                    selectedValues.some((row) => isSameValue(row, option.value))
                                        ? 'true'
                                        : 'false'
                                "
                                :aria-disabled="option.disabled ? 'true' : 'false'"
                                @pointerenter="onOptionMouseEnter(index)"
                                @mouseenter="onOptionMouseEnter(index)"
                                @mousedown.prevent
                                @click="selectOption(option)"
                            >
                                <slot
                                    name="option"
                                    :option="option.raw"
                                    :label="option.label"
                                    :selected="
                                        selectedValues.some((row) => isSameValue(row, option.value))
                                    "
                                    :highlighted="index === highlightedIndex"
                                    :create-tag="Boolean(option.isCreateTag)"
                                >
                                    {{ option.label }}
                                </slot>
                                <span
                                    v-if="
                                        selectedValues.some((row) => isSameValue(row, option.value))
                                    "
                                    class="app-select-option-check"
                                    aria-hidden="true"
                                >
                                    <svg viewBox="0 0 24 24">
                                        <use href="#icon-checkmark" />
                                    </svg>
                                </span>
                            </li>
                        </ul>
                    </section>
                </Transition>
            </Teleport>
        </div>

        <span v-if="error || $slots.error" :id="errorId" class="field-error app-select-error">
            <slot name="error">{{ error }}</slot>
        </span>
        <span v-else-if="hint || $slots.hint" :id="hintId" class="app-select-hint">
            <slot name="hint">{{ hint }}</slot>
        </span>
    </div>
</template>
<style scoped src="./AppSelect-scoped.css"></style>
