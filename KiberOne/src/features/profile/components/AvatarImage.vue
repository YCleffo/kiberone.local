<script setup>
import { ref, watch } from 'vue'
import { useAvatarUrl } from '@/features/profile/composables/useAvatarUrl.js'

const props = defineProps({
    src: {
        type: String,
        default: ''
    },
    alt: {
        type: String,
        default: 'Аватар'
    },
    size: {
        type: [Number, String],
        default: null
    },
    imgClass: {
        type: [String, Array, Object],
        default: ''
    },
    showFallback: {
        type: Boolean,
        default: true
    }
})

const { getAvatarUrl } = useAvatarUrl()
const hasAvatarError = ref(false)

watch(
    () => props.src,
    () => {
        hasAvatarError.value = false
    }
)

const handleAvatarLoadError = () => {
    hasAvatarError.value = true
}
</script>

<template>
    <template v-if="src && !hasAvatarError">
        <img
            :src="getAvatarUrl(src)"
            :alt="alt"
            :class="imgClass"
            :style="size ? { width: size + 'px', height: size + 'px' } : {}"
            @error="handleAvatarLoadError"
        />
    </template>
    <template v-else-if="showFallback">
        <AppIcon
            name="lk"
            :class="imgClass"
            :style="size ? { width: size + 'px', height: size + 'px' } : {}"
            stroke-width="1.5"
            viewBox="0 0 25 25"
        />
    </template>
</template>
