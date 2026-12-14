<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import SearchResultItem from '@/shared/ui/navigation/lists/SearchResultItem.vue'
import { useSearchNavigation } from '@/shared/lib/composables/useSearchNavigation.js'

const route = useRoute()
const router = useRouter()
const query = ref(route.query.q || '')
const results = ref([])
const isLoading = ref(false)
const errorMessage = ref('')

const groupedResults = ref({})
let searchRequestId = 0

const performSearch = async () => {
    const searchText = query.value.trim()
    if (searchText.length < 2) {
        results.value = []
        groupedResults.value = {}
        errorMessage.value = ''
        return
    }

    if (route.query.q !== searchText) {
        router.replace({ query: { ...route.query, q: searchText } })
    }

    const requestId = ++searchRequestId
    isLoading.value = true
    errorMessage.value = ''
    try {
        const response = await api.get(apiConfig.staffSearch, {
            params: { q: searchText, full: 1 }
        })
        if (requestId !== searchRequestId) return
        if (response.data?.success) {
            results.value = response.data.data.results || []

            const groups = {}
            results.value.forEach((item) => {
                if (!groups[item.type]) {
                    groups[item.type] = []
                }
                groups[item.type].push(item)
            })
            groupedResults.value = groups
        } else {
            results.value = []
            groupedResults.value = {}
            errorMessage.value = 'Поиск временно недоступен'
        }
    } catch (e) {
        void e
        if (requestId !== searchRequestId) return
        results.value = []
        groupedResults.value = {}
        errorMessage.value = 'Не удалось выполнить поиск. Попробуйте еще раз.'
    } finally {
        if (requestId === searchRequestId) {
            isLoading.value = false
        }
    }
}

let debounceTimeout = null
watch(query, () => {
    clearTimeout(debounceTimeout)
    debounceTimeout = setTimeout(performSearch, 500)
})

onMounted(() => {
    if (query.value) {
        performSearch()
    }
})

onBeforeUnmount(() => {
    clearTimeout(debounceTimeout)
})

const { selectResult, quickAction, getIconForType, getTypeLabel, getTypeColor } =
    useSearchNavigation({ router })
</script>

<template>
    <div class="search-view f fdc g24">
        <div class="search-view-input-box box-container p-24 f fdc g12">
            <AppInput v-model="query" id="search-page-query" name="search_page_query" type="search"
                placeholder="Найти ученика, группу, задачу..." input-class="search-view-input"
                field-class="search-view-input-field f faic g12" autocomplete="off" autocorrect="off" autocapitalize="off"
                :spellcheck="false" autofocus>
                <template #prefix>
                    <AppIcon name="search" size="24" color="var(--blue__white)" class="text-blue-white" />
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
            v-else-if="results.length === 0 && query.length >= 2"
            icon="search"
            :title="`Ничего не найдено по запросу «${query}»`"
            description="Попробуйте изменить запрос"
            class="empty-state p-32"
        />

        <AppEmptyState
            v-else-if="query.length < 2"
            icon="search"
            title="Введите поисковый запрос"
            description="Поиск по ученикам, группам, сотрудникам и задачам (не менее 2 символов)"
            class="empty-state p-32"
        />

        <div v-else-if="results.length > 0" class="search-view-results f fdc g32">
            
            <div v-for="(items, type) in groupedResults" :key="type" class="search-category-block f fdc g12">
                <h3 class="search-category-title f faic g12 m-0" :style="{ color: getTypeColor(type) }">
                    <AppIcon :name="getIconForType(type)" size="20" />
                    {{ getTypeLabel(type) }}
                    <AppBadge variant="default" size="sm" class="category-badge f faic fjcc">{{ items.length }}</AppBadge>
                </h3>

                <div class="box-container p-0">
                    <SearchResultItem v-for="item in items" :key="item.id" :item="item" variant="view"
                        @select="selectResult" @quick-action="
                            ({ item: targetItem, action }) => quickAction(targetItem, action)
                        " />
                </div>
            </div>
        </div>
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
