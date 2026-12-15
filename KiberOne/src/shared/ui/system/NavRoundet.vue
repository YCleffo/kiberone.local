<script setup>
import { computed } from 'vue'

const props = defineProps({
    variant: {
        type: String,
        required: true
    },
    color: {
        type: String,
        default: 'var(--surface-primary)'
    }
})

const shapes = {
    'left-box': {
        viewBox: '0 0 84 54',
        path: 'M0 -5.59669e-05C0 -5.59669e-05 38.5 -1.03469 59.5 34.9653C70.1258 53.1809 84 54 84 54H30C30 54 30 44.9307 30 34.9653C30 14.7361 0 -5.59669e-05 0 -5.59669e-05Z'
    },
    'right-box': {
        viewBox: '0 0 84 54',
        path: 'M84 -7.13184e-06C84 -7.13184e-06 45.5 -1 24.5 35C13.8742 53.2156 0 54 0 54H54C54 54 54 44.9654 54 35C54 14.7708 84 -7.13184e-06 84 -7.13184e-06Z'
    },
    'links-right': {
        viewBox: '0 0 69 54',
        path: 'M0.25 0.00276997C0.25 0.00276997 23.25 -0.997223 44.25 35.0028C54.8758 53.2184 68.75 54.0028 68.75 54.0028H14.75C14.75 54.0028 14.75 44.9682 14.75 35.0028C14.75 14.7736 0.25 0.00276997 0.25 0.00276997Z'
    },
    'links-left': {
        viewBox: '0 0 69 54',
        path: 'M68.5 0.00276997C68.5 0.00276997 45.5 -0.997223 24.5 35.0028C13.8742 53.2184 0 54.0028 0 54.0028H54C54 54.0028 54 44.9682 54 35.0028C54 14.7736 68.5 0.00276997 68.5 0.00276997Z'
    },
    'mobile-left': {
        viewBox: '0 0 44 57',
        path: 'M0.00225689 0.5C0.00225689 0.5 -0.81251 19.2398 28.5193 36.35C43.3609 45.0076 44 56.3119 44 56.3119V12.3142C44 12.3142 36.6388 12.3142 28.5193 12.3142C12.0371 12.3142 0.00225689 0.5 0.00225689 0.5Z'
    },
    'mobile-right': {
        viewBox: '0 0 44 56',
        path: 'M0.00225689 55.8119C0.00225689 55.8119 -0.81251 37.0721 28.5193 19.9619C43.3609 11.3043 44 -4.8615e-05 44 -4.8615e-05V43.9977C44 43.9977 36.6388 43.9977 28.5193 43.9977C12.0371 43.9977 0.00225689 55.8119 0.00225689 55.8119Z'
    }
}

const shape = computed(() => shapes[props.variant] || shapes['left-box'])
</script>

<template>
    <svg
        class="nav__roundet"
        :class="`nav__roundet--${variant}`"
        :viewBox="shape.viewBox"
        preserveAspectRatio="none"
        aria-hidden="true"
        focusable="false"
        :style="{ color }"
    >
        <path :d="shape.path" fill="currentColor" />
    </svg>
</template>

<style scoped>
.nav__roundet {
    position: absolute;
    display: block;
    pointer-events: none;
    transition:
        color var(--app-transition-speed) var(--motion-ease-standard),
        opacity var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--app-transition-speed) var(--motion-ease-standard);
}
</style>
