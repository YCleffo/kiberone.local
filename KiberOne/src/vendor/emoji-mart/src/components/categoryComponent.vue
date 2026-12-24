<template>
    <section
        ref="category"
        :class="{
            'emoji-mart-category': true,
            'emoji-mart-no-results': !hasResults
        }"
    >
        <div class="emoji-mart-category-label">
            <h3>{{ i18n.categories[id] }}</h3>
        </div>

        <div v-if="!hasResults" class="f faic fjcc">
            <p>Эмодзи не найдены</p>
        </div>

        <template v-else-if="shouldRenderEmojis">
            <button
                v-for="emoji in emojiObjects"
                :key="emoji.key"
                type="button"
                class="emoji-mart-emoji"
                :class="{ 'emoji-mart-emoji-selected': id === 'search' && emoji.targetEmoji.id === emojiProps.selectedEmoji?.id }"
                :aria-label="emoji.ariaLabel"
                :title="emoji.ariaLabel"
                @click="onEmojiClick(emoji.targetEmoji)"
            >
                <span class="emoji-glyph" aria-hidden="true">{{ emoji.native }}</span>
            </button>
        </template>
        <div v-else class="emoji-mart-category-placeholder" :style="{ height: placeholderHeight }" aria-hidden="true" />
    </section>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue'

const props = defineProps({
    data: { type: Object, required: true },
    i18n: { type: Object, required: true },
    id: { type: String, required: true },
    name: { type: String, required: true },
    emojis: { type: Array, default: () => [] },
    emojiProps: { type: Object, required: true }
})

const activeSkin = computed(() => props.emojiProps?.skin || 1)

const emojiObjects = computed(() => {
    const skin = activeSkin.value
    return props.emojis.map((emoji) => {
        const skinned = emoji.getSkin ? emoji.getSkin(skin) : emoji
        return {
            key: `${emoji.id}_${skinned.unified}`,
            targetEmoji: skinned,
            native: skinned.native || '',
            ariaLabel: skinned.name || skinned.short_name || ''
        }
    }).filter((emoji) => emoji.native)
})

const onEmojiClick = (targetEmoji) => {
    if (props.emojiProps?.onClick) {
        props.emojiProps.onClick(targetEmoji)
    }
}

const hasResults = computed(() => props.emojis.length > 0)

const categoryVisible = ref(false)
const shouldRenderEmojis = computed(() => props.id === 'search' || categoryVisible.value)
const placeholderHeight = computed(() => `${Math.ceil(props.emojis.length / 9) * 36}px`)
const category = ref(null)
let observer = null

const markCategoryAsVisible = () => {
    categoryVisible.value = true
}

onMounted(() => {
    if (typeof IntersectionObserver === 'undefined') {
        markCategoryAsVisible()
        return
    }

    const callback = ([entry]) => {
        if (entry.isIntersecting) {
            markCategoryAsVisible()
            return
        }

        categoryVisible.value = false
    }

    const scrollRoot = category.value?.closest('.emoji-mart-scroll') || null
    observer = new IntersectionObserver(callback, {
        root: scrollRoot,
        rootMargin: '250px 0px',
        threshold: 0.01
    })

    nextTick(() => {
        if (category.value) {
            observer.observe(category.value)

            const rect = category.value.getBoundingClientRect()
            const rootRect = scrollRoot
                ? scrollRoot.getBoundingClientRect()
                : { top: 0, bottom: window.innerHeight }
            const inViewport = rect.top < rootRect.bottom && rect.bottom > rootRect.top
            if (inViewport) {
                markCategoryAsVisible()
            }
        }
    })
})

onBeforeUnmount(() => {
    if (observer) observer.disconnect()
})
</script>

<style scoped>
.emoji-mart-category-placeholder {
    grid-column: 1 / -1;
}

.emoji-glyph {
    display: block;
    font-family: var(--kiberone-emoji-font-family);
    font-size: clamp(18px, 7.3cqi, 26px);
    max-width: 100%;
    font-weight: 400;
    line-height: 1;
}
</style>
