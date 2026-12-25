<script setup>
// Единый график скорости печати для тренажёра, панели рекордов и карточек «Рекорды печати».
// Координатная система (viewBox 600x160, ось на y=145) соответствует геометрии
// buildWpmChartGeometry из typing/public/chart.js: ширина 560 + поля 20, высота 130 + поля 15.
defineProps({
    // Геометрия из buildWpmChartGeometry: { pts, maxWpm, wpmPolyline, rawPolyline } или null.
    geometry: {
        type: Object,
        default: null
    },
    label: {
        type: String,
        default: 'График скорости печати'
    },
    // Компактный режим для небольших карточек: без оси, сырой линии и легенды.
    compact: {
        type: Boolean,
        default: false
    }
})
</script>

<template>
    <div v-if="geometry" class="typing-chart f fdc" :class="{ 'typing-chart--boxed': !compact }">
        <svg viewBox="0 0 600 160" role="img" :aria-label="label">
            <line v-if="!compact" x1="20" y1="145" x2="580" y2="145" class="typing-chart__axis" />
            <polyline
                v-if="!compact"
                :points="geometry.rawPolyline"
                class="typing-chart__raw"
                fill="none"
            />
            <polyline :points="geometry.wpmPolyline" class="typing-chart__wpm" fill="none" />
        </svg>
        <div v-if="!compact" class="typing-chart__legend f faic fjce g12">
            <span><i class="typing-chart__legend-mark typing-chart__legend-mark--wpm" /> WPM</span>
            <span><i class="typing-chart__legend-mark typing-chart__legend-mark--raw" /> Сырая</span>
        </div>
    </div>
</template>

<style scoped>
.typing-chart {
    gap: var(--gap-8);
}

.typing-chart--boxed {
    padding: var(--padding-12) var(--padding-12) var(--padding-8);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
}

.typing-chart svg {
    width: 100%;
    height: auto;
    overflow: visible;
}

.typing-chart--compact svg {
    height: 120px;
}

.typing-chart__axis {
    stroke: var(--divider-color);
    stroke-width: 1;
}

.typing-chart__wpm {
    stroke: var(--interactive-color);
    stroke-width: 3;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.typing-chart__raw {
    stroke: var(--text-muted);
    stroke-width: 2;
    stroke-dasharray: 5 5;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.typing-chart__legend {
    font-size: var(--font-size-12);
    color: var(--text-secondary);
}

.typing-chart__legend-mark {
    display: inline-block;
    width: 16px;
    height: 3px;
    margin-right: var(--padding-6);
    border-radius: var(--ui-radius);
    vertical-align: middle;
}

.typing-chart__legend-mark--wpm {
    background: var(--interactive-color);
}

.typing-chart__legend-mark--raw {
    background: var(--text-muted);
}
</style>