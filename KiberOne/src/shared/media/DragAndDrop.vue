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
<style scoped>
.drag-drop-zone {
    box-shadow: 0 0 0 2px var(--white-mutted-1) inset;
    border-radius: var(--border-radius-30);
    padding: var(--padding-24) var(--padding-24);
    background: var(--surface-primary);
    text-align: center;
    min-height: 200px;
    color: var(--interactive-color);
    transition: all var(--app-transition-speed) var(--motion-ease-standard);
}

.drag-drop-zone > * {
    pointer-events: none;
}

.drag-drop-zone:hover,
.drag-active {
    box-shadow: 0 0 0 2px var(--blue__white) inset;
    background: var(--status-danger-drag-soft);
}

.upload-icon-container {
    width: 64px;
    height: 64px;
    border-radius: var(--border-radius-50);
    background: var(--white-mutted-2);
    color: var(--blue__white);
    transition: all var(--app-transition-speed) var(--motion-ease-standard);
}

.drag-drop-zone:hover .upload-icon-container,
.drag-active .upload-icon-container {
    background: var(--blue__white);
    color: var(--white);
    transform: translateY(-4px);
}
</style>
