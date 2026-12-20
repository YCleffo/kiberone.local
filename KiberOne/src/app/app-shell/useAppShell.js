import { computed, ref, onMounted, onBeforeUnmount, onUnmounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useConfirm } from '@/shared/lib/composables/useConfirm.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useHomeworkStore } from '@/features/homework/stores/homeworkStore.js'
import { useThemeStore } from '@/app/stores/themeStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useAvatarUrl } from '@/shared/lib/composables/useAvatarUrl.js'
import { useShellNotifications } from './composables/useShellNotifications.js'
import { getShellUserName, getShellAvatars, getShellPageTitle } from './shellUtils.js'
import { isAdminRole } from '@/shared/lib/roleLabels.js'
import { sharedHosting } from '@/app/sharedHosting.js'

export function useAppShell({ props }) {
    const router = useRouter()
    const route = useRoute()

    const modalStore = useModalStore()
    const errorModalStore = useErrorModalStore()
    const confirmApi = useConfirm()
    const themeStore = useThemeStore()
    const userStore = useUserStore()
    const parentStore = useParentStore()
    const studentDirectoryStore = useStudentDirectoryStore()
    const attendanceStore = useAttendanceStore()
    const groupsStore = useGroupsStore()
    const groupAllStudentCounts = computed(() => studentDirectoryStore.groupAllStudentCounts || 0)

    const isParent = computed(() => props.role === 'parent')
    const isTutor = computed(() => props.role === 'tutor')

    const isFullscreen = computed(() => modalStore.isFullScreen)
    const isErrorModalVisible = computed(() => errorModalStore.isErrorModalVisible)
    const isModalVisible = computed(() => modalStore.isModalVisible)

    const isMenuOpenRight = computed(() => modalStore.isMenuOpenRight)
    const isMenuOpenLeft = computed(() => modalStore.isMenuOpenLeft)
    const isMobileHeadMenuOpen = computed(() => modalStore.isMobileHeadMenuOpen)
    const areBothMenusOpen = computed(() => isMenuOpenRight.value && isMenuOpenLeft.value)

    const hiddenPages = [
        '/login',
        '/restore-password',
        '/force-password-change',
        '/parent/register',
        '/parent/pending'
    ]
    const isOnLoginPage = computed(() => hiddenPages.includes(route.path))

    const hasSettings = computed(() => route.meta?.hasSettings === true)

    const isOnLkPage = computed(() => {
        if (isTutor.value) return route.path === '/lk'
        return route.path === '/lk-student' || route.path === '/parent-home'
    })

    const avatars = computed(() => getShellAvatars(userStore, parentStore))
    const userName = computed(() => getShellUserName(userStore, parentStore))

    const isStaffAdmin = computed(() => isAdminRole(userStore.user?.role))

    const backendURL = computed(() => {
        if (sharedHosting) return '/backend/'
        const configuredUrl = import.meta.env.VITE_BACKEND_ADMIN_URL
        if (configuredUrl) return configuredUrl
        if (import.meta.env.PROD) return 'https://journal-kiber-one.ru/backend'
        const devApiTarget = String(
            import.meta.env.VITE_DEV_API_TARGET || 'http://127.0.0.1:8080'
        ).trim()
        return `${devApiTarget.replace(/\/+$/, '')}/`
    })

    const mergedAttendance = computed(() => {
        if (!attendanceStore.attendance || !Array.isArray(attendanceStore.attendance)) {
            return []
        }
        return attendanceStore.attendance.filter(
            (record) => record && record.absent === 1 && record.restorative === 0
        )
    })

    const absentCount = computed(() => mergedAttendance.value.length)

    const pageTitle = computed(() =>
        getShellPageTitle(
            route,
            isTutor.value ? 'tutor' : 'other',
            groupAllStudentCounts.value,
            absentCount.value
        )
    )

    const usesShellHeader = computed(
        () => route.meta.shellHeader !== false && isAuthenticated.value && !isOnLoginPage.value
    )

    watch(
        pageTitle,
        (newTitle) => {
            document.title = newTitle
        },
        { immediate: true }
    )

    watch(
        () => route.path,
        () => {
            modalStore.closeMobileMenuOnNavigation()
        }
    )

    const { getAvatarUrl } = useAvatarUrl()
    const hasUserAvatarError = ref(false)
    watch(avatars, () => {
        hasUserAvatarError.value = false
    })
    const failedChildAvatars = ref(new Set())
    const handleChildAvatarError = (childId) => {
        failedChildAvatars.value.add(childId)
    }

    const handleLogout = () => {
        isOpenTwo.value = false
        isOpen.value = true
        return parentStore.isAuthenticated ? parentStore.logout() : userStore.logout()
    }

    const selectChild = (child) => {
        parentStore.setSelectedChild(child)
        if (route.path === '/homework-parent') {
            const homeworkStore = useHomeworkStore()
            homeworkStore.fetchHomeworks()
        }
    }

    const openLeftMenu = () => {
        modalStore.toggleSetting('isMenuOpenLeft')
    }

    const openRightMenu = () => {
        modalStore.toggleSetting('isMenuOpenRight')
    }

    const closeRightMenu = () => {
        modalStore.closeSetting('isMenuOpenRight')
    }

    const closeMenusBeforeNavigation = (event) => {
        const hadMenuHistory = Boolean(
            modalStore.isMenuOpenRight ||
            modalStore.isMenuOpenLeft ||
            modalStore.isMobileHeadMenuOpen ||
            modalStore.isFilterOpen
        )

        modalStore.isMenuOpenRight = false
        modalStore.isMenuOpenLeft = false
        modalStore.isMobileHeadMenuOpen = false
        modalStore.isFilterOpen = false

        if (hadMenuHistory && typeof window !== 'undefined') {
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

            if (modalStore.historyStackCount > 0) {
                modalStore.historyStackCount = Math.max(0, modalStore.historyStackCount - 1)
            }
        }

        modalStore.saveStateToLocalStorage?.()

        const link = event?.currentTarget
        if (!link || typeof link.getAttribute !== 'function') return

        const href = link.getAttribute('href')
        if (!href || href.startsWith('#')) return

        let url
        try {
            url = new URL(href, window.location.origin)
        } catch {
            return
        }

        if (url.origin !== window.location.origin) return

        event.preventDefault?.()
        void router.push(`${url.pathname}${url.search}${url.hash}`)
    }

    const closeModal = () => {
        modalStore.closeModal()
    }

    const closeErrorModal = () => {
        errorModalStore.closeErrorModal()
    }

    const isAuthenticated = computed(() => userStore.isAuthenticated || parentStore.isAuthenticated)
    const isGuestLayout = computed(() => !isAuthenticated.value || isOnLoginPage.value)

    const isOpenTwo = ref(false)
    const isOpen = ref(true)

    const toggleDropdownTwo = () => {
        if (isOpenTwo.value) return
        isOpenTwo.value = true
        isOpen.value = false
    }

    const toggleDropdown = () => {
        if (isOpen.value) return
        isOpen.value = true
        isOpenTwo.value = false
    }

    const mediaQuery = window.matchMedia('(max-width: 768px)')
    const handleScreenChange = (e) => {
        if (e.matches) {
            closeRightMenu()
        }
    }

    const isSearchOpen = ref(false)
    const toggleSearch = () => {
        isSearchOpen.value = !isSearchOpen.value
    }

    const handleKeyDown = (event) => {
        if ((event.ctrlKey || event.metaKey) && event.code === 'KeyK') {
            event.preventDefault()
            if (isTutor.value) toggleSearch()
        }
        if (event.key === 'Escape') {
            if (confirmApi.state.isOpen) {
                confirmApi.handleCancel()
            } else if (isErrorModalVisible.value) {
                closeErrorModal()
            } else if (isModalVisible.value) {
                closeModal()
            }
        }
    }

    let statsInterval = null

    const shellNotifications = useShellNotifications({
        isAuthenticated,
        openHistory: () => router.push({ name: 'notifications' })
    })
    const {
        notificationsStore,
        isOpen: isNotificationsOpen,
        containerRef: notificationsContainer,
        start: startNotificationsPolling,
        stop: stopNotificationsPolling,
        toggle: toggleNotifications,
        markAllAsRead,
        markAsRead: handleNotificationClick,
        openHistory: openNotificationsHistory,
        handleOutsideClick
    } = shellNotifications

    const clearPollingIntervals = () => {
        if (statsInterval) {
            clearInterval(statsInterval)
            statsInterval = null
        }
        stopNotificationsPolling()
    }

    const startPollingIntervals = () => {
        clearPollingIntervals()
        if (!isAuthenticated.value) return

        if (userStore.isAuthenticated && isTutor.value) {
            attendanceStore.refreshNavigationStats()
            void groupsStore.loadGroups().catch(() => {})
            void studentDirectoryStore.loadStudents().catch(() => {})
            void attendanceStore.loadTrainers().catch(() => {})
            statsInterval = setInterval(() => {
                if (userStore.isAuthenticated && isTutor.value) {
                    attendanceStore.refreshNavigationStats()
                } else {
                    clearPollingIntervals()
                }
            }, 60000)
        }

        startNotificationsPolling()
    }

    watch(
        [() => userStore.isAuthenticated, () => parentStore.isAuthenticated, () => isTutor.value],
        ([userAuthenticated, parentAuthenticated]) => {
            if (userAuthenticated || parentAuthenticated) {
                startPollingIntervals()
            } else {
                clearPollingIntervals()
                notificationsStore.reset()
            }
        }
    )

    onMounted(() => {
        document.addEventListener('keydown', handleKeyDown)
        document.addEventListener('click', handleOutsideClick)
        themeStore.applyTheme()

        if (isTutor.value) {
            modalStore.loadStateFromLocalStorage()
        }
        mediaQuery.addEventListener('change', handleScreenChange)
        if (mediaQuery.matches) {
            closeRightMenu()
        }

        if (isAuthenticated.value) {
            startPollingIntervals()
        }
    })

    onBeforeUnmount(() => {
        document.removeEventListener('keydown', handleKeyDown)
        document.removeEventListener('click', handleOutsideClick)
        mediaQuery.removeEventListener('change', handleScreenChange)
        clearPollingIntervals()
    })

    onUnmounted(() => {
        document.removeEventListener('keydown', handleKeyDown)
        document.removeEventListener('click', handleOutsideClick)
        mediaQuery.removeEventListener('change', handleScreenChange)
        clearPollingIntervals()
    })

    return {
        parentStore,
        groupAllStudentCounts,
        isParent,
        isTutor,
        isFullscreen,
        isMenuOpenRight,
        isMenuOpenLeft,
        isMobileHeadMenuOpen,
        areBothMenusOpen,
        isOnLoginPage,
        hasSettings,
        isOnLkPage,
        avatars,
        userName,
        isStaffAdmin,
        backendURL,
        absentCount,
        usesShellHeader,
        getAvatarUrl,
        hasUserAvatarError,
        failedChildAvatars,
        handleChildAvatarError,
        handleLogout,
        selectChild,
        openLeftMenu,
        openRightMenu,
        closeRightMenu,
        closeMenusBeforeNavigation,
        isAuthenticated,
        isGuestLayout,
        isOpenTwo,
        isOpen,
        toggleDropdownTwo,
        toggleDropdown,
        isSearchOpen,
        toggleSearch,
        notificationsStore,
        isNotificationsOpen,
        notificationsContainer,
        toggleNotifications,
        markAllAsRead,
        handleNotificationClick,
        openNotificationsHistory
    }
}
