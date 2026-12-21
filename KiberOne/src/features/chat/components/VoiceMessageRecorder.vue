<script setup>
import { computed } from 'vue'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useChatVoiceMessagesStore } from '@/features/chat/stores/modules/voiceMessagesStore.js'

const props = defineProps({
    disabled: {
        type: Boolean,
        default: false
    }
})

const voiceStore = useChatVoiceMessagesStore()

const isRecordingVoice = computed(() => voiceStore.isRecordingVoice)
const recordingSeconds = computed(() => voiceStore.recordingSeconds)
const isPaused = computed(() => voiceStore.isPausedVoice)

const formattedTime = computed(() => {
    const mins = Math.floor(recordingSeconds.value / 60)
        .toString()
        .padStart(2, '0')
    const secs = (recordingSeconds.value % 60).toString().padStart(2, '0')
    return `${mins}:${secs}`
})

const handleCancel = () => {
    confirmAction({
        title: 'Отменить запись?',
        message: 'Голосовое сообщение будет удалено и не отправится.',
        confirmText: 'Отменить запись',
        cancelText: 'Продолжить',
        variant: 'danger',
        action: voiceStore.cancelRecording
    })
}
</script>

<template>
    <div
        v-if="isRecordingVoice"
        class="voice-recording-indicator f faic g6"
        :class="{ 'voice-recording-indicator--paused': isPaused }"
        role="status"
    >
        <span class="voice-recording-indicator__dot" aria-hidden="true" />
        <span>{{ formattedTime }}</span>
        <AppButton
            type="button"
            variant="ghost"
            size="sm"
            icon-only
            :aria-label="isPaused ? 'Продолжить запись' : 'Приостановить запись'"
            :hint-u="isPaused ? 'Продолжить запись' : 'Пауза'"
            :disabled="props.disabled || voiceStore.isSubmittingVoice"
            @click="voiceStore.togglePause"
        >
            <AppIcon :name="isPaused ? 'play' : 'pause'" :size="16" />
        </AppButton>
        <AppButton
            type="button"
            variant="ghost"
            size="sm"
            icon-only
            aria-label="Отменить запись"
            :disabled="props.disabled"
            @click="handleCancel"
        >
            <AppIcon name="close-small" :size="16" />
        </AppButton>
    </div>

    <AppButton
        v-else
        type="button"
        variant="ghost"
        size="sm"
        icon-only
        aria-label="Записать голосовое сообщение"
        hint-u="Голосовое сообщение"
        :disabled="props.disabled || voiceStore.isRequestingVoice || voiceStore.isSubmittingVoice"
        @click="voiceStore.startRecording"
    >
        <AppIcon name="call-mic" />
    </AppButton>
</template>
