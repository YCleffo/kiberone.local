<script setup>
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { formatFileItemSize, getFileItemIcon } from '@/shared/media/useFileItems.js'
import { buildPreviewFileNode } from '@/shared/media/filePreviewHelpers.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { fetchChatHistory } from '../services/chatHistory.js'
import { CHAT_MEDIA_TABS, collectChatMedia } from '../lib/chatMedia.js'

const props = defineProps({ chat: { type: Object, required: true } })
const modalStore = useModalStore()
const items = ref([])
const activeTab = ref('all')
const visibleLimit = ref(48)
const loading = ref(false)
const failed = ref(false)
let controller

const filtered = computed(() => activeTab.value === 'all' ? items.value : items.value.filter((item) => item.kind === activeTab.value))
const visible = computed(() => filtered.value.slice(0, visibleLimit.value))
const visualTab = computed(() => ['all', 'image', 'video'].includes(activeTab.value))

async function load() {
    controller?.abort()
    const request = new AbortController()
    controller = request
    loading.value = true
    failed.value = false
    try {
        const messages = await fetchChatHistory(props.chat.id, { signal: request.signal })
        if (!request.signal.aborted) items.value = collectChatMedia(messages).reverse()
    } catch {
        if (!request.signal.aborted) failed.value = true
    } finally {
        if (controller === request) loading.value = false
    }
}

function openPreview(item) {
    modalStore.openPreview(buildPreviewFileNode(item, {
        extra: { chat_id: props.chat.id, sender_name: item.senderName, sent_at: item.sentAt }
    }), item.url)
}

function itemIcon(item) {
    if (item.kind === 'voice') return 'call-mic'
    if (item.kind === 'audio') return 'attach-audio'
    return getFileItemIcon(item)
}

watch(activeTab, () => { visibleLimit.value = 48 })
onMounted(load)
onBeforeUnmount(() => controller?.abort())
</script>

<template>
    <div class="chat-media-gallery f fdc g6">
        <AppTabs v-model="activeTab" :items="CHAT_MEDIA_TABS" variant="pills" size="sm" aria-label="Тип вложений" />
        <p v-if="loading" class="chat-media-status">Загрузка…</p>
        <div v-else-if="failed" class="chat-media-status">
            <p>Не удалось загрузить</p>
            <AppButton size="sm" variant="secondary" @click="load">Повторить</AppButton>
        </div>
        <p v-else-if="!visible.length" class="chat-media-status">Нет</p>
        <div v-else class="chat-media-items g4" :class="{ 'chat-media-items--list': !visualTab }">
            <AppButton
                v-for="item in visible"
                :key="item.key"
                type="button"
                variant="unstyled"
                class="chat-media-tile f faic g6"
                :class="{ 'chat-media-tile--visual': ['image', 'video'].includes(item.kind) }"
                :aria-label="item.name"
                @click="openPreview(item)"
            >
                <img v-if="item.kind === 'image'" :src="item.url" :alt="item.name" loading="lazy" />
                <template v-else-if="item.kind === 'video'">
                    <video :src="item.url" muted playsinline preload="metadata" />
                    <AppIcon name="play" size="24" class="chat-media-play" />
                </template>
                <AppIcon v-else :name="itemIcon(item)" size="24" />
                <span class="chat-media-tile-name">{{ item.kind === 'voice' ? 'Голосовое сообщение' : item.name }}</span>
                <small v-if="formatFileItemSize(item)" class="chat-media-tile-size">{{ formatFileItemSize(item) }}</small>
            </AppButton>
        </div>
        <AppButton v-if="!loading && !failed && filtered.length > visibleLimit" variant="ghost" size="sm" @click="visibleLimit += 48">
            Ещё
        </AppButton>
    </div>
</template>

<style scoped>
.chat-media-gallery {
    min-width: 0;
}

.chat-media-gallery :deep(.app-tabs__item) {
    flex: 1 1 auto;
    padding-inline: var(--padding-4);
    text-transform: none;
    min-width: max-content;
}

.chat-media-items {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(130px, 100%), 1fr));
}

.chat-media-items--list {
    grid-template-columns: minmax(0, 1fr);
}

.chat-media-tile {
    position: relative;
    min-width: 0;
    min-height: var(--control-height-small);
    padding: var(--padding-6);
    border-radius: var(--ui-message-radius);
    background: var(--surface-control);
    color: var(--interactive-color);
    text-align: left;
}

.chat-media-tile--visual {
    aspect-ratio: 1 / 1;
    flex-direction: column;
    justify-content: flex-end;
    overflow: hidden;
}

.chat-media-tile img,
.chat-media-tile video {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.chat-media-play {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    color: var(--white-solid);
}

.chat-media-tile-name {
    min-width: 0;
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: var(--font-size-12);
}

.chat-media-tile--visual .chat-media-tile-name,
.chat-media-tile--visual .chat-media-tile-size {
    display: none;
}

.chat-media-tile-size {
    color: var(--text-secondary);
    font-size: var(--font-size-10);
    white-space: nowrap;
}

.chat-media-status {
    text-align: center;
    padding: var(--padding-12);
    color: var(--text-secondary);
}
</style>
