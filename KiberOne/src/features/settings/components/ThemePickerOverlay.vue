<script setup>
import SettingsChoiceOverlay from '@/shared/ui/navigation/controls/SettingsChoiceOverlay.vue'
import { resolveThemePalette, THEME_OPTIONS } from '@/app/theme/palette.js'

defineProps({ currentTheme: { type: String, default: '' } })

const themes = THEME_OPTIONS.map((option) => {
    const palette = resolveThemePalette(option.value)
    return {
        ...option,
        scheme: palette.resolvedTheme,
        preview: {
            background: palette.backgroundColor,
            accent: palette.accentColor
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
        @select="$emit('select', $event)"
        @close="$emit('close')"
    />
</template>
