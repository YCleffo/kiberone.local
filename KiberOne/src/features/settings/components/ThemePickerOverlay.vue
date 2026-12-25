<script setup>
import { onBeforeUnmount } from 'vue'
import SettingsChoiceOverlay from '@/shared/ui/navigation/controls/SettingsChoiceOverlay.vue'
import { resolveThemePalette, THEME_OPTIONS } from '@/shared/theme/palette.js'
import { useThemeStore } from '@/shared/stores/themeStore.js'

defineProps({ currentTheme: { type: String, default: '' } })
const emit = defineEmits(['select', 'close'])
const themeStore = useThemeStore()
const previewDelay = 120
let previewTimer

function schedulePreview(theme, event) {
    if (event.pointerType === 'touch') return
    clearTimeout(previewTimer)
    previewTimer = setTimeout(() => {
        if (theme) themeStore.previewTheme(theme)
        else themeStore.clearThemePreview()
    }, previewDelay)
}

function clearPreview() {
    clearTimeout(previewTimer)
    themeStore.clearThemePreview()
}

function selectTheme(theme) {
    clearTimeout(previewTimer)
    emit('select', theme)
}

function closePicker() {
    clearPreview()
    emit('close')
}

onBeforeUnmount(clearPreview)

const themes = THEME_OPTIONS.map((option) => {
    const palette = resolveThemePalette(option.value)
    return {
        ...option,
        scheme: palette.resolvedTheme,
        preview: {
            background: palette.backgroundColor,
            accent: palette.accentColor,
            secondary: palette.secondaryColor || palette.foregroundColor
        }
    }
})

const groups = [
    { title: 'Светлые темы', options: themes.filter((theme) => theme.scheme === 'light') },
    { title: 'Тёмные темы', options: themes.filter((theme) => theme.scheme === 'dark') }
]
</script>

<template>
    <SettingsChoiceOverlay
        title="Тема оформления"
        :model-value="currentTheme"
        :groups="groups"
        @preview="schedulePreview"
        @select="selectTheme"
        @close="closePicker"
    />
</template>
