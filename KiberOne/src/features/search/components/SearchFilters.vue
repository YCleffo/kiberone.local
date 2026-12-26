<script setup>
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import { searchFilters } from '@/shared/lib/searchResultMeta.js'

const type = defineModel({ type: String, required: true })
</script>

<template>
    <AppTabs
        v-model="type"
        class="search-filters"
        :items="searchFilters"
        aria-label="Категории поиска"
        size="sm"
    />
</template>

<style scoped>
.search-filters {
    display: grid;
    grid-template-columns: repeat(8, minmax(0, 1fr));
    flex: none;
}

.search-filters :deep(.app-tabs__item) {
    padding: 0 var(--padding-4);
    text-transform: none;
    font-size: var(--font-size-12);
    font-weight: 500;
}

@container page (width < 820px) {
    .search-filters {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}

@container page (width < 352px) {
    .search-filters {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
