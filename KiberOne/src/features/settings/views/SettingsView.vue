<script setup>
import OverlayHeader from '@/shared/ui/navigation/controls/OverlayHeader.vue'
import { isStudentAccount } from '@/shared/lib/roleLabels.js'
import { onMounted, onBeforeUnmount, computed, ref, watch } from 'vue'
import { getAppTransitionDuration } from '@/shared/lib/motion.js'
import { useRoute, useRouter } from 'vue-router'
import {
    DEFAULT_BASS_INTENSITY,
    normalizeBassIntensity,
    useUiPreferencesStore
} from '@/shared/stores/interface/uiPreferencesStore.js'
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useThemeStore } from '@/shared/stores/themeStore.js'
import { DEFAULT_ACCENT, THEME_OPTIONS } from '@/shared/theme/palette.js'
import SettingsRow from '@/shared/ui/forms/fields/SettingsRow.vue'
import ThemePickerOverlay from '@/features/settings/components/ThemePickerOverlay.vue'
import TransitionSpeedPickerOverlay from '@/features/settings/components/TransitionSpeedPickerOverlay.vue'
import { NotificationDurationPickerOverlay } from '@/features/notifications/public/durationPicker.js'
import NotificationSettingsPanel from '@/features/settings/components/NotificationSettingsPanel.vue'
import TwoFactorSettingsPanel from '@/features/settings/components/TwoFactorSettingsPanel.vue'
import { useUserStore } from '@/features/student/public/user.js'
import {
    PrivacySettingsPanel,
    usePrivacySettingsStore
} from '@/features/privacy/public/settings.js'
import { useContainerWidth } from '@/shared/lib/composables/useContainerWidth.js'
import {
    getSettingsSliderProgress,
    normalizeSettingsColorHex
} from '@/features/settings/lib/settingsUtils.js'

const route = useRoute()
const router = useRouter()
const themeStore = useThemeStore()
const modalStore = useModalStore()
const preferences = useUiPreferencesStore()
const userStore = useUserStore()
const privacySettingsStore = usePrivacySettingsStore()
const { container, width } = useContainerWidth()
const isDesktop = computed(() => width.value > 768)
const isStudent = computed(() => isStudentAccount(userStore.user))

const isHeadersControls = computed(() => preferences.resolvedHeadersControls)
const isFullscreen = computed(() => modalStore.isFullScreen)

const isDatepickerToggle = computed(() => preferences.isDatepickerToggle)
const transitionSpeed = computed(() => preferences.transitionSpeed)
const isCustomCursorEnabled = computed(() => preferences.isCustomCursorEnabled)
const isBackVideo = computed(() => preferences.isBackVideo)
const notificationDuration = computed(() => preferences.notificationDuration)

// Сохраняем открытые настройки при сужении области, пока пользователь сам не вернётся к списку.
const defaultCategory = ref(null)
watch(isDesktop, (wide) => {
    if (wide) defaultCategory.value = 'basic'
}, { immediate: true })
const activeCategoryPage = computed(() => route.query.tab || defaultCategory.value)

const activeCategoryTitle = computed(() => {
    const found = categories.value.find((c) => c.key === activeCategoryPage.value)
    return found ? found.label : 'Настройки'
})
const activeMobileSubPage = computed(() => route.query.sub || null)
const isTransitioning = ref(false)
let navigationTimer = null

const finishNavigation = (multiplier = 2 / 3) => {
    clearTimeout(navigationTimer)
    navigationTimer = setTimeout(() => {
        isTransitioning.value = false
    }, getAppTransitionDuration(multiplier))
}
onBeforeUnmount(() => clearTimeout(navigationTimer))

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
    if (page === activeCategoryPage.value && !activeMobileSubPage.value) return
    isTransitioning.value = true
    if (!page) {
        if (!isDesktop.value) defaultCategory.value = null
        closeQueryKey('tab', true)
    } else if (page === activeCategoryPage.value) {
        const back = window.history.state?.back
        const previous = back && router.resolve(back)
        if (
            previous?.name === 'settings' &&
            (previous.query.tab || defaultCategory.value) === page &&
            !previous.query.sub
        ) {
            router.back()
        } else {
            const query = { ...route.query, tab: page }
            delete query.sub
            router.replace({ name: 'settings', query })
        }
    } else {
        const query = { ...route.query, tab: page }
        delete query.sub
        router.push({ name: 'settings', query })
    }
    finishNavigation(4 / 3)
}

const closeSubPage = () => {
    if (isTransitioning.value) return
    isTransitioning.value = true
    closeQueryKey('sub')
    finishNavigation()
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
    finishNavigation()
}

const chooseTheme = (themeName) => {
    changeTheme(themeName)
}

const chooseTransitionSpeed = (speed) => {
    if (isTransitioning.value) return
    isTransitioning.value = true
    setTransitionSpeed(speed)
    closeQueryKey('sub')
    finishNavigation()
}

const chooseNotificationDuration = (duration) => {
    if (isTransitioning.value) return
    isTransitioning.value = true
    preferences.setNotificationDuration(duration)
    closeQueryKey('sub')
    finishNavigation()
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
    preferences.setTransitionSpeed(speed)
}

const toggleCursor = () => {
    preferences.toggleSetting('isCustomCursorEnabled')
}

const toggleHeaders = () => {
    preferences.toggleHeadersSetting()
}

const toggleBackVideo = () => {
    preferences.toggleSetting('isBackVideo')
}

const sliderProgress = (value, min, max) => `${getSettingsSliderProgress(value, min, max)}%`

let backgroundSaveTimer = null
let sliderSettingsDirty = false
const commitBackgroundSettings = () => {
    clearTimeout(backgroundSaveTimer)
    backgroundSaveTimer = null
    sliderSettingsDirty = false
    preferences.syncWithDatabase()
}
const markSliderSettingsDirty = () => {
    sliderSettingsDirty = true
    clearTimeout(backgroundSaveTimer)
    backgroundSaveTimer = null
}
const scheduleBackgroundSettings = () => {
    if (!sliderSettingsDirty) return
    clearTimeout(backgroundSaveTimer)
    backgroundSaveTimer = setTimeout(commitBackgroundSettings, 200)
}
onBeforeUnmount(() => {
    if (sliderSettingsDirty) commitBackgroundSettings()
})

const itemsPerPageInput = computed({
    get: () => preferences.itemsPerPage || 100,
    set: (val) => {
        let numericVal = parseInt(val, 10)
        if (isNaN(numericVal) || numericVal < 5) {
            numericVal = 5
        } else if (numericVal > 500) {
            numericVal = 500
        }
        preferences.itemsPerPage = numericVal
        preferences.saveStateToLocalStorage()
        preferences.syncWithDatabase()
    }
})

const itemsPerPageStep = computed(() => {
    const value = Number(itemsPerPageInput.value)
    if (!Number.isFinite(value) || value < 100) return 25
    if (value < 300) return 50
    return 100
})

const toggleDatepicker = () => {
    preferences.toggleSetting('isDatepickerToggle')
}

const changeTheme = (themeName) => {
    themeStore.setTheme(themeName)
    return preferences.syncWithDatabase()
}

import CustomColorPickerModal from '@/features/settings/components/CustomColorPickerModal.vue'

const normalizeColorHex = normalizeSettingsColorHex

const themeWaveColorHex = computed(() => {
    themeStore.displayedTheme
    if (typeof window === 'undefined') return DEFAULT_ACCENT
    const style = window.getComputedStyle(document.documentElement)
    const raw =
        style.getPropertyValue('--theme-wave-color') || style.getPropertyValue('--main-color')
    return normalizeColorHex(raw, DEFAULT_ACCENT)
})

const waveColorValue = computed(() =>
    preferences.bgWaveColorType === 'custom'
        ? normalizeColorHex(preferences.bgWaveCustomColor, themeWaveColorHex.value)
        : themeWaveColorHex.value
)

const isWaveColorCustom = computed(() => preferences.bgWaveColorType === 'custom')

const openCustomColorPicker = () => {
    modalStore.openModal('Цвет волн', CustomColorPickerModal, {
        modalWidth: '560px',
        initialColor: waveColorValue.value,
        onSelect: (newColor) => {
            const normalized = String(newColor || '').trim()
            if (!normalized) return
            if (normalized.toLowerCase() === themeWaveColorHex.value.toLowerCase()) {
                preferences.bgWaveColorType = 'theme'
            } else {
                preferences.bgWaveCustomColor = normalized
                preferences.bgWaveColorType = 'custom'
            }
            commitBackgroundSettings()
        }
    })
}

const resetTheme = () => {
    themeStore.resetTheme()
    preferences.resetUiShapeSettings()
}

// Dynamic config data lists for UI unification
const categories = computed(() => {
    const list = [
        { key: 'basic', label: 'Основные настройки', icon: 'settings' },
        { key: 'bg', label: 'Интерактивный фон', icon: 'sun' }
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
        description: 'Цветовая схема сайта',
        action: () => navigateSubPage('theme')
    },
    {
        type: 'switch',
        label: 'Компактное меню',
        checked: preferences.isCompactRightMenuEnabled,
        description: 'Иконки в свёрнутом меню на ПК',
        action: () =>
            preferences.setAndPersistSetting(
                'isCompactRightMenuEnabled',
                !preferences.isCompactRightMenuEnabled
            )
    },
    {
        type: 'picker',
        label: 'Анимации и эффекты',
        value: currentTransitionSpeedLabel.value,
        description: 'Скорость переходов',
        action: () => navigateSubPage('animations')
    },
    {
        type: 'switch',
        label: 'Время в шапке',
        checked: !isHeadersControls.value,
        description: 'Дата и время в шапке',
        action: toggleHeaders
    },
    {
        type: 'switch',
        label: 'Курсор KiberOne',
        checked: isCustomCursorEnabled.value,
        description: 'Фирменный круглый курсор',
        action: toggleCursor
    },
    {
        type: 'switch',
        label: 'Умный календарь',
        checked: !isDatepickerToggle.value,
        description: 'Плавающий календарь',
        action: toggleDatepicker
    },
    {
        type: 'number',
        label: 'Записей на страницу',
        value: itemsPerPageInput.value,
        description: 'Количество строк в списках',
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
        description: 'Радиус углов интерфейса',
        compact: true,
        value: preferences.uiRadius,
        min: 0,
        max: 24,
        step: 1,
        valueLabel: `${preferences.uiRadius}px`,
        progress: sliderProgress(preferences.uiRadius, 0, 24),
        isChanged: Number(preferences.uiRadius) !== 12,
        updateValue: (val) => {
            preferences.setUiRadius(val, { persist: false })
            markSliderSettingsDirty()
        },
        change: scheduleBackgroundSettings,
        reset: () => {
            preferences.setUiRadius(12, { persist: false })
            commitBackgroundSettings()
        }
    },
    {
        type: 'number',
        label: 'Размер интерфейса, %',
        description: 'Масштаб всего сайта',
        value: preferences.uiScale,
        min: 75,
        max: 125,
        step: 5,
        isChanged: Number(preferences.uiScale) !== 100,
        updateValue: (val) => {
            const numeric = Number(val)
            if (!Number.isFinite(numeric) || numeric < 75 || numeric > 125) return
            preferences.setUiScale(numeric)
        },
        reset: () => {
            preferences.setUiScale(100)
        }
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
    preferences.bgWaveInnerLines = inner
    preferences.bgWaveOuterLines = outer
}

const bgSliders = computed(() => [
    {
        key: 'bgWaveSpeed',
        label: 'Скорость волн',
        min: 0.05,
        max: 0.8,
        step: 0.01,
        value: preferences.bgWaveSpeed,
        valueLabel: `${Number(preferences.bgWaveSpeed).toFixed(2)}x`,
        progress: sliderProgress(preferences.bgWaveSpeed, 0.05, 0.8),
        isChanged: Math.abs(Number(preferences.bgWaveSpeed) - 0.22) > 0.001,
        update: (val) => {
            preferences.bgWaveSpeed = val
            markSliderSettingsDirty()
        },
        reset: () => {
            preferences.bgWaveSpeed = 0.22
            commitBackgroundSettings()
        }
    },
    {
        key: 'bgWaveDensity',
        label: 'Плотность волн',
        min: 8,
        max: 90,
        step: 1,
        value: preferences.bgWaveInnerLines,
        valueLabel: `${preferences.bgWaveInnerLines}`,
        progress: sliderProgress(preferences.bgWaveInnerLines, 8, 90),
        isChanged:
            Number(preferences.bgWaveInnerLines) !== WAVE_DEFAULT_INNER_LINES ||
            Number(preferences.bgWaveOuterLines) !== WAVE_DEFAULT_OUTER_LINES,
        update: (val) => {
            applyWaveDensity(val)
            markSliderSettingsDirty()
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
        value: preferences.bgWaveWarp,
        valueLabel: `${Number(preferences.bgWaveWarp).toFixed(2)}`,
        progress: sliderProgress(preferences.bgWaveWarp, 0, 0.8),
        isChanged: Math.abs(Number(preferences.bgWaveWarp) - 0.26) > 0.001,
        update: (val) => {
            preferences.bgWaveWarp = val
            markSliderSettingsDirty()
        },
        reset: () => {
            preferences.bgWaveWarp = 0.26
            commitBackgroundSettings()
        }
    },
    {
        key: 'bgWaveBrightness',
        label: 'Яркость фона',
        min: 0.2,
        max: 2,
        step: 0.05,
        value: preferences.bgWaveBrightness,
        valueLabel: `${Number(preferences.bgWaveBrightness).toFixed(2)}x`,
        progress: sliderProgress(preferences.bgWaveBrightness, 0.2, 2),
        isChanged: Math.abs(Number(preferences.bgWaveBrightness) - 1.0) > 0.001,
        update: (val) => {
            preferences.bgWaveBrightness = val
            markSliderSettingsDirty()
        },
        reset: () => {
            preferences.bgWaveBrightness = 1.0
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
        value: preferences.bgRefractionRadius,
        valueLabel: `${preferences.bgRefractionRadius}px`,
        progress: sliderProgress(preferences.bgRefractionRadius, 40, 420),
        isChanged: Number(preferences.bgRefractionRadius) !== 165,
        update: (val) => {
            preferences.bgRefractionRadius = val
            markSliderSettingsDirty()
        },
        reset: () => {
            preferences.bgRefractionRadius = 165
            commitBackgroundSettings()
        }
    }
])

const updateBassStrength = (value) => {
    preferences.bgVisBassIntensity = normalizeBassIntensity(value)
    markSliderSettingsDirty()
}
const resetBassStrength = () => {
    preferences.bgVisBassIntensity = DEFAULT_BASS_INTENSITY
    commitBackgroundSettings()
}

onMounted(async () => {
    await privacySettingsStore.load()
})
</script>

<template>
    <div
        class="main-settings-container h-100 f fdc g24"
        :class="{ height__on__time: isHeadersControls, full__screen: isFullscreen }"
    >
        <div ref="container" class="settings-content-wrapper relative f-g-1 scrollbar">
            <div
                class="settings-split-view f g12"
                :class="{ 'has-active-category': Boolean(activeCategoryPage) }"
            >
                <aside class="settings-master f fdc">
                    <div class="settings-master-scroll scrollbar--hidden f fdc">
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

                <div class="settings-detail f fdc">
                    <OverlayHeader
                        class="settings-detail-header f faic fjcc"
                        :title="activeCategoryTitle"
                        :show-back="!isDesktop"
                        @back="navigateCategory(null)"
                    />

                    <div class="settings-detail-body f fdc">
                        <Transition name="k-fade" mode="out-in">
                            <div
                                :key="activeCategoryPage || 'empty'"
                                class="settings-tab-content scrollbar--hidden f fdc g12"
                            >
                                <div v-if="activeCategoryPage === 'basic'">
                                    <div class="overlay-section-title u__s">
                                        Внешний вид и поведение
                                    </div>
                                    <div class="overlay-list settings-list">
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
                                            @change="setting.change?.()"
                                            @reset="setting.reset"
                                            @action="setting.action"
                                        />
                                    </div>
                                    <SettingsRow
                                        type="button"
                                        label="Сбросить оформление"
                                        description="Вернуть оформление по умолчанию"
                                        class="settings-list-action"
                                        @action="resetTheme"
                                    />
                                </div>

                                <div v-else-if="activeCategoryPage === 'bg'">
                                    <div class="overlay-section-title u__s">Интерактивный фон</div>
                                    <div class="overlay-list settings-list">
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
                                            compact
                                            :label="slider.label"
                                            :value="slider.value"
                                            :min="slider.min"
                                            :max="slider.max"
                                            :step="slider.step"
                                            :value-label="slider.valueLabel"
                                            :resettable="slider.isChanged"
                                            @reset="slider.reset"
                                            @update:value="slider.update"
                                            @change="scheduleBackgroundSettings"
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
                                                    preferences.bgWaveColorType = 'theme'
                                                    commitBackgroundSettings()
                                                }
                                            "
                                            @action="openCustomColorPicker"
                                        />

                                        <SettingsRow
                                            type="switch"
                                            label="Круг преломления курсора"
                                            :description="
                                                preferences.bgRefractionEnabled
                                                    ? 'Отключить мягкое преломление вокруг курсора'
                                                    : 'Включить мягкое преломление вокруг курсора'
                                            "
                                            :checked="preferences.bgRefractionEnabled"
                                            @update:checked="
                                                preferences.toggleSetting('bgRefractionEnabled')
                                            "
                                        />

                                        <template v-if="preferences.bgRefractionEnabled">
                                            <SettingsRow
                                                v-for="slider in refractionSliders"
                                                :key="slider.key"
                                                type="slider"
                                                compact
                                                :label="slider.label"
                                                :value="slider.value"
                                                :min="slider.min"
                                                :max="slider.max"
                                                :step="slider.step"
                                                :value-label="slider.valueLabel"
                                                :resettable="slider.isChanged"
                                                @reset="slider.reset"
                                                @update:value="slider.update"
                                                @change="scheduleBackgroundSettings"
                                                :progress-style="{ '--progress': slider.progress }"
                                            />
                                        </template>

                                        <SettingsRow
                                            type="switch"
                                            label="Эффект тряски под басы"
                                            description="Деформировать и трясти фон в ритме низких частот"
                                            :checked="preferences.bgVisBassShake"
                                            @update:checked="
                                                preferences.toggleSetting('bgVisBassShake')
                                            "
                                        />
                                        <SettingsRow
                                            v-if="preferences.bgVisBassShake"
                                            type="slider"
                                            compact
                                            label="Сила тряски"
                                            :value="preferences.bgVisBassIntensity"
                                            :min="0"
                                            :max="100"
                                            :step="1"
                                            :value-label="`${preferences.bgVisBassIntensity}%`"
                                            :resettable="preferences.bgVisBassIntensity !== DEFAULT_BASS_INTENSITY"
                                            @update:value="updateBassStrength"
                                            @change="scheduleBackgroundSettings"
                                            @reset="resetBassStrength"
                                        />
                                    </div>
                                    <SettingsRow
                                        type="button"
                                        label="Сбросить фон"
                                        description="Вернуть фон по умолчанию"
                                        class="settings-list-action"
                                        @action="preferences.resetBackgroundSettings()"
                                    />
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
                    <Transition name="k-fade">
                        <ThemePickerOverlay
                            v-if="activeMobileSubPage === 'theme'"
                            :current-theme="themeStore.currentTheme"
                            @select="chooseTheme"
                            @close="navigateSubPage(null)"
                        />
                    </Transition>
                    <Transition name="k-fade">
                        <TransitionSpeedPickerOverlay
                            v-if="activeMobileSubPage === 'animations'"
                            :current-speed="transitionSpeed"
                            @select="chooseTransitionSpeed"
                            @close="navigateSubPage(null)"
                        />
                    </Transition>
                    <Transition name="k-fade">
                        <NotificationDurationPickerOverlay
                            v-if="activeMobileSubPage === 'notificationDuration'"
                            :current-duration="notificationDuration"
                            @select="chooseNotificationDuration"
                            @close="navigateSubPage(null)"
                        />
                    </Transition>
                </div>
            </div>
        </div>
    </div>
</template>
<style src="./SettingsView-global.css"></style>
