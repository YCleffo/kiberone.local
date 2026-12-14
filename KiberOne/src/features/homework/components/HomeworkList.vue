<script setup>
import HomeworkCard from './HomeworkCard.vue'

defineProps({
    homeworks: {
        type: Array,
        default: () => []
    },
    emptyText: {
        type: String,
        default: 'Домашних заданий пока нет'
    },
    emptyClass: {
        type: [String, Array, Object],
        default: 'f fjcc w-100 mt-5'
    },
    cardProps: {
        type: Object,
        default: () => ({})
    }
})
</script>

<template>
    <div v-if="homeworks.length > 0" class="table__group__grid grid">
        <HomeworkCard v-for="homework in homeworks" :key="homework.id" :homework="homework" v-bind="cardProps">
            <template #actions="slotProps">
                <slot name="actions" v-bind="slotProps" />
            </template>
            <template #submission-form="slotProps">
                <slot name="submission-form" v-bind="slotProps" />
            </template>
        </HomeworkCard>
    </div>

    <div v-else :class="emptyClass">
        <slot name="empty">
            <AppEmptyState icon="files" :title="emptyText" />
        </slot>
    </div>
</template>

<style scoped>
.table__group__grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: var(--gap-24);
    padding: var(--padding-24) 0;
}
</style>
