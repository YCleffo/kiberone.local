<template>
    <div
        v-if="totalPages > 1"
        class="pagination-container f faic fjcc g6 u__s"
        role="navigation"
        aria-label="Пагинация"
    >
        <AppButton
            class="pagination-btn pointer"
            :disabled="currentPage <= 1"
            aria-label="Предыдущая страница"
            @click="goToPage(currentPage - 1)"
        >
            <AppIcon
                name="arrow-down"
                size="20"
                color="currentColor"
                style="transform: rotate(90deg)"
            />
        </AppButton>

        <AppButton
            v-for="(page, idx) in pages"
            :key="idx"
            class="pagination-btn pagination-page-btn pointer"
            :class="{ active: currentPage === page, disabled: page === '...' }"
            :disabled="page === '...'"
            :aria-current="currentPage === page ? 'page' : undefined"
            @click="handlePageClick(page)"
        >
            {{ page }}
        </AppButton>

        <AppButton
            class="pagination-btn pointer"
            :disabled="currentPage >= totalPages"
            aria-label="Следующая страница"
            @click="goToPage(currentPage + 1)"
        >
            <AppIcon
                name="arrow-down"
                size="20"
                color="currentColor"
                style="transform: rotate(-90deg)"
            />
        </AppButton>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { calculatePaginationPages } from '@/shared/lib/composables/usePagination.js'

const props = defineProps({
    currentPage: {
        type: Number,
        required: true,
        default: 1
    },
    totalPages: {
        type: Number,
        required: true,
        default: 1
    },
    maxVisible: {
        type: Number,
        default: 7
    }
})

const emit = defineEmits(['update:currentPage', 'change'])

const pages = computed(() =>
    calculatePaginationPages(props.currentPage, props.totalPages, props.maxVisible)
)

const goToPage = (page) => {
    const target = Math.max(1, Math.min(props.totalPages, Number(page) || 1))
    if (target !== props.currentPage) {
        emit('update:currentPage', target)
        emit('change', target)
    }
}

const handlePageClick = (page) => {
    if (page !== '...') {
        goToPage(page)
    }
}
</script>
