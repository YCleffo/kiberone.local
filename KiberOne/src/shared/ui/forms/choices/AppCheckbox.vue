<script setup>
import { computed, useId } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false
    },
    id: {
        type: String,
        default: ''
    },
    name: {
        type: String,
        default: ''
    },
    ariaLabel: {
        type: String,
        default: 'Флажок'
    },
    strokeColor: {
        type: String,
        default: 'white'
    },
    disabled: {
        type: Boolean,
        default: false
    }
})

defineEmits(['update:modelValue'])

const generatedId = useId()
const checkboxId = computed(() => props.id || `app-checkbox-${generatedId}`)
const checkboxName = computed(() => props.name || checkboxId.value.replace(/-/g, '_'))
</script>

<template>
    <label :for="checkboxId" class="checkbox-wrapper pointer u__s" :class="{ disabled }">
        <input
            type="checkbox"
            :id="checkboxId"
            :name="checkboxName"
            :aria-label="ariaLabel"
            :checked="modelValue"
            :disabled="disabled"
            @change="$emit('update:modelValue', $event.target.checked)"
            class="hidden-checkbox"
        />
        <div class="checkbox-container pointer relative f faic fjcc">
            <AppIcon
                name="checkbox-check"
                size="16"
                :class="['checkbox-active', modelValue ? 'active' : '']"
            />
        </div>
    </label>
</template>
<style scoped>
.checkbox-wrapper {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
}

.checkbox-wrapper.disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.checkbox-wrapper.disabled .checkbox-container,
.checkbox-wrapper.disabled .checkbox-active {
    cursor: not-allowed;
}

.hidden-checkbox {
    position: absolute;
    width: 1px;
    height: 1px;
    margin: calc(-1 * var(--padding-1));
    padding: 0;
    overflow: hidden;
    clip: rect(0 0 0 0);
    clip-path: inset(50%);
    white-space: nowrap;
}

.checkbox-wrapper input:focus-visible + .checkbox-container {
    outline: 2px solid var(--focus-ring-color);
    outline-offset: 2px;
}

.checkbox-container {
    width: 20px;
    height: 20px;
    flex: 0 0 20px;
    border-radius: var(--ui-radius);
    background-color: var(--surface-subtle);
    box-shadow: inset 0 0 0 2px var(--interactive-color);
    color: var(--text-primary);
    transition:
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard),
        color var(--motion-duration-quick) var(--motion-ease-standard);
}

.checkbox-wrapper input:checked + .checkbox-container {
    background-color: var(--interactive-color);
    box-shadow: inset 0 0 0 2px var(--interactive-color);
    color: var(--white);
}

.checkbox-active {
    width: 16px;
    height: 16px;
    cursor: pointer;
    opacity: 0;
    transform: scale(0.6);
    color: inherit;
    pointer-events: none;
    transition:
        opacity var(--motion-duration-standard) var(--motion-ease-material),
        transform var(--motion-duration-standard) var(--motion-ease-material);
}

.checkbox-active.active {
    opacity: 1;
    transform: scale(1);
}
</style>
