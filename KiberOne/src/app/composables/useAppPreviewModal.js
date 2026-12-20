import { computed, ref, watch, onBeforeUnmount } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { usePhotoZoom } from '@/shared/media/usePhotoZoom.js'
import { useFullscreen } from '@/shared/lib/composables/useFullscreen.js'
import {
    downloadPreviewNode,
    formatPreviewSize,
    isPreviewAudioFile,
    isPreviewImageFile,
    isPreviewVideoFile
} from '@/shared/media/filePreviewHelpers.js'

export function useAppPreviewModal() {
    const modalStore = useModalStore()
    const photoStageRef = ref(null)
    const photoRef = ref(null)
    const previewModalRef = ref(null)
    const previewControlsVisible = ref(true)
    const previewVideoMiniMode = ref(false)
    let previewControlsTimer = null

    const photoZoom = usePhotoZoom(photoStageRef, photoRef)
    const { toggleFullscreen } = useFullscreen()

    const isImageFile = isPreviewImageFile
    const isVideoFile = isPreviewVideoFile
    const isAudioFile = isPreviewAudioFile
    const isChatPreview = computed(() => modalStore.previewNode?.source === 'chat')
    const isChatVisualPreview = computed(
        () =>
            isChatPreview.value &&
            (isImageFile(modalStore.previewNode) || isVideoFile(modalStore.previewNode))
    )
    const shouldHideChatPreviewControls = computed(() =>
        isVideoFile(modalStore.previewNode)
            ? false
            : isChatVisualPreview.value && !previewControlsVisible.value
    )
    const previewModalMetaText = computed(() => {
        const node = modalStore.previewNode || {}
        const parts = []
        const size = Number(node.size_bytes || 0)
        if (size > 0) parts.push(formatPreviewSize(size))
        const sender = String(node.sender_name || node.author || '').trim()
        if (sender) parts.push(sender)
        const rawDate = String(node.sent_at || node.created_at || node.date || '').trim()
        if (rawDate) {
            const parsed = new Date(rawDate.includes('T') ? rawDate : rawDate.replace(' ', 'T'))
            if (!Number.isNaN(parsed.getTime())) {
                parts.push(
                    parsed.toLocaleString('ru-RU', {
                        day: '2-digit',
                        month: '2-digit',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit'
                    })
                )
            }
        }
        return parts.join(' · ')
    })
    const previewControlIconColor = computed(() =>
        isChatPreview.value ? 'var(--white)' : 'var(--interactive-color)'
    )

    const clearPreviewControlsTimer = () => {
        if (previewControlsTimer) {
            window.clearTimeout(previewControlsTimer)
            previewControlsTimer = null
        }
    }

    const showPreviewControls = ({ keepVisible = false } = {}) => {
        previewControlsVisible.value = true
        clearPreviewControlsTimer()
        if (!isChatVisualPreview.value || keepVisible) return
        previewControlsTimer = window.setTimeout(() => {
            previewControlsVisible.value = false
            previewControlsTimer = null
        }, 3000)
    }

    const closePreviewDirectly = () => modalStore.closePreview()

    const handlePreviewActivity = () => showPreviewControls()
    const isPreviewMediaOrControlClick = (target) => {
        if (!target || !(target instanceof Element)) return false
        return Boolean(
            target.closest(
                [
                    '.preview-image',
                    '.preview-video',
                    '.preview-video-wrapper',
                    '.preview-video-controls',
                    '.preview-video-timeline',
                    '.chat-video-player',
                    '.chat-video-player__chrome',
                    '.chat-video-player__stage',
                    '.viewer-icon-btn',
                    '.media-timeline-slider',
                    '.tone-slider',
                    '.app-select',
                    '.preview-modal-header',
                    '.preview-modal-actions',
                    '.preview-download-btn',
                    '.preview-fullscreen-btn',
                    '.close__btn',
                    '#preview-modal-file-actions'
                ].join(',')
            )
        )
    }
    const handleChatVisualPreviewClick = (event) => {
        if (!isChatVisualPreview.value) return
        if (isPreviewMediaOrControlClick(event.target)) return
        event.preventDefault()
        event.stopPropagation()
        event.stopImmediatePropagation?.()
        closePreviewDirectly()
    }
    const togglePreviewFullscreen = () => {
        showPreviewControls()
        toggleFullscreen(previewModalRef.value?.getElement() || document.documentElement)
    }
    const handlePreviewModalKeydown = (event) => {
        if (event.key === 'Escape') {
            event.preventDefault()
            event.stopPropagation()
            event.stopImmediatePropagation?.()
            closePreviewDirectly()
            return
        }
        showPreviewControls()
        photoZoom.onPhotoKeydown(event)
    }
    const handleDownloadPreviewNode = () =>
        downloadPreviewNode(modalStore.previewNode, modalStore.previewUrl)

    watch(
        () => modalStore.isPreviewVisible,
        (visible) => {
            if (visible) {
                photoZoom.resetPhotoTransform()
                previewVideoMiniMode.value = false
                showPreviewControls()
            } else {
                photoZoom.cleanup()
                previewVideoMiniMode.value = false
                clearPreviewControlsTimer()
                previewControlsVisible.value = true
            }
        }
    )
    watch(
        () => [
            modalStore.isPreviewVisible,
            modalStore.previewNode?.source,
            modalStore.previewNode?.name,
            modalStore.previewUrl
        ],
        () => {
            if (modalStore.isPreviewVisible && isChatVisualPreview.value) {
                showPreviewControls()
            } else {
                clearPreviewControlsTimer()
                previewControlsVisible.value = true
            }
        },
        { flush: 'post' }
    )

    onBeforeUnmount(() => {
        clearPreviewControlsTimer()
        photoZoom.cleanup()
    })

    return {
        photoStageRef,
        photoRef,
        previewModalRef,
        previewControlsVisible,
        previewVideoMiniMode,
        isImageFile,
        isVideoFile,
        isAudioFile,
        isChatPreview,
        isChatVisualPreview,
        shouldHideChatPreviewControls,
        previewModalMetaText,
        previewControlIconColor,
        ...photoZoom,
        closePreviewDirectly,
        handlePreviewActivity,
        handleChatVisualPreviewClick,
        togglePreviewFullscreen,
        handlePreviewModalKeydown,
        handleDownloadPreviewNode,
        showPreviewControls,
        clearPreviewControlsTimer
    }
}
