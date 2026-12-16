<script setup>
import { defineAsyncComponent, ref, onBeforeUnmount } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const EmojiPickerPanel = defineAsyncComponent(() => import('./EmojiPickerPanel.vue'))

defineProps({
    showPicker: {
        type: Boolean,
        required: true
    },
    isMobileTrue: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits([
    'select',
    'toggle',
    'mouse-move',
    'mouse-leave',
    'mouse-move-picker',
    'mouse-leave-picker'
])

const pickerMounted = ref(false)
const pickerWarmupTask = ref(null)

const ensurePickerMounted = () => {
    if (!pickerMounted.value) {
        pickerMounted.value = true
    }
}

const schedulePickerWarmup = () => {
    if (pickerMounted.value || pickerWarmupTask.value !== null) {
        return
    }

    if (typeof window !== 'undefined' && 'requestIdleCallback' in window) {
        pickerWarmupTask.value = window.requestIdleCallback(
            () => {
                pickerMounted.value = true
                pickerWarmupTask.value = null
            },
            { timeout: 1200 }
        )
        return
    }

    pickerWarmupTask.value = setTimeout(() => {
        pickerMounted.value = true
        pickerWarmupTask.value = null
    }, 250)
}

const clearPickerWarmup = () => {
    if (pickerWarmupTask.value === null) {
        return
    }

    if (typeof window !== 'undefined' && 'cancelIdleCallback' in window) {
        window.cancelIdleCallback(pickerWarmupTask.value)
    } else {
        clearTimeout(pickerWarmupTask.value)
    }

    pickerWarmupTask.value = null
}

const handleSelect = (emoji) => {
    emit('select', emoji)
}

const toggleEmoji = (e) => {
    ensurePickerMounted()
    emit('toggle', e)
}

onBeforeUnmount(() => {
    clearPickerWarmup()
})

defineExpose({
    schedulePickerWarmup,
    ensurePickerMounted
})
</script>

<template>
    <div class="emoji-picker-anchor">
        <AppButton
            type="button"
            variant="ghost"
            size="sm"
            icon-only
            title="Эмодзи"
            aria-label="Выбрать эмодзи"
            @mousemove="emit('mouse-move')"
            @mouseleave="emit('mouse-leave')"
            @click="toggleEmoji"
        >
            <AppIcon name="smiley" />
        </AppButton>
        <transition name="move__bottom">
            <div
                v-if="pickerMounted"
                v-show="showPicker"
                class="emoji-picker"
                @mousemove="emit('mouse-move-picker')"
                @mouseleave="emit('mouse-leave-picker')"
            >
                <EmojiPickerPanel @select="handleSelect" />
            </div>
        </transition>
    </div>
</template>
