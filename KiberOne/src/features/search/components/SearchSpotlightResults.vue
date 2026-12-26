<script setup>
import { useRouter } from 'vue-router'
import { computed, ref } from 'vue'
import SearchResultItem from '@/shared/ui/navigation/lists/SearchResultItem.vue'
import { useSearchNavigation } from '@/shared/lib/composables/useSearchNavigation.js'

const props = defineProps({
    results: {
        type: Array,
        default: () => []
    },
    query: { type: String, required: true },
    isLoading: {
        type: Boolean,
        default: false
    },
    errorMessage: {
        type: String,
        default: ''
    }
})

const orderedResults = computed(() => {
    const term = props.query.toLowerCase()
    const rank = item => {
        const name = item.title?.toLowerCase() || ''
        if (name === term) return 0
        if (name.startsWith(term)) return 1
        return name.includes(term) ? 2 : 3
    }
    return [...props.results].sort((a, b) => rank(a) - rank(b))
})

const emit = defineEmits(['close', 'retry'])
const list = ref(null)
defineExpose({ rows: () => Array.from(list.value?.querySelectorAll('[data-search-result]') || []) })

const router = useRouter()
const { selectResult, openChat } = useSearchNavigation({
    router,
    onSelect: () => emit('close')
})
</script>

<template>
    <div ref="list" class="search-spotlight-results scrollbar" aria-live="polite">
        <AppLoading v-if="isLoading" text="Ищем…" class="p-24" />
        <div v-else-if="errorMessage" class="f fdc faic g12 p-24">
            <span>{{ errorMessage }}</span>
            <AppButton variant="ghost" @click="emit('retry')">Повторить</AppButton>
        </div>
        <AppEmptyState
            v-else-if="query.length < 2"
            title="Введите хотя бы два символа"
            class="p-24"
        />
        <AppEmptyState
            v-else-if="!results.length"
            title="Ничего не найдено"
            description="Измените запрос или выберите другую категорию"
            class="p-24"
        />
        <div v-else class="app-list-group">
            <SearchResultItem
                v-for="item in orderedResults"
                :key="`${item.type}-${item.id}`"
                :item="item"
                :query="query"
                variant="spotlight"
                @select="selectResult"
                @chat="openChat"
            />
        </div>
    </div>
</template>

<style scoped>
.search-spotlight-results {
    max-height: 450px;
    min-height: 0;
    overscroll-behavior: contain;
    overflow-y: auto;
    padding: var(--padding-6) var(--padding-12) var(--padding-12);
}

.p-24 {
    padding: var(--padding-24);
}
</style>
