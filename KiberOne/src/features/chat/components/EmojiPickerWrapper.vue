<script setup>
import { computed, ref, onBeforeUnmount } from 'vue'
import { Picker, EmojiIndex } from '@/vendor/emoji-mart/src'
import data from '@/vendor/emoji-mart/data/all.json'
import '@/vendor/emoji-mart/css/emoji-mart.css'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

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
let cachedEmojiIndex = null
const emojiIndex = computed(() => {
    if (!pickerMounted.value) return null
    if (!cachedEmojiIndex) {
        cachedEmojiIndex = new EmojiIndex(data)
    }
    return cachedEmojiIndex
})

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
    <div>
        <AppButton type="button" class="emoji-button pointer f faic fjcc" @mousemove="emit('mouse-move')"
            @mouseleave="emit('mouse-leave')" @click="toggleEmoji">
            <AppIcon name="smiley" />
        </AppButton>
        <transition name="move__bottom">
            <div v-if="pickerMounted" v-show="showPicker" class="emoji-picker" @mousemove="emit('mouse-move-picker')"
                @mouseleave="emit('mouse-leave-picker')">
                <Picker :data="emojiIndex" set="apple" @select="handleSelect" />
            </div>
        </transition>
    </div>
</template>
