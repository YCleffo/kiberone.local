<script setup>
import { useRouter } from 'vue-router'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import SearchResultItem from '@/shared/ui/navigation/lists/SearchResultItem.vue'
import {
    getSearchResultTypeColor,
    useSearchNavigation
} from '@/shared/lib/composables/useSearchNavigation.js'
import { getSearchResultIcon, getSearchResultLabel } from '@/shared/lib/searchResultMeta.js'

defineProps({
    groupedResults: {
        type: Object,
        required: true
    }
})

const router = useRouter()
const { selectResult, openChat } = useSearchNavigation({ router })
</script>

<template>
    <div class="search-results-groups f fdc g12">
        <div
            v-for="(items, type) in groupedResults"
            :key="type"
            class="search-category-block f fdc g12"
        >
            <h3
                class="search-category-title f faic g12 m-0"
                :style="{ color: getSearchResultTypeColor(type) }"
            >
                <AppIcon :name="getSearchResultIcon(type)" size="20" />
                {{ getSearchResultLabel(type, { full: true }) }}
                <AppBadge variant="secondary" size="sm" pill class="category-badge">
                    {{ items.length }}
                </AppBadge>
            </h3>

            <div class="app-list-group">
                <SearchResultItem
                    v-for="item in items"
                    :key="`${item.type}-${item.id}`"
                    :item="item"
                    variant="view"
                    @select="selectResult"
                    @chat="openChat"
                />
            </div>
        </div>
    </div>
</template>

<style scoped>
.search-category-title {
    font-size: var(--font-size-18);
    font-weight: 600;
}
</style>
