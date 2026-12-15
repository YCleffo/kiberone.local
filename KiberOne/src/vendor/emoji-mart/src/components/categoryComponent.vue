<template>
    <section
        ref="category"
        :class="{
            'emoji-mart-category': true,
            'emoji-mart-no-results': !hasResults
        }"
    >
        <div class="emoji-mart-category-label">
            <h3 class="emoji-mart-category-label">{{ i18n.categories[id] }}</h3>
        </div>

        <div v-if="!hasResults" class="f faic fjcc">
            <p>Эмодзи не найдены</p>
        </div>

        <template v-for="emoji in emojiObjects">
            <button
                v-if="emoji.canRender"
                :key="emoji.key"
                class="emoji-mart-emoji"
                :aria-label="emoji.ariaLabel"
                @click="onEmojiClick(emoji.targetEmoji)"
            >
                <img
                    v-if="shouldShowImages"
                    :src="`${basePath}/img/emoji/${emoji.unified}.png`"
                    width="24"
                    height="24"
                    loading="lazy"
                    decoding="async"
                />
            </button>
        </template>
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

const basePath = (import.meta.env?.BASE_URL || '/').replace(/\/+$/, '')
const activeSkin = computed(() => props.emojiProps?.skin || 1)

const emojiObjects = computed(() => {
    const skin = activeSkin.value
    return props.emojis.map((emoji) => {
        const skinned = emoji.getSkin ? emoji.getSkin(skin) : emoji
        const unified = (skinned.unified || emoji.unified || '').toLowerCase()
        return {
            key: `${emoji.id || emoji.short_name || 'em'}_${unified}`,
            targetEmoji: skinned,
            unified,
            canRender: !!unified,
            ariaLabel: skinned.short_names ? skinned.short_names.join(', ') : skinned.id || ''
        }
    })
})

const onEmojiClick = (targetEmoji) => {
    if (props.emojiProps?.onClick) {
        props.emojiProps.onClick(targetEmoji)
    }
}

const hasResults = computed(() => props.emojis.length > 0)

const categoryVisible = ref(false)
const categoryLoaded = ref(false)
const shouldShowImages = computed(() => categoryVisible.value || categoryLoaded.value)
const category = ref(null)
let observer = null

const markCategoryAsVisible = () => {
    categoryVisible.value = true
    categoryLoaded.value = true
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
.emoji-mart-category {
    content-visibility: auto;
    contain-intrinsic-size: 1px 250px;
}

.emoji-mart-emoji {
    content-visibility: auto;
    contain-intrinsic-size: 32px 32px;
}
</style>
