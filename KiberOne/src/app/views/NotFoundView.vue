<template>
    <div class="not-found h-100 f fdc faic fjcc u__s">
        <h1 class="not-found__code">404</h1>
        <AppEmptyState
            title="Страница не найдена"
            :description="`Переход на главную через ${countdown} сек...`"
        >
            <template #action>
                <AppButton to="/" variant="primary">На главную</AppButton>
            </template>
        </AppEmptyState>
    </div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'

const router = useRouter()
const countdown = ref(5)
let timer = null

onMounted(() => {
    timer = setInterval(() => {
        if (countdown.value > 1) {
            countdown.value--
        } else {
            clearInterval(timer)
            router.push('/')
        }
    }, 1000)
})

onBeforeUnmount(() => {
    clearInterval(timer)
})
</script>
<style scoped>
.not-found {
    text-align: center;
    padding: var(--padding-24);
}

.not-found__code {
    font-size: 180px;
    line-height: 1;
}

@media all and (max-width: 768px) {
    .not-found__code {
        font-size: 96px;
    }
}
</style>
