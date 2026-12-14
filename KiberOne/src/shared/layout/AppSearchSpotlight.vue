<script setup>
import { ref, onMounted, onUnmounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import SearchResultItem from '@/shared/ui/navigation/lists/SearchResultItem.vue'
import { useSearchNavigation } from '@/shared/lib/composables/useSearchNavigation.js'

const props = defineProps({
    isOpen: {
        type: Boolean,
        default: true
    }
})

const emit = defineEmits(['close'])

const router = useRouter()
const query = ref('')
const results = ref([])
const totalCount = ref(0)
const isLoading = ref(false)
const errorMessage = ref('')
const selectedIndex = ref(-1)
const inputRef = ref(null)
const pointerStartedOnBackdrop = ref(false)

let debounceTimeout = null
let searchRequestId = 0

const setBodyLock = (locked) => {
    document.body.classList.toggle('search-spotlight-open', locked)
}

watch(
    () => props.isOpen,
    (newVal) => {
        if (newVal) {
            setBodyLock(true)
            setTimeout(() => {
                if (inputRef.value) inputRef.value.focus()
            }, 100) // small delay for transition to start
        } else {
            setBodyLock(false)
            query.value = ''
            results.value = []
            totalCount.value = 0
            errorMessage.value = ''
        }
    }
)

const performSearch = async () => {
    const searchText = query.value.trim()
    if (searchText.length < 2) {
        results.value = []
        totalCount.value = 0
        errorMessage.value = ''
        return
    }
    const requestId = ++searchRequestId
    isLoading.value = true
    errorMessage.value = ''
    try {
        const response = await api.get(apiConfig.staffSearch, { params: { q: searchText } })
        if (requestId !== searchRequestId) return
        if (response.data?.success) {
            results.value = response.data.data.results || []
            totalCount.value = response.data.data.totalCount || 0
            selectedIndex.value = -1
        } else {
            results.value = []
            totalCount.value = 0
            errorMessage.value = 'Поиск временно недоступен'
        }
    } catch (e) {
        void e
        if (requestId !== searchRequestId) return
        results.value = []
        totalCount.value = 0
        errorMessage.value = 'Не удалось выполнить поиск'
    } finally {
        if (requestId === searchRequestId) {
            isLoading.value = false
        }
    }
}

watch(query, () => {
    clearTimeout(debounceTimeout)
    debounceTimeout = setTimeout(performSearch, 300)
})

const close = () => {
    emit('close')
}

const handleBackdropPointerDown = (event) => {
    pointerStartedOnBackdrop.value = event.target === event.currentTarget
}

const handleBackdropClick = (event) => {
    const shouldClose =
        pointerStartedOnBackdrop.value && event.target === event.currentTarget
    pointerStartedOnBackdrop.value = false
    if (shouldClose) close()
}

const showAllResults = () => {
    router.push({ name: 'search', query: { q: query.value } })
    close()
}

const handleKeydown = (e) => {
    if (e.key === 'Escape') {
        close()
        return
    }
    if (results.value.length === 0) return

    if (e.key === 'ArrowDown') {
        e.preventDefault()
        selectedIndex.value = (selectedIndex.value + 1) % results.value.length
    } else if (e.key === 'ArrowUp') {
        e.preventDefault()
        selectedIndex.value =
            selectedIndex.value <= 0 ? results.value.length - 1 : selectedIndex.value - 1
    } else if (e.key === 'Enter') {
        e.preventDefault()
        if (selectedIndex.value >= 0 && selectedIndex.value < results.value.length) {
            selectResult(results.value[selectedIndex.value])
        } else if (totalCount.value > 0 && query.value.trim().length >= 2) {
            showAllResults()
        }
    }
}

const { selectResult, quickAction } = useSearchNavigation({
    router,
    onSelect: () => close()
})

onMounted(() => {
    document.addEventListener('keydown', handleKeydown)
    setBodyLock(props.isOpen)
    setTimeout(() => {
        if (inputRef.value) inputRef.value.focus()
    }, 100)
})

onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown)
    setBodyLock(false)
    clearTimeout(debounceTimeout)
})
</script>

<template>
    <teleport to="body">
        <Transition name="dropdown-fade">
            <div v-if="isOpen" class="search-spotlight-overlay f faic fjcc" @pointerdown="handleBackdropPointerDown"
                @click="handleBackdropClick">
                <div class="search-spotlight-container f fdc" @click.stop>
                    <div class="search-spotlight-header f faic g12">
                        <AppIcon name="search" size="24" color="var(--blue__white)" class="blue-white" />
                        <input ref="inputRef" v-model="query" id="global-search-query" name="global_search_query"
                            type="text" placeholder="Поиск по ученикам, группам, сотрудникам..."
                            class="search-spotlight-input w-100" autocomplete="off" autocorrect="off"
                            autocapitalize="off" spellcheck="false" />
                        <AppButton @click="close" class="close__btn f faic fjcc" aria-label="Закрыть окно">
                            <AppIcon name="close-frame" size="36" color="var(--blue__white)" viewBox="0 0 36 36" />
                            <AppIcon name="close-cross" size="18" color="var(--blue__white)" class="close__btn__cross"
                                viewBox="0 0 36 36" />
                        </AppButton>
                    </div>

                    <div class="search-spotlight-results scroll" v-if="results.length > 0 || isLoading || errorMessage">
                        <AppLoading v-if="isLoading" text="Поиск..." class="search-spotlight-loading p-24" />
                        <AppEmptyState v-else-if="errorMessage" :title="errorMessage" class="search-spotlight-empty p-24" />
                        <template v-else>
                            <SearchResultItem v-for="(item, index) in results" :key="index" :item="item"
                                variant="spotlight" :is-selected="index === selectedIndex"
                                @mouseenter="selectedIndex = index" @select="selectResult" @quick-action="
                                    ({ item: targetItem, action }) =>
                                        quickAction(targetItem, action)
                                " />

                            <div v-if="totalCount > results.length"
                                class="search-spotlight-item search-spotlight-show-all f faic fjcc pointer mt-12"
                                @click="showAllResults">
                                <span>Показать все результаты ({{ totalCount }})</span>
                            </div>
                        </template>
                    </div>
                    <AppEmptyState v-else-if="query.length >= 2" title="Ничего не найдено" class="search-spotlight-empty p-24" />
                </div>
            </div>
        </Transition>
    </teleport>
</template>

<style scoped>
.search-spotlight-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: var(--overlay-backdrop);
    -webkit-backdrop-filter: blur(5px);
    backdrop-filter: blur(5px);
    z-index: 9999;
    padding: var(--padding-24);
}

.search-spotlight-container {
    background-color: var(--surface-raised);
    border-radius: 16px;
    width: 100%;
    max-width: 650px;
    box-shadow: 0 10px 40px var(--black-mutted-3);
    overflow: hidden;
    margin-top: -15vh;
}

.search-spotlight-header {
    padding: var(--padding-12) var(--padding-24);
    box-shadow: 0 1px 0 var(--border__line);
}

.search-spotlight-input {
    background: var(--transparent);
    font-size: 18px;
    color: var(--blue__white);
    outline: none;
}

.search-spotlight-input::placeholder {
    color: var(--text-second-color);
}

.search-spotlight-btn-close {
    background: var(--transparent);
    padding: 0;
}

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

.search-spotlight-item.is-selected {
    background-color: var(--main-color-mutted-1);
}

.p-24 {
    padding: var(--padding-24);
}

.search-spotlight-show-all {
    padding-top: var(--padding-12);
    color: var(--interactive-color);
    font-weight: 600;
    box-shadow: inset 0 1px 0 var(--border__line);
}
</style>

<style>
.search-spotlight-open {
    overflow: hidden;
}
</style>

