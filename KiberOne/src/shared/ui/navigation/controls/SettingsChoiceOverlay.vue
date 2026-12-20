<script setup>
import { computed } from 'vue'
import OverlayHeader from '@/shared/ui/navigation/controls/OverlayHeader.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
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
        default: () => []
    },
    groups: {
        type: Array,
        default: () => []
    }
})

const emit = defineEmits(['select', 'close'])
const optionGroups = computed(() =>
    props.groups.length ? props.groups : [{ title: props.sectionTitle, options: props.options }]
)

const isOptionVisible = (option) => option.visible !== false
const isOptionActive = (option, value) => {
    if (typeof option.active === 'function') return option.active(value)
    if (Object.prototype.hasOwnProperty.call(option, 'active')) return Boolean(option.active)
    return option.value === value
}
</script>

<template>
    <div class="mobile-settings-overlay choice-picker-overlay">
        <OverlayHeader :title="title" @back="emit('close')" />
        <div class="overlay-content scrollbar">
            <section
                v-for="group in optionGroups"
                :key="group.title"
                class="choice-picker-group"
                :aria-label="group.title || undefined"
            >
                <h3
                    v-if="group.title"
                    class="u__s"
                    :class="groups.length ? 'choice-picker-group__title' : 'overlay-section-title'"
                >
                    {{ group.title }}
                </h3>
                <div class="overlay-list">
                    <div
                        v-for="option in group.options.filter(isOptionVisible)"
                        :key="String(option.value)"
                        class="overlay-item f faic fjcsb pointer u__s"
                        :class="{ active: isOptionActive(option, modelValue) }"
                        @click="emit('select', option.value)"
                    >
                        <div v-if="option.preview || option.icon" class="item-left f faic g12">
                            <span
                                v-if="option.preview"
                                class="choice-theme-preview"
                                :style="{
                                    '--theme-preview-background': option.preview.background,
                                    '--theme-preview-accent': option.preview.accent
                                }"
                                aria-hidden="true"
                            />
                            <AppIcon v-else :name="option.icon" />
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
            </section>

            <slot />
        </div>
    </div>
</template>

<style scoped>
.choice-picker-group {
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
    gap: var(--gap-6);
}

.choice-picker-group__title {
    display: block;
    color: var(--text-secondary);
    font-size: var(--font-size-12);
    font-weight: 600;
    letter-spacing: 0;
    text-transform: none;
    padding: var(--padding-6) var(--padding-14);
}

.choice-theme-preview {
    display: grid;
    place-items: center;
    flex: 0 0 34px;
    height: 24px;
    border-radius: var(--ui-radius);
    background: var(--theme-preview-background, var(--surface-control));
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.choice-theme-preview::after {
    content: '';
    width: 12px;
    height: 12px;
    border-radius: 100%;
    background: var(--theme-preview-accent, var(--accent-color));
}
</style>
