<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useCallStore } from '../stores/callStore.js'
import { useChatStore } from '../stores/chatStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { getDialogPortalTarget } from '@/shared/lib/composables/useDialogLayer.js'
import AppDialogSurface from '@/shared/ui/feedback/dialogs/AppDialogSurface.vue'

const calls = useCallStore()
const chat = useChatStore()
const auth = useAuthStore()
const modal = useModalStore()
const remote = ref(null)
const local = ref(null)
const playbackBlocked = ref(false)
const seconds = ref(0)
let clock = null
let ringingTimer = null
const identity = computed(() =>
    auth.hasValidatedSession && ['student', 'staff'].includes(auth.account?.actor_type)
        ? `${auth.account.actor_type}:${auth.account.id}`
        : null
)
const incoming = computed(
    () => calls.call?.direction === 'incoming' && calls.call.state === 'ringing'
)
const video = computed(() => calls.call?.kind === 'video')
const accepted = computed(() => calls.call?.state === 'accepted')
const peerName = computed(
    () => chat.chats.find(item => Number(item.id) === calls.call?.chat_id)?.name ||
        calls.call?.peer_name || 'Собеседник'
)
const duration = computed(
    () =>
        `${String(Math.floor(seconds.value / 60)).padStart(2, '0')}:${String(seconds.value % 60).padStart(2, '0')}`
)

async function playRemote() {
    const element = remote.value
    const stream = calls.remoteStream
    if (!element || !stream) return
    try {
        await element.play()
        if (element.srcObject === stream) playbackBlocked.value = false
    } catch (error) {
        if (element.srcObject === stream && error.name !== 'AbortError') playbackBlocked.value = true
    }
}

watch(
    [remote, () => calls.remoteStream],
    ([element, stream]) => {
        playbackBlocked.value = false
        if (element && element.srcObject !== stream) {
            element.srcObject = stream
            if (stream) void playRemote()
        }
    },
    { flush: 'post' }
)
watch(
    [local, () => calls.localStream],
    ([element, stream]) => {
        if (element && element.srcObject !== stream) element.srcObject = stream
    },
    { flush: 'post' }
)

watch(
    identity,
    (value, previous) => {
        if (previous) calls.stopPolling()
        if (value) calls.startPolling()
    },
    { immediate: true }
)

watch(incoming, (value) => {
    clearInterval(ringingTimer)
    if (value) {
        modal.playNotificationSound()
        ringingTimer = setInterval(() => modal.playNotificationSound(), 3000)
    }
})

onMounted(() => {
    clock = setInterval(() => {
        const connectedAt = calls.getConnectedAt()
        seconds.value = connectedAt ? Math.floor((Date.now() - connectedAt) / 1000) : 0
    }, 1000)
})
onBeforeUnmount(() => {
    clearInterval(clock)
    clearInterval(ringingTimer)
    calls.stopPolling()
})
</script>

<template>
    <Teleport :to="getDialogPortalTarget()">
        <AppDialogSurface
            v-if="calls.call"
            label="Звонок"
            role="dialog"
            width="560px"
            :close-on-esc="false"
        >
            <div class="call-panel f fdc g12">
                <h3 class="app-dialog-title">{{ video ? 'Видеозвонок' : 'Аудиозвонок' }}</h3>
                <h3>{{ peerName }}</h3>
                <p role="status">
                    {{ calls.status }} <span v-if="accepted && seconds">· {{ duration }}</span>
                </p>
                <div v-if="video && !incoming" class="call-video-stage">
                    <video ref="remote" class="call-remote-video" autoplay playsinline />
                    <video
                        ref="local"
                        v-show="!calls.cameraOff"
                        class="call-local-video"
                        autoplay
                        muted
                        playsinline
                    />
                </div>
                <audio v-else-if="accepted" ref="remote" autoplay />
                <AppButton
                    v-if="playbackBlocked && accepted"
                    variant="secondary"
                    @click="playRemote"
                    >Включить звук</AppButton
                >
                <div class="call-controls f faic fjcc g6">
                    <AppButton
                        v-if="incoming"
                        variant="primary"
                        :disabled="calls.busy"
                        @click="calls.accept"
                        >Ответить</AppButton
                    >
                    <AppButton
                        v-if="!incoming"
                        variant="secondary"
                        :aria-pressed="calls.muted"
                        @click="calls.toggleMicrophone"
                    >
                        {{ calls.muted ? 'Включить микрофон' : 'Выключить микрофон' }}
                    </AppButton>
                    <AppButton
                        v-if="video && !incoming"
                        variant="secondary"
                        :disabled="calls.busy"
                        :aria-pressed="calls.cameraOff"
                        @click="calls.toggleCamera"
                    >
                        {{ calls.cameraOff ? 'Включить камеру' : 'Выключить камеру' }}
                    </AppButton>
                    <AppButton variant="danger" @click="calls.end(incoming ? 'decline' : 'end')">
                        {{ incoming ? 'Отклонить' : 'Завершить' }}
                    </AppButton>
                </div>
            </div>
        </AppDialogSurface>
    </Teleport>
</template>

<style scoped>
.call-panel {
    width: 100%;
    min-width: 0;
    text-align: center;
    overflow-wrap: anywhere;
}
.call-video-stage {
    position: relative;
    background: var(--black);
    border-radius: var(--ui-radius);
    overflow: hidden;
    aspect-ratio: 16 / 9;
}
.call-remote-video {
    width: 100%;
    height: 100%;
    object-fit: contain;
}
.call-local-video {
    position: absolute;
    right: var(--padding-8);
    bottom: var(--padding-8);
    width: 30%;
    border-radius: var(--ui-radius);
    background: var(--black);
}
.call-controls {
    flex-wrap: wrap;
}

.call-controls .btn {
    white-space: normal;
    line-height: 1.3;
    text-transform: none;
    font-size: var(--font-size-14);
}

@container page (max-width: 420px) {
    .call-controls .btn {
        flex: 1 1 100%;
    }
}
</style>
