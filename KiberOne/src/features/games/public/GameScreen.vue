<script setup>
import { ref } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import './GameUi.css'

defineProps({
    title: { type: String, required: true },
    icon: { type: String, required: true }
})

const viewport = ref(null)
defineExpose({
    scrollToTop: () => viewport.value?.scrollTo({ top: 0, behavior: 'instant' })
})
</script>

<template>
    <section ref="viewport" class="scrollbar game-view f fdc">
        <header class="game-screen-head f faic fw g12">
            <div class="game-screen-title f faic g12">
                <AppIcon :name="icon" />
                <h2>{{ title }}</h2>
            </div>
            <slot name="actions" />
        </header>
        <slot />
    </section>
</template>
