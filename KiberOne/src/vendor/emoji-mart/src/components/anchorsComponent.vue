<template>
    <div role="tablist" class="emoji-mart-anchors">
        <button
            v-for="category in categories"
            role="tab"
            type="button"
            :aria-label="i18n.categories[category.id] || category.name"
            :title="i18n.categories[category.id] || category.name"
            :aria-selected="category.id == activeCategory.id"
            :key="category.id"
            class="pointer f faic fjcc"
            :class="{
                'emoji-mart-anchor': true,
                'emoji-mart-anchor-selected': category.id == activeCategory.id
            }"
            :data-title="i18n.categories[category.id]"
            @click="$emit('click', category)"
        >
            <div aria-hidden="true" v-html="svgs[category.id]" />
            <span aria-hidden="true" class="emoji-mart-anchor-bar" />
        </button>
    </div>
</template>

<script>
import svgs from '../svgs'

export default {
    props: {
        i18n: {
            type: Object,
            required: true
        },
        color: {
            type: String
        },
        categories: {
            type: Array,
            required: true
        },
        activeCategory: {
            type: Object,
            default() {
                return {}
            }
        }
    },
    emits: ['click'],
    created() {
        this.svgs = svgs
    }
}
</script>
