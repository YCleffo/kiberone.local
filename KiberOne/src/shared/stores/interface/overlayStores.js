import { defineStore } from 'pinia'
import { markRaw, toRefs } from 'vue'
import { requestDialogBack } from '@/shared/lib/composables/useDialogLayer.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { haptic } from '@/shared/lib/directives/vVibrate.js'
import { useUiPreferencesStore, uiPreferenceActions } from './uiPreferencesStore.js'

let popstateListener = null

const HISTORY_SETTING_KEYS = [
    'isMenuOpenRight',
    'isMenuOpenLeft',
    'isMobileHeadMenuOpen',
    'isFilterOpen'
]

export const useModalStore = defineStore('modalStore', {
    state: () => ({
        isModalVisible: false,
        modalTitle: '',
        modalContent: null,
        modalInstanceId: 0,
        isPreviewVisible: false,
        previewNode: null,
        previewUrl: '',

        isMobileHeadMenuOpen: false,

        isMenuOpenRight: false,
        isMenuOpenLeft: false,

        isFilterOpen: false,

        isRemovingClass: false,

        isFullScreen: false,

        params: {},
        onBeforeCloseStack: [],

        // Settings mobile overlays
        activeCategoryPage: null,
        activeMobileSubPage: null,

        // History management
        historyStackCount: 0,
        isProgrammaticPop: false,
        isClosingFromPop: false,
        isHistoryInitialized: false,
        ...toRefs(useUiPreferencesStore().$state)
    }),

    getters: {
        resolvedHeadersControls: (state) => {
            const isMobileDevice = typeof window !== 'undefined' && window.innerWidth <= 1040
            if (isMobileDevice) {
                return state.isHeadersControlsMobile !== null
                    ? state.isHeadersControlsMobile
                    : false
            } else {
                return state.isHeadersControls !== null ? state.isHeadersControls : false
            }
        },
        isAnyMenuOpen: (state) => {
            return !!(state.isMenuOpenRight || state.isMenuOpenLeft || state.isMobileHeadMenuOpen)
        }
    },

    actions: {
        ...uiPreferenceActions,
        openModal(title, component, params = {}) {
            this.modalInstanceId++
            if (this.isModalVisible) {
                this.modalTitle = title
                this.modalContent = markRaw(component)
                this.params = params
                this.onBeforeCloseStack = []
                return
            }
            this.isModalVisible = true
            this.modalTitle = title
            this.modalContent = markRaw(component)
            this.params = params
            this.pushHistory()
        },

        openPreview(node, url) {
            if (!this.isPreviewVisible) this.pushHistory()
            this.isPreviewVisible = true
            this.previewNode = node
            this.previewUrl = url
        },

        closePreview({ skipHistory = false } = {}) {
            if (!this.isPreviewVisible) return true
            if (this.previewUrl && this.previewUrl.startsWith('blob:')) {
                URL.revokeObjectURL(this.previewUrl)
            }
            this.isPreviewVisible = false
            this.previewNode = null
            this.previewUrl = ''
            if (!skipHistory && !this.isClosingFromPop) this.closeProgrammatically()
            return true
        },

        closeModal(options = {}) {
            if (!this.isModalVisible) return true
            // Execute all onBeforeClose handlers from stack in reverse order (LIFO)
            if (!options?.skipGuard) {
                for (let i = this.onBeforeCloseStack.length - 1; i >= 0; i--) {
                    if (this.onBeforeCloseStack[i] && !this.onBeforeCloseStack[i]()) {
                        return false
                    }
                }
            }
            this.isModalVisible = false
            this.modalTitle = ''
            this.modalContent = null
            this.params = {}
            this.onBeforeCloseStack = []
            if (options && options.skipHistory) {
                if (this.historyStackCount > 0) {
                    this.historyStackCount--
                }
                return true
            }
            if (!this.isClosingFromPop) {
                this.closeProgrammatically()
            }
            return true
        },

        // Add a handler to the onBeforeClose stack,

        pushOnBeforeCloseHandler(handler) {
            if (typeof handler === 'function') {
                this.onBeforeCloseStack.push(handler)
            }
        },

        // Remove a handler from the onBeforeClose stack,

        popOnBeforeCloseHandler(handler) {
            const index = this.onBeforeCloseStack.indexOf(handler)
            if (index > -1) {
                this.onBeforeCloseStack.splice(index, 1)
            }
        },

        // History Stack Methods,

        setupHistory() {
            if (typeof window === 'undefined') return
            if (popstateListener) return // already initialized

            popstateListener = () => {
                if (this.isProgrammaticPop) {
                    this.isProgrammaticPop = false
                    return
                }

                if (this.historyStackCount > 0) {
                    this.historyStackCount--
                    this.isClosingFromPop = true
                    try {
                        if (this.closeLastOpenItem() === false) this.pushHistory()
                    } finally {
                        this.isClosingFromPop = false
                    }
                }
            }

            this.isHistoryInitialized = true
            window.addEventListener('popstate', popstateListener)
        },

        teardownHistory() {
            if (typeof window !== 'undefined' && popstateListener) {
                window.removeEventListener('popstate', popstateListener)
                popstateListener = null
            }
            this.isHistoryInitialized = false
        },

        pushHistory() {
            this.setupHistory()
            if (typeof window !== 'undefined') {
                const newUrl =
                    window.location.pathname +
                    window.location.search +
                    '#modal-' +
                    this.historyStackCount
                try {
                    const currentState = window.history.state || {}
                    window.history.pushState(
                        {
                            ...currentState,
                            isKiberoneModal: true,
                            index: this.historyStackCount
                        },
                        '',
                        newUrl
                    )
                    this.historyStackCount++
                } catch {
                    this.historyStackCount = 0
                    this.isProgrammaticPop = false
                }
            }
        },

        closeProgrammatically() {
            if (this.historyStackCount <= 0) return

            if (typeof window === 'undefined') {
                this.historyStackCount--
                return
            }

            // Keep counter in sync with browser history: decrement only for modal hash entries.
            if (!window.location.hash.startsWith('#modal-')) {
                this.isProgrammaticPop = false
                return
            }

            this.isProgrammaticPop = true
            this.historyStackCount--
            window.history.back()
        },

        closeMobileMenuOnNavigation() {
            if (this.isMobileHeadMenuOpen) {
                this.isMobileHeadMenuOpen = false
                if (this.historyStackCount > 0) {
                    this.historyStackCount--
                }
            }
        },

        // Закрывает все меню/фильтр перед переходом по ссылке и синхронизирует
        // историю: убирает modal-hash текущей записи и уменьшает счётчик стека.
        closeAllMenusBeforeNavigation() {
            const hadMenuHistory = Boolean(
                this.isMenuOpenRight ||
                this.isMenuOpenLeft ||
                this.isMobileHeadMenuOpen ||
                this.isFilterOpen
            )

            this.isMenuOpenRight = false
            this.isMenuOpenLeft = false
            this.isMobileHeadMenuOpen = false
            this.isFilterOpen = false

            if (!hadMenuHistory || typeof window === 'undefined') return

            if (window.location.hash.startsWith('#modal-')) {
                try {
                    const historyState = { ...(window.history.state || {}) }
                    delete historyState.isKiberoneModal
                    delete historyState.index
                    window.history.replaceState(
                        historyState,
                        '',
                        `${window.location.pathname}${window.location.search}`
                    )
                } catch {
                    // Меню должно закрыться даже если браузер не дал заменить history state.
                }
            }

            if (this.historyStackCount > 0) {
                this.historyStackCount = Math.max(0, this.historyStackCount - 1)
            }
        },

        closeLastOpenItem() {
            const result = requestDialogBack()
            if (result !== undefined) return result
            const confirmApi = useConfirm()
            const errorStore = useErrorModalStore()

            if (confirmApi.state.isOpen) {
                confirmApi.handleCancel()
                return false
            } else if (errorStore.isErrorModalVisible) {
                errorStore.closeErrorModal()
            } else if (this.isPreviewVisible && !this.isModalVisible) {
                return this.closePreview()
            } else if (this.activeMobileSubPage) {
                this.activeMobileSubPage = null
            } else if (this.activeCategoryPage) {
                this.activeCategoryPage = null
            } else if (this.isModalVisible) {
                return this.closeModal()
            } else if (this.isFilterOpen) {
                this.isFilterOpen = false
            } else if (this.isMenuOpenRight) {
                this.isMenuOpenRight = false
            } else if (this.isMenuOpenLeft) {
                this.isMenuOpenLeft = false
            } else if (this.isMobileHeadMenuOpen) {
                this.isMobileHeadMenuOpen = false
            }
            return true
        },

        setCategoryPage(page) {
            if (page) {
                this.activeCategoryPage = page
                this.pushHistory()
            } else {
                this.activeCategoryPage = null
                if (!this.isClosingFromPop) {
                    this.closeProgrammatically()
                }
            }
        },

        setSubPage(page) {
            if (page) {
                this.activeMobileSubPage = page
                this.pushHistory()
            } else {
                this.activeMobileSubPage = null
                if (!this.isClosingFromPop) {
                    this.closeProgrammatically()
                }
            }
        },

        resetBeforeClose() {
            this.onBeforeCloseStack = []
        },

        closeSetting(key) {
            if (Object.prototype.hasOwnProperty.call(this, key)) {
                const wasOpen = this[key]
                this.setAndPersistSetting(key, false)

                if (wasOpen && HISTORY_SETTING_KEYS.includes(key) && !this.isClosingFromPop) {
                    this.closeProgrammatically()
                }
            }
        },

        toggleSetting(key) {
            if (Object.prototype.hasOwnProperty.call(this, key)) {
                const nextValue = !this[key]
                this.setAndPersistSetting(key, nextValue)

                if (HISTORY_SETTING_KEYS.includes(key)) {
                    if (nextValue) {
                        this.pushHistory()
                    } else if (!this.isClosingFromPop) {
                        this.closeProgrammatically()
                    }
                }
            }
        },

        toggleDatepickerBtn() {
            this.toggleSetting('isDatepickerToggle')
        },

        openFullscreen() {
            this.isFullScreen = true
        },

        closeFullscreen() {
            this.isFullScreen = false
        },

        resetOnLogout() {
            if (typeof window !== 'undefined' && this.historyStackCount > 0) {
                try {
                    window.history.go(-this.historyStackCount)
                } catch (e) {
                    void e
                }
            }
            this.teardownHistory()
            this.closePreview({ skipHistory: true })
            this.isModalVisible = false
            this.modalTitle = ''
            this.modalContent = null
            this.isMobileHeadMenuOpen = false
            this.isMenuOpenRight = false
            this.isMenuOpenLeft = false
            this.isFilterOpen = false
            this.isFullScreen = false
            this.activeCategoryPage = null
            this.activeMobileSubPage = null
            this.historyStackCount = 0
            useErrorModalStore().closeErrorModal()
            useConfirm().cancelAll()
            this.params = {}
            this.onBeforeCloseStack = []
        }
    }
})

export const useErrorModalStore = defineStore('errorModalStore', {
    state: () => ({
        isErrorModalVisible: false,
        errorMessage: '',
        timerId: null
    }),
    actions: {
        openErrorModal(message, timeout = null) {
            const modalStore = useModalStore()
            modalStore.playNotificationSound()
            haptic.trigger('error')

            const shouldPushHistory = !this.isErrorModalVisible
            this.isErrorModalVisible = true
            this.errorMessage = message

            if (this.timerId) {
                clearTimeout(this.timerId)
            }

            const duration = timeout !== null ? timeout : modalStore.notificationDuration
            if (duration > 0) {
                this.timerId = setTimeout(() => {
                    this.closeErrorModal()
                }, duration)
            }

            if (shouldPushHistory) {
                modalStore.pushHistory()
            }
        },
        closeErrorModal() {
            if (!this.isErrorModalVisible) return
            this.isErrorModalVisible = false
            this.errorMessage = ''
            if (this.timerId) {
                clearTimeout(this.timerId)
                this.timerId = null
            }

            const modalStore = useModalStore()
            if (!modalStore.isClosingFromPop) {
                modalStore.closeProgrammatically()
            }
        }
    }
})
