<script setup>
import { computed } from 'vue'
import { createQrMatrix, createQrPath, getQrViewBox } from '@/shared/lib/qr.js'

const props = defineProps({
    value: {
        type: String,
        default: ''
    },
    label: {
        type: String,
        default: 'QR-код'
    }
})

const qr = computed(() => {
    try {
        const matrix = createQrMatrix(props.value || ' ')
        return {
            size: matrix.length,
            path: createQrPath(matrix)
        }
    } catch {
        return null
    }
})

const viewBox = computed(() => (qr.value ? getQrViewBox(qr.value.size) : '0 0 1 1'))
</script>

<template>
    <div class="app-qr-code" role="img" :aria-label="label">
        <svg
            v-if="qr"
            class="app-qr-code__svg"
            :viewBox="viewBox"
            xmlns="http://www.w3.org/2000/svg"
            shape-rendering="crispEdges"
            aria-hidden="true"
            focusable="false"
        >
            <rect
                x="-4"
                y="-4"
                :width="qr.size + 8"
                :height="qr.size + 8"
                fill="#ffffff"
            />
            <path :d="qr.path" fill="#000000" />
        </svg>
        <span v-else class="app-qr-code__error">Не удалось построить QR-код</span>
    </div>
</template>

<style scoped>
.app-qr-code {
    width: 100%;
    max-width: 220px;
    aspect-ratio: 1 / 1;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: var(--border-radius-12);
    overflow: hidden;
    background: var(--white);
}

.app-qr-code__svg {
    display: block;
    width: 100%;
    height: 100%;
}

.app-qr-code__error {
    color: var(--status-danger-text);
    font-size: var(--font-size-13);
    padding: var(--padding-12);
    text-align: center;
}
</style>
