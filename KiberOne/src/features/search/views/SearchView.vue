<script setup>
import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import SearchFilters from '@/features/search/components/SearchFilters.vue'
import SearchResultsGroups from '@/features/search/components/SearchResultsGroups.vue'
import { useStaffSearch } from '@/features/search/composables/useStaffSearch.js'
import { searchType } from '@/shared/lib/searchResultMeta.js'

const route = useRoute()
const router = useRouter()
const scroll = ref(null)
const { query, text, type, canSearch, results, groupedResults, moreTypes, isLoading, errorMessage, searchNow } =
    useStaffSearch({
        full: true,
        initialQuery: String(route.query.q || ''),
        initialType: route.query.type
    })

watch([text, type], ([q, category]) => {
    if (scroll.value) scroll.value.scrollTop = 0
    if (route.name !== 'search') return
    const params = { q: q || undefined, type: category || undefined }
    if (route.query.q !== params.q || route.query.type !== params.type) {
        router.replace({ query: params })
    }
})

watch(() => route.query, params => {
    if (route.name !== 'search') return
    const q = String(params.q || '')
    if (text.value !== q) query.value = q
    type.value = searchType(params.type)
})

const handleKeydown = event => {
    if (event.key === 'Enter' && !event.isComposing && !results.value.length) searchNow()
}

const showMore = category => {
    if (type.value) searchNow()
    else type.value = category
}
</script>

<template>
    <div class="search-view f fdc g12">
        <div class="search-view-input-box f fdc">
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
                @keydown="handleKeydown"
            />
        </div>

        <SearchFilters v-model="type" />
        <div ref="scroll" class="search-view-scroll scrollbar f fdc g12">
            <SearchResultsGroups
                v-if="results.length"
                :grouped-results="groupedResults"
                :query="text"
                :more-types="moreTypes"
                :loading="isLoading"
                @show-more="showMore"
            />
            <AppLoading v-if="isLoading" text="Ищем…" class="p-32" />
            <div v-else-if="errorMessage" class="f fdc faic g12 p-32">
                <span>{{ errorMessage }}</span>
                <AppButton variant="ghost" @click="searchNow">Повторить</AppButton>
            </div>
            <AppEmptyState
                v-else-if="!canSearch"
                icon="search"
                title="Введите хотя бы два символа"
                description="Ищите по имени, названию, почте или телефону"
                class="p-32"
            />
            <AppEmptyState
                v-else-if="!results.length"
                icon="search"
                :title="'Ничего не найдено по запросу «' + text + '»'"
                description="Измените запрос или выберите другую категорию"
                class="p-32"
            />
        </div>
    </div>
</template>

<style scoped>
.search-view {
    width: 100%;
    min-width: 0;
    min-height: 0;
    flex: 1 1 auto;
}

.search-view-input-box {
    flex-shrink: 0;
}

.search-view-scroll {
    flex: 1 1 auto;
    min-height: 0;
    min-width: 0;
    overflow: hidden auto;
    overscroll-behavior: contain;
    padding-bottom: var(--padding-24);
}

@media (max-width: 768px) {
    .search-view-scroll {
        padding-bottom: calc(var(--mobile-action-bottom) + var(--control-height-medium) + var(--gap-12));
    }
}

.search-view-scroll > * {
    flex-shrink: 0;
}

:deep(.search-view-input) {
    font-size: var(--font-size-14) !important;
    color: var(--interactive-color) !important;
}
</style>
