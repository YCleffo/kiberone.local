<template>
    <teleport :to="getDialogPortalTarget()">
        <transition name="k-modal">
            <AppDialogSurface
                v-if="modalStore.isPreviewVisible"
                ref="previewModalRef"
                class="preview-modal"
                :class="{
                    'preview-modal--chat': isChatPreview,
                    'preview-modal--chat-visual': isChatVisualPreview,
                    'preview-modal--controls-hidden': shouldHideChatPreviewControls,
                    'preview-modal--video-mini': previewVideoMiniMode
                }"
                variant="preview"
                role="dialog"
                label="Предпросмотр файла"
                :blocking="!previewVideoMiniMode"
                :back-action="closePreviewDirectly"
                close-on-backdrop
                @backdrop="closePreviewDirectly"
                @escape="closePreviewDirectly"
                @keydown="handlePreviewModalKeydown"
                @pointermove="handlePreviewActivity"
                @mousemove="handlePreviewActivity"
                @touchstart="handlePreviewActivity"
                @click.capture="handleChatVisualPreviewClick"
            >
                <template #background>
                    <div
                        v-if="isChatVisualPreview && isImageFile(modalStore.previewNode)"
                        class="preview-chat-backdrop-layer"
                        aria-hidden="true"
                    >
                        <img :src="modalStore.previewUrl" alt="" draggable="false" />
                    </div>
                </template>
                <template #panel>
                    <div
                        class="preview-modal-content app-modal-panel relative f fdc faic fjcs"
                        @pointerdown.stop
                        @mousedown.stop
                        @mouseup.stop
                        @click.stop
                    >
                        <AppModalHeader
                            :sticky="false"
                            header-class="preview-modal-header"
                            close-aria-label="Закрыть"
                            close-hint="Закрыть"
                            :close-icon-color="previewControlIconColor"
                            @close="closePreviewDirectly"
                        >
                            <template #title
                                ><h3 class="preview-modal-title">
                                    {{ modalStore.previewNode?.name }}
                                </h3></template
                            >
                            <template #subtitle
                                ><span v-if="previewModalMetaText" class="preview-modal-meta">{{
                                    previewModalMetaText
                                }}</span></template
                            >
                            <template #actions>
                                <div
                                    id="preview-modal-file-actions"
                                    class="preview-modal-file-actions f faic g6"
                                />
                                <AppButton
                                    v-if="
                                        modalStore.previewNode?.type === 'file' &&
                                        !isVideoFile(modalStore.previewNode)
                                    "
                                    @click.stop="handleDownloadPreviewNode"
                                    class="preview-download-btn f faic fjcc"
                                    aria-label="Скачать"
                                    hint-u="Скачать"
                                >
                                    <AppIcon
                                        name="download"
                                        size="20"
                                        :color="previewControlIconColor"
                                    />
                                </AppButton>
                                <AppButton
                                    v-if="isChatPreview && !isVideoFile(modalStore.previewNode)"
                                    @click.stop="togglePreviewFullscreen"
                                    class="preview-fullscreen-btn fullscreen-btn f faic fjcc"
                                    aria-label="Во весь экран"
                                    hint-u="Во весь экран"
                                >
                                    <AppIcon
                                        name="fullscreen-frame"
                                        size="36"
                                        :color="previewControlIconColor"
                                    />
                                    <span class="fullscreen-cursors preview-fullscreen-cursors if faic fjcc">
                                        <AppIcon
                                            v-if="modalStore.isFullScreen === false"
                                            name="fullscreen-cursors-on"
                                            size="36"
                                            :color="previewControlIconColor"
                                        />
                                        <AppIcon
                                            v-if="modalStore.isFullScreen === true"
                                            name="fullscreen-cursors-off"
                                            size="36"
                                            :color="previewControlIconColor"
                                        />
                                    </span>
                                </AppButton>
                            </template>
                        </AppModalHeader>
                        <div
                            class="preview-modal-body f faic fjcc w-100"
                            ref="photoStageRef"
                            :class="{
                                'is-photo-zoomed': zoom > 1,
                                'is-photo-dragging': photoPan.dragging,
                                'is-image-preview': isImageFile(modalStore.previewNode)
                            }"
                            @wheel="onPhotoWheel"
                            @pointerdown="onPhotoPointerDown"
                            @pointermove="onPhotoPointerMove"
                            @pointerup="onPhotoPointerUp"
                            @pointercancel="onPhotoPointerCancel"
                            @lostpointercapture="onPhotoPointerCancel"
                        >
                            <img
                                v-if="isImageFile(modalStore.previewNode)"
                                ref="photoRef"
                                :src="modalStore.previewUrl"
                                class="preview-image"
                                :style="`transform: translate3d(${photoPan.x}px, ${photoPan.y}px, 0) scale(${zoom});`"
                                @load="onPhotoLoad"
                                @dragstart.prevent
                                draggable="false"
                                alt="Предпросмотр"
                            />

                            <ChatPreviewVideoPlayer
                                v-else-if="isVideoFile(modalStore.previewNode)"
                                :source="modalStore.previewUrl"
                                :title="modalStore.previewNode?.name"
                                :on-fullscreen="togglePreviewFullscreen"
                                :on-close="closePreviewDirectly"
                                @mini-change="previewVideoMiniMode = $event"
                                @activity="showPreviewControls"
                            />

                            <div
                                v-else-if="isAudioFile(modalStore.previewNode)"
                                class="preview-audio-container f fdc faic g12 w-100"
                            >
                                <div class="audio-disk-spinning f faic fjcc">
                                    <AppIcon
                                        :name="getPreviewIconName(modalStore.previewNode)"
                                        size="48"
                                        color="var(--interactive-color)"
                                    />
                                </div>
                                <audio
                                    :src="modalStore.previewUrl"
                                    controls
                                    autoplay
                                    class="preview-audio"
                                />
                            </div>

                            <DocumentFilePreview
                                v-else-if="documentPreviewType"
                                :type="documentPreviewType"
                                :url="modalStore.previewUrl"
                                :name="modalStore.previewNode?.name"
                            />

                            <div v-else class="preview-generic-card f fdc faic g24">
                                <AppIcon
                                    :name="getPreviewIconName(modalStore.previewNode)"
                                    size="96"
                                    class="preview-generic-icon"
                                    color="var(--interactive-color)"
                                />
                                <div class="f fdc faic g6">
                                    <span class="preview-file-name">{{
                                        modalStore.previewNode?.name
                                    }}</span>
                                    <span class="preview-file-size">{{
                                        formatPreviewSize(modalStore.previewNode?.size_bytes)
                                    }}</span>
                                    <span class="preview-file-size">Для просмотра скачайте файл.</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </AppDialogSurface>
        </transition>
    </teleport>
</template>

<script setup>
import { computed } from 'vue'
import { getDialogPortalTarget } from '@/shared/lib/composables/useDialogLayer.js'
import AppModalHeader from '@/shared/ui/feedback/dialogs/AppModalHeader.vue'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import AppDialogSurface from '@/shared/ui/feedback/dialogs/AppDialogSurface.vue'
import { useAppPreviewModal } from '@/app/composables/useAppPreviewModal.js'
import ChatPreviewVideoPlayer from '@/features/media/components/video/ChatPreviewVideoPlayer.vue'
import DocumentFilePreview from '@/shared/media/DocumentFilePreview.vue'
import {
    formatPreviewSize,
    getDocumentPreviewType,
    getPreviewIconName
} from '@/shared/media/filePreviewHelpers.js'

const modalStore = useModalStore()
const documentPreviewType = computed(() => getDocumentPreviewType(modalStore.previewNode))

const {
    photoStageRef,
    photoRef,
    previewModalRef,
    previewVideoMiniMode,
    isImageFile,
    isVideoFile,
    isAudioFile,
    isChatPreview,
    isChatVisualPreview,
    shouldHideChatPreviewControls,
    previewModalMetaText,
    previewControlIconColor,
    zoom,
    photoPan,
    onPhotoLoad,
    onPhotoWheel,
    onPhotoPointerDown,
    onPhotoPointerMove,
    onPhotoPointerUp,
    onPhotoPointerCancel,
    closePreviewDirectly,
    handlePreviewActivity,
    handleChatVisualPreviewClick,
    togglePreviewFullscreen,
    handlePreviewModalKeydown,
    handleDownloadPreviewNode,
    showPreviewControls
} = useAppPreviewModal()

defineExpose({ closePreviewDirectly })
</script>

<style scoped>
.preview-chat-backdrop-layer {
    position: absolute;
    inset: -42px;
    z-index: 0;
    overflow: hidden;
    pointer-events: none;
    background: var(--surface-midnight);
}

.preview-chat-backdrop-layer::after {
    content: '';
    position: absolute;
    inset: 0;
    background:
        radial-gradient(circle at 50% 45%, var(--call-glow-blue), var(--transparent) 34%),
        var(--surface-night-overlay);
}

.preview-chat-backdrop-layer img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    filter: blur(12px) saturate(1.15);
    transform: scale(1.08);
    opacity: 0.9;
}

.preview-modal--chat-visual {
    background: var(--surface-night-panel);

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: none;
    }

    padding: 0;
}

.preview-modal-content {
    background: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow:
        inset 0 0 0 2px var(--blue__white-mutted-2),
        0 24px 60px var(--black-solid-mutted-5);
    border-radius: var(--ui-radius);
    width: 100%;
    height: 100%;
    max-width: 100%;
    max-height: 100%;
    overflow: hidden;
}

.preview-modal--chat-visual .preview-modal-content {
    z-index: 1;
    background: var(--transparent);
    color: var(--text-on-accent);
    box-shadow: none;
    border-radius: 0;
}

.preview-modal--chat-visual .preview-modal-header {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    z-index: 6;
    background: linear-gradient(
        180deg,
        var(--surface-midnight-overlay-strong),
        var(--surface-midnight-transparent)
    );
    color: var(--text-on-accent);
    transition:
        opacity var(--motion-duration-standard) var(--motion-ease-standard),
        transform var(--motion-duration-standard) var(--motion-ease-standard);
}

.preview-modal--chat-visual.preview-modal--controls-hidden .preview-modal-header {
    opacity: 0;
    transform: translateY(-8px);
    pointer-events: none;
}

.preview-modal--chat-visual .preview-modal-title {
    color: var(--text-on-accent);
    text-shadow: 0 2px 10px var(--black-solid-mutted-55);
}

.preview-modal--chat-visual .preview-download-btn,
.preview-modal--chat-visual .preview-fullscreen-btn,
.preview-modal--chat-visual :deep(.close__btn) {
    background: var(--surface-primary);
    color: var(--interactive-color);
}

.preview-modal--chat-visual :deep(.close__btn) {
    filter: drop-shadow(0 4px 12px var(--black-solid-mutted-35));
}

.preview-modal-header :deep(#preview-modal-file-actions button),
.preview-modal-header :deep(#preview-modal-file-actions a) {
    background: var(--surface-control);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
}

.preview-modal-header :deep(#preview-modal-file-actions svg),
.preview-modal-header :deep(#preview-modal-file-actions .icon) {
    color: var(--interactive-color) !important;
}

.preview-modal-header {
    padding: var(--padding-24) var(--padding-24);
    background: var(--surface-primary);
}

.preview-modal-header :deep(.app-modal-header__main) {
    min-width: 0;
    flex: 1;
    text-align: left;
}

.preview-modal-title {
    font-size: var(--font-size-20);
    font-weight: 500;
    color: var(--interactive-color);
    margin: 0;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.preview-modal-meta {
    color: var(--blue__white-mutted-6);
    font-size: var(--font-size-12);
    line-height: 1.25;
    font-weight: 500;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.preview-modal--chat-visual .preview-modal-meta {
    color: var(--text-on-accent);
    opacity: 0.82;
}

.preview-modal-header :deep(.app-modal-header__actions) {
    flex-shrink: 0;
}

.preview-modal-file-actions:empty {
    display: none;
}

.preview-download-btn,
.preview-fullscreen-btn {
    width: 36px;
    height: 36px;
    color: var(--interactive-color);
    cursor: pointer;
}

.preview-download-btn {
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
}

.preview-fullscreen-btn {
    position: relative;
    border-radius: var(--ui-close-frame-radius);
    background: var(--transparent);
    box-shadow: none;
}

.preview-fullscreen-cursors {
    position: absolute;
    inset: 0;
    pointer-events: none;
}

.preview-fullscreen-btn:active .preview-fullscreen-cursors svg {
    transform: scale(0.92);
}

.preview-modal-body {
    flex: 1;
    padding: var(--padding-24);
    overflow: hidden;
    min-height: 0;
    position: relative;
    cursor: default;
}

.preview-modal-body.is-image-preview {
    touch-action: none;
}

.preview-modal--chat-visual .preview-modal-body {
    z-index: 1;
    padding: var(--padding-72) var(--padding-24) var(--padding-24);
    min-height: 0;
    height: 100%;
}

.preview-modal-body.is-photo-zoomed {
    cursor: grab;
}

.preview-modal-body.is-photo-dragging {
    cursor: grabbing;
}

.preview-image {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    transition: transform var(--motion-duration-instant) var(--motion-ease-out);
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    touch-action: none;
    cursor: inherit;
}

.preview-modal--chat-visual .preview-image {
    max-width: min(calc(92vw / var(--ui-scale, 1)), 1280px);
    max-height: 100%;
    border-radius: var(--ui-radius);
    box-shadow: 0 24px 80px var(--shadow-black-46);
}

.preview-modal-body.is-photo-dragging .preview-image {
    transition: none;
}

.preview-video-wrapper {
    flex: 1;
    min-height: 0;
    position: relative;
    border-radius: var(--ui-radius);
    overflow: hidden;
    background: var(--black-solid);
    box-shadow: 0 12px 36px var(--black-solid-mutted-5);
    isolation: isolate;
}

.preview-modal--chat-visual .preview-video-wrapper {
    width: min(calc(92vw / var(--ui-scale, 1)), 1280px) !important;
    height: 100% !important;
    max-height: 100%;
    flex: 0 1 auto;
    border-radius: var(--ui-radius);
    box-shadow: 0 24px 80px var(--black-solid-mutted-5);
}

.preview-video {
    width: 100%;
    height: 100%;
    flex: 1;
    min-height: 0;
    object-fit: contain;
    background: var(--black-solid);
    cursor: default;
    outline: none;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    display: block;
}

.preview-video-controls {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 3;
    padding: var(--padding-12) var(--padding-12);
    background: var(--surface-midnight-overlay);
    color: var(--text-on-accent);

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(12px);
    }
}

.preview-video-btn {
    width: 36px;
    height: 36px;
    border-radius: var(--ui-radius);
    background: var(--white-mutted-12);
    color: var(--text-on-accent);
    cursor: pointer;
    box-shadow: inset 0 0 0 1px var(--white-mutted-22);
}

.preview-video-time {
    min-width: 44px;
    color: var(--text-on-accent);
    font-size: var(--font-size-13);
    line-height: 1;
    text-align: center;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.preview-video-range,
.preview-volume-range {
    accent-color: var(--white);
    cursor: pointer;
}

.preview-video-range {
    flex: 1;
    min-width: 0;
}

.preview-volume-range {
    width: 110px;
}

.preview-modal--chat-visual .preview-video-controls,
.preview-modal--chat-visual .preview-video-timeline {
    color: var(--text-on-accent);
    transition:
        opacity var(--motion-duration-standard) var(--motion-ease-standard),
        transform var(--motion-duration-standard) var(--motion-ease-standard);
}

.preview-modal--chat-visual.preview-modal--controls-hidden .preview-video-controls,
.preview-modal--chat-visual.preview-modal--controls-hidden .preview-video-timeline {
    opacity: 0;
    transform: translateY(8px);
    pointer-events: none;
}

.preview-video-timeline {
    width: 100%;
    padding: 0 var(--padding-12);
}

.preview-audio-container {
    width: 100%;
    max-width: 500px;
    background: var(--surface-primary);
    padding: var(--padding-24);
    border-radius: var(--ui-radius);
    box-shadow:
        inset 0 0 0 1px var(--blue__white-mutted-2),
        0 8px 32px var(--black-solid-mutted-3);
}

.audio-disk-spinning {
    width: 100px;
    height: 100px;
    border-radius: 100%;
    background: linear-gradient(135deg, var(--surface-primary), var(--surface-control));
    animation: k-spin var(--motion-duration-background) var(--motion-ease-linear) infinite;
    margin-bottom: var(--padding-8);
    box-shadow: inset 0 0 0 2px var(--blue__white-mutted-3);
}

.preview-audio {
    width: 100%;
    margin-top: var(--padding-8);
}

.preview-generic-card {
    text-align: center;
    background: var(--surface-primary);
    padding: var(--padding-24);
    border-radius: var(--ui-radius);
    max-width: 450px;
    width: 100%;
    box-shadow:
        inset 0 0 0 1px var(--blue__white-mutted-2),
        0 8px 32px var(--black-solid-mutted-3);
}

.preview-generic-icon {
    width: 80px !important;
    height: 80px !important;
    background: var(--surface-control);
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    margin-bottom: var(--padding-12);
}

.preview-file-name {
    font-size: var(--font-size-18);
    font-weight: 500;
    color: var(--interactive-color);
    display: block;
    word-break: break-all;
}

.preview-file-size {
    font-size: var(--font-size-14);
    color: var(--blue__white-mutted-6);
    display: block;
}

@media (max-width: 768px) {
    .preview-modal--chat-visual .preview-modal-header {
        padding: var(--padding-12) var(--padding-12);
    }

    .preview-modal--chat-visual .preview-modal-body {
        padding: var(--padding-64) var(--padding-12) var(--padding-24);
    }

    .preview-modal--chat-visual .preview-image,
    .preview-modal--chat-visual .preview-video-wrapper {
        max-width: calc(96vw / var(--ui-scale, 1));
        max-height: 100%;
    }
}

.preview-modal--video-mini {
    inset: auto 0 0 auto !important;
    width: 0 !important;
    height: 0 !important;
    min-width: 0 !important;
    min-height: 0 !important;
    padding: 0 !important;
    overflow: visible !important;
    background: var(--transparent) !important;

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: none !important;
    }

    pointer-events: none !important;
}

.preview-modal--video-mini .preview-modal-content,
.preview-modal--video-mini .preview-modal-body {
    width: 0 !important;
    height: 0 !important;
    min-width: 0 !important;
    min-height: 0 !important;
    max-width: none !important;
    max-height: none !important;
    padding: 0 !important;
    margin: 0 !important;
    overflow: visible !important;
    background: var(--transparent) !important;
    box-shadow: none !important;
    pointer-events: none !important;
}

.preview-modal--video-mini .chat-video-player.is-mini {
    pointer-events: auto !important;
}

.preview-modal--video-mini .preview-modal-header,
.preview-modal--video-mini .preview-chat-backdrop-layer {
    display: none !important;
}
</style>
