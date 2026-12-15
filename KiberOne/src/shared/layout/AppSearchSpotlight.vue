<script setup>
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import SearchSpotlightResults from '@/features/search/components/SearchSpotlightResults.vue'
import { useStaffSearch } from '@/features/search/composables/useStaffSearch.js'
import { useSearchNavigation } from '@/shared/lib/composables/useSearchNavigation.js'

const props = defineProps({
    isOpen: {
        type: Boolean,
        default: true
    }
})

const emit = defineEmits(['close'])

const router = useRouter()
const { query, results, hasMore, isLoading, errorMessage, reset } = useStaffSearch({
    debounceMs: 200,
    cacheTtlMs: 30000
})
const selectedIndex = ref(-1)
const inputRef = ref(null)
const pointerStartedOnBackdrop = ref(false)

let focusTimer = null

const { selectResult } = useSearchNavigation({
    router,
    onSelect: () => close()
})

const setBodyLock = (locked) => {
    document.body.classList.toggle('search-spotlight-open', locked)
}

const focusInput = () => {
    clearTimeout(focusTimer)
    focusTimer = setTimeout(() => {
        inputRef.value?.focus()
    }, 60)
}

watch(
    () => props.isOpen,
    (newVal) => {
        if (newVal) {
            setBodyLock(true)
            focusInput()
        } else {
            setBodyLock(false)
            reset()
            selectedIndex.value = -1
        }
    }
)

watch(results, () => {
    selectedIndex.value = -1
})

const close = () => {
    reset()
    emit('close')
}

const handleBackdropPointerDown = (event) => {
    pointerStartedOnBackdrop.value = event.target === event.currentTarget
}

const handleBackdropClick = (event) => {
    const shouldClose = pointerStartedOnBackdrop.value && event.target === event.currentTarget
    pointerStartedOnBackdrop.value = false
    if (shouldClose) close()
}

const showAllResults = () => {
    const searchText = query.value.trim()
    if (searchText.length >= 2) {
        router.push({ name: 'search', query: { q: searchText } })
    }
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
        } else if (query.value.trim().length >= 2) {
            showAllResults()
        }
    }
}

onMounted(() => {
    document.addEventListener('keydown', handleKeydown)
    setBodyLock(props.isOpen)
    focusInput()
})

onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown)
    setBodyLock(false)
    clearTimeout(focusTimer)
})
</script>

<template>
    <teleport to="body">
        <Transition name="dropdown-fade">
            <div
                v-if="isOpen"
                class="search-spotlight-overlay f faic fjcc"
                @pointerdown="handleBackdropPointerDown"
                @click="handleBackdropClick"
            >
                <div class="search-spotlight-container f fdc" @click.stop>
                    <div class="search-spotlight-header f faic g12">
                        <AppIcon
                            name="search"
                            size="24"
                            color="var(--blue__white)"
                            class="blue-white"
                        />
                        <input
                            ref="inputRef"
                            v-model="query"
                            id="global-search-query"
                            name="global_search_query"
                            type="text"
                            placeholder="Поиск по ученикам, группам, сотрудникам..."
                            class="search-spotlight-input w-100"
                            autocomplete="off"
                            autocorrect="off"
                            autocapitalize="off"
                            spellcheck="false"
                        />
                        <AppButton
                            @click="close"
                            class="close__btn f faic fjcc"
                            aria-label="Закрыть окно"
                        >
                            <AppIcon
                                name="close-frame"
                                size="36"
                                color="var(--blue__white)"
                                viewBox="0 0 36 36"
                            />
                            <AppIcon
                                name="close-cross"
                                size="18"
                                color="var(--blue__white)"
                                class="close__btn__cross"
                                viewBox="0 0 36 36"
                            />
                        </AppButton>
                    </div>

                    <SearchSpotlightResults
                        v-if="results.length > 0 || isLoading || errorMessage"
                        :results="results"
                        :selected-index="selectedIndex"
                        :is-loading="isLoading"
                        :error-message="errorMessage"
                        :has-more="hasMore"
                        @hover="selectedIndex = $event"
                        @close="close"
                        @show-all="showAllResults"
                    />
                    <AppEmptyState
                        v-else-if="query.trim().length >= 2"
                        title="Ничего не найдено"
                        class="search-spotlight-empty p-24"
                    />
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

.p-24 {
    padding: var(--padding-24);
}
</style>

<style>
.search-spotlight-open {
    overflow: hidden;
}
</style>
