<script setup>
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineProps({
    title: {
        type: String,
        required: true
    },
    sectionTitle: {
        type: String,
        default: ''
    },
    modelValue: {
        type: [String, Number, Boolean],
        default: ''
    },
    options: {
        type: Array,
        required: true
    }
})

const emit = defineEmits(['select', 'close'])

const isOptionVisible = (option) => option.visible !== false
const isOptionActive = (option, value) => {
    if (typeof option.active === 'function') return option.active(value)
    if (Object.prototype.hasOwnProperty.call(option, 'active')) return Boolean(option.active)
    return option.value === value
}
</script>

<template>
    <div class="mobile-settings-overlay choice-picker-overlay">
        <div class="overlay-header f faic">
            <AppButton class="btn-back f faic g4 pointer u__s" @click="emit('close')">
                <AppIcon name="arrow-down" class="chevron-right rotated-left" />
                <span>Назад</span>
            </AppButton>
            <span class="overlay-title u__s">{{ title }}</span>
        </div>
        <div class="overlay-content scrollbar">
            <div v-if="sectionTitle" class="overlay-section-title u__s">{{ sectionTitle }}</div>
            <div class="overlay-list">
                <div
                    v-for="option in options.filter(isOptionVisible)"
                    :key="String(option.value)"
                    class="overlay-item f faic fjcsb pointer u__s"
                    :class="{ active: isOptionActive(option, modelValue) }"
                    @click="emit('select', option.value)"
                >
                    <div v-if="option.icon" class="item-left f faic g12">
                        <AppIcon :name="option.icon" />
                        <span>{{ option.label }}</span>
                    </div>
                    <span v-else>{{ option.label }}</span>
                    <AppIcon
                        v-if="isOptionActive(option, modelValue)"
                        name="checkbox-check"
                        class="check-icon"
                    />
                </div>
            </div>

            <slot />
        </div>
    </div>
</template>
