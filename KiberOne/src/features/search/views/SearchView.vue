<script setup>
import { onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import SearchResultsGroups from '@/features/search/components/SearchResultsGroups.vue'
import { useStaffSearch } from '@/features/search/composables/useStaffSearch.js'

const route = useRoute()
const router = useRouter()
const { query, results, groupedResults, hasMore, isLoading, errorMessage, searchNow } = useStaffSearch({
    full: true,
    debounceMs: 250,
    initialQuery: String(route.query.q || '')
})

watch(query, (value) => {
    const searchText = value.trim()
    if (route.query.q !== searchText) {
        router.replace({ query: { ...route.query, q: searchText } })
    }
})

watch(() => route.query.q, (value) => {
    if (String(value || '') !== query.value.trim()) query.value = String(value || '')
})

onMounted(() => {
    if (query.value.trim()) {
        searchNow(query.value)
    }
})
</script>

<template>
    <div class="search-view f fdc g24">
        <div class="search-view-input-box p-24 f fdc g12">
            <AppSearchBar
                v-model="query"
                id="search-page-query"
                name="search_page_query"
                placeholder="Имя, название, почта или телефон"
                aria-label="Поиск по сайту"
                :maxlength="100"
                input-class="search-view-input"
                :icon-size="24"
                autocomplete="off"
                autofocus
            />
        </div>

        <AppLoading v-if="isLoading" text="Ищем..." class="p-32" />

        <AppEmptyState
            v-else-if="errorMessage"
            icon="search"
            :title="errorMessage"
            class="empty-state p-32"
        />

        <AppEmptyState
            v-else-if="results.length === 0 && query.trim().length >= 2"
            icon="search"
            :title="`Ничего не найдено по запросу «${query.trim()}»`"
            description="Попробуйте изменить запрос"
            class="empty-state p-32"
        />

        <AppEmptyState
            v-else-if="query.trim().length < 2"
            icon="search"
            title="Введите поисковый запрос"
            description="Ученики, родители, сотрудники, группы, модули, домашние задания и записи календаря. Введите не менее двух символов."
            class="empty-state p-32"
        />

        <SearchResultsGroups
            v-else-if="results.length > 0"
            :grouped-results="groupedResults"
            class="search-view-results"
        />
        <p v-if="hasMore && !isLoading" class="text__gray">
            Показано до 50 результатов в каждой категории. Уточните запрос.
        </p>
    </div>
</template>

<style scoped>
.search-view {
    max-width: 1000px;
    margin: 0 auto;
    width: 100%;
}

:deep(.search-view-input) {
    font-size: var(--font-size-20) !important;
    color: var(--interactive-color) !important;
}
</style>
