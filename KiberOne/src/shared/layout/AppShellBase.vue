<script setup>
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
import AppNavigation from '@/shared/layout/AppNavigation.vue'
import { useAvatarUrl } from '@/features/profile/composables/useAvatarUrl.js'
import { useNotificationsStore } from '@/features/notifications/stores/notificationsStore.js'
import NotificationsDropdown from '@/features/notifications/components/NotificationsDropdown.vue'
import { isAdminRole } from '@/features/auth/lib/roleLabels.js'
import AppSearchSpotlight from './AppSearchSpotlight.vue'
import LegalLinks from '@/features/legal/components/LegalLinks.vue'
import { sharedHosting } from '@/app/sharedHosting.js'

const props = defineProps({
    role: {
        type: String,
        default: 'tutor'
    }
})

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

const avatars = computed(() => userStore.user?.avatar || parentStore.parent?.avatar || '')
const userName = computed(() => {
    if (userStore.user) {
        return `${userStore.user.first_name} ${userStore.user.last_name}`
    }
    if (parentStore.parent) {
        return `${parentStore.parent.first_name} ${parentStore.parent.last_name}`
    }
    return ''
})

const isStaffAdmin = computed(() => isAdminRole(userStore.user?.role))

const backendURL = computed(() => {
    if (sharedHosting) return '/backend/'
    const configuredUrl = import.meta.env.VITE_BACKEND_ADMIN_URL
    if (configuredUrl) return configuredUrl
    if (import.meta.env.PROD) return 'https://journal-kiber-one.ru/backend'
    const devApiTarget = String(import.meta.env.VITE_DEV_API_TARGET || 'http://127.0.0.1:8080').trim()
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

const pageTitle = computed(() => {
    let title = route.meta.title || 'Страница'
    if (isTutor.value) {
        if (route.path === '/students') {
            title += ` — ${groupAllStudentCounts.value}`
        } else if (route.path === '/restorative') {
            title += ` — ${absentCount.value}`
        }
    }
    return title
})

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
    if (parentStore.isAuthenticated) {
        parentStore.logout()
    } else {
        userStore.logout()
    }
    modalStore.closeSetting('isMenuOpenRight')
    modalStore.closeSetting('isMenuOpenLeft')
    modalStore.closeSetting('isMobileHeadMenuOpen')
    modalStore.closeSetting('isDatepickerOpen')
    modalStore.closeSetting('iscloseDatepicker')
    isOpenTwo.value = false
    isOpen.value = true
    router.push({ name: 'login' })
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
        modalStore.isFilterOpen ||
        modalStore.isDatepickerOpen
    )

    modalStore.isMenuOpenRight = false
    modalStore.isMenuOpenLeft = false
    modalStore.isMobileHeadMenuOpen = false
    modalStore.isFilterOpen = false
    modalStore.isDatepickerOpen = false
    modalStore.iscloseDatepicker = false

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

const notificationsStore = useNotificationsStore()
const isNotificationsOpen = ref(false)
const notificationsContainer = ref(null)
let notificationsInterval = null

const toggleNotifications = () => {
    isNotificationsOpen.value = !isNotificationsOpen.value
    if (isNotificationsOpen.value) {
        notificationsStore.fetchNotifications({ silent: true })
    }
}

const markAllAsRead = async () => {
    await notificationsStore.markAsRead()
}

const handleNotificationClick = async (item) => {
    await notificationsStore.markAsRead(item.id)
}

const openNotificationsHistory = () => {
    isNotificationsOpen.value = false
    router.push({ name: 'notifications' })
}

const handleOutsideClick = (event) => {
    if (
        isNotificationsOpen.value &&
        notificationsContainer.value &&
        !notificationsContainer.value.contains(event.target)
    ) {
        isNotificationsOpen.value = false
    }
}

const clearPollingIntervals = () => {
    if (statsInterval) {
        clearInterval(statsInterval)
        statsInterval = null
    }
    if (notificationsInterval) {
        clearInterval(notificationsInterval)
        notificationsInterval = null
    }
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

    notificationsStore.fetchNotifications({ silent: true })
    notificationsInterval = setInterval(() => {
        if (isAuthenticated.value) {
            notificationsStore.fetchNotifications({ silent: true })
        } else {
            clearPollingIntervals()
        }
    }, 60000)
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
</script>

<template>
    <Transition name="mobile-menu">
        <div
            class="nav__mobile__head menu__open u__s scrollbar"
            v-if="isAuthenticated && !isOnLoginPage && isMobileHeadMenuOpen"
            :class="{ d__none__important: isFullscreen }"
        >
            <div class="nav__mobile__head__links f fdc fjce g6 relative scrollbar">
                <div :class="['dropdown', isOpen ? 'dropdown__open' : 'dropdown__close']">
                    <div v-if="isOpen" class="dropdown__menu scrollbar">
                        <div class="dropdown__menu__cont f fdc g6">
                            <template v-if="isTutor">
                                <RouterLink
                                    to="/home"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Календарь</span>
                                    <AppIcon name="calendar" />
                                </RouterLink>
                                <RouterLink
                                    to="/attendance"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Посещаемость</span>
                                    <AppIcon name="attendance" />
                                </RouterLink>
                                <RouterLink
                                    to="/restorative"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Восстановительные — {{ absentCount }}</span>
                                    <AppIcon name="restorative" />
                                </RouterLink>
                                <RouterLink
                                    to="/students"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Ученики — {{ groupAllStudentCounts }}</span>
                                    <AppIcon name="students" />
                                </RouterLink>
                                <RouterLink
                                    to="/group"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Группы</span>
                                    <AppIcon name="group" />
                                </RouterLink>
                                <RouterLink
                                    to="/module"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Модули</span>
                                    <AppIcon name="module" />
                                </RouterLink>

                                <RouterLink
                                    to="/homework-tutor"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>ДЗ</span>
                                    <AppIcon name="homework" />
                                </RouterLink>

                                <RouterLink
                                    to="/chat"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Чат</span>
                                    <AppIcon name="chat" />
                                </RouterLink>
                                <RouterLink
                                    v-if="isStaffAdmin"
                                    to="/administration/reports"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Отчёты</span>
                                    <AppIcon name="module" />
                                </RouterLink>
                                <RouterLink
                                    v-if="isStaffAdmin"
                                    to="/administration/bulk"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Массовые операции</span>
                                    <AppIcon name="students" />
                                </RouterLink>
                                <RouterLink
                                    v-if="isStaffAdmin"
                                    to="/administration/parents"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Родители</span>
                                    <AppIcon name="group" />
                                </RouterLink>
                                <RouterLink
                                    to="/notifications"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Уведомления</span>
                                    <AppIcon name="notification" />
                                </RouterLink>
                                <RouterLink
                                    to="/settings"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Настройки</span>
                                    <AppIcon name="settings" />
                                </RouterLink>
                            </template>

                            <template v-else>
                                <RouterLink
                                    :to="isParent ? '/parent-home' : '/student-home'"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>{{ isParent ? 'Кабинет' : 'Сводка' }}</span>
                                    <AppIcon name="calendar" />
                                </RouterLink>
                                <RouterLink
                                    to="/progress"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Успеваемость</span>
                                    <AppIcon name="module" />
                                </RouterLink>
                                <RouterLink
                                    :to="isParent ? '/homework-parent' : '/homework-student'"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>ДЗ</span>
                                    <AppIcon name="homework" />
                                </RouterLink>
                                <RouterLink
                                    to="/notifications"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Уведомления</span>
                                    <AppIcon name="notification" />
                                </RouterLink>

                                <RouterLink
                                    v-if="!isParent"
                                    to="/cyberon"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Кибероны</span>
                                    <AppIcon name="cyberon" />
                                </RouterLink>
                                <RouterLink
                                    v-if="!isParent"
                                    to="/chat"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Чат</span>
                                    <AppIcon name="chat" />
                                </RouterLink>
                                <RouterLink
                                    v-if="!isParent"
                                    to="/settings"
                                    class="nav__link f faic fjcc"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Настройки</span>
                                    <AppIcon name="settings" />
                                </RouterLink>
                            </template>
                        </div>
                    </div>
                    <AppButton
                        @click="toggleDropdown"
                        class="dropdown__button f w-100 h-60 faic fjcsb"
                    >
                        <span>Меню</span>
                        <AppIcon name="arrow-down" />
                    </AppButton>
                </div>

                <div :class="['dropdown', isOpenTwo ? 'dropdown__open' : 'dropdown__close']">
                    <div v-if="isOpenTwo" class="dropdown__menu scrollbar">
                        <div class="dropdown__menu__cont f fdc g6">
                            <template v-if="isTutor">
                                <a
                                    v-if="isStaffAdmin"
                                    :href="backendURL"
                                    @click="closeMenusBeforeNavigation"
                                    class="nav__link f faic fjcc pointer"
                                >
                                    <span>Админ панель</span>
                                    <AppIcon name="admin-panel" />
                                </a>
                                <RouterLink
                                    to="/lk"
                                    class="nav__link f faic fjcc pointer"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Личный кабинет</span>
                                    <AppIcon name="lk" />
                                </RouterLink>
                            </template>
                            <template v-else>
                                <RouterLink
                                    :to="isParent ? '/parent-home' : '/lk-student'"
                                    class="nav__link f faic fjcc pointer"
                                    @click="closeMenusBeforeNavigation"
                                >
                                    <span>Личный кабинет</span>
                                    <AppIcon name="lk" />
                                </RouterLink>
                            </template>
                            <AppButton @click="handleLogout" class="nav__link f faic fjcc pointer">
                                <span>Выход</span>
                                <AppIcon name="logout" />
                            </AppButton>
                        </div>
                    </div>
                    <AppButton
                        @click="toggleDropdownTwo"
                        class="dropdown__button f w-100 h-60 faic fjcsb"
                    >
                        <div class="f g6 faic">
                            <template v-if="avatars && !hasUserAvatarError">
                                <img
                                    :src="getAvatarUrl(avatars)"
                                    alt="Аватар профиля"
                                    class="avatar__circle pointer"
                                    @error="hasUserAvatarError = true"
                                />
                            </template>
                            <template v-else>
                                <AppIcon
                                    name="lk"
                                    class="avatar__circle pointer"
                                    size="100%"
                                    color="var(--white)"
                                    stroke-width="1.5"
                                />
                            </template>
                            <span class="nav-user-name f fdc">
                                <span>{{ userName }}</span>
                            </span>
                        </div>
                        <AppIcon name="arrow-down" />
                    </AppButton>
                </div>
            </div>
        </div>
    </Transition>

    <AppNavigation type="mobile" :role="role" v-if="isAuthenticated && !isOnLoginPage" />

    <div
        :class="[
            'f fdc app',
            { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
            { open__left: isMenuOpenLeft && isAuthenticated && !isOnLoginPage },
            { open__both: areBothMenusOpen && isAuthenticated && !isOnLoginPage },
            { login__page: isOnLoginPage },
            { guest__page: isGuestLayout }
        ]"
    >
        <header
            id="header__app"
            v-if="isAuthenticated && !isOnLoginPage"
            :class="[
                { open: isMenuOpenRight },
                { open__left: isMenuOpenLeft },
                { open__both: areBothMenusOpen },
                { d__none__important: isFullscreen }
            ]"
        >
            <nav class="nav f fjcsb u__s">
                <template v-if="isTutor">
                    <div
                        :class="[
                            'nav__left__box nav__left__box--notifications relative',
                            { open__left: isMenuOpenLeft },
                            { open__mob__menu: isMobileHeadMenuOpen }
                        ]"
                        style="color: var(--interactive-color)"
                    >
                        <div
                            class="nav-left-brand f faic g12"
                            :class="{ pointer: hasSettings }"
                            @click="hasSettings && openLeftMenu()"
                        >
                            <span class="logo">KiberOne</span>
                            <AppIcon v-if="hasSettings" name="settings" size="24" />
                        </div>

                        <div
                            ref="notificationsContainer"
                            class="notifications-container notifications-container--left relative f faic g12"
                            @click.stop
                        >
                            <AppButton
                                aria-label="Поиск"
                                @click="toggleSearch"
                                class="notifications-bell f faic fjcc relative pointer"
                            >
                                <AppIcon name="search" size="24" />
                            </AppButton>
                            <AppButton
                                aria-label="Уведомления"
                                @click="toggleNotifications"
                                class="notifications-bell f faic fjcc relative pointer"
                                :class="{
                                    'has-unread': notificationsStore.unreadCount > 0
                                }"
                            >
                                <AppIcon name="notification" size="24" />

                                <span
                                    v-if="notificationsStore.unreadCount > 0"
                                    class="notifications-badge f faic fjcc"
                                >
                                    {{ notificationsStore.unreadCount }}
                                </span>
                            </AppButton>
                            <Transition name="dropdown-fade">
                                <NotificationsDropdown
                                    v-if="isNotificationsOpen"
                                    align="left"
                                    :notifications="notificationsStore.notifications"
                                    :unread-count="notificationsStore.unreadCount"
                                    @mark-all="markAllAsRead"
                                    @select="handleNotificationClick"
                                    @view-all="openNotificationsHistory"
                                />
                            </Transition>
                        </div>
                    </div>
                </template>

                <template v-else>
                    <div
                        @click="hasSettings && openLeftMenu()"
                        :class="[
                            'nav__left__box relative',
                            { open__left: isMenuOpenLeft },
                            { pointer: hasSettings }
                        ]"
                    >
                        <span class="logo"> {{ isParent ? 'KiberParent' : 'KiberStudent' }} </span>
                        <AppIcon v-if="hasSettings" name="settings" size="20" />
                    </div>
                </template>

                <AppNavigation type="pc" :role="role" />

                <div class="f faic g12 header-right-section">
                    <div
                        v-if="!isTutor"
                        ref="notificationsContainer"
                        class="notifications-container relative f faic g12"
                        @click.stop
                    >
                        <AppButton
                            aria-label="Уведомления"
                            @click="toggleNotifications"
                            class="notifications-bell f faic fjcc relative pointer"
                            :class="{
                                'has-unread': notificationsStore.unreadCount > 0
                            }"
                        >
                            <AppIcon name="notification" size="24" />
                            <span
                                v-if="notificationsStore.unreadCount > 0"
                                class="notifications-badge f faic fjcc"
                            >
                                {{ notificationsStore.unreadCount }}
                            </span>
                        </AppButton>
                        <Transition name="dropdown-fade">
                            <NotificationsDropdown
                                v-if="isNotificationsOpen"
                                align="right"
                                :notifications="notificationsStore.notifications"
                                :unread-count="notificationsStore.unreadCount"
                                @mark-all="markAllAsRead"
                                @select="handleNotificationClick"
                                @view-all="openNotificationsHistory"
                            />
                        </Transition>
                    </div>
                    <div
                        @click="openRightMenu"
                        :class="[
                            'nav__right__box relative pointer pointer',
                            { open: isMenuOpenRight },
                            isTutor ? { open__mob__menu: isMobileHeadMenuOpen } : {}
                        ]"
                        style="color: var(--interactive-color)"
                    >
                        <template v-if="avatars && !hasUserAvatarError">
                            <img
                                :src="getAvatarUrl(avatars)"
                                alt="Аватар профиля"
                                class="avatar__circle pointer"
                                @error="hasUserAvatarError = true"
                            />
                        </template>
                        <template v-else>
                            <AppIcon
                                name="lk"
                                class="avatar__circle pointer"
                                size="100%"
                                stroke-width="1.5"
                            />
                        </template>
                        <span class="nav-user-name pointer f fdc">
                            <span>{{ userName }}</span>
                        </span>
                        <div class="pointer">
                            <AppIcon name="arrow-down" />
                        </div>
                    </div>
                </div>
            </nav>
        </header>

        <div
            :class="[
                'app__container__menu f g24 h-100',
                { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
                { open__left: isMenuOpenLeft && isAuthenticated && !isOnLoginPage },
                { open__both: areBothMenusOpen && isAuthenticated && !isOnLoginPage },
                { guest__page: isGuestLayout }
            ]"
        >
            <div
                :class="['left__menu f fdc fjcsb g24', { open__left: isMenuOpenLeft }]"
                v-if="isAuthenticated && !isOnLoginPage"
            >
                <div id="left-menu-content" class="f fdc g12" />
            </div>

            <RouterView v-slot="{ Component }">
                <template v-if="Component">
                    <Suspense>
                        <template #default>
                            <main
                                v-if="usesShellHeader"
                                @click="isMenuOpenRight && closeRightMenu()"
                                :class="[
                                    'main app-page-shell f fdc g24',
                                    { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
                                    {
                                        open__left:
                                            isMenuOpenLeft && isAuthenticated && !isOnLoginPage
                                    },
                                    {
                                        open__both:
                                            areBothMenusOpen && isAuthenticated && !isOnLoginPage
                                    },
                                    { log__in: isGuestLayout },
                                    isTutor
                                        ? {
                                              open__mob__menu:
                                                  isMobileHeadMenuOpen &&
                                                  isAuthenticated &&
                                                  !isOnLoginPage
                                          }
                                        : {}
                                ]"
                            >
                                <component :is="Component" class="app-page-content" />
                            </main>
                            <component
                                v-else
                                :is="Component"
                                @click="isMenuOpenRight && closeRightMenu()"
                                :class="[
                                    'main',
                                    { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
                                    {
                                        open__left:
                                            isMenuOpenLeft && isAuthenticated && !isOnLoginPage
                                    },
                                    {
                                        open__both:
                                            areBothMenusOpen && isAuthenticated && !isOnLoginPage
                                    },
                                    { log__in: isGuestLayout },
                                    isTutor
                                        ? {
                                              open__mob__menu:
                                                  isMobileHeadMenuOpen &&
                                                  isAuthenticated &&
                                                  !isOnLoginPage
                                          }
                                        : {}
                                ]"
                            />
                        </template>
                        <template #fallback>
                            <main
                                :class="[
                                    'main skeleton-main f faic fjcc',
                                    { open: isMenuOpenRight && isAuthenticated && !isOnLoginPage },
                                    {
                                        open__left:
                                            isMenuOpenLeft && isAuthenticated && !isOnLoginPage
                                    },
                                    {
                                        open__both:
                                            areBothMenusOpen && isAuthenticated && !isOnLoginPage
                                    },
                                    { log__in: isGuestLayout },
                                    isTutor
                                        ? {
                                              open__mob__menu:
                                                  isMobileHeadMenuOpen &&
                                                  isAuthenticated &&
                                                  !isOnLoginPage
                                          }
                                        : {}
                                ]"
                            >
                                <AppSpinner />
                            </main>
                        </template>
                    </Suspense>
                </template>
            </RouterView>

            <div
                :class="[
                    'right__menu f fdc fjcsb g24',
                    { open: isMenuOpenRight },
                    { 'on-lk-page': isOnLkPage }
                ]"
                v-if="isAuthenticated && !isOnLoginPage"
            >
                <div class="f fdc g12">
                    <template v-if="isTutor">
                        <AppButton
                            to="/lk"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Личный кабинет
                            <AppIcon name="lk" />
                        </AppButton>
                        <AppButton
                            to="/students"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Ученики — {{ groupAllStudentCounts }}
                            <AppIcon name="students" />
                        </AppButton>
                        <AppButton
                            to="/group"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Группы
                            <AppIcon name="group" />
                        </AppButton>
                        <AppButton
                            to="/module"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Модули
                            <AppIcon name="module" />
                        </AppButton>
                        <AppButton
                            to="/chat"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Чаты
                            <AppIcon name="chat" />
                        </AppButton>
                        <AppButton
                            to="/homework-tutor"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Домашние задания
                            <AppIcon name="homework" />
                        </AppButton>
                        <AppButton
                            to="/typing"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Тренажёр печати
                            <AppIcon name="keyboard" />
                        </AppButton>

                        <AppButton
                            to="/settings"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Настройки
                            <AppIcon name="settings" />
                        </AppButton>
                        <AppButton
                            v-if="isStaffAdmin"
                            to="/administration"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Администрирование
                            <AppIcon name="admin-panel" />
                        </AppButton>
                        <AppButton
                            v-if="isStaffAdmin"
                            to="/administration/parents"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Родители
                            <AppIcon name="group" />
                        </AppButton>
                        <AppButton
                            v-if="isStaffAdmin"
                            :href="backendURL"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Админ панель
                            <AppIcon name="admin-panel" />
                        </AppButton>
                    </template>
                    <template v-else>
                        <AppButton
                            :to="isParent ? '/parent-home' : '/lk-student'"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Личный кабинет
                            <AppIcon name="lk" />
                        </AppButton>
                        <AppButton
                            to="/progress"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Успеваемость
                            <AppIcon name="module" />
                        </AppButton>
                        <AppButton
                            to="/notifications"
                            variant="outline"
                            @click="closeMenusBeforeNavigation"
                            class="w-100 h-55 f faic fjcsb g12"
                        >
                            Уведомления
                            <AppIcon name="notification" />
                        </AppButton>

                        <div
                            v-if="isParent && parentStore.children.length > 0"
                            class="f fdc g6 child-selector-right mt-3"
                        >
                            <span class="child-selector-title">Выбор ребенка:</span>
                            <AppButton
                                v-for="child in parentStore.children"
                                :key="child.id"
                                variant="outline"
                                @click="selectChild(child)"
                                class="w-100 h-50 f faic fjcsb g12 child-selector-btn"
                                :class="{
                                    'child-selector-btn--active':
                                        parentStore.selectedChild?.id === child.id
                                }"
                            >
                                <div class="f faic g6">
                                    <template
                                        v-if="child.avatar && !failedChildAvatars.has(child.id)"
                                    >
                                        <img
                                            :src="getAvatarUrl(child.avatar)"
                                            @error="handleChildAvatarError(child.id)"
                                            class="avatar-mini"
                                        />
                                    </template>
                                    <template v-else>
                                        <AppIcon
                                            name="lk"
                                            class="avatar-mini"
                                            size="100%"
                                            color="var(--white)"
                                            stroke-width="1.5"
                                        />
                                    </template>
                                    <span>{{ child.first_name }}</span>
                                </div>
                                <span
                                    v-if="parentStore.selectedChild?.id === child.id"
                                    class="check-dot"
                                />
                            </AppButton>
                        </div>
                    </template>
                </div>

                <div class="f fdc g12 w-100">
                    <LegalLinks @click="closeMenusBeforeNavigation" />
                    <AppButton
                        variant="primary"
                        @click="handleLogout"
                        class="w-100 f h-55 g12 faic fjcsb log__out log__out__area"
                    >
                        Выход

                        <AppIcon name="logout" />
                    </AppButton>
                </div>
            </div>
        </div>
        <AppSearchSpotlight :is-open="isSearchOpen" @close="isSearchOpen = false" />
    </div>
</template>
<style scoped>
.fade-in {
    opacity: 1 !important;
}

.skeleton-main {
    background: var(--transparent);
}

.skeleton-spinner {
    box-shadow:
        inset 0 4px 0 var(--white),
        0 0 0 4px var(--white-mutted-1) inset;
}

.app,
.app__container__menu,
.app-page-shell,
.app-page-content {
    min-width: 0;
    min-height: 0;
    max-height: 100%;
}

.app__container__menu {
    flex: 1 1 auto;
    height: auto;
    min-height: 0;
    align-items: stretch;
    overflow: hidden;
}

.app-page-content {
    width: 100%;
    flex: 1 1 auto;
    overflow: hidden;
}

:deep(.app-page-content.main),
:deep(.app-page-content.group) {
    width: 100% !important;

    min-height: 0;
    margin: 0;
    padding: 0;
    border-radius: 0;
    background: var(--transparent);
}

.nav__right__box.open svg.icon-arrow-down {
    transform: rotate(-180deg);
}

.nav__left__box > svg:nth-child(2) {
    position: absolute;
    transform: rotate(45deg);
}

.nav__left__box.open__left > svg:nth-child(2) {
    transform: rotate(90deg);
}

.main.open__left {
    border-radius: var(--ui-radius) 0 var(--ui-radius) var(--ui-radius);
}

.main.open__both {
    border-radius: var(--ui-radius) !important;
}

.main.open {
    border-radius: 0 var(--ui-radius) var(--ui-radius) var(--ui-radius);
    transition: border-radius var(--app-transition-speed) var(--motion-ease-standard);
}

.left__menu {
    box-shadow: 0 1px 0 0 var(--main-color) inset;
    overflow: hidden;
    background-color: var(--surface-raised);
    width: 0;
    display: none;
    height: 100%;

    border-radius: 0 0 var(--ui-radius) var(--ui-radius);
}

.right__menu {
    box-shadow: 0 1px 0 0 var(--blue__white) inset;
    overflow: hidden;
    background-color: var(--surface-primary);
    width: 0;
    display: none;
    height: 100%;
    border-radius: 0 0 var(--ui-radius) var(--ui-radius);
}

.left__menu.open__left {
    padding: var(--padding-24);
    width: 292px;
    display: flex;
    flex-shrink: 0;
}

.right__menu.open {
    position: relative;
    z-index: 20;
    padding: var(--padding-24);
    width: 292px;
    display: flex;
    flex-shrink: 0;
    overflow-y: auto;
    pointer-events: auto;
}

.right__menu .btn {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.right__menu > .f.fdc.g12 {
    gap: var(--gap-6);
}

.right__menu > .f.fdc > .btn {
    height: 48px !important;
    min-height: 48px !important;
}

.right__menu .btn.btn--outline.router-link-exact-active {
    background-color: var(--accent-color);
    --button-text: var(--text-on-interactive);
    box-shadow: inset 0 0 0 1px var(--accent-color);
}

.right__menu .btn.btn--outline.router-link-exact-active:hover {
    background-color: var(--accent-color);
}

.mobile__btn__dot__logo,
.mobile-menu-toggle {
    display: none;
}

.app {
    width: 100%;
    height: 100%;
    flex: 1 1 auto;
    min-width: 0;
    min-height: 0;
    overflow: hidden;
}

.nav__mobile__head {
    display: none;
}

.log__in {
    width: calc(100vw / var(--ui-scale, 1)) !important;
    border-radius: var(--ui-radius) !important;
}

.app.guest__page,
.app__container__menu.guest__page {
    width: 100% !important;
    height: 100% !important;
    min-height: 100%;
}

.app__container__menu.guest__page {
    gap: 0;
}

.main.log__in {
    width: 100% !important;
    height: 100% !important;
    min-height: 100%;
}

#header__app {
    flex: 0 0 auto;
}

#except {
    display: none;
}

@media (max-width: 1440px) {
    body {
        padding: var(--padding-12);
    }

    .main {
        padding: var(--padding-12);
    }

    .form__container {
        gap: var(--gap-12);
    }

    .app__container__menu {
        gap: var(--gap-12);
    }

    .main.open__left {
        border-radius: var(--ui-radius) 0 var(--ui-radius) var(--ui-radius);
    }

    .main.open__both {
        border-radius: var(--ui-radius) !important;
    }

    .main.open {
        border-radius: 0 var(--ui-radius) var(--ui-radius) var(--ui-radius);
    }

    .app.register__page .main,
    .app.login__page .main {
        height: 100% !important;
    }

    .app.login__page {
        width: 100% !important;
        height: 100% !important;
    }

    .group {
        flex: 1 1 auto;
        min-height: 0;
    }
}

@media (max-width: 1240px) {
    .nav__links {
        display: none;
    }

    .nav__mobile {
        display: flex;
    }

    .main.open__left {
        border-radius: var(--ui-radius) 0 var(--ui-radius) var(--ui-radius);
    }

    .main.open__both {
        border-radius: var(--ui-radius) !important;
        opacity: 0.3;
        pointer-events: none;
    }

    .main.open {
        border-radius: 0 var(--ui-radius) var(--ui-radius) var(--ui-radius);
    }

    .app__container__menu.open__both {
        justify-content: space-between;
    }
}

@media (max-width: 768px) {
    .nav__mobile,
    .right__menu,
    .left__menu,
    .nav__mobile__head {
        display: none;
    }

    .main {
        gap: var(--gap-6);
        padding: var(--padding-6);
        border-radius: var(--ui-radius);
        margin: 6px;
        width: auto !important;
        flex: 1 1 auto;
        min-height: 0;
        max-height: 100%;
    }

    .mobile-menu-toggle {
        display: flex;
        position: fixed;
        top: 12px;
        right: 12px;
        width: 44px;
        height: 44px;
        min-height: 44px;
        padding: 0 !important;
        border-radius: 100%;
        background-color: var(--interactive-color);
        color: var(--white);
        box-shadow: 0 2px 8px 0 var(--black-mutted-4);
        z-index: 10000001;
    }

    .nav__mobile__head.menu__open {
        display: grid;
        overflow: hidden;
        position: fixed;
        inset: 6px;
        margin: 0;
        width: auto;
        height: auto;
        background-color: var(--surface-primary);
        padding: var(--padding-8);
        border-radius: var(--ui-radius) !important;
        z-index: 9000;
        align-items: stretch;
    }

    .nav__mobile__head__links {
        width: 100%;
        height: 100%;
        min-height: 0;
        max-height: 100%;
        overflow-y: auto;
        overflow-x: hidden;
        justify-content: flex-start !important;
        border-radius: 0;
        padding-bottom: 0;
        gap: 4px !important;
    }

    .nav__mobile__head__links > :first-child {
        margin-top: auto;
    }

    .mobile-menu-enter-active,
    .mobile-menu-leave-active {
        transition: opacity var(--motion-duration-standard) var(--motion-ease-standard);
    }

    .mobile-menu-enter-from,
    .mobile-menu-leave-to {
        opacity: 0;
    }

    .nav__mobile__head__links .nav__link.router-link-active {
        background-color: var(--main-color);
        color: var(--white);
        box-shadow: 0 4px 12px var(--black-solid-mutted-15);
    }

    .nav__mobile__head__links .nav__link {
        background-color: var(--surface-control);
        border-radius: var(--ui-radius);
        box-shadow: inset 0 0 0 1px var(--border-control);
        width: 100%;
        height: 40px;
        color: var(--blue__white);
        display: flex;
        gap: 8px;
        padding: 0 var(--padding-12);
        justify-content: space-between;
        text-transform: uppercase;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 0.02em;
        transition:
            background-color var(--app-transition-speed),
            box-shadow var(--app-transition-speed);
    }

    .nav__mobile__head__links .nav__link:hover {
        background-color: var(--surface-hover);
        box-shadow: inset 0 0 0 1px var(--interactive-color);
    }

    .nav__mobile__head__links .nav__link svg {
        width: 20px;
        height: 20px;
    }

    .nav__mobile__head__links .dropdown__button {
        height: 44px !important;
        min-height: 44px !important;
        padding: 0 var(--padding-12) !important;
        border-radius: var(--ui-radius) !important;
        font-size: 12px;
    }

    .nav__mobile__head__links .dropdown__menu {
        border-radius: var(--ui-radius) !important;
        padding: var(--padding-4) !important;
    }

    .nav__mobile__head__links .dropdown__menu__cont {
        padding: var(--padding-4);
        gap: 4px;
    }

    .nav__mobile__head__links .dropdown {
        width: 100%;
    }

    .nav__mobile__head__links {
        gap: 4px !important;
        padding-bottom: 0;
    }

    .mobile__btn__dot__logo {
        display: flex;
        margin-top: 0;
        position: relative;
        z-index: 10000000;
    }

    .mobile__btn__head {
        height: 54px;
        color: var(--blue__white);
        background-color: var(--surface-primary);
        font-size: 25px;
        padding: 0 var(--padding-24);
        border-radius: var(--ui-radius) var(--ui-radius) 0 0;
        box-shadow: 0 -1px 0 0 var(--blue__white) inset;
        transition: padding var(--app-transition-speed);
    }

    .mobile__btn__head .logo {
        flex: 1 1 auto;
        min-width: 0;
        max-width: 270px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .mobile__btn__head a {
        color: var(--blue__white);
        font-weight: 300;
    }

    .app {
        width: 100%;
        flex: 1 1 auto;
        min-height: 0;
    }

    .app.login__page .app__container__menu {
        align-items: center;
        justify-content: center;
        height: 100% !important;
        padding: var(--padding-6) 0;
    }

    #app #app__cont {
        flex-direction: column;
    }

    #header__app {
        display: none;
    }

    .group {
        flex: 1 1 auto;
        min-height: 0;
    }

    .dropdown__menu {
        padding: 0;
    }

    .dropdown__menu__cont {
        padding: var(--padding-6);
        transition: all var(--app-transition-speed);
    }

    .dropdown__open .dropdown__button > svg:nth-last-child(1),
    .dropdown__open .dropdown__button > :last-child > svg:nth-last-child(1) {
        transform: none;
    }

    .dropdown__open .dropdown__button {
        box-shadow: none;
    }

    .dropdown__button > svg:nth-last-child(1),
    .dropdown__button > :last-child > svg:nth-last-child(1) {
        transform: scale(1, -1);
    }

    .dropdown__button {
        padding: var(--padding-24);
        font-size: 17px;
    }
}

@media (max-width: 420px) {
    .mobile__btn__head {
        width: auto;
        margin-inline: 6px;
    }

    .main {
        border-radius: 0 0 var(--ui-radius) var(--ui-radius);
    }
}

.child-selector-right {
    margin-top: 15px;
    padding-top: var(--padding-12);
}

.child-selector-title {
    font-size: 13px;
    color: var(--text-secondary);
    font-weight: 600;
    text-transform: uppercase;
    margin-bottom: 5px;
}

.avatar-mini {
    width: 28px;
    height: 28px;
    border-radius: 100%;
    object-fit: cover;
}

.check-dot {
    width: 8px;
    height: 8px;
    background-color: var(--red);
    border-radius: 100%;
    box-shadow: 0 0 8px var(--red);
}

.child-selector-btn {
    box-shadow: 0 0 0 1px var(--transparent) inset;
}

.child-selector-btn--active {
    box-shadow: inset 0 0 0 1px var(--accent-color) !important;
    background-color: var(--accent-color) !important;
    color: var(--text-on-interactive) !important;
    --button-text: var(--text-on-interactive);
}

.header-right-section {
    display: flex;
    align-items: center;
    gap: var(--gap-12);
    flex: 0 1 auto;
    min-width: 0;
}

.nav__right__box .avatar__circle,
.dropdown__button .avatar__circle {
    width: 33px;
    height: 33px;
    flex: 0 0 33px;
    overflow: hidden;
    border-radius: 100%;
    object-fit: cover;
}

.nav__left__box--notifications {
    justify-content: space-between;
    padding: 0 var(--padding-12) 0 var(--padding-24);
}

.nav__left__box--notifications .pointer,
.nav-left-brand {
    display: flex !important;
}

.nav-left-brand {
    min-width: 0;
    flex: 0 1 auto;
}

.nav-left-brand .logo {
    display: block;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.nav-left-brand > svg {
    flex-shrink: 0;
}

.nav__right__box > div.pointer {
    display: flex;
    flex-shrink: 0;
}

.notifications-container {
    position: relative;
    display: inline-flex;
    align-items: center;
}

.notifications-container--left {
    flex-shrink: 0;
}

.notifications-bell {
    background: var(--transparent);
    outline: none;
    padding: var(--padding-6);
    color: var(--interactive-color);
    border-radius: var(--ui-radius);
    display: flex;
    align-items: center;
    justify-content: center;
}

.notifications-bell:hover {
    background: var(--white-mutted-1);
}

.notifications-badge {
    position: absolute;
    top: 2px;
    right: 2px;
    background: linear-gradient(135deg, var(--status-gradient-start), var(--status-gradient-end));
    color: var(--white);
    font-size: 10px;
    font-weight: 700;
    min-width: 16px;
    height: 16px;
    padding: 0 var(--padding-6);
    border-radius: 100%;
    box-shadow: 0 4px 8px var(--status-gradient-shadow);
    display: flex;
    align-items: center;
    justify-content: center;
}

.nav-user-name {
    line-height: 1.1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.nav-user-name > span,
.nav-user-name > small {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.nav-user-name small {
    color: currentColor;
    font-size: 12px;
    font-weight: 500;
    opacity: 0.72;
}

@media (max-height: 590px) {
    .app.open {
        width: 100% !important;
    }

    .main.open {
        transition: none !important;
    }

    .main.open__mob__menu {
        border-radius: 0 var(--ui-radius) var(--ui-radius) var(--ui-radius);
    }

    .nav__mobile {
        display: none !important;
    }

    .nav__right__box.open__mob__menu {
        display: none;
    }

    .nav__mobile__head.menu__open {
        display: grid !important;
        overflow: hidden;
        position: fixed;
        inset: 6px;
        margin: 0;
        width: auto;
        height: auto;
        background-color: var(--surface-primary);
        box-shadow: 0 -1px 0 0 var(--main-color);
        padding: var(--padding-8);
        border-radius: var(--ui-radius) !important;
        z-index: 9000;
        align-items: stretch;
    }

    .nav__mobile__head__links {
        height: 100%;
        min-height: 0;
        max-height: 100%;
        width: 100%;
        overflow-y: auto;
        overflow-x: hidden;
        display: flex;
        flex-direction: column;
        justify-content: flex-start !important;
        border-radius: 0;
        padding-bottom: 0;
        gap: 4px !important;
    }

    .nav__mobile__head__links > :first-child {
        margin-top: auto;
    }

    .nav__mobile__head__links .nav__link.router-link-active {
        background-color: var(--main-color);
        color: var(--white);
        box-shadow: 0 4px 12px var(--black-solid-mutted-15);
    }

    .nav__mobile__head__links .nav__link.router-link-active path {
        stroke: var(--white);
    }

    .nav__mobile__head__links .nav__link {
        background-color: var(--surface-control);
        border-radius: var(--ui-radius);
        box-shadow: inset 0 0 0 1px var(--border-control);
        width: 100%;
        height: 40px;
        color: var(--blue__white);
        display: flex;
        gap: 8px;
        padding: 0 var(--padding-12);
        justify-content: space-between;
        text-transform: uppercase;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 0.02em;
        transition:
            background-color var(--app-transition-speed),
            box-shadow var(--app-transition-speed);
    }

    .nav__mobile__head__links .nav__link:hover {
        background-color: var(--surface-hover);
        box-shadow: inset 0 0 0 1px var(--interactive-color);
    }

    .nav__mobile__head__links .nav__link svg {
        width: 20px;
        height: 20px;
    }

    .nav__mobile__head__links .dropdown__button {
        height: 44px !important;
        min-height: 44px !important;
        padding: 0 var(--padding-12) !important;
        border-radius: var(--ui-radius) !important;
        font-size: 12px;
    }

    .nav__mobile__head__links .dropdown__menu {
        border-radius: var(--ui-radius) !important;
        padding: var(--padding-4) !important;
    }

    .nav__mobile__head__links .dropdown__menu__cont {
        padding: var(--padding-4);
        gap: 4px;
    }

    .nav__mobile__head__links .dropdown {
        width: 100%;
    }

    .nav__mobile__head__links {
        gap: 4px !important;
        padding-bottom: 0;
    }

    .nav__mobile__head__links .nav__link path {
        stroke: var(--blue__white);
    }
}

.nav__mobile__head__links > .dropdown:last-child .dropdown__button {
    width: calc(100% - 48px) !important;
    margin-left: 48px;
}
</style>
