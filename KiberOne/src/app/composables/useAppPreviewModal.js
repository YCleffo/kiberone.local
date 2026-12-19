import { computed, ref, watch, onBeforeUnmount, onMounted } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { usePhotoZoom } from '@/shared/media/usePhotoZoom.js'
import { useFullscreen } from '@/shared/lib/composables/useFullscreen.js'
import { useFocusTrap } from '@/shared/lib/composables/useFocusTrap.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import {
    downloadPreviewNode,
    formatPreviewSize,
    isPreviewAudioFile,
    isPreviewImageFile,
    isPreviewVideoFile
} from '@/shared/media/filePreviewHelpers.js'

const PREVIEW_HISTORY_KEY = '__kiberone_preview_modal'

export function useAppPreviewModal(confirmApi) {
    const modalStore = useModalStore()
    const photoStageRef = ref(null)
    const photoRef = ref(null)
    const previewModalRef = ref(null)
    const previewControlsVisible = ref(true)
    const previewVideoMiniMode = ref(false)
    let previewControlsTimer = null
    let previewHistoryToken = null
    let isClosingPreviewFromBrowserBack = false
    let isRemovingPreviewHistoryEntry = false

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

    const isCurrentHistoryPreviewEntry = () =>
        Boolean(previewHistoryToken) &&
        window.history.state?.[PREVIEW_HISTORY_KEY] === previewHistoryToken

    const pushPreviewHistoryEntry = () => {
        if (!modalStore.isPreviewVisible || previewHistoryToken) return
        previewHistoryToken = `${Date.now()}-${Math.random().toString(16).slice(2)}`
        window.history.pushState(
            {
                ...(window.history.state || {}),
                [PREVIEW_HISTORY_KEY]: previewHistoryToken
            },
            '',
            window.location.href
        )
    }

    const removePreviewHistoryEntry = () => {
        if (!previewHistoryToken || isClosingPreviewFromBrowserBack || isRemovingPreviewHistoryEntry) {
            previewHistoryToken = null
            return
        }
        if (isCurrentHistoryPreviewEntry()) {
            isRemovingPreviewHistoryEntry = true
            window.history.back()
            window.setTimeout(() => {
                isRemovingPreviewHistoryEntry = false
            }, 0)
        }
        previewHistoryToken = null
    }

    const closePreviewDirectly = ({ fromBrowserBack = false } = {}) => {
        if (!modalStore.isPreviewVisible) return
        isClosingPreviewFromBrowserBack = fromBrowserBack
        modalStore.closePreview()
        if (!fromBrowserBack) {
            removePreviewHistoryEntry()
        } else {
            previewHistoryToken = null
        }
        isClosingPreviewFromBrowserBack = false
    }

    const requestPreviewCloseConfirmation = async () => {
        if (!modalStore.isPreviewVisible || confirmApi.state.isOpen) return
        await confirmAction({
            message: 'Закрыть предпросмотр файла?',
            variant: 'warning',
            confirmText: 'Закрыть',
            action: () => closePreviewDirectly()
        })
    }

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
        toggleFullscreen(previewModalRef.value || document.documentElement)
    }
    const handlePreviewBackdropClick = (event) => {
        if (event.target === event.currentTarget) void requestPreviewCloseConfirmation()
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

    const handleBrowserBackForPreview = () => {
        if (!modalStore.isPreviewVisible || !previewHistoryToken) return
        closePreviewDirectly({ fromBrowserBack: true })
    }

    watch(
        () => modalStore.isPreviewVisible,
        (visible) => {
            if (visible) {
                photoZoom.resetPhotoTransform()
                previewVideoMiniMode.value = false
                showPreviewControls()
                pushPreviewHistoryEntry()
            } else {
                photoZoom.cleanup()
                previewVideoMiniMode.value = false
                clearPreviewControlsTimer()
                previewControlsVisible.value = true
                if (!isClosingPreviewFromBrowserBack) removePreviewHistoryEntry()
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

    useFocusTrap(previewModalRef, () => modalStore.isPreviewVisible)

    onMounted(() => {
        window.addEventListener('popstate', handleBrowserBackForPreview)
    })
    onBeforeUnmount(() => {
        window.removeEventListener('popstate', handleBrowserBackForPreview)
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
        requestPreviewCloseConfirmation,
        handlePreviewActivity,
        handleChatVisualPreviewClick,
        togglePreviewFullscreen,
        handlePreviewBackdropClick,
        handlePreviewModalKeydown,
        handleDownloadPreviewNode,
        showPreviewControls,
        clearPreviewControlsTimer
    }
}
