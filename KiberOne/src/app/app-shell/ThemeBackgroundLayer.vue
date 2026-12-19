<template>
    <teleport to="body">
        <transition name="k-fade">
            <ThemeCanvasBackground
                v-if="mounted"
                :class="{ 'theme-background-hidden': !visible }"
            />
        </transition>
    </teleport>
</template>

<script setup>
import ThemeCanvasBackground from '@/shared/ui/background/ThemeCanvasBackground.vue'

defineProps({
    mounted: {
        type: Boolean,
        default: false
    },
    visible: {
        type: Boolean,
        default: false
    }
})
</script>

<style scoped>
.theme-background-hidden {
    opacity: 0 !important;
}
</style>