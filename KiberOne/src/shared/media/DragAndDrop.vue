<template>
    <AppFileDropzone
        :accept="accept"
        :max-size-mb="maxSizeMb"
        multiple
        :show-preview="false"
        @files-dropped="emit('files-dropped', $event)"
    />
</template>

<script setup>
import AppFileDropzone from '@/shared/ui/forms/files/AppFileDropzone.vue'

defineProps({
    maxSizeMb: {
        type: Number,
        default: 40
    },
    accept: {
        type: String,
        default: '*'
    }
})

const emit = defineEmits(['files-dropped'])
</script>
