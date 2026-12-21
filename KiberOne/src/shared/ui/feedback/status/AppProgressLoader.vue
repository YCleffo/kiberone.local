<template>
    <transition name="k-fade">
        <div class="loader-container f fdc g24 faic fjcc" v-if="loading">
            <div class="progress-wrapper">
                <svg class="progress-ring" width="120" height="120">
                    <circle
                        class="progress-ring__circle-bg"
                        stroke="var(--border-color-card)"
                        stroke-width="8"
                        fill="transparent"
                        r="52"
                        cx="60"
                        cy="60"
                    />
                    <circle
                        class="progress-ring__circle"
                        stroke="var(--interactive-color)"
                        stroke-width="8"
                        fill="transparent"
                        r="52"
                        cx="60"
                        cy="60"
                        :stroke-dasharray="circumference"
                        :stroke-dashoffset="strokeDashoffset"
                        stroke-linecap="round"
                    />
                </svg>
                <div class="progress-text">{{ progress }}%</div>
            </div>
        </div>
    </transition>
</template>

<script>
import { defineComponent, computed } from 'vue'

export default defineComponent({
    props: {
        loading: {
            type: Boolean,
            default: true
        },
        progress: {
            type: Number,
            default: 0
        }
    },
    setup(props) {
        const radius = 52
        const circumference = radius * 2 * Math.PI

        const strokeDashoffset = computed(() => {
            const percent = props.progress > 100 ? 100 : props.progress < 0 ? 0 : props.progress
            return circumference - (percent / 100) * circumference
        })

        return {
            circumference,
            strokeDashoffset
        }
    }
})
</script>
<style scoped>
.loader-container {
    display: flex;
    justify-content: center;
    align-items: center;
    position: fixed;
    top: 0;
    left: 0;
    width: calc(100vw / var(--ui-scale, 1));
    height: calc(100vh / var(--ui-scale, 1));
    background: var(--surface-primary);
    z-index: 1000;
}

.progress-wrapper {
    position: relative;
    display: flex;
    justify-content: center;
    align-items: center;
}

.progress-ring {
    transform: rotate(-90deg);
}

.progress-ring__circle {
    transition: stroke-dashoffset var(--app-transition-speed);
    transform-origin: 50% 50%;
}

.progress-text {
    position: absolute;
    font-size: var(--font-size-24);
    font-weight: 500;
    color: var(--text-primary);
}
</style>
