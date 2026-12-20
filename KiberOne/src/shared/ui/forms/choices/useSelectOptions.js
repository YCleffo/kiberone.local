import { computed } from 'vue'
import {
    normalizeAppSelectOption,
    getAppSelectValueKey,
    areAppSelectValuesSame,
    toAppSelectSearchToken
} from './appSelectUtils.js'

export function useSelectOptions({
    props,
    searchTerm,
    createdOptions,
    remoteOptions,
    usingAsyncSearch
}) {
    const normalizeOption = normalizeAppSelectOption

    function valueKey(value) {
        return getAppSelectValueKey(value, props.trackBy)
    }

    function isSameValue(left, right) {
        return areAppSelectValuesSame(left, right, props.trackBy)
    }

    function toSearchToken(value) {
        return toAppSelectSearchToken(value)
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
                return (
                    mergedOptions.value.find((option) => isSameValue(option.value, value)) || null
                )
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

    return {
        normalizeOption,
        valueKey,
        isSameValue,
        serializeValue,
        selectedValues,
        selectedOptions,
        singleSelectedOption,
        hasSelection,
        displayOptions
    }
}
