<script setup>
import { onMounted, computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useThemeStore } from '@/app/stores/themeStore.js'
import { THEME_OPTIONS } from '@/app/theme/palette.js'
import SettingsRow from '@/features/settings/components/SettingsRow.vue'
import ThemePickerOverlay from '@/features/settings/components/ThemePickerOverlay.vue'
import TransitionSpeedPickerOverlay from '@/features/settings/components/TransitionSpeedPickerOverlay.vue'
import NotificationDurationPickerOverlay from '@/features/notifications/components/NotificationDurationPickerOverlay.vue'
import NotificationSettingsPanel from '@/features/settings/components/NotificationSettingsPanel.vue'
import TwoFactorSettingsPanel from '@/features/settings/components/TwoFactorSettingsPanel.vue'
import { useUserStore } from '@/features/student/stores/userStore.js'
import PrivacySettingsPanel from '@/features/privacy/components/PrivacySettingsPanel.vue'
import { usePrivacySettingsStore } from '@/features/privacy/stores/privacySettingsStore.js'
import { useWindowSize } from '@/shared/lib/composables/useWindowSize.js'

const route = useRoute()
const router = useRouter()
const themeStore = useThemeStore()
const modalStore = useModalStore()
const userStore = useUserStore()
const privacySettingsStore = usePrivacySettingsStore()
const { width } = useWindowSize()
const isDesktop = computed(() => width.value > 768)

const isStudent = computed(() => userStore.user?.role === 'Ученик')

const isHeadersControls = computed(() => modalStore.resolvedHeadersControls)
const isFullscreen = computed(() => modalStore.isFullScreen)

const isDatepickerToggle = computed(() => modalStore.isDatepickerToggle)
const transitionSpeed = computed(() => modalStore.transitionSpeed)
const isCustomCursorEnabled = computed(() => modalStore.isCustomCursorEnabled)
const isBackVideo = computed(() => modalStore.isBackVideo)
const notificationDuration = computed(() => modalStore.notificationDuration)

const activeCategoryPage = computed({
    get: () => {
        if (route.query.tab) return route.query.tab
        if (isDesktop.value) return 'basic'
        return null
    },
    set: (val) => {
        const query = { ...route.query }
        if (val) {
            query.tab = val
        } else {
            delete query.tab
        }
        delete query.sub
        router.push({ name: 'settings', query })
    }
})

const activeCategoryTitle = computed(() => {
    const found = categories.value.find((c) => c.key === activeCategoryPage.value)
    return found ? found.label : 'Настройки'
})
const activeMobileSubPage = computed({
    get: () => route.query.sub || null,
    set: (val) => {
        const query = { ...route.query }
        if (val) {
            query.sub = val
        } else {
            delete query.sub
        }
        router.push({ name: 'settings', query })
    }
})
const isTransitioning = ref(false)

const canGoBackInSettings = () => {
    if (typeof window === 'undefined') return false
    const back = window.history.state?.back
    return typeof back === 'string' && back.startsWith('/settings')
}

const closeQueryKey = (key, alsoSub = false) => {
    if (route.query[key] && canGoBackInSettings()) {
        router.back()
        return
    }
    const query = { ...route.query }
    delete query[key]
    if (alsoSub) delete query.sub
    router.replace({ name: 'settings', query })
}

const navigateCategory = (page) => {
    if (isTransitioning.value) return
    if (page === activeCategoryPage.value) return
    isTransitioning.value = true
    if (!page) {
        closeQueryKey('tab', true)
    } else {
        const query = { ...route.query, tab: page }
        delete query.sub
        router.push({ name: 'settings', query })
    }
    setTimeout(() => {
        isTransitioning.value = false
    }, 350)
}

const closeSubPage = () => {
    if (isTransitioning.value) return
    isTransitioning.value = true
    closeQueryKey('sub')
    setTimeout(() => {
        isTransitioning.value = false
    }, 350)
}

const navigateSubPage = (page) => {
    if (isTransitioning.value) return
    if (!page) {
        closeSubPage()
        return
    }
    if (page === activeMobileSubPage.value) return
    isTransitioning.value = true
    router.push({ name: 'settings', query: { ...route.query, sub: page } })
    setTimeout(() => {
        isTransitioning.value = false
    }, 350)
}

const chooseTheme = (themeName) => {
    changeTheme(themeName)
}

const chooseTransitionSpeed = (speed) => {
    if (isTransitioning.value) return
    isTransitioning.value = true
    setTransitionSpeed(speed)
    closeQueryKey('sub')
    setTimeout(() => {
        isTransitioning.value = false
    }, 350)
}

const chooseNotificationDuration = (duration) => {
    if (isTransitioning.value) return
    isTransitioning.value = true
    modalStore.setNotificationDuration(duration)
    closeQueryKey('sub')
    setTimeout(() => {
        isTransitioning.value = false
    }, 350)
}

const currentThemeLabel = computed(() => {
    return THEME_OPTIONS.find((option) => option.value === themeStore.currentTheme)?.label || ''
})

const currentTransitionSpeedLabel = computed(() => {
    switch (transitionSpeed.value) {
        case 'disabled':
            return 'Отключить'
        case 'fast':
            return 'Быстрые'
        case 'normal':
            return 'Обычные'
        case 'slow':
            return 'Медленные'
        default:
            return 'Обычные'
    }
})

const setTransitionSpeed = (speed) => {
    modalStore.setTransitionSpeed(speed)
}

const toggleCursor = () => {
    modalStore.toggleSetting('isCustomCursorEnabled')
}

const toggleHeaders = () => {
    modalStore.toggleHeadersSetting()
}

const toggleBackVideo = () => {
    modalStore.toggleSetting('isBackVideo')
}

const sliderProgress = (value, min, max) => {
    const numeric = Number(value)
    if (!Number.isFinite(numeric)) return '0%'
    const normalized = Math.max(0, Math.min(1, (numeric - min) / (max - min)))
    return `${normalized * 100}%`
}

const commitBackgroundSettings = () => {
    modalStore.saveStateToLocalStorage()
    modalStore.syncWithDatabase()
}

const itemsPerPageInput = computed({
    get: () => modalStore.itemsPerPage || 100,
    set: (val) => {
        let numericVal = parseInt(val, 10)
        if (isNaN(numericVal) || numericVal < 5) {
            numericVal = 5
        } else if (numericVal > 500) {
            numericVal = 500
        }
        modalStore.itemsPerPage = numericVal
        modalStore.saveStateToLocalStorage()
        modalStore.syncWithDatabase()
    }
})

const itemsPerPageStep = computed(() => {
    const value = Number(itemsPerPageInput.value)
    if (!Number.isFinite(value) || value < 100) return 25
    if (value < 300) return 50
    return 100
})

const toggleDatepicker = () => {
    modalStore.toggleSetting('isDatepickerToggle')
}

const changeTheme = (themeName) => {
    themeStore.setTheme(themeName)
    return modalStore.syncWithDatabase()
}

import CustomColorPickerModal from '@/features/settings/components/CustomColorPickerModal.vue'

const normalizeColorHex = (raw, fallback = '#2260ff') => {
    if (typeof raw !== 'string') return fallback
    const value = raw.trim()
    const hexMatch = value.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i)
    if (hexMatch) {
        const hex = hexMatch[1]
        if (hex.length === 3) {
            return '#' + [...hex].map((char) => char.repeat(2)).join('')
        }
        return '#' + hex
    }
    const rgbMatch = value.match(/rgba?\(([^)]+)\)/i)
    if (rgbMatch) {
        const channels = rgbMatch[1].split(',').map((channel) => Number.parseFloat(channel.trim()))
        if (
            channels.length >= 3 &&
            channels.slice(0, 3).every((channel) => Number.isFinite(channel))
        ) {
            const toHex = (channel) =>
                Math.round(Math.max(0, Math.min(255, channel)))
                    .toString(16)
                    .padStart(2, '0')
            return `#${toHex(channels[0])}${toHex(channels[1])}${toHex(channels[2])}`
        }
    }
    return fallback
}

const themeWaveColorHex = computed(() => {
    themeStore.currentTheme
    if (typeof window === 'undefined') return '#2260ff'
    const raw = window
        .getComputedStyle(document.documentElement)
        .getPropertyValue('--main-color')
    return normalizeColorHex(raw, '#2260ff')
})

const waveColorValue = computed(() =>
    modalStore.bgWaveColorType === 'custom'
        ? normalizeColorHex(modalStore.bgWaveCustomColor, themeWaveColorHex.value)
        : themeWaveColorHex.value
)

const isWaveColorCustom = computed(() => modalStore.bgWaveColorType === 'custom')

const openCustomColorPicker = () => {
    modalStore.openModal('Цвет волн', CustomColorPickerModal, {
        initialColor: waveColorValue.value,
        onSelect: (newColor) => {
            const normalized = String(newColor || '').trim()
            if (!normalized) return
            if (normalized.toLowerCase() === themeWaveColorHex.value.toLowerCase()) {
                modalStore.bgWaveColorType = 'theme'
            } else {
                modalStore.bgWaveCustomColor = normalized
                modalStore.bgWaveColorType = 'custom'
            }
            commitBackgroundSettings()
        }
    })
}

const resetTheme = () => {
    themeStore.resetTheme()
    modalStore.resetUiShapeSettings()
}

// Dynamic config data lists for UI unification
const categories = computed(() => {
    const list = [
        { key: 'basic', label: 'Основные настройки', icon: 'settings' },
        { key: 'bg', label: 'Интерактивного фон', icon: 'sun' }
    ]
    list.push({ key: 'notifications', label: 'Звук и уведомления', icon: 'bell' })
    if (!isStudent.value) {
        list.push({ key: 'security', label: 'Двухфакторная защита', icon: 'security' })
    }
    list.push({ key: 'privacy', label: 'Конфиденциальность', icon: 'security' })
    return list
})

const basicSettings = computed(() => [
    {
        type: 'picker',
        label: 'Тема оформления',
        value: currentThemeLabel.value,
        description: 'Выберите визуальный стиль интерфейса',
        action: () => navigateSubPage('theme')
    },
    {
        type: 'picker',
        label: 'Анимации и эффекты',
        value: currentTransitionSpeedLabel.value,
        description: 'Выберите скорость анимации интерфейса',
        action: () => navigateSubPage('animations')
    },
    {
        type: 'switch',
        label: 'Время в шапке',
        checked: !isHeadersControls.value,
        description: !isHeadersControls.value
            ? 'Скрыть верхнюю панель с датой и временем (Отображается)'
            : 'Отображать верхнюю панель с датой и временем (Скрыто)',
        action: toggleHeaders
    },
    {
        type: 'switch',
        label: 'Курсор KiberOne',
        checked: isCustomCursorEnabled.value,
        description: isCustomCursorEnabled.value
            ? 'Отключить красивый фирменный курсор (Включен)'
            : 'Включить красивый фирменный курсор (Отключен)',
        action: toggleCursor
    },
    {
        type: 'switch',
        label: 'Умный календарь',
        checked: !isDatepickerToggle.value,
        description: !isDatepickerToggle.value
            ? 'Скрыть плавающий календарь (Отображается)'
            : 'Отображать плавающий календарь(Скрыт)',
        action: toggleDatepicker
    },
    {
        type: 'number',
        label: 'Записей на страницу',
        value: itemsPerPageInput.value,
        description:
            'Количество элементов на странице в списках (ученики, группы, восстановительные)',
        min: 5,
        max: 500,
        step: itemsPerPageStep.value,
        updateValue: (val) => {
            itemsPerPageInput.value = val
        }
    },
    {
        type: 'slider',
        label: 'Скругления',
        description: 'Глобально меняет скругления элементов на сайте',
        compact: true,
        value: modalStore.uiRadius,
        min: 0,
        max: 24,
        step: 1,
        valueLabel: `${modalStore.uiRadius}px`,
        progress: sliderProgress(modalStore.uiRadius, 0, 24),
        isChanged: Number(modalStore.uiRadius) !== 12,
        updateValue: (val) => {
            modalStore.setUiRadius(val)
        },
        reset: () => {
            modalStore.setUiRadius(12)
        }
    },
    {
        type: 'number',
        label: 'Размер интерфейса, %',
        description: 'Глобально меняет шрифты, отступы и элементы на сайте',
        value: modalStore.uiScale,
        min: 75,
        max: 125,
        step: 5,
        isChanged: Number(modalStore.uiScale) !== 100,
        updateValue: (val) => {
            const numeric = Number(val)
            if (!Number.isFinite(numeric) || numeric < 75 || numeric > 125) return
            modalStore.setUiScale(numeric)
        },
        reset: () => {
            modalStore.setUiScale(100)
        }
    },
    {
        type: 'button',
        label: 'Сбросить конфигурацию',
        description: 'Восстановить настройки по умолчанию',
        buttonText: 'Сбросить',
        icon: 'refresh',
        action: resetTheme
    }
])

const WAVE_DEFAULT_INNER_LINES = 41
const WAVE_DEFAULT_OUTER_LINES = 16
const WAVE_DENSITY_OUTER_RATIO = WAVE_DEFAULT_OUTER_LINES / WAVE_DEFAULT_INNER_LINES

const applyWaveDensity = (val) => {
    const numeric = Number(val)
    const inner = Math.min(
        90,
        Math.max(8, Math.round(Number.isFinite(numeric) ? numeric : WAVE_DEFAULT_INNER_LINES))
    )
    const outer = Math.min(60, Math.max(4, Math.round(inner * WAVE_DENSITY_OUTER_RATIO)))
    modalStore.bgWaveInnerLines = inner
    modalStore.bgWaveOuterLines = outer
}

const bgSliders = computed(() => [
    {
        key: 'bgWaveSpeed',
        label: 'Скорость волн',
        min: 0.05,
        max: 0.8,
        step: 0.01,
        value: modalStore.bgWaveSpeed,
        valueLabel: `${Number(modalStore.bgWaveSpeed).toFixed(2)}x`,
        progress: sliderProgress(modalStore.bgWaveSpeed, 0.05, 0.8),
        isChanged: Math.abs(Number(modalStore.bgWaveSpeed) - 0.22) > 0.001,
        update: (val) => {
            modalStore.bgWaveSpeed = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgWaveSpeed = 0.22
            commitBackgroundSettings()
        }
    },
    {
        key: 'bgWaveDensity',
        label: 'Плотность волн',
        min: 8,
        max: 90,
        step: 1,
        value: modalStore.bgWaveInnerLines,
        valueLabel: `${modalStore.bgWaveInnerLines}`,
        progress: sliderProgress(modalStore.bgWaveInnerLines, 8, 90),
        isChanged:
            Number(modalStore.bgWaveInnerLines) !== WAVE_DEFAULT_INNER_LINES ||
            Number(modalStore.bgWaveOuterLines) !== WAVE_DEFAULT_OUTER_LINES,
        update: (val) => {
            applyWaveDensity(val)
            commitBackgroundSettings()
        },
        reset: () => {
            applyWaveDensity(WAVE_DEFAULT_INNER_LINES)
            commitBackgroundSettings()
        }
    },
    {
        key: 'bgWaveShape',
        label: 'Форма волн',
        min: 0,
        max: 0.8,
        step: 0.01,
        value: modalStore.bgWaveWarp,
        valueLabel: `${Number(modalStore.bgWaveWarp).toFixed(2)}`,
        progress: sliderProgress(modalStore.bgWaveWarp, 0, 0.8),
        isChanged: Math.abs(Number(modalStore.bgWaveWarp) - 0.26) > 0.001,
        update: (val) => {
            modalStore.bgWaveWarp = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgWaveWarp = 0.26
            commitBackgroundSettings()
        }
    },
    {
        key: 'bgWaveBrightness',
        label: 'Яркость фона',
        min: 0.2,
        max: 2,
        step: 0.05,
        value: modalStore.bgWaveBrightness,
        valueLabel: `${Number(modalStore.bgWaveBrightness).toFixed(2)}x`,
        progress: sliderProgress(modalStore.bgWaveBrightness, 0.2, 2),
        isChanged: Math.abs(Number(modalStore.bgWaveBrightness) - 1.0) > 0.001,
        update: (val) => {
            modalStore.bgWaveBrightness = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgWaveBrightness = 1.0
            commitBackgroundSettings()
        }
    }
])

const refractionSliders = computed(() => [
    {
        key: 'bgRefractionRadius',
        label: 'Размер круга преломления',
        min: 40,
        max: 420,
        step: 5,
        value: modalStore.bgRefractionRadius,
        valueLabel: `${modalStore.bgRefractionRadius}px`,
        progress: sliderProgress(modalStore.bgRefractionRadius, 40, 420),
        isChanged: Number(modalStore.bgRefractionRadius) !== 165,
        update: (val) => {
            modalStore.bgRefractionRadius = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgRefractionRadius = 165
            commitBackgroundSettings()
        }
    }
])

const bgButtons = computed(() => [
    {
        type: 'button',
        label: 'Сбросить конфигурацию',
        description: 'Восстановить настройки по умолчанию',
        buttonText: 'Сбросить',
        icon: 'refresh',
        action: () => modalStore.resetBackgroundSettings()
    }
])

onMounted(async () => {
    themeStore.applyTheme()
    await privacySettingsStore.load()
})
</script>

<template>
    <div
        class="main-settings-container h-100 f fdc g24"
        :class="[
            { height__on__time: isHeadersControls },
            { full__screen: isFullscreen },
            { 'right-menu-open': modalStore.isMenuOpenRight }
        ]"
    >
        <div
            class="settings-content-wrapper relative f-g-1 scrollbar"
            :class="{ 'scrollbar--hidden': modalStore.isMenuOpenRight }"
        >
            <div
                class="settings-split-view"
                :class="{ 'has-active-category': Boolean(activeCategoryPage) }"
            >
                <aside class="settings-master">
                    <div
                        class="settings-master-scroll scrollbar"
                        :class="{ 'scrollbar--hidden': modalStore.isMenuOpenRight }"
                    >
                        <AppTabs
                            :model-value="activeCategoryPage"
                            :items="categories"
                            class="mobile-settings-menu"
                            item-class="mobile-menu-item f faic fjcsb pointer u__s"
                            @update:model-value="navigateCategory"
                        >
                            <template #item="{ item }">
                                <div class="item-left f faic g12">
                                    <AppIcon :name="item.icon" />
                                    <span>{{ item.label }}</span>
                                </div>
                                <AppIcon name="arrow-down" class="chevron-right" />
                            </template>
                        </AppTabs>
                    </div>
                </aside>

                <main class="settings-detail">
                    <div class="overlay-header settings-detail-header f faic">
                        <AppButton
                            v-if="!isDesktop"
                            class="btn-back f faic g4 pointer u__s"
                            @click="navigateCategory(null)"
                        >
                            <AppIcon name="arrow-down" class="chevron-right rotated-left" />
                            <span>Назад</span>
                        </AppButton>
                        <span class="overlay-title u__s">{{ activeCategoryTitle }}</span>
                    </div>

                    <div class="settings-detail-body">
                        <Transition name="fade-tab" mode="out-in">
                            <div
                                :key="activeCategoryPage || 'empty'"
                                class="settings-tab-content scrollbar"
                                :class="{ 'scrollbar--hidden': modalStore.isMenuOpenRight }"
                            >
                                <div v-if="activeCategoryPage === 'basic'">
                                    <div class="overlay-section-title u__s">
                                        Внешний вид и поведение
                                    </div>
                                    <div class="overlay-list no-box-shadow">
                                        <SettingsRow
                                            v-for="(setting, idx) in basicSettings"
                                            :key="idx"
                                            :type="setting.type"
                                            :label="setting.label"
                                            :description="setting.description"
                                            :checked="setting.checked"
                                            :value="setting.value"
                                            :min="setting.min"
                                            :max="setting.max"
                                            :step="setting.step"
                                            :value-label="setting.valueLabel"
                                            :progress-style="
                                                setting.progress
                                                    ? { '--progress': setting.progress }
                                                    : undefined
                                            "
                                            :resettable="Boolean(setting.isChanged)"
                                            :compact="Boolean(setting.compact)"
                                            :options="setting.options"
                                            :button-text="setting.buttonText"
                                            :icon="setting.icon"
                                            @update:checked="setting.action"
                                            @update:value="setting.updateValue"
                                            @reset="setting.reset"
                                            @action="setting.action"
                                        />
                                    </div>
                                </div>

                                <div v-else-if="activeCategoryPage === 'bg'">
                                    <div class="overlay-section-title u__s">Интерактивный фон</div>
                                    <div class="overlay-list no-box-shadow">
                                        <SettingsRow
                                            type="switch"
                                            label="Анимированный видеофон"
                                            :description="
                                                isBackVideo
                                                    ? 'Отключить живой фон на страницах (Включен)'
                                                    : 'Включить живой фон на страницах (Отключен)'
                                            "
                                            :checked="isBackVideo"
                                            @update:checked="toggleBackVideo"
                                        />

                                        <SettingsRow
                                            v-for="slider in bgSliders"
                                            :key="slider.key"
                                            type="slider"
                                            :label="slider.label"
                                            :value="slider.value"
                                            :min="slider.min"
                                            :max="slider.max"
                                            :step="slider.step"
                                            :value-label="slider.valueLabel"
                                            :resettable="slider.isChanged"
                                            @reset="slider.reset"
                                            @update:value="slider.update"
                                            :progress-style="{ '--progress': slider.progress }"
                                        />

                                        <SettingsRow
                                            type="color"
                                            label="Цвет волн"
                                            description="По умолчанию совпадает с цветом темы"
                                            :value="waveColorValue"
                                            :resettable="isWaveColorCustom"
                                            @reset="
                                                () => {
                                                    modalStore.bgWaveColorType = 'theme'
                                                    commitBackgroundSettings()
                                                }
                                            "
                                            @action="openCustomColorPicker"
                                        />

                                        <SettingsRow
                                            type="switch"
                                            label="Круг преломления курсора"
                                            :description="
                                                modalStore.bgRefractionEnabled
                                                    ? 'Отключить мягкое преломление вокруг курсора'
                                                    : 'Включить мягкое преломление вокруг курсора'
                                            "
                                            :checked="modalStore.bgRefractionEnabled"
                                            @update:checked="
                                                modalStore.toggleSetting('bgRefractionEnabled')
                                            "
                                        />

                                        <div v-if="modalStore.bgRefractionEnabled">
                                            <SettingsRow
                                                v-for="slider in refractionSliders"
                                                :key="slider.key"
                                                type="slider"
                                                :label="slider.label"
                                                :value="slider.value"
                                                :min="slider.min"
                                                :max="slider.max"
                                                :step="slider.step"
                                                :value-label="slider.valueLabel"
                                                :resettable="slider.isChanged"
                                                @reset="slider.reset"
                                                @update:value="slider.update"
                                                :progress-style="{ '--progress': slider.progress }"
                                            />
                                        </div>

                                        <SettingsRow
                                            type="switch"
                                            label="Эффект тряски под басы"
                                            description="Деформировать и трясти фон в ритме низких частот"
                                            :checked="modalStore.bgVisBassShake"
                                            @update:checked="
                                                modalStore.toggleSetting('bgVisBassShake')
                                            "
                                        />

                                        <SettingsRow
                                            v-for="(setting, idx) in bgButtons"
                                            :key="`bg-btn-${idx}`"
                                            :type="setting.type"
                                            :label="setting.label"
                                            :description="setting.description"
                                            :button-text="setting.buttonText"
                                            :icon="setting.icon"
                                            @action="setting.action"
                                        />
                                    </div>
                                </div>

                                <div v-else-if="activeCategoryPage === 'privacy'" class="scrollbar">
                                    <div class="overlay-section-title u__s">
                                        Общение и видимость
                                    </div>
                                    <PrivacySettingsPanel />
                                </div>

                                <div v-else-if="activeCategoryPage === 'notifications'">
                                    <div class="overlay-section-title u__s">
                                        Звуки, вибрация и уведомления
                                    </div>
                                    <NotificationSettingsPanel
                                        @pick-duration="navigateSubPage('notificationDuration')"
                                    />
                                </div>

                                <div v-else-if="!isStudent && activeCategoryPage === 'security'">
                                    <div class="overlay-section-title u__s">
                                        Безопасность аккаунта
                                    </div>
                                    <TwoFactorSettingsPanel />
                                </div>
                            </div>
                        </Transition>
                    </div>

                    <Transition name="slide-in-overlay">
                        <ThemePickerOverlay
                            v-if="activeMobileSubPage === 'theme'"
                            :current-theme="themeStore.currentTheme"
                            @select="chooseTheme"
                            @close="navigateSubPage(null)"
                        />
                    </Transition>

                    <Transition name="slide-in-overlay">
                        <TransitionSpeedPickerOverlay
                            v-if="activeMobileSubPage === 'animations'"
                            :current-speed="transitionSpeed"
                            @select="chooseTransitionSpeed"
                            @close="navigateSubPage(null)"
                        />
                    </Transition>

                    <Transition name="slide-in-overlay">
                        <NotificationDurationPickerOverlay
                            v-if="activeMobileSubPage === 'notificationDuration'"
                            :current-duration="notificationDuration"
                            @select="chooseNotificationDuration"
                            @close="navigateSubPage(null)"
                        />
                    </Transition>
                </main>
            </div>
        </div>
    </div>
</template>
<style>
.main-settings-container {
    color: var(--text-primary);
    max-height: 100%;
    min-height: 0;
}

.settings-content-wrapper {
    min-height: 0;
    overflow: hidden;
}

.settings-row {
    min-height: 52px !important;
    padding: var(--padding-6) var(--padding-14) !important;
    border-radius: var(--ui-radius) !important;
    background-color: var(--surface-primary) !important;
    box-shadow: var(--shadow-outline-surface) !important;
    overflow: hidden;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard);
}

.settings-row:hover {
    background-color: var(--main-color-mutted-1) !important;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-4) !important;
}

.settings-info {
    max-width: 100% !important;
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.settings-label {
    font-size: var(--font-size-13);
    font-weight: 600;
    line-height: 1.25;
    color: var(--blue__white);
}

.settings-description {
    font-size: var(--font-size-11);
    line-height: 1.3;
    margin-top: 0;
    color: var(--blue__white-mutted-7);
    opacity: 1;
}

.custom-duration-input {
    margin-top: 0;
    padding: var(--padding-12) var(--padding-24);
    width: 100%;
}

.custom-duration-input .input__label {
    width: 100%;
    max-width: 100%;
    font-size: var(--font-size-14);
    color: var(--blue__white);
}

.custom-duration-input .input {
    width: 100%;
    box-shadow: 0 0 0 2px var(--main-color-site) inset;
    padding: var(--padding-12);
    font-size: var(--font-size-16);
}

.custom-duration-input .settings-description {
    margin: 0;
}

.settings-slider-input {
    width: 100%;
    -webkit-appearance: none;
    appearance: none;
    height: 8px;
    border-radius: var(--ui-radius);
    outline: none;
    background: linear-gradient(
        to right,
        var(--main-color-site) 0%,
        var(--main-color-site) var(--progress, 0%),
        var(--main-color-mutted-2) var(--progress, 0%),
        var(--main-color-mutted-2) 100%
    );
    cursor: pointer;
    box-shadow: none;
}

.settings-slider-input:focus-visible {
    outline: 2px solid var(--main-color-site);
    outline-offset: 4px;
}

.settings-slider-input::-webkit-slider-thumb {
    cursor: pointer;
    -webkit-appearance: none;
    appearance: none;
    width: 12px;
    height: 12px;
    border-radius: 100%;
    background: var(--surface-raised);
    transition:
        width var(--motion-duration-quick) var(--motion-ease-back-out),
        height var(--motion-duration-quick) var(--motion-ease-back-out);
    box-shadow: inset 0 0 0 2px var(--main-color-site);
}

.settings-slider-input::-moz-range-thumb {
    cursor: pointer;
    width: 12px;
    height: 12px;
    border-radius: 100%;
    background: var(--surface-raised);
    transition:
        width var(--motion-duration-quick) var(--motion-ease-back-out),
        height var(--motion-duration-quick) var(--motion-ease-back-out);
    box-shadow: inset 0 0 0 2px var(--main-color-site);
}

.settings-slider-input:active::-webkit-slider-thumb {
    width: 20px;
    height: 20px;
}

.settings-slider-input:active::-moz-range-thumb {
    width: 20px;
    height: 20px;
}

.settings-split-view {
    display: flex;
    gap: var(--gap-12);
    width: 100%;
    height: 100%;
    min-height: 0;
    position: relative;
}

.main-settings-container.right-menu-open .settings-detail {
    display: none !important;
}

.main-settings-container.right-menu-open .settings-master {
    width: 100% !important;
    flex: 1 1 auto;
}

.settings-master {
    width: 300px;
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    min-height: 0;
    height: 100%;
}

.settings-master-scroll {
    flex: 1;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
}

.settings-detail {
    flex: 1;
    min-width: 0;
    height: 100%;
    display: flex;
    flex-direction: column;
    background-color: var(--surface-primary);
    border-radius: var(--ui-radius);
    box-shadow: none;
    overflow: hidden;
    position: relative;
}

.settings-detail-header {
    height: 48px;
    padding: 0 var(--padding-16);
    background-color: var(--surface-primary);
    border-radius: var(--ui-radius) var(--ui-radius) 0 0;
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    overflow: hidden;
}

.settings-detail-body {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
    position: relative;
}

.settings-tab-content {
    flex: 1;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 10px;
    border-radius: 0 0 var(--ui-radius) var(--ui-radius);
}

@media (min-width: 769px) {
    .settings-detail-header {
        display: none !important;
    }

    .settings-detail-header .btn-back {
        display: none !important;
    }

    .overlay-section-title {
        display: none !important;
    }
}

.mobile-settings-menu {
    display: flex !important;
    flex-direction: column !important;
    gap: 8px !important;
    width: 100%;
}

.mobile-menu-item {
    display: flex !important;
    align-items: center !important;
    width: 100%;
    min-height: 52px !important;
    gap: 10px;
    background-color: var(--surface-primary) !important;
    border-radius: var(--ui-radius) !important;
    padding: var(--padding-10) var(--padding-14) !important;
    overflow: hidden;
    cursor: pointer !important;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        opacity var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--app-transition-speed) var(--motion-ease-standard) !important;
    color: var(--blue__white) !important;
    font-size: var(--font-size-13) !important;
    font-weight: 600 !important;
    line-height: 1.2 !important;
    letter-spacing: 0 !important;
    text-transform: none !important;
    justify-content: space-between !important;
}

.mobile-menu-item:hover {
    background-color: var(--main-color-mutted-1) !important;
}

.mobile-menu-item.active {
    background-color: var(--main-color-mutted-1) !important;
    box-shadow: inset 0 0 0 2px var(--interactive-color) !important;
    color: var(--interactive-color) !important;
}

.mobile-menu-item.active .chevron-right {
    opacity: 1;
    color: var(--interactive-color);
}

.mobile-menu-item .item-left {
    display: flex;
    align-items: center;
    gap: 10px !important;
    min-width: 0;
}

.mobile-menu-item .item-left span {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.mobile-menu-item .item-left svg,
.mobile-menu-item > svg {
    width: 18px;
    height: 18px;
    flex: 0 0 18px;
}

.mobile-only-picker-link {
    display: flex !important;
    background-color: var(--surface-primary);
    padding: var(--padding-3) var(--padding-8);
    border-radius: var(--ui-radius);
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        opacity var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--app-transition-speed) var(--motion-ease-standard);
}

.mobile-only-picker-link:hover {
    background-color: var(--main-color-mutted-1);
}

.mobile-only-picker-link .current-value {
    font-size: var(--font-size-12);
    font-weight: 600;
    color: var(--blue__white);
}

.chevron-right {
    transform: rotate(-90deg);
    width: 18px;
    height: 18px;
    flex: 0 0 18px;
    opacity: 0.7;
    color: var(--blue__white);
    transition: transform var(--app-transition-speed) var(--motion-ease-standard);
}

.chevron-right.rotated-left {
    transform: rotate(90deg);
}

.mobile-settings-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    display: flex;
    flex-direction: column;
    background-color: var(--surface-primary);
    z-index: 1000;
    border-radius: var(--ui-radius);
    overflow: hidden;
}

.mobile-settings-overlay.choice-picker-overlay {
    z-index: 1010;
}

.settings-detail .mobile-settings-overlay.choice-picker-overlay {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 20;
    border-radius: var(--ui-radius);
    background-color: var(--surface-primary);
}

.mobile-settings-overlay .overlay-header {
    position: relative;
    height: 48px;
    padding: 0 var(--padding-12);
    background-color: var(--surface-primary);
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
    justify-content: center;
}

.btn-back {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    background: var(--transparent);
    outline: none;
    color: var(--blue__white);
    font-size: var(--font-size-13);
    font-weight: 600;
    gap: 4px;
}

.overlay-title {
    font-size: var(--font-size-15);
    font-weight: 700;
    color: var(--blue__white);
    text-align: center;
    flex: 1;
}

.overlay-content {
    flex: 1;
    overflow-y: auto;
    padding: var(--padding-12) var(--padding-10) var(--padding-24);
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.overlay-section-title {
    font-size: var(--font-size-10);
    text-transform: uppercase;
    letter-spacing: 0.6px;
    color: var(--blue__white-mutted-6);
    opacity: 1;
    font-weight: 700;
    padding-left: var(--padding-6);
}

.overlay-list {
    background-color: var(--surface-primary);
    border-radius: var(--ui-radius);
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.overlay-list.no-box-shadow {
    box-shadow: none !important;
    background-color: var(--transparent) !important;
    gap: 6px;
    border-radius: 0;
    overflow: visible;
}

.overlay-item {
    padding: var(--padding-10) var(--padding-14);
    cursor: pointer;
    transition: background-color var(--app-transition-speed) var(--motion-ease-standard);
    box-shadow: inset 0 -1px 0 var(--divider-color);
    color: var(--blue__white);
    font-size: var(--font-size-13);
    font-weight: 500;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.overlay-item:last-child {
    box-shadow: none;
}

.overlay-item:hover,
.overlay-item.active {
    background-color: var(--main-color-mutted-1);
}

.overlay-item.active {
    color: var(--interactive-color);
    font-weight: 700;
}

.check-icon {
    color: var(--interactive-color) !important;
    width: 24px;
    height: 24px;
    flex-shrink: 0;
}

.custom-duration-apply-btn {
    margin-top: 8px;
}

.custom-duration-hint {
    display: block;
    margin-top: 4px;
}

@media (max-width: 1040px) {
    .main-settings-container {
        overflow-y: visible !important;
    }
}

@media (max-width: 768px) {
    .main-settings-container {
        position: relative !important;
        overflow: hidden !important;
        height: 100% !important;
        max-height: 100% !important;
        min-height: 0;
        display: flex !important;
        flex-direction: column !important;
    }

    .settings-content-wrapper {
        position: relative !important;
        overflow: hidden !important;
        height: 100% !important;
        display: flex !important;
        flex-direction: column !important;
        flex: 1 !important;
    }

    .settings-detail-header {
        padding: 0 var(--padding-12);
    }

    .mobile-settings-menu {
        padding: var(--padding-4) 0 !important;
    }

    .mobile-only-picker-link {
        cursor: pointer;
        align-items: center;
        gap: var(--gap-6);
        padding: var(--padding-6) var(--padding-12);
    }

    .settings-row {
        padding: var(--padding-6) var(--padding-12) !important;
        cursor: pointer;
    }

    .settings-label {
        font-size: 12.5px !important;
    }

    .settings-description {
        font-size: 10.5px !important;
    }

    .settings-split-view {
        position: relative !important;
        width: 100% !important;
        height: 100% !important;
        overflow: hidden !important;
    }

    .settings-master {
        width: 100% !important;
        height: 100% !important;
        transition:
            transform var(--app-transition-speed) var(--motion-ease-standard),
            opacity var(--app-transition-speed) var(--motion-ease-standard) !important;
        transform: translate3d(0, 0, 0) !important;
        opacity: 1 !important;
        pointer-events: auto !important;
    }

    .settings-split-view.has-active-category .settings-master {
        transform: translate3d(-25%, 0, 0) !important;
        opacity: 0.4 !important;
        pointer-events: none !important;
    }

    .settings-detail {
        position: absolute !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 100% !important;
        height: 100% !important;
        z-index: 10 !important;
        transition:
            transform var(--app-transition-speed) var(--motion-ease-standard),
            opacity var(--app-transition-speed) var(--motion-ease-standard) !important;
        transform: translate3d(100%, 0, 0) !important;
        opacity: 0 !important;
        pointer-events: none !important;
    }

    .settings-split-view.has-active-category .settings-detail {
        transform: translate3d(0, 0, 0) !important;
        opacity: 1 !important;
        pointer-events: auto !important;
    }

    .mobile-settings-overlay.choice-picker-overlay {
        width: 100% !important;
        height: 100% !important;
    }

    .settings-tab-content {
        padding: var(--padding-10) var(--padding-6) var(--padding-24) !important;
    }

    .overlay-content {
        padding: var(--padding-10) var(--padding-4) var(--padding-24) !important;
        gap: 8px !important;
    }

    .overlay-section-title {
        padding-left: var(--padding-4) !important;
    }

    .overlay-item {
        padding: var(--padding-10) var(--padding-12) !important;
        font-size: 12.5px !important;
    }

    .check-icon {
        width: 18px;
        height: 18px;
    }

    .btn-back span {
        text-transform: none !important;
    }

    .radio-group-container {
        flex-direction: column !important;
        gap: var(--gap-12) !important;
    }
}
</style>
