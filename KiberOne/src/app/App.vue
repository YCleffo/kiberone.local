<script setup>
import { isStudentAccount } from '@/features/auth/lib/roleLabels.js'
import CustomCursor from '@/shared/ui/system/CustomCursor.vue'
import AppShellBase from '@/shared/layout/AppShellBase.vue'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import AppProgressLoader from '@/shared/ui/feedback/status/AppProgressLoader.vue'
import { useRoute } from 'vue-router'
import SchoolConsoleBanner from '@/shared/ui/system/SchoolConsoleBanner.vue'
import AppIconSprite from '@/shared/ui/system/AppIconSprite.vue'
import GlobalToast from '@/shared/ui/feedback/messaging/GlobalToast.vue'
import ContextMenu from '@/shared/ui/navigation/menus/ContextMenu.vue'
import AppFloatingActions from '@/shared/layout/AppFloatingActions.vue'
import GlobalChatAudioPlayer from '@/features/chat/components/GlobalChatAudioPlayer.vue'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'
import AppPreviewModalHost from '@/app/app-shell/AppPreviewModalHost.vue'
import AppGlobalModalsHost from '@/app/app-shell/AppGlobalModalsHost.vue'
import ThemeBackgroundLayer from '@/app/app-shell/ThemeBackgroundLayer.vue'
import { useAppLoader } from '@/app/app-shell/useAppLoader.js'
import { useThemeBackground } from '@/app/app-shell/useThemeBackground.js'
import { useChatSessionSync } from '@/app/app-shell/useChatSessionSync.js'
import { useAppGlobalListeners } from '@/app/app-shell/useAppGlobalListeners.js'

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

const { loading, fadeIn, isLoaded, progress } = useAppLoader()
const { isCustomCursorAllowed } = useAppGlobalListeners()
useChatSessionSync()
const { isThemeBackgroundMounted, isBackgroundVisible } = useThemeBackground()

const userStore = useUserStore()
const parentStore = useParentStore()
const modalStore = useModalStore()
const errorModalStore = useErrorModalStore()
const confirmApi = useConfirm()

const isStudent = computed(() => isStudentAccount(userStore.user))
const isAuthenticated = computed(() => userStore.isAuthenticated || parentStore.isAuthenticated)
const appRole = computed(() => {
    if (parentStore.isAuthenticated) return 'parent'
    if (isStudent.value) return 'student'
    return 'tutor'
})

const previewHostRef = ref(null)

const isModalVisible = computed(() => modalStore.isModalVisible)
const isErrorModalVisible = computed(() => errorModalStore.isErrorModalVisible)

const anyModalVisible = computed(
    () =>
        isModalVisible.value ||
        isErrorModalVisible.value ||
        confirmApi.state.isOpen ||
        modalStore.isPreviewVisible
)

const handleKeyDown = (event) => {
    if (event.key !== 'Escape') return

    if (confirmApi.state.isOpen) {
        confirmApi.handleCancel()
        return
    }

    if (isErrorModalVisible.value) {
        errorModalStore.closeErrorModal()
        return
    }

    if (modalStore.isPreviewVisible) {
        event.preventDefault()
        event.stopPropagation()
        event.stopImmediatePropagation?.()
        previewHostRef.value?.closePreviewDirectly()
        return
    }

    if (isModalVisible.value) {
        // Let the open select handle Escape before dismissing its containing modal.
        if (
            event.target instanceof Element &&
            event.target.closest('.app-select-trigger[aria-expanded="true"], .app-select-dropdown')
        ) return
        modalStore.closeModal()
    }
}

onMounted(() => {
    document.addEventListener('keydown', handleKeyDown, true)
})

onBeforeUnmount(() => {
    document.removeEventListener('keydown', handleKeyDown, true)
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
        <ThemeBackgroundLayer :mounted="isThemeBackgroundMounted" :visible="isBackgroundVisible" />
        <AppGlobalModalsHost />
        <AppShellBase :role="appRole" />
    </div>
    <AppPreviewModalHost ref="previewHostRef" />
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
    animation: k-scale-in var(--motion-duration-deliberate) var(--motion-ease-soft) forwards;
}

.loaded {
    opacity: 1 !important;
}

#except {
    position: fixed;
    inset: 0;
    width: calc(100vw / var(--ui-scale, 1));
    height: calc(100vh / var(--ui-scale, 1));
    height: calc(100dvh / var(--ui-scale, 1));
    z-index: 2147483640;
    background-color: var(--surface-primary);
    color: var(--interactive-color);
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
    font-size: var(--font-size-16);
    font-weight: 700;
    color: var(--interactive-color);
    margin: 0;
}

.except-text {
    font-size: var(--font-size-13);
    line-height: 1.5;
    color: var(--interactive-color);
    opacity: 0.8;
    margin: 0;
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
