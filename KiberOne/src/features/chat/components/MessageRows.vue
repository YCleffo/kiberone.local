<script setup>
import MessageItem from './MessageItem.vue'

const props = defineProps({
    rows: { type: Array, required: true },
    range: { type: Object, required: true },
    searchResultIds: { type: Object, required: true },
    activeSearchResultId: { type: Number, default: null },
    highlightedMessageId: { type: String, default: null },
    visibilityDirective: { type: Object, required: true },
    measureDirective: { type: Object, required: true }
})
const vMessageVisibility = props.visibilityDirective
const vMeasureRow = props.measureDirective
const emit = defineEmits(['message-mousedown', 'message-touchstart', 'media-loaded', 'reply-to-message', 'scroll-to-message'])
</script>

<template>
    <div class="message-virtual-window">
        <div
            v-if="range.before > 0"
            class="message-virtual-spacer"
            :style="{ height: `${range.before}px` }"
            aria-hidden="true"
        />
        <div
            v-for="row in rows"
            :key="row.key"
            v-measure-row="row.key"
            :data-virtual-row-key="row.key"
            :class="[
                'message-virtual-row',
                {
                    'message-virtual-day-following': row.type === 'day' && row.following,
                    'message-virtual-last-in-day': row.lastInDay
                }
            ]"
        >
            <div v-if="row.type === 'day'" class="day-separator f fjcc u__s">
                <p>{{ row.label }}</p>
            </div>
            <MessageItem
                v-else
                v-message-visibility
                :message="row.message"
                :class="{ 'message__item__content--highlight': highlightedMessageId === String(row.message.id) }"
                :is-search-result-message="searchResultIds.has(row.message.id)"
                :is-active-search-message="activeSearchResultId === row.message.id"
                @mousedown="emit('message-mousedown', $event, row.message.id)"
                @touchstart="emit('message-touchstart', row.message.id)"
                @media-loaded="emit('media-loaded')"
                @reply-to-message="emit('reply-to-message', $event)"
                @scroll-to-message="emit('scroll-to-message', $event)"
            />
        </div>
        <div
            v-if="range.after > 0"
            class="message-virtual-spacer"
            :style="{ height: `${range.after}px` }"
            aria-hidden="true"
        />
    </div>
</template>

<style scoped>
.message-virtual-row {
    display: flow-root;
    padding-bottom: var(--gap-6);
}

.message-virtual-last-in-day {
    padding-bottom: 0;
}

.message-virtual-day-following {
    padding-top: var(--padding-22);
}
</style>
