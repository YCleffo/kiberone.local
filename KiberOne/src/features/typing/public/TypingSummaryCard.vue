<script setup>
// Карточка «Рекорды печати»: статистика за сегодня + компактный график WPM.
// Используется в дневнике ученика и в карточке ученика; список рекордов передаётся слотом.
import TypingChart from './TypingChart.vue'

defineProps({
    // { todayCount, todayBestWpm, bestWpm, bestAccuracy, chartPoints }
    summary: {
        type: Object,
        required: true
    }
})
</script>

<template>
    <section class="typing-summary-card f fdc g12">
        <div class="f faic fjcsb g12 fw-w">
            <div>
                <h3>Рекорды печати</h3>
                <p>
                    Тренировок сегодня: {{ summary.todayCount }} · лучший результат
                    {{ Math.round(summary.todayBestWpm) }} слов/мин
                </p>
            </div>
            <div class="f faic g12 fw-w">
                <span class="app-chip app-chip--solid">
                    Рекорд: {{ Math.round(summary.bestWpm) }} слов/мин
                </span>
                <span class="app-chip app-chip--solid">
                    Точность: {{ Math.round(summary.bestAccuracy) }}%
                </span>
            </div>
        </div>
        <TypingChart :geometry="summary.chartPoints" label="График рекордов печати" compact />
        <slot />
    </section>
</template>

<style scoped>
.typing-summary-card {
    width: 100%;
    padding: var(--padding-16) var(--padding-24);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.typing-summary-card h3 {
    font-size: var(--font-size-18);
    font-weight: 700;
}

.typing-summary-card p {
    margin-top: var(--padding-4);
    font-size: var(--font-size-13);
    color: var(--text-secondary);
}
</style>