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
const { selectResult, openChat } = useSearchNavigation({
    router,
    onSelect: () => emit('close')
})
</script>

<template>
    <div class="search-spotlight-results scrollbar--hidden">
        <AppLoading v-if="isLoading" text="Поиск..." class="search-spotlight-loading p-24" />
        <AppEmptyState
            v-else-if="errorMessage"
            :title="errorMessage"
            class="search-spotlight-empty p-24"
        />
        <template v-else>
            <div class="app-list-group">
                <SearchResultItem
                v-for="(item, index) in results"
                :key="`${item.type}-${item.id}`"
                :item="item"
                variant="spotlight"
                :is-selected="index === selectedIndex"
                @mouseenter="emit('hover', index)"
                @select="selectResult"
                @chat="openChat"
                />
            </div>

            <AppButton
                v-if="hasMore"
                variant="ghost"
                block
                class="search-spotlight-show-all mt-12"
                @click="emit('show-all')"
            >
                <template #icon-left>
                    <AppIcon name="search" size="18" />
                </template>
                <span>Показать все результаты</span>
            </AppButton>
        </template>
    </div>
</template>

<style scoped>
.search-spotlight-results {
    max-height: 450px;
    overflow-y: auto;
    padding: 0 var(--padding-12) var(--padding-12);
}

.p-24 {
    padding: var(--padding-24);
}
</style>
