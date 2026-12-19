<script setup>
import { computed } from 'vue'

const props = defineProps({
    progress: {
        type: Number,
        default: 0
    },
    isUploading: {
        type: Boolean,
        default: false
    },
    fileName: {
        type: String,
        default: ''
    }
})

const progressStyle = computed(() => ({
    width: `${props.progress}%`
}))
</script>

<template>
    <div v-if="isUploading" class="upload-status-container f fdc g12 p-24 w-100">
        <div class="f fjcsb faic mb-1">
            <div class="f faic g6 min-w-0">
                <div class="spinner-container">
                    <AppSpinner class="mini-spinner" />
                </div>
                <span class="status-title text-ellipsis text-white">Загрузка {{ fileName }}</span>
            </div>
            <span class="status-percent text-white font-weight-700">{{ progress }}%</span>
        </div>
        <div class="progress-track w-100">
            <div class="progress-bar transition-all" :style="progressStyle" />
        </div>
    </div>
</template>
<style scoped>
.upload-status-container {
    background: var(--surface-primary);
    border-radius: var(--ui-radius);
    box-shadow: 0 0 0 1px var(--white-mutted-1) inset;
}

.status-title {
    font-size: var(--font-size-14);
    font-weight: 600;
}

.status-percent {
    font-size: var(--font-size-14);
}

.progress-track {
    height: 8px;
    background: var(--white-mutted-2);
    border-radius: var(--ui-radius);
    overflow: hidden;
}

.progress-bar {
    height: 100%;
    background: var(--interactive-color);
    border-radius: var(--ui-radius);
}

.spinner-container {
    display: flex;
    align-items: center;
    justify-content: center;
}

.mini-spinner {
    width: 14px;
    height: 14px;
    box-shadow:
        inset 0 3px 0 var(--interactive-color),
        0 0 0 2px var(--white-mutted-1) inset;
    border-radius: 100%;
    animation: k-spin var(--motion-duration-ambient) var(--motion-ease-linear) infinite;
}
</style>
