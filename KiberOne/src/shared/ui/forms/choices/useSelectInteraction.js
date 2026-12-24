import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'
import { useSelectPosition } from './useSelectPosition.js'
import { useSelectOptions } from './useSelectOptions.js'
import { useSelectAsyncSearch } from './useSelectAsyncSearch.js'
import { activeDialogRoot } from '@/shared/lib/composables/useDialogLayer.js'

export function useSelectInteraction({ props, emit }) {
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
    const isObscuredByDialog = computed(() => Boolean(
        props.keepOpenOnDialog && activeDialogRoot.value &&
        !activeDialogRoot.value.contains(rootRef.value)
    ))
    watch(activeDialogRoot, (root, previous) => {
        if (!isOpen.value) return
        if (props.keepOpenOnDialog && (isObscuredByDialog.value ||
            (previous && !previous.contains(rootRef.value)))) {
            if (!isObscuredByDialog.value) nextTick(scheduleDropdownReposition)
            return
        }
        if ((root && !root.contains(rootRef.value)) ||
            (previous && previous.contains(rootRef.value) && previous !== root)) {
            closeDropdown()
        }
    })
    const highlightedIndex = ref(-1)
    const searchTerm = ref('')
    const {
        usingAsyncSearch,
        asyncLoading,
        asyncError,
        remoteOptions,
        clearSearchTimer,
        scheduleAsyncSearch
    } = useSelectAsyncSearch({
        props,
        searchTerm,
        onResults: () => {
            ensureHighlightedIndex()
            scheduleDropdownReposition()
        }
    })
    const createdOptions = ref([])
    const {
        dropdownStyle,
        scheduleDropdownReposition,
        updateDropdownPosition,
        bindPositionListeners,
        unbindPositionListeners
    } = useSelectPosition({
        props, isOpen, triggerRef, dropdownRef, rootRef,
        close: () => { if (!isObscuredByDialog.value) closeDropdown() }
    })

    let hoverLeaveTimerId = 0

    const rootHovered = ref(false)
    const dropdownHovered = ref(false)

    const {
        normalizeOption,
        valueKey,
        isSameValue,
        serializeValue,
        selectedValues,
        selectedOptions,
        singleSelectedOption,
        hasSelection,
        displayOptions
    } = useSelectOptions({ props, searchTerm, createdOptions, remoteOptions, usingAsyncSearch })

    const activeDescendantId = computed(() => {
        if (!isOpen.value) return undefined
        if (highlightedIndex.value < 0 || highlightedIndex.value >= displayOptions.value.length)
            return undefined
        return `${selectId.value}-option-${highlightedIndex.value}`
    })

    const shouldCloseAfterSelect = computed(() => {
        if (props.keepOpenOnSelect) return false
        if (!props.multiple) return true
        return Boolean(props.closeOnSelect)
    })
    const listMaxHeight = computed(() => {
        const resolved = Math.min(300, Math.max(120, Number(props.dropdownMaxHeight || 300)))
        return `${resolved}px`
    })

    function clearHoverLeaveTimer() {
        if (!hoverLeaveTimerId) return
        clearTimeout(hoverLeaveTimerId)
        hoverLeaveTimerId = 0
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

    function openDropdown({ focusSearch = true } = {}) {
        if (props.disabled) return
        if (isOpen.value) return
        isOpen.value = true
        emit('open')
        nextTick(() => {
            ensureHighlightedIndex()
            bindPositionListeners()
            updateDropdownPosition()
            if (focusSearch) focusSearchInput()
            scrollHighlightedIntoView()
        })
    }

    function onTriggerFocus(event) {
        if (event.currentTarget.matches(':focus-visible')) {
            openDropdown({ focusSearch: false })
        }
    }

    function onTriggerBlur(event) {
        if (dropdownRef.value?.contains(event.relatedTarget)) return
        if (rootRef.value?.contains(event.relatedTarget)) return
        if (props.keepOpenOnDialog && (isObscuredByDialog.value ||
            event.relatedTarget?.closest?.('.app-dialog-surface'))) return
        closeDropdown()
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
        triggerRef.value?.focus?.({ preventScroll: true })
        if (shouldCloseAfterSelect.value) closeDropdown()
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
            const firstAction = props.keepOpenOnSelect && isOpen.value && !event.shiftKey
                ? dropdownRef.value?.querySelector('button:not(:disabled)')
                : null
            if (firstAction) {
                event.preventDefault()
                firstAction.focus()
                return
            }
            closeDropdown({ clearSearch: true })
            return
        }

        if (key === 'Escape') {
            if (!isOpen.value) return
            event.preventDefault()
            event.stopPropagation()
            triggerRef.value?.focus?.({ preventScroll: true })
            closeDropdown()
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
        if (!isOpen.value || isObscuredByDialog.value) return
        const target = event?.target
        if (!(target instanceof Node)) return
        const root = rootRef.value
        const dropdown = dropdownRef.value
        if (root instanceof HTMLElement && root.contains(target)) return
        if (dropdown instanceof HTMLElement && dropdown.contains(target)) return
        closeDropdown()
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
            if (!isOpen.value) return
            if (usingAsyncSearch.value) {
                scheduleAsyncSearch()
                return
            }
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
        document.removeEventListener('pointerdown', onDocumentPointerDown, true)
    })

    return {
        effectivePlaceholder,
        selectId,
        listboxId,
        searchInputId,
        errorId,
        hintId,
        rootRef,
        triggerRef,
        dropdownRef,
        listRef,
        searchInputRef,
        isMounted,
        isOpen,
        highlightedIndex,
        searchTerm,
        asyncLoading,
        asyncError,
        dropdownStyle,
        valueKey,
        isSameValue,
        serializeValue,
        selectedValues,
        selectedOptions,
        singleSelectedOption,
        hasSelection,
        displayOptions,
        activeDescendantId,
        listMaxHeight,
        isObscuredByDialog,
        clearSelection,
        closeDropdown,
        onRootPointerEnter,
        onRootPointerLeave,
        onDropdownPointerEnter,
        onDropdownPointerLeave,
        openDropdown,
        toggleDropdown,
        selectOption,
        removeValue,
        onOptionMouseEnter,
        onTriggerKeydown,
        onTriggerFocus,
        onTriggerBlur,
        handleBack
    }
}
