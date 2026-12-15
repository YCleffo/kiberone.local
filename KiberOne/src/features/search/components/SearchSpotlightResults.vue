<script setup>
import { useRouter } from 'vue-router'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import SearchResultItem from '@/shared/ui/navigation/lists/SearchResultItem.vue'
import { useSearchNavigation } from '@/shared/lib/composables/useSearchNavigation.js'

defineProps({
    results: {
        type: Array,
        default: () => []
    },
    selectedIndex: {
        type: Number,
        default: -1
    },
    isLoading: {
        type: Boolean,
        default: false
    },
    errorMessage: {
        type: String,
        default: ''
    },
    hasMore: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['close', 'hover', 'show-all'])

const router = useRouter()
const { selectResult, quickAction } = useSearchNavigation({
    router,
    onSelect: () => emit('close')
})
</script>

<template>
    <div class="search-spotlight-results scrollbar">
        <AppLoading v-if="isLoading" text="Поиск..." class="search-spotlight-loading p-24" />
        <AppEmptyState
            v-else-if="errorMessage"
            :title="errorMessage"
            class="search-spotlight-empty p-24"
        />
        <template v-else>
            <SearchResultItem
                v-for="(item, index) in results"
                :key="`${item.type}-${item.id}`"
                :item="item"
                variant="spotlight"
                :is-selected="index === selectedIndex"
                @mouseenter="emit('hover', index)"
                @select="selectResult"
                @quick-action="({ item: targetItem, action }) => quickAction(targetItem, action)"
            />

            <div
                v-if="hasMore"
                class="search-spotlight-item search-spotlight-show-all f faic fjcc pointer mt-12"
                @click="emit('show-all')"
            >
                <AppIcon name="search" size="18" />
                <span>Показать все результаты</span>
            </div>
        </template>
    </div>
</template>

<style scoped>
.search-spotlight-results {
    max-height: 450px;
    overflow-y: auto;
}

.search-spotlight-item {
    padding: var(--padding-12) var(--padding-24);
    box-shadow: 0 1px 0 var(--border__line);
    transition: background-color var(--motion-duration-standard);
}

.search-spotlight-item:last-child {
    box-shadow: none;
}

.p-24 {
    padding: var(--padding-24);
}

.search-spotlight-show-all {
    padding-top: var(--padding-12);
    color: var(--interactive-color);
    font-weight: 600;
    box-shadow: inset 0 1px 0 var(--border__line);
    gap: var(--gap-12);
}
</style>
