<script setup>
import { onMounted, computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useThemeStore } from '@/app/stores/themeStore.js'
import SettingsRow from '@/features/settings/components/SettingsRow.vue'
import BubbleTabs from '@/shared/ui/forms/choices/BubbleTabs.vue'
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

const isSymbolColumn = computed(() => modalStore.symbolColumn)
const isTimeColumn = computed(() => modalStore.timeColumn)
const isSpeedColumn = computed(() => modalStore.speedColumn)
const isAccuracyColumn = computed(() => modalStore.accuracyColumn)
const isWordColumn = computed(() => modalStore.wordColumn)
const isTrainerColumn = computed(() => modalStore.trainerColumn)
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
    if (isTransitioning.value) return
    isTransitioning.value = true
    changeTheme(themeName)
    closeQueryKey('sub')
    setTimeout(() => {
        isTransitioning.value = false
    }, 350)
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
    switch (themeStore.currentTheme) {
        case 'light':
            return 'Светлая'
        case 'dark':
            return 'Темная'
        case 'darkPurple':
            return 'Красная'
        default:
            return ''
    }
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

const toggleDatepicker = () => {
    modalStore.toggleSetting('isDatepickerToggle')
}

const toggleTimeColumn = () => modalStore.toggleSetting('timeColumn')
const toggleSymbolColumn = () => modalStore.toggleSetting('symbolColumn')
const toggleSpeedColumn = () => modalStore.toggleSetting('speedColumn')
const toggleAccuracyColumn = () => modalStore.toggleSetting('accuracyColumn')
const toggleWordColumn = () => modalStore.toggleSetting('wordColumn')
const toggleTrainerColumn = () => modalStore.toggleSetting('trainerColumn')

const changeTheme = (themeName) => {
    themeStore.setTheme(themeName)
    return modalStore.syncWithDatabase()
}

import CustomColorPickerModal from '@/features/settings/components/CustomColorPickerModal.vue'

const openCustomColorPicker = () => {
    modalStore.openModal('Выбор цвета волн', CustomColorPickerModal, {
        initialColor: modalStore.bgWaveCustomColor,
        onSelect: (newColor) => {
            modalStore.bgWaveCustomColor = newColor
            modalStore.syncWithDatabase()
        }
    })
}

const openColorCyclePicker = () => {
    modalStore.openModal('Смена оттенка', CustomColorPickerModal, {
        initialColor: modalStore.bgWaveColorCycle,
        onSelect: (newColor) => {
            modalStore.bgWaveColorCycle = newColor
            modalStore.syncWithDatabase()
        }
    })
}

const resetTheme = () => {
    themeStore.resetTheme()
}

// Dynamic config data lists for UI unification
const categories = computed(() => {
    const list = [
        { key: 'basic', label: 'Основные настройки', icon: 'settings' },
        { key: 'bg', label: 'Интерактивного фон', icon: 'sun' }
    ]
    if (!isStudent.value) {
        list.push({ key: 'typing', label: 'Скоропечатание', icon: 'task' })
    }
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
        updateValue: (val) => {
            itemsPerPageInput.value = val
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

const typingSettings = computed(() => [
    {
        key: 'symbolColumn',
        label: 'Символы',
        checked: isSymbolColumn.value,
        descActive: 'Скрыть количество набранных символов (Отображается)',
        descInactive: 'Отображать количество набранных символов(Скрыто)',
        action: toggleSymbolColumn
    },
    {
        key: 'timeColumn',
        label: 'Время',
        checked: isTimeColumn.value,
        descActive: 'Скрыть время прохождения теста (Отображается)',
        descInactive: 'Отображать время прохождения теста(Скрыто)',
        action: toggleTimeColumn
    },
    {
        key: 'speedColumn',
        label: 'Скорость',
        checked: isSpeedColumn.value,
        descActive: 'Скрыть скорость печати зн/мин (Отображается)',
        descInactive: 'Отображать скорость печати зн / мин(Скрыто)',
        action: toggleSpeedColumn
    },
    {
        key: 'accuracyColumn',
        label: 'Точность',
        checked: isAccuracyColumn.value,
        descActive: 'Скрыть процент попаданий и ошибок (Отображается)',
        descInactive: 'Отображать процент попаданий и ошибок(Скрыто)',
        action: toggleAccuracyColumn
    },
    {
        key: 'wordColumn',
        label: 'Слова',
        checked: isWordColumn.value,
        descActive: 'Скрыть количество правильных слов (Отображается)',
        descInactive: 'Отображать количество правильных слов(Скрыто)',
        action: toggleWordColumn
    },
    {
        key: 'trainerColumn',
        label: 'Тренажёр',
        checked: isTrainerColumn.value,
        descActive: 'Скрыть используемую раскладку и язык (Отображается)',
        descInactive: 'Отображать используемую раскладку и язык(Скрыто)',
        action: toggleTrainerColumn
    }
])

const bgSliders = computed(() => [
    {
        key: 'bgSensitivity',
        label: 'Чувствительность к звукам',
        min: 0.2,
        max: 3.0,
        step: 0.1,
        value: modalStore.bgSensitivity,
        valueLabel: `${modalStore.bgSensitivity}x`,
        progress: sliderProgress(modalStore.bgSensitivity, 0.2, 3.0),
        isChanged: Math.abs(Number(modalStore.bgSensitivity) - 1.2) > 0.001,
        update: (val) => {
            modalStore.bgSensitivity = val
            modalStore.syncWithDatabase()
        },
        reset: () => {
            modalStore.bgSensitivity = 1.2
            modalStore.syncWithDatabase()
        }
    },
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
        key: 'bgWaveInnerLines',
        label: 'Плотность волн в центре',
        min: 8,
        max: 90,
        step: 1,
        value: modalStore.bgWaveInnerLines,
        valueLabel: `${modalStore.bgWaveInnerLines}`,
        progress: sliderProgress(modalStore.bgWaveInnerLines, 8, 90),
        isChanged: Number(modalStore.bgWaveInnerLines) !== 41,
        update: (val) => {
            modalStore.bgWaveInnerLines = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgWaveInnerLines = 41
            commitBackgroundSettings()
        }
    },
    {
        key: 'bgWaveOuterLines',
        label: 'Плотность волн по краям',
        min: 4,
        max: 60,
        step: 1,
        value: modalStore.bgWaveOuterLines,
        valueLabel: `${modalStore.bgWaveOuterLines}`,
        progress: sliderProgress(modalStore.bgWaveOuterLines, 4, 60),
        isChanged: Number(modalStore.bgWaveOuterLines) !== 16,
        update: (val) => {
            modalStore.bgWaveOuterLines = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgWaveOuterLines = 16
            commitBackgroundSettings()
        }
    },
    {
        key: 'bgWaveWarp',
        label: 'Деформация волн',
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
        key: 'bgWaveRotation',
        label: 'Поворот волн',
        min: -90,
        max: 90,
        step: 1,
        value: modalStore.bgWaveRotation,
        valueLabel: `${modalStore.bgWaveRotation}°`,
        progress: sliderProgress(modalStore.bgWaveRotation, -90, 90),
        isChanged: Number(modalStore.bgWaveRotation) !== -37,
        update: (val) => {
            modalStore.bgWaveRotation = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgWaveRotation = -37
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
    },
    {
        key: 'bgRefractionStrength',
        label: 'Сила преломления',
        min: 0,
        max: 1.4,
        step: 0.05,
        value: modalStore.bgRefractionStrength,
        valueLabel: `${Number(modalStore.bgRefractionStrength).toFixed(2)}`,
        progress: sliderProgress(modalStore.bgRefractionStrength, 0, 1.4),
        isChanged: Math.abs(Number(modalStore.bgRefractionStrength) - 0.2) > 0.001,
        update: (val) => {
            modalStore.bgRefractionStrength = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgRefractionStrength = 0.2
            commitBackgroundSettings()
        }
    },
    {
        key: 'bgRefractionFalloff',
        label: 'Затухание преломления',
        min: 1.1,
        max: 5,
        step: 0.1,
        value: modalStore.bgRefractionFalloff,
        valueLabel: `${Number(modalStore.bgRefractionFalloff).toFixed(1)}x`,
        progress: sliderProgress(modalStore.bgRefractionFalloff, 1.1, 5),
        isChanged: Math.abs(Number(modalStore.bgRefractionFalloff) - 1.5) > 0.001,
        update: (val) => {
            modalStore.bgRefractionFalloff = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgRefractionFalloff = 1.5
            commitBackgroundSettings()
        }
    },
    {
        key: 'bgRefractionSmooth',
        label: 'Плавность реакции курсора',
        min: 0.02,
        max: 0.3,
        step: 0.01,
        value: modalStore.bgRefractionSmooth,
        valueLabel: `${Number(modalStore.bgRefractionSmooth).toFixed(2)}`,
        progress: sliderProgress(modalStore.bgRefractionSmooth, 0.02, 0.3),
        isChanged: Math.abs(Number(modalStore.bgRefractionSmooth) - 0.03) > 0.001,
        update: (val) => {
            modalStore.bgRefractionSmooth = val
            commitBackgroundSettings()
        },
        reset: () => {
            modalStore.bgRefractionSmooth = 0.03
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
        :class="[{ height__on__time: isHeadersControls }, { full__screen: isFullscreen }]"
    >
        <div class="settings-content-wrapper relative f-g-1 scrollbar">
            <div
                class="settings-split-view"
                :class="{ 'has-active-category': Boolean(activeCategoryPage) }"
            >
                <aside class="settings-master">
                    <div class="settings-master-scroll scrollbar">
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
                                            :button-text="setting.buttonText"
                                            :icon="setting.icon"
                                            @update:checked="setting.action"
                                            @update:value="setting.updateValue"
                                            @action="setting.action"
                                        />
                                    </div>
                                </div>

                                <div v-else-if="!isStudent && activeCategoryPage === 'typing'">
                                    <div class="overlay-section-title u__s">Параметры теста</div>
                                    <div class="overlay-list no-box-shadow">
                                        <SettingsRow
                                            v-for="setting in typingSettings"
                                            :key="setting.key"
                                            type="switch"
                                            :label="setting.label"
                                            :description="
                                                setting.checked
                                                    ? setting.descActive
                                                    : setting.descInactive
                                            "
                                            :checked="setting.checked"
                                            @update:checked="setting.action"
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

                                        <div class="settings-radio-row f fdc g6">
                                            <BubbleTabs
                                                :model-value="modalStore.bgWaveColorType"
                                                :options="[
                                                    {
                                                        value: 'theme',
                                                        label: 'Цвет темы сайта'
                                                    },
                                                    { value: 'custom', label: 'Свой цвет волн' }
                                                ]"
                                                @update:model-value="
                                                    (val) => {
                                                        modalStore.bgWaveColorType = val
                                                        modalStore.syncWithDatabase()
                                                    }
                                                "
                                            />
                                        </div>

                                        <SettingsRow
                                            v-if="modalStore.bgWaveColorType === 'custom'"
                                            type="color"
                                            label="Выбор цвета волн"
                                            :value="modalStore.bgWaveCustomColor"
                                            :resettable="
                                                modalStore.bgWaveCustomColor?.toLowerCase() !==
                                                '#2260ff'
                                            "
                                            @reset="
                                                () => {
                                                    modalStore.bgWaveCustomColor = '#2260ff'
                                                    modalStore.syncWithDatabase()
                                                }
                                            "
                                            @action="openCustomColorPicker"
                                        />

                                        <SettingsRow
                                            type="color"
                                            label="Смена оттенка"
                                            :value="modalStore.bgWaveColorCycle"
                                            :resettable="
                                                modalStore.bgWaveColorCycle?.toLowerCase() !==
                                                '#ffffff'
                                            "
                                            @reset="
                                                () => {
                                                    modalStore.bgWaveColorCycle = '#ffffff'
                                                    modalStore.syncWithDatabase()
                                                }
                                            "
                                            @action="openColorCyclePicker"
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

                                        <div v-if="modalStore.bgVisBassShake">
                                            <SettingsRow
                                                type="slider"
                                                label="Интенсивность тряски"
                                                :value="modalStore.bgVisBassIntensity"
                                                :min="2"
                                                :max="30"
                                                :step="1"
                                                :value-label="`${modalStore.bgVisBassIntensity}`"
                                                :resettable="
                                                    Number(modalStore.bgVisBassIntensity) !== 10
                                                "
                                                @reset="
                                                    () => {
                                                        modalStore.bgVisBassIntensity = 10
                                                        modalStore.syncWithDatabase()
                                                    }
                                                "
                                                @update:value="
                                                    (val) => {
                                                        modalStore.bgVisBassIntensity = val
                                                        modalStore.syncWithDatabase()
                                                    }
                                                "
                                                :progress-style="{
                                                    '--progress': `${((modalStore.bgVisBassIntensity - 2) / (30 - 2)) * 100}%`
                                                }"
                                            />
                                        </div>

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
<style scoped>
.settings-radio-row {
    padding: 10px 12px !important;
    border-radius: 20px !important;
    background-color: var(--surface-primary) !important;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2) !important;
    flex-direction: column;
    gap: 6px;
}
</style>
<style>
.desktop-only-picker {
    display: none !important;
}

.mobile-only {
    display: block !important;
}

.main-settings-container {
    color: var(--text-primary);
    max-height: 100%;
    min-height: 0;
}

.settings-content-wrapper {
    min-height: 0;
    overflow: hidden;
}

.settings-grid {
    display: none !important;
}

.card-body {
    overflow: auto;
    flex: 1;
    overflow-y: auto;
    padding-right: var(--padding-12);
    margin-right: -12px;
}

.settings-card {
    background-color: var(--surface-primary) !important;
    border-radius: var(--border-radius-24) !important;
    padding: 0 !important;
    margin-bottom: 10px;
    overflow: hidden;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.card-header {
    padding: 12px 14px 4px !important;
    background-color: var(--surface-primary);
}

.card-header h2 {
    font-size: 11px !important;
    text-transform: uppercase !important;
    letter-spacing: 0.6px !important;
    opacity: 1 !important;
    font-weight: 700 !important;
    color: var(--blue__white) !important;
}

.horizontal__line {
    display: none !important;
}

.settings-row {
    padding: 10px 14px !important;
    border-radius: var(--border-radius-24) !important;
    background-color: var(--surface-primary) !important;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2) !important;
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
    font-size: 13px;
    font-weight: 600;
    line-height: 1.25;
    color: var(--blue__white);
}

.settings-description {
    font-size: 11px;
    line-height: 1.3;
    margin-top: 0;
    color: var(--blue__white-mutted-7);
    opacity: 1;
}

.switch {
    position: relative;
    display: inline-block;
    width: 52px;
    height: 28px;
    flex-shrink: 0;
}

.switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: var(--transparent);
    transition: var(--app-transition-speed) var(--motion-ease-standard);
    border-radius: var(--border-radius-30);
    box-shadow: 0 0 0 2px var(--main-color-site) inset;
}

.slider:before {
    position: absolute;
    content: '';
    height: 18px;
    width: 18px;
    left: 5px;
    bottom: 5px;
    background-color: var(--main-color-site);
    transition: var(--app-transition-speed) var(--motion-ease-standard);
    border-radius: var(--border-radius-50);
}

input:checked + .slider {
    background-color: var(--main-color-site);
    box-shadow: 0 0 0 2px var(--main-color-site) inset;
}

input:checked + .slider:before {
    transform: translateX(24px);
    background-color: var(--surface-raised);
}

.custom-duration-input {
    margin-top: 0;
    padding: var(--padding-12) var(--padding-24);
    width: 100%;
}

.custom-duration-input .input__label {
    width: 100%;
    max-width: 100%;
    font-size: 14px;
    color: var(--blue__white);
}

.custom-duration-input .input {
    width: 100%;
    box-shadow: 0 0 0 2px var(--main-color-site) inset;
    padding: var(--padding-12);
    font-size: 16px;
}

.custom-duration-input .settings-description {
    margin: 0;
}

.settings-slider-input {
    width: 100%;
    -webkit-appearance: none;
    appearance: none;
    height: 8px;
    border-radius: var(--border-radius-10);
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

.settings-slider-input::-webkit-slider-thumb {
    cursor: pointer;
    -webkit-appearance: none;
    appearance: none;
    width: 12px;
    height: 12px;
    border-radius: var(--border-radius-50);
    background: var(--surface-raised);
    transition:
        width var(--motion-duration-quick),
        height var(--motion-duration-quick);
    box-shadow: inset 0 0 0 2px var(--main-color-site);
}

.settings-slider-input::-moz-range-thumb {
    cursor: pointer;
    width: 12px;
    height: 12px;
    border-radius: var(--border-radius-50);
    background: var(--surface-raised);
    transition:
        width var(--motion-duration-quick),
        height var(--motion-duration-quick);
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

.settings-row.slider-row {
    display: flex !important;
    flex-direction: row !important;
    align-items: center !important;
    gap: var(--gap-12) !important;
}

.settings-row.slider-row .settings-info {
    flex: 0 0 40% !important;
    max-width: 200px !important;
}

.settings-row.slider-row .settings-slider-input {
    flex: 1 !important;
    width: auto !important;
}

.settings-split-view {
    display: flex;
    gap: var(--gap-12);
    width: 100%;
    height: 100%;
    min-height: 0;
    position: relative;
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
    padding-right: var(--padding-6);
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
    border-radius: var(--border-radius-30);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    overflow: hidden;
    position: relative;
}

.settings-detail-header {
    height: 48px;
    padding: 0 var(--padding-16);
    background-color: var(--surface-primary);
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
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
    padding: 12px 10px 24px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

@media (min-width: 769px) {
    .settings-detail-header .btn-back {
        display: none !important;
    }
}

.mobile-settings-menu {
    display: flex;
    flex-direction: column;
    gap: 8px;
    width: 100%;
}

.mobile-menu-item {
    width: 100%;
    min-height: 52px !important;
    gap: 10px;
    background-color: var(--surface-primary) !important;
    border-radius: var(--border-radius-30) !important;
    padding: 10px 14px !important;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2) !important;
    transition:
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard),
        opacity var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--app-transition-speed) var(--motion-ease-standard);
    color: var(--blue__white) !important;
    font-size: 13px !important;
    font-weight: 600 !important;
    line-height: 1.2 !important;
    letter-spacing: 0 !important;
    text-transform: none !important;
    justify-content: space-between !important;
}

.mobile-menu-item:hover {
    background-color: var(--main-color-mutted-1) !important;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-4) !important;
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
    padding: 3px 8px;
    border-radius: var(--border-radius-10);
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
    font-size: 12px;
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
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    z-index: 1000;
    border-radius: var(--border-radius-30);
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
    border-radius: var(--border-radius-30);
    background-color: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.mobile-settings-overlay .overlay-header {
    position: relative;
    height: 48px;
    padding: 0 12px;
    background-color: var(--surface-primary);
    box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
}

.btn-back {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    background: var(--transparent);
    outline: none;
    color: var(--blue__white);
    font-size: 13px;
    font-weight: 600;
    gap: 4px;
}

.overlay-title {
    font-size: 15px;
    font-weight: 700;
    color: var(--blue__white);
    text-align: center;
    flex: 1;
}

.overlay-content {
    flex: 1;
    overflow-y: auto;
    padding: 12px 10px 24px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.overlay-section-title {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    color: var(--blue__white-mutted-6);
    opacity: 1;
    font-weight: 700;
    padding-left: 6px;
}

.overlay-list {
    background-color: var(--surface-primary);
    border-radius: var(--border-radius-24);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.overlay-list.no-box-shadow {
    box-shadow: none !important;
    background-color: var(--transparent) !important;
    gap: 6px;
    border-radius: 0;
    overflow: visible;
}

.overlay-item {
    padding: 10px 14px;
    cursor: pointer;
    transition: background-color var(--app-transition-speed) var(--motion-ease-standard);
    box-shadow: inset 0 -1px 0 var(--divider-color);
    color: var(--blue__white);
    font-size: 13px;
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

@media (max-width: 1240px) {
    .full__screen .settings-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 1040px) {
    .main-settings-container {
        overflow-y: visible !important;
    }

    .settings-grid {
        display: flex;
        flex-direction: column;
        gap: var(--gap-24);
    }

    .card-body {
        overflow-y: visible !important;
        padding-right: 0 !important;
        margin-right: 0 !important;
    }
}

@media (max-width: 1024px) {
    .settings-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .settings-page.settings__pc {
        display: none;
    }

    .settings-page.setting__mobile {
        display: flex;
    }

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

    .settings-grid {
        display: none !important;
    }

    .mobile-only {
        display: block !important;
    }

    .mobile-settings-menu {
        display: flex !important;
        flex-direction: column !important;
        gap: 8px !important;
        padding: 4px 0 !important;
    }

    .mobile-menu-item {
        background-color: var(--surface-primary) !important;
        border-radius: var(--border-radius-30) !important;
        padding: 10px 14px !important;
        min-height: 52px !important;
        cursor: pointer !important;
        box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2) !important;
        transition:
            background-color var(--app-transition-speed) var(--motion-ease-standard),
            box-shadow var(--app-transition-speed) var(--motion-ease-standard),
            color var(--app-transition-speed) var(--motion-ease-standard),
            opacity var(--app-transition-speed) var(--motion-ease-standard),
            transform var(--app-transition-speed) var(--motion-ease-standard) !important;
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        color: var(--blue__white) !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        line-height: 1.2 !important;
        letter-spacing: 0 !important;
        text-transform: none !important;
        gap: 10px !important;
    }

    .mobile-menu-item:hover {
        background-color: var(--main-color-mutted-1) !important;
        box-shadow: inset 0 0 0 1px var(--blue__white-mutted-4) !important;
    }

    .mobile-menu-item.active {
        background-color: var(--main-color-mutted-1) !important;
        box-shadow: inset 0 0 0 2px var(--interactive-color) !important;
        color: var(--interactive-color) !important;
    }

    .mobile-menu-item .item-left {
        display: flex !important;
        align-items: center !important;
        gap: 10px !important;
        min-width: 0;
    }

    .mobile-menu-item .item-left svg,
    .mobile-menu-item > svg {
        width: 18px !important;
        height: 18px !important;
        flex: 0 0 18px;
    }

    .desktop-only-picker {
        display: none !important;
    }

    .mobile-only-picker-link {
        display: flex !important;
        cursor: pointer;
        align-items: center;
        gap: var(--gap-6);
        background-color: var(--surface-primary);
        padding: var(--padding-6) var(--padding-12);
        border-radius: var(--border-radius-10);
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
        font-size: 12px;
        font-weight: 600;
        color: var(--blue__white);
    }

    .custom-duration-input {
        margin-top: 0;
        padding: var(--padding-12) var(--padding-24);
    }

    .custom-duration-input .input__label {
        max-width: 100%;
    }

    .custom-duration-input .input {
        box-shadow: 0 0 0 2px var(--main-color-site) inset;
        padding: var(--padding-12);
        font-size: 16px;
    }

    .chevron-right {
        transform: rotate(-90deg) !important;
        width: 18px !important;
        height: 18px !important;
        flex: 0 0 18px;
        opacity: 0.7;
        color: var(--blue__white);
        transition: transform var(--app-transition-speed) var(--motion-ease-standard);
    }

    .chevron-right.rotated-left {
        transform: rotate(90deg) !important;
    }

    .settings-card {
        background-color: var(--surface-primary) !important;
        border-radius: var(--border-radius-24) !important;
        padding: 0 !important;
        margin-bottom: 10px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    }

    .card-header {
        padding: 12px 14px 4px !important;
        background-color: var(--surface-primary);
        box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1);
    }

    .card-header h2 {
        font-size: 11px !important;
        text-transform: uppercase !important;
        letter-spacing: 0.6px !important;
        opacity: 1 !important;
        font-weight: 700 !important;
        color: var(--blue__white) !important;
    }

    .horizontal__line {
        display: none !important;
    }

    .card-body {
        padding: 0 !important;
        background-color: var(--transparent) !important;
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .settings-row {
        display: flex !important;
        flex-direction: row !important;
        justify-content: space-between !important;
        align-items: center !important;
        padding: 10px 12px !important;
        box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2) !important;
        border-radius: 20px !important;
        background-color: var(--surface-primary) !important;
        gap: 10px !important;
        cursor: pointer;
    }

    .settings-row:hover {
        background-color: var(--main-color-mutted-1) !important;
        box-shadow: inset 0 0 0 1px var(--blue__white-mutted-4) !important;
    }

    .settings-row.theme-row {
        flex-direction: row !important;
        align-items: center !important;
        gap: 10px !important;
    }

    .settings-info {
        max-width: 100% !important;
        flex: 1;
        min-width: 0;
    }

    .settings-label {
        font-size: 12.5px !important;
        font-weight: 600 !important;
        color: var(--blue__white) !important;
    }

    .settings-description {
        font-size: 10.5px !important;
        line-height: 1.3 !important;
        margin-top: 0 !important;
        color: var(--blue__white-mutted-7) !important;
        opacity: 1 !important;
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
        position: absolute !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 100% !important;
        height: 100% !important;
        background-color: var(--surface-primary) !important;
        z-index: 20 !important;
        display: flex !important;
        flex-direction: column !important;
        border-radius: var(--border-radius-30) !important;
        overflow: hidden !important;
        box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2) !important;
    }

    .mobile-settings-overlay .overlay-header {
        height: 48px !important;
        padding: 0 12px !important;
    }

    .mobile-settings-overlay .btn-back {
        top: 50% !important;
        transform: translateY(-50%) !important;
    }

    .btn-close {
        display: none !important;
    }

    .overlay-header {
        position: relative !important;
        height: 48px;
        padding: 0 12px;
        background-color: var(--surface-primary) !important;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: inset 0 -1px 0 var(--blue__white-mutted-1) !important;
    }

    .overlay-title {
        font-size: 15px !important;
        color: var(--blue__white) !important;
    }

    .btn-back {
        position: absolute !important;
        left: 12px !important;
        top: 50% !important;
        transform: translateY(-50%) !important;
        background: var(--transparent);
        outline: none;
        color: var(--blue__white) !important;
        font-size: 13px !important;
        font-weight: 600;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 4px !important;
    }

    .settings-tab-content {
        padding: 10px 6px 24px !important;
        gap: 10px !important;
    }

    .overlay-content {
        padding: 10px 4px 24px !important;
        gap: 8px !important;
    }

    .overlay-section-title {
        font-size: 10px !important;
        padding-left: 4px !important;
    }

    .overlay-list {
        border-radius: 24px !important;
    }

    .overlay-item {
        padding: 10px 12px !important;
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
