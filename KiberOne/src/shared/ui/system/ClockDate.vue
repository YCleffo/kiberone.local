<script setup>
import { ref, onBeforeUnmount, onMounted } from 'vue'

const time = ref('')
const dayOfWeek = ref('')
const day = ref('')
const month = ref('')
let timeInterval = null

const updateTime = () => {
    const now = new Date()

    const timeFormatter = new Intl.DateTimeFormat('ru-RU', {
        hour: '2-digit',
        minute: '2-digit'
    })
    time.value = timeFormatter.format(now)

    const dayOfWeekFormatter = new Intl.DateTimeFormat('ru-RU', { weekday: 'long' })
    const dayFormatter = new Intl.DateTimeFormat('ru-RU', { day: 'numeric' })
    const monthFormatter = new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'long' })

    dayOfWeek.value = dayOfWeekFormatter.format(now)
    day.value = dayFormatter.format(now)
    month.value = monthFormatter.format(now).split(' ')[1]
}

onMounted(() => {
    updateTime()
    timeInterval = setInterval(updateTime, 1000)
})

onBeforeUnmount(() => {
    if (timeInterval) {
        clearInterval(timeInterval)
        timeInterval = null
    }
})
</script>

<template>
    <div>
        <p class="f faic fjcc fnw-w g12 clock__date u__s">
            <span>{{ dayOfWeek }}</span>
            <span :class="'boldy'">{{ day }}</span>
            <span>{{ month }}</span>
            <span :class="'boldy'">|</span>
            <span :class="'boldy'">{{ time }}</span>
        </p>
    </div>
</template>
<style scoped>
.clock__date {
    color: var(--interactive-color);
    font-size: clamp(14px, 1.35vw, 20px);
    gap: clamp(4px, 0.8vw, 12px);
    white-space: nowrap;
}

.boldy {
    font-size: clamp(23px, 2.65vw, 40px);
    font-variant-numeric: tabular-nums;
}

@media all and (max-width: 768px) {
    .clock__date {
        font-size: clamp(13px, 3vw, 17px);
    }

    .boldy {
        font-size: clamp(22px, 5vw, 32px);
    }
}
</style>
