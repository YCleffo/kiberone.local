<script setup>
import { useRouter } from 'vue-router'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import SearchResultItem from '@/shared/ui/navigation/lists/SearchResultItem.vue'
import {
    getSearchResultTypeColor,
    useSearchNavigation
} from '@/shared/lib/composables/useSearchNavigation.js'
import { getSearchResultIcon, getSearchResultLabel } from '@/app/search/searchResultMeta.js'

defineProps({
    groupedResults: {
        type: Object,
        required: true
    }
})

const emit = defineEmits(['select', 'quick-action'])

const router = useRouter()
const { selectResult, quickAction } = useSearchNavigation({ router })

const handleSelect = (item) => {
    selectResult(item)
    emit('select', item)
}

const handleQuickAction = (item, action) => {
    quickAction(item, action)
    emit('quick-action', { item, action })
}
</script>

<template>
    <div class="search-results-groups f fdc g32">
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
                <AppBadge variant="default" size="sm" class="category-badge f faic fjcc">
                    {{ items.length }}
                </AppBadge>
            </h3>

            <div class="box-container p-0">
                <SearchResultItem
                    v-for="item in items"
                    :key="`${item.type}-${item.id}`"
                    :item="item"
                    variant="view"
                    @select="handleSelect"
                    @quick-action="
                        ({ item: targetItem, action }) => handleQuickAction(targetItem, action)
                    "
                />
            </div>
        </div>
    </div>
</template>

<style scoped>
.search-category-title {
    font-size: 18px;
    font-weight: 600;
}

.category-badge {
    background: var(--bg-body);
    color: var(--text__gray);
    border-radius: 12px;
    padding: var(--padding-6) var(--padding-6);
    font-size: 14px;
}
</style>
