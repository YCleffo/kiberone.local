import './shared/styles/main.css'
import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './app/App.vue'
import router from './app/router'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { configureHttpClient } from '@/shared/lib/http/axios.js'
import { useAuthStore } from '@/app/stores/authStore.js'
import { configureUiPreferencesPersistence, useUiPreferencesStore } from '@/app/stores/interface/uiPreferencesStore.js'
import { useUserStore } from '@/features/student/stores/userStore.js'
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import { useThemeStore } from '@/app/stores/themeStore.js'
import vVibrate, { vibrate, haptic } from '@/shared/lib/directives/vVibrate.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppSpinner from '@/shared/ui/feedback/status/AppSpinner.vue'
import AppLoading from '@/shared/ui/feedback/status/AppLoading.vue'
import AppEmptyState from '@/shared/ui/feedback/status/AppEmptyState.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppCheckboxGroup from '@/shared/ui/forms/choices/AppCheckboxGroup.vue'
import AppTextarea from '@/shared/ui/forms/fields/AppTextarea.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
import AppFormActions from '@/shared/ui/actions/AppFormActions.vue'
import AppForm from '@/shared/ui/forms/AppForm.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import AppModalHeader from '@/shared/ui/feedback/dialogs/AppModalHeader.vue'
import AppSwitch from '@/shared/ui/forms/choices/AppSwitch.vue'
import AppFileDropzone from '@/shared/ui/forms/files/AppFileDropzone.vue'
import AppConfirmDialog from '@/shared/ui/feedback/dialogs/AppConfirmDialog.vue'
import AppCard from '@/shared/ui/display/AppCard.vue'
import AppViewportManager from '@/shared/ui/system/AppViewportManager.vue'
import viewportKeyboardPlugin from '@/shared/lib/plugins/viewportKeyboardPlugin.js'
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { installAudioUnlockListeners } from '@/shared/lib/systemAudio.js'

const _suspenseFilter =
    (orig) =>
    (...args) => {
        if (
            typeof args[0] === 'string' &&
            args[0].includes('Suspense') &&
            args[0].includes('experimental')
        )
            return
        orig.apply(console, args)
    }
console.warn = _suspenseFilter(console.warn)
console.info = _suspenseFilter(console.info)
console.log = _suspenseFilter(console.log)

const bootstrap = async () => {
    const app = createApp(App)
    app.component('AppIcon', AppIcon)
    app.component('AppButton', AppButton)
    app.component('AppInput', AppInput)
    app.component('AppSelect', AppSelect)
    app.component('AppTextarea', AppTextarea)
    app.component('AppSpinner', AppSpinner)
    app.component('AppLoading', AppLoading)
    app.component('AppEmptyState', AppEmptyState)
    app.component('AppBadge', AppBadge)
    app.component('AppTabs', AppTabs)
    app.component('AppForm', AppForm)
    app.component('AppSlider', AppSlider)
    app.component('AppCheckboxGroup', AppCheckboxGroup)
    app.component('AppAvatar', AppAvatar)
    app.component('AppFormActions', AppFormActions)
    app.component('AppSearchBar', AppSearchBar)
    app.component('AppModalHeader', AppModalHeader)
    app.component('AppSwitch', AppSwitch)
    app.component('AppFileDropzone', AppFileDropzone)
    app.component('AppConfirmDialog', AppConfirmDialog)
    app.component('AppCard', AppCard)
    app.component('AppViewportManager', AppViewportManager)
    app.config.devtools = false

    const pinia = createPinia()
    app.use(pinia)
    useUiPreferencesStore(pinia).loadStateFromLocalStorage()
    useThemeStore(pinia).applyTheme()
    configureUiPreferencesPersistence((settings, options) =>
        useUserStore(pinia).saveSettings(settings, options)
    )
    configureHttpClient({
        getStudentContext: () => {
            const auth = useAuthStore(pinia)
            return auth.hasValidatedSession &&
                auth.account?.actor_type === 'parent' &&
                auth.selectedChildId
                ? String(auth.selectedChildId)
                : null
        },
        onError: (message) => useErrorModalStore(pinia).openErrorModal(message),
        onAuthFailure: (options) => useAuthStore(pinia).logout(options),
        onPasswordChange: () =>
            router.currentRoute.value.name !== 'force-password-change'
                ? router.push({ name: 'force-password-change' })
                : undefined
    })
    app.use(router)
    app.use(viewportKeyboardPlugin)

    app.config.errorHandler = (err, instance, info) => {
        void instance
        void info
        const errorModalStore = useErrorModalStore()
        errorModalStore.openErrorModal(
            `Критическая ошибка приложения: ${err.message || 'Неизвестная ошибка'}`
        )
    }

    app.config.warnHandler = (msg, instance, trace) => {
        void instance
        void trace
        if (typeof msg === 'string' && msg.includes('<Suspense> is an experimental feature')) {
            return
        }
    }

    app.directive('vibrate', vVibrate)
    app.config.globalProperties.$vibrate = vibrate
    app.config.globalProperties.$haptic = haptic
    app.provide('vibrate', vibrate)
    app.provide('haptic', haptic)

    if (typeof window !== 'undefined') {
        window.vibrate = vibrate
        window.haptic = haptic
    }

    const authStore = useAuthStore()
    const userStore = useUserStore()
    const parentStore = useParentStore()
    await authStore.bootstrap()
    userStore.syncFromAuthSession()
    parentStore.syncFromAuthSession()
    await router.isReady()
    app.mount('#app')
}

installAudioUnlockListeners()

bootstrap().catch((error) => {
    schoolConsole.error('Не удалось запустить приложение', error)
})

export { vibrate, haptic }
