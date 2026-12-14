<script setup>
import { ref, computed, useId } from 'vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppEmptyState from '@/shared/ui/feedback/status/AppEmptyState.vue'

const props = defineProps({
    id: {
        type: String,
        default: ''
    },
    modelValue: {
        type: Array,
        default: () => []
    },
    items: {
        type: Array,
        default: () => []
    },
    valueKey: {
        type: String,
        default: 'id'
    },
    labelKey: {
        type: String,
        default: 'name'
    },
    disabledKey: {
        type: String,
        default: 'disabled'
    },
    searchable: {
        type: Boolean,
        default: false
    },
    searchPlaceholder: {
        type: String,
        default: 'Поиск...'
    },
    showSelectAll: {
        type: Boolean,
        default: false
    },
    selectAllLabel: {
        type: String,
        default: 'Выбрать все'
    },
    layout: {
        type: String,
        default: 'list' // list | grid | wrap
    },
    checkboxPosition: {
        type: String,
        default: 'right' // right | left
    },
    disabled: {
        type: Boolean,
        default: false
    },
    strokeColor: {
        type: String,
        default: ''
    },
    itemClass: {
        type: [String, Array, Object],
        default: ''
    },
    emptyTitle: {
        type: String,
        default: 'Ничего не найдено'
    }
})

const emit = defineEmits(['update:modelValue', 'change', 'select-all'])

const generatedId = useId()
const searchQuery = ref('')

const getItemValue = (item, index) => {
    if (typeof item === 'string' || typeof item === 'number') return item
    return item?.[props.valueKey] ?? item?.value ?? item?.id ?? item?.key ?? index
}

const getItemLabel = (item, index) => {
    if (typeof item === 'string' || typeof item === 'number') return String(item)
    return item?.[props.labelKey] ?? item?.label ?? item?.name ?? item?.title ?? item?.text ?? String(getItemValue(item, index))
}

const isItemDisabled = (item) => {
    if (props.disabled) return true
    if (typeof item === 'object' && item !== null) {
        return Boolean(item[props.disabledKey] ?? item.disabled)
    }
    return false
}

const isItemSelected = (item, index) => {
    const val = getItemValue(item, index)
    return (props.modelValue || []).some((v) => String(v) === String(val))
}

const filteredItems = computed(() => {
    const list = props.items || []
    if (!props.searchable || !searchQuery.value.trim()) return list

    const q = searchQuery.value.trim().toLowerCase()
    return list.filter((item, index) => {
        const label = getItemLabel(item, index).toLowerCase()
        return label.includes(q)
    })
})

const isAllSelected = computed(() => {
    if (!filteredItems.value.length) return false
    return filteredItems.value.every((item, index) => isItemSelected(item, index))
})

const toggleItem = (item, index) => {
    if (isItemDisabled(item)) return
    const val = getItemValue(item, index)
    const current = [...(props.modelValue || [])]
    const existsIndex = current.findIndex((v) => String(v) === String(val))

    let newSelected
    let checked
    if (existsIndex >= 0) {
        current.splice(existsIndex, 1)
        newSelected = current
        checked = false
    } else {
        newSelected = [...current, val]
        checked = true
    }

    emit('update:modelValue', newSelected)
    emit('change', { value: newSelected, item, checked, index })
}

const toggleSelectAll = () => {
    if (props.disabled) return
    const selectableItems = filteredItems.value.filter((item) => !isItemDisabled(item))
    if (!selectableItems.length) return

    let newSelected
    if (isAllSelected.value) {
        // Deselect all currently filtered items
        const toRemove = new Set(selectableItems.map((item, idx) => String(getItemValue(item, idx))))
        newSelected = (props.modelValue || []).filter((v) => !toRemove.has(String(v)))
    } else {
        // Select all filtered items
        const existing = new Set((props.modelValue || []).map(String))
        selectableItems.forEach((item, idx) => {
            const v = getItemValue(item, idx)
            existing.add(String(v))
        })
        newSelected = Array.from(existing)
    }

    emit('update:modelValue', newSelected)
    emit('select-all', { isAllSelected: !isAllSelected.value, selected: newSelected })
}

const resolveStrokeColor = (item, index) => {
    if (props.strokeColor) return props.strokeColor
    return isItemSelected(item, index) ? 'var(--white)' : 'var(--main-color)'
}
</script>

<template>
    <div
        class="app-checkbox-group f fdc g12 w-100"
        :class="[
            `app-checkbox-group--${layout}`,
            { 'app-checkbox-group--disabled': disabled }
        ]"
    >
        <slot name="header" :query="searchQuery" :filtered-items="filteredItems" />

        <div v-if="searchable" class="app-checkbox-group__search-wrap w-100">
            <AppInput
                v-model="searchQuery"
                type="search"
                :placeholder="searchPlaceholder"
                autocomplete="off"
                clearable
                class="app-checkbox-group__search w-100"
            />
        </div>

        <div
            v-if="showSelectAll && filteredItems.length > 0"
            class="app-checkbox-group__select-all f faic fjcsb pointer u__s"
            :class="{ active: isAllSelected, disabled }"
            @click="toggleSelectAll"
        >
            <span class="app-checkbox-group__select-all-label">
                {{ isAllSelected ? 'Снять выделение' : selectAllLabel }}
            </span>
            <div class="checkbox-control" @click.stop>
                <AppCheckbox
                    :id="`select-all-${id || generatedId}`"
                    :model-value="isAllSelected"
                    :stroke-color="isAllSelected ? 'var(--white)' : 'var(--main-color)'"
                    :disabled="disabled"
                    @update:model-value="toggleSelectAll"
                />
            </div>
        </div>

        <div
            class="app-checkbox-group__list w-100"
            :class="[
                layout === 'wrap' ? 'f fw g12' : 'f fdc g6',
                'groups__checkbox'
            ]"
        >
            <div
                v-for="(item, index) in filteredItems"
                :key="getItemValue(item, index)"
                class="app-checkbox-group__item f faic g12 w-100 pointer checkBoxActive groups__checkbox__item"
                :class="[
                    itemClass,
                    checkboxPosition === 'left' ? 'fjfs' : 'fjcsb',
                    {
                        active: isItemSelected(item, index),
                        disabled: isItemDisabled(item)
                    }
                ]"
                @click="toggleItem(item, index)"
            >
                
                <div
                    v-if="checkboxPosition === 'left'"
                    class="checkbox-control app-checkbox-group__checkbox"
                    @click.stop
                >
                    <AppCheckbox
                        :id="`chk-${getItemValue(item, index)}`"
                        :model-value="isItemSelected(item, index)"
                        :stroke-color="resolveStrokeColor(item, index)"
                        :disabled="isItemDisabled(item)"
                        @update:model-value="toggleItem(item, index)"
                    />
                </div>

                <slot
                    name="item"
                    :item="item"
                    :selected="isItemSelected(item, index)"
                    :toggle="() => toggleItem(item, index)"
                    :label="getItemLabel(item, index)"
                    :value="getItemValue(item, index)"
                    :index="index"
                >
                    <span class="app-checkbox-group__item-label">
                        <slot name="label" :item="item" :selected="isItemSelected(item, index)">
                            {{ getItemLabel(item, index) }}
                        </slot>
                    </span>
                </slot>

                
                <div
                    v-if="checkboxPosition === 'right'"
                    class="checkbox-control app-checkbox-group__checkbox"
                    @click.stop
                >
                    <AppCheckbox
                        :id="`chk-${getItemValue(item, index)}`"
                        :model-value="isItemSelected(item, index)"
                        :stroke-color="resolveStrokeColor(item, index)"
                        :disabled="isItemDisabled(item)"
                        @update:model-value="toggleItem(item, index)"
                    />
                </div>
            </div>

            <slot v-if="filteredItems.length === 0" name="empty">
                <AppEmptyState
                    :title="emptyTitle"
                    class="app-checkbox-group__empty w-100"
                />
            </slot>
        </div>
    </div>
</template>

<style scoped>

</style>
