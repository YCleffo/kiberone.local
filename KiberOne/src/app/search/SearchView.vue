<script setup>
import { onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import SearchResultsGroups from '@/features/search/components/SearchResultsGroups.vue'
import { useStaffSearch } from '@/features/search/composables/useStaffSearch.js'

const route = useRoute()
const router = useRouter()
const { query, results, groupedResults, isLoading, errorMessage, searchNow } = useStaffSearch({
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

onMounted(() => {
    if (query.value.trim()) {
        searchNow(query.value)
    }
})
</script>

<template>
    <div class="search-view f fdc g24">
        <div class="search-view-input-box box-container p-24 f fdc g12">
            <AppInput
                v-model="query"
                id="search-page-query"
                name="search_page_query"
                type="search"
                placeholder="Найти ученика, группу, задачу..."
                input-class="search-view-input"
                field-class="search-view-input-field f faic g12"
                autocomplete="off"
                autocorrect="off"
                autocapitalize="off"
                :spellcheck="false"
                autofocus
            >
                <template #prefix>
                    <AppIcon
                        name="search"
                        size="24"
                        color="var(--blue__white)"
                        class="text-blue-white"
                    />
                </template>
            </AppInput>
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
            description="Поиск по ученикам, группам, сотрудникам и задачам (не менее 2 символов)"
            class="empty-state p-32"
        />

        <SearchResultsGroups
            v-else-if="results.length > 0"
            :grouped-results="groupedResults"
            class="search-view-results"
        />
    </div>
</template>

<style scoped>
.search-view {
    max-width: 1000px;
    margin: 0 auto;
    width: 100%;
}

:deep(.search-view-input) {
    outline: none;
    background: var(--transparent);
    font-size: 20px;
    color: var(--blue__white);
    padding: var(--padding-6) var(--padding-12);
}
</style>
