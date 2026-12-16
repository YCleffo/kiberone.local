<script setup>
import CustomCursor from '@/shared/ui/system/CustomCursor.vue'
import AppShellBase from '@/shared/layout/AppShellBase.vue'
import { computed, ref, onMounted, onBeforeUnmount, onUnmounted, watch } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import AppProgressLoader from '@/shared/ui/feedback/status/AppProgressLoader.vue'
import { useRoute } from 'vue-router'
import SchoolConsoleBanner from '@/shared/ui/system/SchoolConsoleBanner.vue'
import AppIconSprite from '@/shared/ui/system/AppIconSprite.vue'
import GlobalToast from '@/shared/ui/feedback/messaging/GlobalToast.vue'
import ContextMenu from '@/shared/ui/navigation/menus/ContextMenu.vue'
import { useCalendarNotifications } from '@/features/notifications/composables/useCalendarNotifications.js'
import AppFloatingActions from '@/shared/layout/AppFloatingActions.vue'
import ThemeCanvasBackground from '@/shared/ui/background/ThemeCanvasBackground.vue'
import GlobalChatAudioPlayer from '@/features/chat/components/GlobalChatAudioPlayer.vue'
import SystemAlertModal from '@/shared/ui/feedback/dialogs/SystemAlertModal.vue'
import { useConfirm, confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import { useFocusTrap } from '@/shared/lib/composables/useFocusTrap.js'

const route = useRoute()
const hiddenPages = [
    '/login',
    '/restore-password',
    '/force-password-change',
    '/parent/register',
    '/parent/pending'
]
const isOnLoginPage = computed(() => hiddenPages.includes(route.path))

const { width: windowWidth, height: windowHeight } = useWindowSize()

// Сайт адаптирован для мобильных устройств (от 320px и выше).
// Заглушка выводится ТОЛЬКО на экстремально малых экранах (< 300px),
// чтобы не блокировать мобильные телефоны и планшеты.
const isScreenTooSmall = computed(() => {
    if (typeof window === 'undefined') return false
    const w = windowWidth.value
    const h = windowHeight.value
    // Экстремально узкий экран (< 300px)
    if (w > 0 && w < 300) return true
    // Экстремально малая высота при узком экране (исключая мобильный альбомный режим)
    if (h > 0 && h < 200 && w < 480) return true
    return false
})

const loading = ref(true)
const fadeIn = ref(false)
const isLoaded = ref(false)
const progress = ref(0)
const loaderTimeouts = new Set()
let progressTimer = null
const userStore = useUserStore()
const parentStore = useParentStore()
const chatStore = useChatStore()
const confirmApi = useConfirm()
const isStudent = computed(() => userStore.user?.role === 'Ученик')
const hasChatAuth = computed(() => userStore.isAuthenticated || parentStore.isAuthenticated)
const isAuthenticated = computed(() => userStore.isAuthenticated || parentStore.isAuthenticated)
const appRole = computed(() => {
    if (parentStore.isAuthenticated) return 'parent'
    if (isStudent.value) return 'student'
    return 'tutor'
})

const { startListening, stopListening, requestPermission, permissionStatus } =
    useCalendarNotifications()

const handleFirstUserInteraction = async () => {
    if (permissionStatus.value === 'default') {
        await requestPermission()
    }
    window.removeEventListener('click', handleFirstUserInteraction)
    window.removeEventListener('focus', handleFirstUserInteraction)
}

const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()
const successModalStore = useSuccessModalStore()

import { usePhotoZoom } from '@/shared/media/usePhotoZoom.js'
import { useFullscreen } from '@/shared/lib/composables/useFullscreen.js'
import ChatPreviewVideoPlayer from '@/features/media/components/video/ChatPreviewVideoPlayer.vue'
import {
    downloadPreviewNode,
    formatPreviewSize,
    getPreviewIconName,
    isPreviewAudioFile,
    isPreviewImageFile,
    isPreviewVideoFile
} from '@/shared/media/filePreviewHelpers.js'

const photoStageRef = ref(null)
const photoRef = ref(null)
const {
    zoom,
    photoPan,
    onPhotoLoad,
    onPhotoWheel,
    onPhotoPointerDown,
    onPhotoPointerMove,
    onPhotoPointerUp,
    onPhotoPointerCancel,
    onPhotoKeydown,
    resetPhotoTransform,
    cleanup: cleanupPhotoZoom
} = usePhotoZoom(photoStageRef, photoRef)

const { toggleFullscreen } = useFullscreen()
const previewModalRef = ref(null)
const regularModalRef = ref(null)
const previewControlsVisible = ref(true)
const previewVideoMiniMode = ref(false)
let previewControlsTimer = null

watch(
    () => modalStore.isPreviewVisible,
    (visible) => {
        if (visible) {
            resetPhotoTransform()
            previewVideoMiniMode.value = false
            showPreviewControls()
        } else {
            cleanupPhotoZoom()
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
    isChatPreview.value ? 'var(--white)' : 'var(--blue__white)'
)

const handleDownloadPreviewNode = () => {
    downloadPreviewNode(modalStore.previewNode, modalStore.previewUrl)
}

const isSuccessModalVisible = computed(() => successModalStore.isSuccessModalVisible)
const isErrorModalVisible = computed(() => errorModalStore.isErrorModalVisible)
const errorMessage = computed(() => errorModalStore.errorMessage)
const successMessageTitle = computed(() => successModalStore.successMessageTitle)
const successMessage = computed(() => successModalStore.successMessage)

const PREVIEW_HISTORY_KEY = '__kiberone_preview_modal'
let previewHistoryToken = null
let isClosingPreviewFromBrowserBack = false
let isRemovingPreviewHistoryEntry = false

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

const isModalVisible = computed(() => modalStore.isModalVisible)
useFocusTrap(regularModalRef, () => isModalVisible.value)
useFocusTrap(previewModalRef, () => modalStore.isPreviewVisible)
const anyModalVisible = computed(
    () =>
        isModalVisible.value ||
        isErrorModalVisible.value ||
        confirmApi.state.isOpen ||
        modalStore.isPreviewVisible
)
const modalTitle = computed(() => modalStore.modalTitle)
const modalContent = computed(() => modalStore.modalContent)
const BACKGROUND_FADE_MS = 800
const isThemeBackgroundMounted = ref(modalStore.isBackVideo === true)
const isBackgroundVisible = ref(false)
let themeBackgroundUnmountTimer = null
const syncThemeVideoClass = (isEnabled) => {
    document.body.classList.toggle('theme-video-on', Boolean(isEnabled))
}

const closeModal = () => {
    modalStore.closeModal()
}

const handleModalKeyDown = (event) => {
    if (
        event.target.tagName !== 'TEXTAREA' &&
        event.target.tagName !== 'BUTTON' &&
        event.target.tagName !== 'INPUT'
    ) {
        event.preventDefault()
    }
}

const closeErrorModal = () => {
    errorModalStore.closeErrorModal()
}

const closeSuccessModal = () => {
    successModalStore.closeSuccessModal()
}

const closeRightMenu = () => {
    modalStore.closeSetting('isMenuOpenRight')
}

const mediaQuery = window.matchMedia('(max-width: 768px)')
const customCursorMediaQuery = window.matchMedia('(any-pointer: fine)')
const isCustomCursorAllowed = ref(customCursorMediaQuery.matches)

const handleCustomCursorMediaChange = (e) => {
    isCustomCursorAllowed.value = e.matches
}

const handleScreenChange = (e) => {
    if (e.matches) {
        closeRightMenu()
    }
}

const updateGlobalMousePosition = (e) => {
    window.lastMouseX = e.clientX
    window.lastMouseY = e.clientY
}

const ensureChatSession = async (force = false) => {
    if (!hasChatAuth.value) return
    try {
        await chatStore.initializeChatSession({ force })
    } catch {
        // empty
    }
}

watch(
    hasChatAuth,
    async (isAuth) => {
        if (!isAuth) {
            return
        }
        await ensureChatSession(false)
    },
    { immediate: true }
)

watch(
    () => modalStore.isBackVideo,
    (enabled) => {
        if (themeBackgroundUnmountTimer) {
            clearTimeout(themeBackgroundUnmountTimer)
            themeBackgroundUnmountTimer = null
        }

        if (enabled) {
            isThemeBackgroundMounted.value = true
            setTimeout(() => {
                isBackgroundVisible.value = true
            }, 50)
            syncThemeVideoClass(true)
            return
        }

        isBackgroundVisible.value = false
        themeBackgroundUnmountTimer = window.setTimeout(() => {
            isThemeBackgroundMounted.value = false
            syncThemeVideoClass(false)
            themeBackgroundUnmountTimer = null
        }, BACKGROUND_FADE_MS)
    },
    { immediate: true }
)

watch(
    () => parentStore.selectedChild?.id,
    async (newId, oldId) => {
        if (!parentStore.isAuthenticated) return
        if (newId && newId !== oldId) {
            await ensureChatSession(true)
        }
    }
)

onMounted(() => {
    window.addEventListener('mousemove', updateGlobalMousePosition)
    mediaQuery.addEventListener('change', handleScreenChange)
    customCursorMediaQuery.addEventListener('change', handleCustomCursorMediaChange)
    if (mediaQuery.matches) {
        closeRightMenu()
    }
})

onUnmounted(() => {
    window.removeEventListener('mousemove', updateGlobalMousePosition)
    mediaQuery.removeEventListener('change', handleScreenChange)
    customCursorMediaQuery.removeEventListener('change', handleCustomCursorMediaChange)
})

const requestPreviewCloseConfirmation = async () => {
    if (!modalStore.isPreviewVisible || confirmApi.state.isOpen) return

    await confirmAction({
        message: 'Закрыть предпросмотр файла?',
        variant: 'warning',
        confirmText: 'Закрыть',
        action: () => {
            closePreviewDirectly()
        }
    })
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

function clearPreviewControlsTimer() {
    if (previewControlsTimer) {
        window.clearTimeout(previewControlsTimer)
        previewControlsTimer = null
    }
}

function showPreviewControls({ keepVisible = false } = {}) {
    previewControlsVisible.value = true
    clearPreviewControlsTimer()

    if (!isChatVisualPreview.value || keepVisible) return

    previewControlsTimer = window.setTimeout(() => {
        previewControlsVisible.value = false
        previewControlsTimer = null
    }, 3000)
}

function handlePreviewActivity() {
    showPreviewControls()
}

function isPreviewMediaOrControlClick(target) {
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

function handleChatVisualPreviewClick(event) {
    if (!isChatVisualPreview.value) return
    if (isPreviewMediaOrControlClick(event.target)) return

    event.preventDefault()
    event.stopPropagation()
    event.stopImmediatePropagation?.()
    closePreviewDirectly()
}

function togglePreviewFullscreen() {
    showPreviewControls()
    const target = previewModalRef.value || document.documentElement
    toggleFullscreen(target)
}

const handlePreviewBackdropClick = (event) => {
    if (event.target !== event.currentTarget) return
    requestPreviewCloseConfirmation()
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
    onPhotoKeydown(event)
}

const handleKeyDown = (event) => {
    if (event.key !== 'Escape') return

    if (confirmApi.state.isOpen) {
        confirmApi.handleCancel()
        return
    }

    if (isErrorModalVisible.value) {
        closeErrorModal()
        return
    }

    if (modalStore.isPreviewVisible) {
        event.preventDefault()
        event.stopPropagation()
        event.stopImmediatePropagation?.()
        closePreviewDirectly()
        return
    }

    if (isModalVisible.value) {
        closeModal()
    }
}

const scheduleLoaderTimeout = (callback, delay) => {
    const timeoutId = window.setTimeout(() => {
        loaderTimeouts.delete(timeoutId)
        callback()
    }, delay)
    loaderTimeouts.add(timeoutId)
    return timeoutId
}

const clearLoaderTimers = () => {
    if (progressTimer) {
        clearInterval(progressTimer)
        progressTimer = null
    }
    loaderTimeouts.forEach((timeoutId) => clearTimeout(timeoutId))
    loaderTimeouts.clear()
}

watch(
    () => modalStore.isPreviewVisible,
    (visible) => {
        if (visible) {
            pushPreviewHistoryEntry()
        } else if (!isClosingPreviewFromBrowserBack) {
            removePreviewHistoryEntry()
        }
    }
)

const handleBrowserBackForPreview = () => {
    if (!modalStore.isPreviewVisible || !previewHistoryToken) return

    closePreviewDirectly({ fromBrowserBack: true })
}

onBeforeUnmount(() => {
    window.removeEventListener('popstate', handleBrowserBackForPreview)
    document.removeEventListener('keydown', handleKeyDown, true)
    window.removeEventListener('click', handleFirstUserInteraction)
    window.removeEventListener('focus', handleFirstUserInteraction)
    clearPreviewControlsTimer()
    clearLoaderTimers()
    if (themeBackgroundUnmountTimer) {
        clearTimeout(themeBackgroundUnmountTimer)
        themeBackgroundUnmountTimer = null
    }
    stopListening()
    document.body.classList.remove('theme-video-on')
})

onMounted(async () => {
    document.addEventListener('keydown', handleKeyDown, true)
    window.addEventListener('popstate', handleBrowserBackForPreview)

    startListening()

    window.addEventListener('click', handleFirstUserInteraction)
    window.addEventListener('focus', handleFirstUserInteraction)

    const duration = 500
    const interval = 20
    const steps = duration / interval
    let currentStep = 0

    progressTimer = setInterval(() => {
        currentStep++
        progress.value = Math.min(100, Math.round((currentStep / steps) * 100))

        if (currentStep >= steps) {
            clearInterval(progressTimer)
            progressTimer = null
            scheduleLoaderTimeout(() => {
                loading.value = false
                scheduleLoaderTimeout(() => {
                    fadeIn.value = true
                    scheduleLoaderTimeout(() => {
                        fadeIn.value = false
                        isLoaded.value = true

                        if (sessionStorage.getItem('showWelcomeModal') === 'true') {
                            const message =
                                sessionStorage.getItem('welcomeMessage') || 'Добро пожаловать!'
                            sessionStorage.removeItem('showWelcomeModal')
                            sessionStorage.removeItem('welcomeMessage')
                            successModalStore.opensuccessModal(message)
                        }
                    }, 600)
                }, 50)
            }, 500)
        }
    }, interval)
})
</script>

<template>
    <AppViewportManager />
    <AppIconSprite />
    <SchoolConsoleBanner />
    <AppProgressLoader :loading="loading" :progress="progress" />
    <div
        v-if="!loading && isScreenTooSmall"
        id="except"
        class="f faic fjcc w-100 h-100"
        role="alert"
    >
        <div class="except-card">
            <AppIcon name="monitor" size="44" color="var(--main-color)" />
            <h3 class="except-title">Неподдерживаемое разрешение</h3>
            <p class="except-text">
                Сайт не поддерживает экраны с таким разрешением. Пожалуйста, откройте сервис на
                более широком экране.
            </p>
        </div>
    </div>
    <div
        v-if="!loading && !isScreenTooSmall"
        id="app__cont"
        :class="{
            'fade-in': fadeIn,
            loaded: isLoaded,
            'modal-open': anyModalVisible,
            'theme-background-active': isThemeBackgroundMounted
        }"
    >
        <CustomCursor v-if="modalStore.isCustomCursorEnabled && isCustomCursorAllowed" />
        <GlobalChatAudioPlayer v-if="!isOnLoginPage" />
        <AppFloatingActions v-if="isAuthenticated && !isOnLoginPage" :loading="loading" />
        <teleport to="body">
            <transition name="fade-o">
                <ThemeCanvasBackground
                    v-if="isThemeBackgroundMounted"
                    :class="{ 'theme-background-hidden': !isBackgroundVisible }"
                />
            </transition>
        </teleport>
        <teleport to="body">
            <transition name="scale-2">
                <div
                    v-if="isModalVisible"
                    ref="regularModalRef"
                    class="modal"
                    tabindex="-1"
                    @mousedown.stop
                    @mouseup.stop
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="app-modal-title"
                    @click.self="closeModal"
                    @keydown.enter="handleModalKeyDown"
                >
                    <div
                        :class="[
                            'modal-content',
                            'scrollbar',
                            'scrollbar--hidden',
                            modalStore.params?.modalClass,
                            'relative',
                            'f',
                            'fdc',
                            'faic',
                            'fjcs'
                        ]"
                        @click.stop
                    >
                        <AppModalHeader
                            :title="modalTitle"
                            title-id="app-modal-title"
                            @close="closeModal"
                        />
                        <div class="modal-body">
                            <component :is="modalContent" v-bind="modalStore.params" />
                        </div>
                    </div>
                </div>
            </transition>
        </teleport>
        <teleport to="body">
            <transition name="scale-2">
                <div
                    v-if="isSuccessModalVisible"
                    class="success__message"
                    :class="{ normal__width: isOnLoginPage }"
                    @pointerdown.stop
                    @mousedown.stop
                    @mouseup.stop
                    @click.stop="closeSuccessModal"
                >
                    <div class="modal__success__content f fdc g6">
                        <h3>{{ successMessageTitle }}</h3>
                        <p>{{ successMessage }}</p>
                    </div>
                </div>
            </transition>
        </teleport>
        <AppConfirmDialog
            :model-value="confirmApi.state.isOpen"
            :title="confirmApi.state.title"
            :message="confirmApi.state.message"
            :variant="confirmApi.state.variant"
            :confirm-text="confirmApi.state.confirmText"
            :cancel-text="confirmApi.state.cancelText"
            :loading="confirmApi.state.loading"
            :queue-count="confirmApi.state.queueCount"
            @confirm="confirmApi.handleConfirm"
            @cancel="confirmApi.handleCancel"
            @update:model-value="
                (val) => {
                    if (!val) confirmApi.handleCancel()
                }
            "
        />
        <teleport to="body">
            <transition name="scale-2">
                <SystemAlertModal
                    v-if="isErrorModalVisible"
                    title="Ошибка"
                    :message="errorMessage"
                    title-id="error-modal-title"
                    message-id="error-modal-message"
                    backdrop-class="modal__error"
                    show-close
                    close-on-backdrop
                    @close="closeErrorModal"
                />
            </transition>
        </teleport>

        <teleport to="body">
            <transition name="scale-2">
                <div
                    v-if="modalStore.isPreviewVisible"
                    ref="previewModalRef"
                    class="preview-modal"
                    :class="{
                        'preview-modal--chat': isChatPreview,
                        'preview-modal--chat-visual': isChatVisualPreview,
                        'preview-modal--controls-hidden': shouldHideChatPreviewControls,
                        'preview-modal--video-mini': previewVideoMiniMode
                    }"
                    tabindex="-1"
                    @keydown="handlePreviewModalKeydown"
                    @pointermove="handlePreviewActivity"
                    @mousemove="handlePreviewActivity"
                    @touchstart="handlePreviewActivity"
                    @click.capture="handleChatVisualPreviewClick"
                    @pointerdown.stop
                    @mousedown.stop
                    @mouseup.stop
                    @click.stop="handlePreviewBackdropClick"
                >
                    <div
                        v-if="isChatVisualPreview && isImageFile(modalStore.previewNode)"
                        class="preview-chat-backdrop-layer"
                        aria-hidden="true"
                    >
                        <img :src="modalStore.previewUrl" alt="" draggable="false" />
                    </div>
                    <div
                        class="preview-modal-content relative f fdc faic fjcs"
                        @pointerdown.stop
                        @mousedown.stop
                        @mouseup.stop
                        @click.stop
                    >
                        <div class="preview-modal-header f fjcsb faic w-100">
                            <div class="preview-modal-title-wrap f fdc g4">
                                <h3 class="preview-modal-title">{{ modalStore.previewNode?.name }}</h3>
                                <span v-if="previewModalMetaText" class="preview-modal-meta">{{
                                    previewModalMetaText
                                }}</span>
                            </div>
                            <div class="preview-modal-actions f faic g12">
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
                                        size="20"
                                        :color="previewControlIconColor"
                                    />
                                    <span class="fullscreen-cursors preview-fullscreen-cursors">
                                        <AppIcon
                                            v-if="modalStore.isFullScreen === false"
                                            name="fullscreen-cursors-on"
                                            size="20"
                                            :color="previewControlIconColor"
                                        />
                                        <AppIcon
                                            v-if="modalStore.isFullScreen === true"
                                            name="fullscreen-cursors-off"
                                            size="20"
                                            :color="previewControlIconColor"
                                        />
                                    </span>
                                </AppButton>
                                <AppButton
                                    @click.stop="closePreviewDirectly"
                                    class="close__btn f faic fjcc"
                                    aria-label="Закрыть"
                                    hint-u="Закрыть"
                                >
                                    <AppIcon
                                        name="close-frame"
                                        size="36"
                                        :color="previewControlIconColor"
                                        viewBox="0 0 36 36"
                                    />
                                    <AppIcon
                                        name="close-cross"
                                        size="18"
                                        :color="previewControlIconColor"
                                        class="close__btn__cross"
                                    />
                                </AppButton>
                            </div>
                        </div>
                        <div
                            class="preview-modal-body f faic fjcc w-100"
                            ref="photoStageRef"
                            :class="{
                                'is-photo-zoomed': zoom > 1,
                                'is-photo-dragging': photoPan.dragging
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
                                :controls-hidden="shouldHideChatPreviewControls"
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
                                        color="var(--blue__white)"
                                    />
                                </div>
                                <audio
                                    :src="modalStore.previewUrl"
                                    controls
                                    autoplay
                                    class="preview-audio"
                                />
                            </div>

                            <div v-else class="preview-generic-card f fdc faic g24">
                                <AppIcon
                                    :name="getPreviewIconName(modalStore.previewNode)"
                                    size="96"
                                    class="preview-generic-icon"
                                    color="var(--blue__white)"
                                />
                                <div class="f fdc faic g6">
                                    <span class="preview-file-name">{{
                                        modalStore.previewNode?.name
                                    }}</span>
                                    <span class="preview-file-size">{{
                                        formatPreviewSize(modalStore.previewNode?.size_bytes)
                                    }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </transition>
        </teleport>

        <AppShellBase :role="appRole" />
    </div>
    <GlobalToast />
    <ContextMenu />
</template>
<style scoped>
#app__cont {
    opacity: 0;
}

#app__cont.modal-open {
    position: relative;
    z-index: 1 !important;
}

.fade-in {
    animation: appFadeIn var(--motion-duration-deliberate) var(--motion-ease-soft) forwards;
}

.loaded {
    opacity: 1 !important;
}

.theme-background-hidden {
    opacity: 0 !important;
}

#except {
    position: fixed;
    inset: 0;
    width: calc(100vw / var(--ui-scale, 1));
    height: calc(100vh / var(--ui-scale, 1));
    height: calc(100dvh / var(--ui-scale, 1));
    z-index: 2147483640;
    background-color: var(--surface-primary);
    color: var(--blue__white);
    padding: var(--padding-24);
    box-sizing: border-box;
    display: flex;
    align-items: center;
    justify-content: center;
}

.except-card {
    max-width: 320px;
    width: 100%;
    margin: auto;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: var(--gap-12);
}

.except-title {
    font-size: 16px;
    font-weight: 700;
    color: var(--blue__white);
    margin: 0;
}

.except-text {
    font-size: 13px;
    line-height: 1.5;
    color: var(--blue__white);
    opacity: 0.8;
    margin: 0;
}

.success__message {
    z-index: 2147482300;
    position: fixed;
    top: 34px;
    left: 34px;
    right: 34px;
    width: auto;
    height: 80px;
    display: flex;
    justify-content: center;
    align-items: center;

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(20px);
    }

    background-color: var(--interactive-color);
    box-shadow:
        0 0 0 2px var(--white) inset,
        0 0 20px 0 var(--black-mutted-2);
    border-radius: var(--ui-radius);
}

.modal__success__content {
    width: 100%;
    color: var(--white);
    text-align: center;
}

.modal__system-backdrop,
.modal__error {
    position: fixed;
    inset: 0;
    padding: var(--padding-16);
    background: var(--overlay-backdrop);
    display: flex;
    justify-content: center;
    align-items: center;

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(2px);
    }
}

.modal__error {
    z-index: 2147482200;
}

.modal__error__content {
    width: min(520px, 100%);
    max-height: 100%;
    overflow: auto;
    background: var(--surface-primary);
    color: var(--blue__white);
    padding: var(--padding-24);
    border-radius: var(--ui-radius);
    text-align: center;
    box-shadow: 0 16px 48px var(--black-mutted-4);
}

.modal__error__content h3 {
    font-size: 20px;
    text-transform: uppercase;
}

.modal__error__content p {
    font-size: 18px;
    overflow-wrap: anywhere;
}

.modal {
    z-index: 2147482000;
    position: fixed;
    inset: 0;
    padding: var(--padding-24);
    overflow: hidden;
    overscroll-behavior: contain;
    background: var(--overlay-backdrop);
    display: flex;
    justify-content: center;
    align-items: center;
}

.madal-msg {
    font-size: 18px;
}

.modal__header {
    color: var(--blue__white);
    text-align: left;
    flex-shrink: 0;
    width: 100%;
    top: 0;
    background-color: var(--surface-primary);
    position: relative;
    padding: var(--padding-24);
    z-index: 99999999999999;
}

.modal-body {
    width: 100%;
    flex: 1 1 auto;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
}

.modal-content {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    width: 100%;
    max-height: 100%;
    min-height: 0;
    background: var(--surface-primary);
    color: var(--blue__white);
    padding: 0 var(--padding-24) var(--padding-24) var(--padding-24);
    border-radius: var(--ui-radius);
    overscroll-behavior: contain;
}

@media (max-width: 1440px) {
    .modal {
        padding: var(--padding-12);
    }

    .modal-content {
        width: 100%;
        max-height: 100%;
        padding: 0 var(--padding-12) var(--padding-12) var(--padding-12);
    }

    .modal__header {
        padding: var(--padding-12);
    }

    .success__message.normal__width {
        left: 34px;
        right: 34px;
        width: auto;
    }

    .success__message {
        left: 66px;
        right: 20px;
        width: auto;
    }
}

@media (max-width: 768px) {
    .modal {
        padding: var(--padding-6);
    }

    .modal-content {
        width: 100%;
        max-height: 100%;
        padding: 0 var(--padding-12) var(--padding-12) var(--padding-12);
    }

    .success__message {
        left: 12px;
        right: 12px;
        width: auto;
    }
}

.modal-content.profile-modal {
    width: min(920px, 100%);
    max-width: 920px;
    max-height: min(820px, 100%);
}

.modal-content.modal-content--student-profile {
    width: min(1400px, 100%);
    height: min(720px, 100%);
    max-height: min(720px, 100%);
    overflow: hidden;
}

.modal-content--student-profile .modal-body {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
}

.preview-modal {
    z-index: 2147483000;
    position: fixed;
    inset: 0;
    width: auto;
    height: auto;
    background: var(--overlay-backdrop);

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(20px);
    }

    display: flex;
    justify-content: center;
    align-items: center;
    padding: var(--padding-12);
}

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
    color: var(--blue__white);
    box-shadow:
        inset 0 0 0 2px var(--blue__white-mutted-2),
        0 24px 60px var(--black-solid-mutted-5);
    border-radius: var(--ui-radius);
    width: 100%;
    height: 100%;
    max-width: 100%;
    max-height: 100%;
    overflow: hidden;
    display: flex;
    flex-direction: column;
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

.preview-modal--chat .preview-download-btn,
.preview-modal--chat .preview-fullscreen-btn {
    background: var(--white-mutted-14);
    color: var(--text-on-accent);

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(10px);
    }

    box-shadow: inset 0 0 0 1px var(--white-mutted-26);
}

.preview-modal--chat-visual .close__btn {
    color: var(--text-on-accent);
    filter: drop-shadow(0 4px 12px var(--black-solid-mutted-35));
}

.preview-modal--chat :deep(#preview-modal-file-actions button),
.preview-modal--chat :deep(#preview-modal-file-actions a) {
    background: var(--white-mutted-14);
    color: var(--text-on-accent);

    @supports (backdrop-filter: blur(1px)) {
        backdrop-filter: blur(10px);
    }

    box-shadow: inset 0 0 0 1px var(--white-mutted-26);
}

.preview-modal--chat :deep(#preview-modal-file-actions svg),
.preview-modal--chat :deep(#preview-modal-file-actions .icon) {
    color: var(--text-on-accent) !important;
}

.preview-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: var(--padding-24) var(--padding-24);
    background: var(--surface-primary);
}

.preview-modal-title-wrap {
    min-width: 0;
    flex: 1;
    text-align: left;
}

.preview-modal-title {
    font-size: 20px;
    font-weight: 500;
    color: var(--blue__white);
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

.preview-modal-actions {
    flex-shrink: 0;
}

.preview-modal-file-actions:empty {
    display: none;
}

.preview-download-btn,
.preview-fullscreen-btn {
    width: 36px;
    height: 36px;
    border-radius: var(--ui-radius);
    background: var(--blue__white-mutted-1);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all var(--motion-duration-standard) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.preview-fullscreen-btn {
    position: relative;
}

.preview-fullscreen-cursors {
    position: absolute;
    inset: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;
}

.preview-fullscreen-btn:active .preview-fullscreen-cursors svg {
    transform: scale(0.92);
}

.preview-modal-body {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--padding-24);
    overflow: hidden;
    min-height: 300px;
    position: relative;
    touch-action: none;
    cursor: default;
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
    font-size: 13px;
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
    background: linear-gradient(135deg, var(--blue__white-mutted-1), var(--blue__white-mutted-2));
    animation: spin var(--motion-duration-background) var(--motion-ease-linear) infinite;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 8px;
    box-shadow: inset 0 0 0 2px var(--blue__white-mutted-3);
}

.preview-audio {
    width: 100%;
    margin-top: 8px;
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
    background: var(--blue__white-mutted-1);
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    margin-bottom: 12px;
}

.preview-file-name {
    font-size: 18px;
    font-weight: 500;
    color: var(--blue__white);
    display: block;
    word-break: break-all;
}

.preview-file-size {
    font-size: 14px;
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

<style>
body.keyboard-open {
    height: var(--app-height, calc(100vh / var(--ui-scale, 1))) !important;
    min-height: 0 !important;
    overflow: hidden !important;
    width: 100% !important;
    max-width: calc(100vw / var(--ui-scale, 1)) !important;
}

body.keyboard-open #app,
body.keyboard-open #app #app__cont {
    height: 100% !important;
    min-height: 0 !important;
    overflow: hidden !important;
    width: 100% !important;
    max-width: calc(100vw / var(--ui-scale, 1)) !important;
}

body.keyboard-open .main {
    flex: 1 1 auto !important;
    height: auto !important;
    max-height: none !important;
    min-height: 0 !important;
    width: 100% !important;
}

body.keyboard-open .chat__view {
    height: 100% !important;
    max-height: 100% !important;
    min-height: 0 !important;
    width: 100% !important;
}

body.keyboard-open .chat__window {
    height: 100% !important;
    max-height: 100% !important;
    min-height: 0 !important;
    width: 100% !important;
}

body.keyboard-open .modal-content {
    max-height: 100% !important;
    overflow-y: auto !important;
}

body.keyboard-open .form__container {
    max-height: 100% !important;
    overflow-y: auto !important;
}
</style>
