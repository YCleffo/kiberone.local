<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'
import { getUiScale } from '@/shared/lib/uiScale.js'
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

const baseId = useId()
const effectivePlaceholder = computed(() => {
    const explicit = String(props.placeholder || '').trim()
    if (explicit) return explicit
    const label = String(props.label || '').trim()
    return label || 'Выберите значение'
})
const selectId = computed(() => props.id || `app-select-${baseId}`)
const listboxId = computed(() => `${selectId.value}-listbox`)
const searchInputId = computed(() => `${selectId.value}-search`)
const errorId = computed(() => `${selectId.value}-error`)
const hintId = computed(() => `${selectId.value}-hint`)

const rootRef = ref(null)
const triggerRef = ref(null)
const dropdownRef = ref(null)
const listRef = ref(null)
const searchInputRef = ref(null)

const isMounted = ref(false)
const isOpen = ref(false)
const highlightedIndex = ref(-1)
const searchTerm = ref('')
const asyncLoading = ref(false)
const asyncError = ref('')
const remoteOptions = ref([])
const createdOptions = ref([])
const dropdownStyle = ref({})

let searchTimerId = 0
let searchRequestId = 0
let positionRafId = 0
let positionListenersBound = false
let hoverLeaveTimerId = 0

const rootHovered = ref(false)
const dropdownHovered = ref(false)

function hasOwn(object, key) {
    return Object.prototype.hasOwnProperty.call(object, key)
}

function normalizeOption(raw) {
    if (raw && typeof raw === 'object' && !Array.isArray(raw)) {
        const value = hasOwn(raw, 'value')
            ? raw.value
            : hasOwn(raw, 'id')
              ? raw.id
              : hasOwn(raw, 'key')
                ? raw.key
                : raw.label
        const labelSource = hasOwn(raw, 'label')
            ? raw.label
            : hasOwn(raw, 'name')
              ? raw.name
              : value
        const label = String(labelSource ?? '')
        const searchText = String(raw.searchText ?? raw.keywords ?? label)
        return {
            value,
            label,
            searchText,
            disabled: Boolean(raw.disabled),
            created: Boolean(raw.created),
            raw
        }
    }

    const label = String(raw ?? '')
    return {
        value: raw,
        label,
        searchText: label,
        disabled: false,
        created: false,
        raw: { value: raw, label }
    }
}

function identityValue(value) {
    if (props.trackBy && value && typeof value === 'object') {
        return value?.[props.trackBy]
    }
    return value
}

function valueKey(value) {
    const resolved = identityValue(value)
    if (resolved === null) return 'null'
    if (resolved === undefined) return 'undefined'
    const type = typeof resolved
    if (type === 'string') return `s:${resolved}`
    if (type === 'number') return Number.isNaN(resolved) ? 'n:nan' : `n:${resolved}`
    if (type === 'boolean') return `b:${resolved ? 1 : 0}`
    if (type === 'bigint') return `bi:${resolved.toString()}`
    if (type === 'symbol') return `sy:${String(resolved.description || '')}`
    if (type === 'object') {
        try {
            return `o:${JSON.stringify(resolved)}`
        } catch {
            return `o:${String(resolved)}`
        }
    }
    return `${type}:${String(resolved)}`
}

function isSameValue(left, right) {
    return valueKey(left) === valueKey(right)
}

function toSearchToken(value) {
    return String(value ?? '')
        .trim()
        .toLowerCase()
}

function serializeValue(value) {
    if (value === null || value === undefined) return ''
    if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') {
        return String(value)
    }
    try {
        return JSON.stringify(value)
    } catch {
        return String(value)
    }
}

const usingAsyncSearch = computed(() => typeof props.asyncSearch === 'function')
const baseOptions = computed(() => {
    return Array.isArray(props.options) ? props.options.map((row) => normalizeOption(row)) : []
})
const selectedValues = computed(() => {
    if (props.multiple) return Array.isArray(props.modelValue) ? [...props.modelValue] : []
    if (props.modelValue === undefined || props.modelValue === null) return []
    return [props.modelValue]
})
const activeOptionSource = computed(() => {
    if (!usingAsyncSearch.value) return baseOptions.value
    const term = String(searchTerm.value || '').trim()
    const minLen = Math.max(0, Number(props.minSearchLength || 0))
    if (!term && minLen > 0) return baseOptions.value
    if (!term && minLen === 0 && !remoteOptions.value.length) return baseOptions.value
    return remoteOptions.value
})

const mergedOptions = computed(() => {
    const map = new Map()
    const pushOption = (option) => {
        if (!option) return
        const key = valueKey(option.value)
        if (!map.has(key)) map.set(key, option)
    }

    for (const option of activeOptionSource.value) pushOption(option)
    for (const option of createdOptions.value) pushOption(option)

    for (const selected of selectedValues.value) {
        const key = valueKey(selected)
        if (map.has(key)) continue
        pushOption(
            normalizeOption({
                value: selected,
                label: String(selected ?? ''),
                created: true
            })
        )
    }
    return [...map.values()]
})

const selectedOptions = computed(() => {
    return selectedValues.value
        .map((value) => {
            return mergedOptions.value.find((option) => isSameValue(option.value, value)) || null
        })
        .filter(Boolean)
})
const singleSelectedOption = computed(() => {
    return selectedOptions.value[0] || null
})
const hasSelection = computed(() => selectedValues.value.length > 0)
const normalizedSearchTerm = computed(() => toSearchToken(searchTerm.value))

const filteredOptions = computed(() => {
    if (usingAsyncSearch.value) return mergedOptions.value
    const token = normalizedSearchTerm.value
    if (!token) return mergedOptions.value
    return mergedOptions.value.filter((option) => {
        const haystack = `${option.label} ${option.searchText}`.toLowerCase()
        return haystack.includes(token)
    })
})

const canCreateTag = computed(() => {
    if (!props.tags) return false
    const token = normalizedSearchTerm.value
    if (!token) return false
    return !mergedOptions.value.some((option) => {
        return toSearchToken(option.label) === token || toSearchToken(option.value) === token
    })
})

const displayOptions = computed(() => {
    const options = [...filteredOptions.value]
    if (canCreateTag.value) {
        options.unshift({
            value: searchTerm.value.trim(),
            label: `Добавить "${searchTerm.value.trim()}"`,
            searchText: searchTerm.value.trim(),
            disabled: false,
            created: true,
            isCreateTag: true,
            raw: {
                value: searchTerm.value.trim(),
                label: searchTerm.value.trim()
            }
        })
    }
    return options
})

const activeDescendantId = computed(() => {
    if (!isOpen.value) return undefined
    if (highlightedIndex.value < 0 || highlightedIndex.value >= displayOptions.value.length)
        return undefined
    return `${selectId.value}-option-${highlightedIndex.value}`
})

const shouldCloseAfterSelect = computed(() => {
    if (!props.multiple) return true
    return Boolean(props.closeOnSelect)
})
const listMaxHeight = computed(() => {
    const resolved = Math.min(300, Math.max(120, Number(props.dropdownMaxHeight || 300)))
    return `${resolved}px`
})

function clearSearchTimer() {
    if (!searchTimerId) return
    clearTimeout(searchTimerId)
    searchTimerId = 0
}

function clearHoverLeaveTimer() {
    if (!hoverLeaveTimerId) return
    clearTimeout(hoverLeaveTimerId)
    hoverLeaveTimerId = 0
}

function clamp(value, minValue, maxValue) {
    return Math.max(minValue, Math.min(maxValue, value))
}

function scheduleDropdownReposition() {
    if (!isOpen.value) return
    if (typeof window === 'undefined') return
    if (positionRafId) cancelAnimationFrame(positionRafId)
    positionRafId = requestAnimationFrame(() => {
        positionRafId = 0
        updateDropdownPosition()
    })
}

function updateDropdownPosition() {
    if (!isOpen.value) return
    if (typeof window === 'undefined') return
    const trigger = triggerRef.value
    const dropdown = dropdownRef.value
    if (!(trigger instanceof HTMLElement) || !(dropdown instanceof HTMLElement)) return

    const zoom = getUiScale()
    const triggerRect = trigger.getBoundingClientRect()
    const triggerLeft = triggerRect.left / zoom
    const triggerTop = triggerRect.top / zoom
    const triggerBottom = triggerRect.bottom / zoom
    const triggerWidth = triggerRect.width / zoom
    const viewportWidth = (window.innerWidth || document.documentElement.clientWidth) / zoom
    const viewportHeight = (window.innerHeight || document.documentElement.clientHeight) / zoom
    const gap = 8
    const offset = Math.max(0, Math.floor(Number(props.dropdownOffset || 0)))
    const dropdownHeight = Math.max(
        42,
        Math.ceil((dropdown.getBoundingClientRect().height || 0) / zoom)
    )
    const width = props.compact
        ? Math.max(Math.ceil(triggerWidth), 240)
        : Math.max(Math.ceil(triggerWidth), Math.ceil(Number(props.minWidth || 0)))
    const alignedLeft = props.compact
        ? triggerRect.right / zoom - width
        : triggerLeft
    const left = clamp(Math.ceil(alignedLeft), gap, Math.max(gap, viewportWidth - width - gap))
    const spaceBelow = viewportHeight - triggerBottom - gap
    const spaceAbove = triggerTop - gap
    const placeAbove =
        props.openUp ||
        (!props.openUp && spaceBelow < Math.min(220, dropdownHeight) && spaceAbove > spaceBelow)
    let top = placeAbove
        ? Math.floor(triggerTop - dropdownHeight - offset)
        : Math.floor(triggerBottom + offset)
    if (top + dropdownHeight > viewportHeight - gap) {
        top = Math.max(gap, viewportHeight - dropdownHeight - gap)
    }
    if (top < gap) top = gap

    dropdownStyle.value = {
        top: `${top}px`,
        left: `${left}px`,
        width: `${width}px`
    }
}

function isNodeWithinSelect(node) {
    if (!(node instanceof Node)) return false
    const root = rootRef.value
    if (root instanceof HTMLElement && root.contains(node)) return true
    const dropdown = dropdownRef.value
    if (dropdown instanceof HTMLElement && dropdown.contains(node)) return true
    return false
}

function onGlobalScroll(event) {
    if (!isOpen.value) return
    if (isNodeWithinSelect(event?.target)) return
    closeDropdown()
}

function onGlobalWheel(event) {
    if (!isOpen.value) return
    if (isNodeWithinSelect(event?.target)) return
    closeDropdown()
}

function bindPositionListeners() {
    if (positionListenersBound) return
    if (typeof window === 'undefined') return
    window.addEventListener('resize', scheduleDropdownReposition)
    window.addEventListener('scroll', onGlobalScroll, true)
    window.addEventListener('wheel', onGlobalWheel, true)
    positionListenersBound = true
}

function unbindPositionListeners() {
    if (!positionListenersBound) return
    if (typeof window === 'undefined') return
    window.removeEventListener('resize', scheduleDropdownReposition)
    window.removeEventListener('scroll', onGlobalScroll, true)
    window.removeEventListener('wheel', onGlobalWheel, true)
    positionListenersBound = false
}

function emitSelection(nextValue) {
    emit('update:modelValue', nextValue)
    emit('change', nextValue)
}

function clearSelection() {
    if (props.multiple) {
        emitSelection([])
    } else {
        emitSelection(props.emptyValue)
    }
    searchTerm.value = ''
}

function scheduleHoverLeaveClose() {
    if (!props.closeOnHoverLeave || !isOpen.value) return
    clearHoverLeaveTimer()
    const delayMs = Math.max(0, Number(props.closeOnHoverLeaveDelayMs || 0))
    hoverLeaveTimerId = setTimeout(() => {
        hoverLeaveTimerId = 0
        if (!props.closeOnHoverLeave || !isOpen.value) return
        if (rootHovered.value || dropdownHovered.value) return
        closeDropdown()
    }, delayMs)
}

function closeDropdown({ clearSearch = true } = {}) {
    if (!isOpen.value) return
    isOpen.value = false
    highlightedIndex.value = -1
    clearSearchTimer()
    clearHoverLeaveTimer()
    rootHovered.value = false
    dropdownHovered.value = false
    asyncError.value = ''
    if (clearSearch) searchTerm.value = ''
    emit('close')
    unbindPositionListeners()
}

function onRootPointerEnter() {
    rootHovered.value = true
    clearHoverLeaveTimer()
}

function onRootPointerLeave() {
    rootHovered.value = false
    scheduleHoverLeaveClose()
}

function onDropdownPointerEnter() {
    dropdownHovered.value = true
    clearHoverLeaveTimer()
}

function onDropdownPointerLeave() {
    dropdownHovered.value = false
    scheduleHoverLeaveClose()
}

function firstEnabledOptionIndex(startIndex = 0, step = 1) {
    const list = displayOptions.value
    if (!list.length) return -1
    let current = startIndex
    const maxIterations = list.length + 1
    for (let count = 0; count < maxIterations; count += 1) {
        if (current < 0) current = list.length - 1
        if (current >= list.length) current = 0
        if (!list[current]?.disabled) return current
        current += step
    }
    return -1
}

function ensureHighlightedIndex() {
    if (!displayOptions.value.length) {
        highlightedIndex.value = -1
        return
    }
    if (
        highlightedIndex.value >= 0 &&
        highlightedIndex.value < displayOptions.value.length &&
        !displayOptions.value[highlightedIndex.value]?.disabled
    ) {
        return
    }
    const selected = selectedValues.value[0]
    if (selected !== undefined) {
        const selectedIndex = displayOptions.value.findIndex((option) =>
            isSameValue(option.value, selected)
        )
        if (selectedIndex >= 0 && !displayOptions.value[selectedIndex]?.disabled) {
            highlightedIndex.value = selectedIndex
            return
        }
    }
    highlightedIndex.value = firstEnabledOptionIndex(0, 1)
}

function scrollHighlightedIntoView() {
    const list = listRef.value
    if (!(list instanceof HTMLElement)) return
    const index = highlightedIndex.value
    if (index < 0) return
    const optionNode = list.querySelector(`[data-option-index="${index}"]`)
    if (!(optionNode instanceof HTMLElement)) return
    optionNode.scrollIntoView?.({ block: 'nearest' })
}

function focusSearchInput() {
    if (!props.searchable) return
    const node = searchInputRef.value
    if (!(node instanceof HTMLInputElement)) return
    node.focus({ preventScroll: true })
    const length = node.value.length
    node.setSelectionRange(length, length)
}

function openDropdown() {
    if (props.disabled) return
    if (isOpen.value) return
    isOpen.value = true
    emit('open')
    nextTick(() => {
        ensureHighlightedIndex()
        bindPositionListeners()
        updateDropdownPosition()
        focusSearchInput()
        scrollHighlightedIntoView()
    })
}

function toggleDropdown() {
    if (isOpen.value) {
        closeDropdown()
        return
    }
    openDropdown()
}

function createTag(tagValue) {
    const value = String(tagValue || '').trim()
    if (!value) return
    const option = normalizeOption({
        value,
        label: value,
        created: true
    })
    if (!createdOptions.value.some((row) => isSameValue(row.value, option.value))) {
        createdOptions.value = [...createdOptions.value, option]
    }
    emit('create-tag', value)
    selectOption(option)
}

function selectOption(option) {
    if (!option || option.disabled) return

    if (option.isCreateTag) {
        createTag(option.raw?.value)
        return
    }

    if (props.multiple) {
        const current = [...selectedValues.value]
        const index = current.findIndex((row) => isSameValue(row, option.value))
        if (index >= 0) {
            current.splice(index, 1)
        } else {
            current.push(option.value)
        }
        emitSelection(current)
        if (shouldCloseAfterSelect.value) closeDropdown()
        else {
            searchTerm.value = ''
            nextTick(() => {
                ensureHighlightedIndex()
                scrollHighlightedIntoView()
                scheduleDropdownReposition()
            })
        }
        return
    }

    emitSelection(option.value)
    closeDropdown()
}

function removeValue(value) {
    if (!props.multiple) {
        clearSelection()
        return
    }
    const next = selectedValues.value.filter((row) => !isSameValue(row, value))
    emitSelection(next)
}

function moveHighlight(step) {
    if (!displayOptions.value.length) return
    const start =
        highlightedIndex.value >= 0
            ? highlightedIndex.value + step
            : step > 0
              ? 0
              : displayOptions.value.length - 1
    const nextIndex = firstEnabledOptionIndex(start, step)
    highlightedIndex.value = nextIndex
    nextTick(() => {
        scrollHighlightedIntoView()
    })
}

function onOptionMouseEnter(index) {
    if (displayOptions.value[index]?.disabled) return
    highlightedIndex.value = index
}

function onTriggerKeydown(event) {
    if (props.disabled) return
    const key = String(event.key || '')

    if (key === 'Tab') {
        closeDropdown({ clearSearch: true })
        return
    }

    if (key === 'Escape') {
        if (!isOpen.value) return
        event.preventDefault()
        closeDropdown()
        triggerRef.value?.focus?.({ preventScroll: true })
        return
    }

    if (key === 'ArrowDown') {
        event.preventDefault()
        if (!isOpen.value) {
            openDropdown()
            return
        }
        moveHighlight(1)
        return
    }

    if (key === 'ArrowUp') {
        event.preventDefault()
        if (!isOpen.value) {
            openDropdown()
            return
        }
        moveHighlight(-1)
        return
    }

    if (key === 'Enter') {
        if (!isOpen.value) {
            event.preventDefault()
            openDropdown()
            return
        }
        event.preventDefault()
        const option = displayOptions.value[highlightedIndex.value]
        if (option) selectOption(option)
        return
    }

    if (key === 'Backspace' && props.multiple && !searchTerm.value) {
        const last = selectedValues.value[selectedValues.value.length - 1]
        if (last !== undefined) {
            event.preventDefault()
            removeValue(last)
        }
    }
}

function handleBack() {
    closeDropdown()
    emit('back')
}

function onDocumentPointerDown(event) {
    if (!isOpen.value) return
    const target = event?.target
    if (!(target instanceof Node)) return
    const root = rootRef.value
    const dropdown = dropdownRef.value
    if (root instanceof HTMLElement && root.contains(target)) return
    if (dropdown instanceof HTMLElement && dropdown.contains(target)) return
    closeDropdown()
}

async function runAsyncSearch(query) {
    if (!usingAsyncSearch.value) return
    const requestId = ++searchRequestId
    asyncLoading.value = true
    asyncError.value = ''
    try {
        const response = await props.asyncSearch(query)
        if (requestId !== searchRequestId) return
        const rows = Array.isArray(response) ? response : []
        remoteOptions.value = rows.map((row) => normalizeOption(row))
    } catch (error) {
        if (requestId !== searchRequestId) return
        remoteOptions.value = []
        asyncError.value = String(error?.message || 'Не удалось загрузить варианты.')
    } finally {
        if (requestId === searchRequestId) {
            asyncLoading.value = false
            nextTick(() => {
                ensureHighlightedIndex()
                scheduleDropdownReposition()
            })
        }
    }
}

function scheduleAsyncSearch() {
    if (!usingAsyncSearch.value) return
    clearSearchTimer()
    const query = String(searchTerm.value || '').trim()
    const minLen = Math.max(0, Number(props.minSearchLength || 0))
    if (!query && minLen > 0) {
        remoteOptions.value = []
        asyncLoading.value = false
        asyncError.value = ''
        return
    }
    const delay = Math.max(0, Number(props.debounceMs || 0))
    searchTimerId = setTimeout(() => {
        searchTimerId = 0
        void runAsyncSearch(query)
    }, delay)
}

watch(
    () => isOpen.value,
    (open) => {
        if (open && usingAsyncSearch.value) {
            scheduleAsyncSearch()
            return
        }
        if (!open) {
            clearSearchTimer()
            asyncLoading.value = false
            asyncError.value = ''
        }
    }
)

watch(
    () => searchTerm.value,
    (value) => {
        emit('search', value)
        if (usingAsyncSearch.value) {
            scheduleAsyncSearch()
            return
        }
        if (!isOpen.value) return
        ensureHighlightedIndex()
        nextTick(() => {
            scrollHighlightedIntoView()
            scheduleDropdownReposition()
        })
    }
)

watch(
    () => [displayOptions.value.length, asyncLoading.value, asyncError.value],
    () => {
        if (!isOpen.value) return
        ensureHighlightedIndex()
        nextTick(() => {
            scrollHighlightedIntoView()
            scheduleDropdownReposition()
        })
    }
)

onMounted(() => {
    isMounted.value = true
    document.addEventListener('pointerdown', onDocumentPointerDown, true)
})

onBeforeUnmount(() => {
    clearSearchTimer()
    clearHoverLeaveTimer()
    unbindPositionListeners()
    if (positionRafId && typeof window !== 'undefined') cancelAnimationFrame(positionRafId)
    document.removeEventListener('pointerdown', onDocumentPointerDown, true)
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
                    'Р’С‹Р±РѕСЂ'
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
                @pointerenter="onRootPointerEnter"
                @pointerleave="onRootPointerLeave"
            >
                <span v-if="compact" class="app-select-compact-icon">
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
                <Transition name="app-select-dropdown-fade">
                    <section
                        v-if="isOpen"
                        ref="dropdownRef"
                        class="app-select-dropdown"
                        :class="dropdownClass ? [dropdownClass] : []"
                        :style="dropdownStyle"
                        @wheel.stop
                        @pointerenter="onDropdownPointerEnter"
                        @pointerleave="onDropdownPointerLeave"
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
                            class="app-select-list"
                            :style="{ maxHeight: listMaxHeight }"
                            role="listbox"
                            :aria-labelledby="selectId"
                            :aria-multiselectable="multiple ? 'true' : undefined"
                        >
                            <li
                                v-if="showBack"
                                class="app-select-option app-select-option--back"
                                role="option"
                                aria-selected="false"
                                @mousedown.prevent
                                @click.stop="handleBack"
                            >
                                <AppIcon
                                    name="arrow-down"
                                    :size="18"
                                    color="currentColor"
                                    style="transform: rotate(90deg)"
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
<style>
.select-component.active-cell .select-header {
    box-shadow: 0 0 0 2px var(--blue__white);
}

.select-component.modal__select .select-header {
    box-shadow: 0 0 0 2px var(--blue__white) inset;
}

.select-component {
    white-space: nowrap;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.select-component.active {
    z-index: 101;
}

.form > div,
.form__container > div {
    z-index: auto !important;
}

.select-header {
    border-radius: var(--ui-radius);
    transition: all var(--app-transition-speed) var(--motion-ease-standard);
    padding: 0 var(--padding-12);
    box-shadow: 0 0 0 2px var(--blue__white) inset;
    min-height: 44px;
}

.select-component.active .select-header {
    box-shadow: 0 0 0 2px var(--blue__white) inset;
}

.select-label {
    font-size: 15px;
    color: var(--blue__white);
}

.select-icon {
    display: inline-flex;
    transition: none;
}

.select-icon.swinging {
    animation: none;
}

.select-header.active .select-icon {
    transform: rotate(-180deg);
}

.select-dropdown {
    cursor: default;
    max-height: 342px;
    overflow: auto;
    position: absolute;
    top: 100%;
    left: 0;
    width: 100%;
    margin: 6px 0;
    padding: var(--padding-6);
    text-align: left;
    background-color: var(--interactive-color);
    border-radius: var(--ui-radius);
    box-shadow: 0 2px 8px 0 var(--black-mutted-4);
    z-index: 10;
}

.select-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--gap-12);
    min-height: 36px;
    padding: var(--padding-6) var(--padding-12);
    font-size: 15px;
    line-height: 1.2;
    color: var(--interactive-color);
    border-radius: var(--ui-radius);
    background-color: var(--surface-raised);
    transition: all var(--app-transition-speed);
    white-space: normal;
    overflow-wrap: anywhere;
}

.select-option > span {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.select-option svg {
    flex: 0 0 auto;
}

.select-option:hover {
    background-color: var(--interactive-color);
    box-shadow: 0 0 0 2px var(--white) inset;
    color: var(--white);
}

.select-option.selected {
    background-color: var(--main-color-mutted-1);
    box-shadow: 0 0 0 2px var(--main-color-mutted-2) inset;
    color: var(--interactive-color);
}

.select-option.selected:hover {
    background-color: var(--interactive-color);
    box-shadow: 0 0 0 2px var(--white) inset;
    color: var(--white);
}

.select-option--back {
    justify-content: flex-start;
    font-weight: 700;
    box-shadow: 0 -1px 0 0 var(--blue__white-mutted-2) inset;
}

.select-header.disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.attendance-trainer-select .select-header {
    height: 40px;
    min-height: 40px;
    padding: 0 var(--padding-12);
}

.attendance-trainer-select .select-label {
    overflow: hidden;
    text-overflow: ellipsis;
}

.attendance-trainer-dropdown {
    max-height: 240px;
    margin: 4px 0;
    padding: var(--padding-6);
    border-radius: var(--ui-radius);
    gap: var(--gap-6);
    box-shadow: 0 8px 32px var(--black-mutted-3);
}

.attendance-trainer-dropdown .select-option {
    min-height: 36px;
    padding: var(--padding-6) var(--padding-12);
    border-radius: var(--ui-radius);
}

/* ==========================================================================
    Standardized AppSelect styles (Forms & Modals)
   ========================================================================== */
.app-select-container {
    display: contents;
}

.app-select-wrapper {
    position: relative;
    width: 100%;
}

.app-select-label {
    font-size: 15px;
    font-weight: 500;
    color: var(--blue__white);
}

.app-select {
    position: relative;
    user-select: none;
    -webkit-user-select: none;
}

.app-select.is-compact {
    width: auto;
}

.app-select-compact-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.app-select.is-compact .app-select-trigger {
    width: auto;
    min-height: 44px;
    height: 44px;
    padding: 0 var(--padding-12);
    justify-content: center;
    gap: var(--gap-6);
}

.app-select.is-compact .app-select-actions {
    gap: 0;
}

.app-select-option--back {
    display: flex;
    align-items: center;
    gap: var(--gap-12);
    font-weight: 700;
    box-shadow: 0 -1px 0 0 var(--blue__white-mutted-2) inset;
}

.app-select-trigger {
    min-height: 55px;
    height: 55px;
    padding: 0 var(--padding-12);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--gap-12);
    border-radius: var(--ui-radius);
    box-shadow: 0 0 0 2px var(--blue__white) inset;
    background: var(--transparent);
    color: var(--blue__white);
    cursor: pointer;
    transition: all var(--app-transition-speed) var(--motion-ease-standard);
    font-size: 15px;
    box-sizing: border-box;
}

.app-select-trigger:focus-visible {
    outline: none;
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.app-select.is-open .app-select-trigger {
    box-shadow: 0 0 0 2px var(--main-color) inset;
}

.app-select.is-disabled .app-select-trigger {
    opacity: 0.55;
    cursor: not-allowed;
}

.app-select-single,
.app-select-values {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    text-align: left;
    font-size: 15px;
}

.app-select-placeholder {
    color: var(--blue__white);
    opacity: 0.65;
}

.app-select-actions {
    display: inline-flex;
    align-items: center;
    gap: var(--gap-6);
    flex-shrink: 0;
}

.app-select-arrow {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 16px;
    height: 16px;
    color: var(--blue__white);
    transition: transform var(--app-transition-speed) var(--motion-ease-standard);
}

.app-select-arrow svg {
    width: 14px;
    height: 14px;
    stroke-width: 1.5;
}

.app-select-arrow.is-open {
    transform: rotate(180deg);
}

.app-select-dropdown {
    position: fixed;
    z-index: 2147483200;
    overflow: hidden;
    border-radius: var(--ui-radius);
    background: var(--main-color);
    color: var(--white);
    box-shadow: 0 8px 32px var(--black-mutted-3);
    box-sizing: border-box;
}

.app-select-search {
    padding: var(--padding-6) var(--padding-12);
    box-shadow: inset 0 -1px 0 var(--main-color-mutted-2, var(--white-mutted-1));
}

.app-select-search input {
    width: 100%;
    height: 36px;
    padding: 0 var(--padding-12);
    border-radius: var(--ui-radius);
    outline: none;
    background: var(--white-mutted-15);
    color: var(--white);
    font-size: 14px;
}

.app-select-search input::placeholder {
    color: var(--text-secondary);
}

.app-select-list {
    list-style: none;
    margin: 0;
    padding: var(--padding-6);
    overflow-y: auto;
}

.app-select-option,
.app-select-message {
    position: relative;
    padding: var(--padding-12) var(--padding-24) var(--padding-12) var(--padding-12);
    border-radius: var(--ui-radius);
    font-size: 14px;
    color: var(--white);
    cursor: pointer;
    transition:
        background-color var(--motion-duration-fast) var(--motion-ease-standard),
        color var(--motion-duration-fast) var(--motion-ease-standard);
}

.app-select-option.is-highlighted,
.app-select-option:not(.is-disabled):hover,
.app-select-option.is-selected {
    background: var(--white-mutted-2);
    color: var(--white);
}

.app-select-option-check {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    width: 16px;
    height: 16px;
    color: currentColor;
}

.app-select-error {
    color: var(--red);
    font-size: 13px;
    margin-top: 2px;
}

.app-select-hint {
    color: var(--blue__white);
    opacity: 0.7;
    font-size: 13px;
    margin-top: 2px;
}
</style>
