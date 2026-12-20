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
    emptyDescription: {
        type: String,
        default: 'Новые задания появятся здесь после выдачи преподавателем.'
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
    <div v-if="homeworks.length > 0" class="table__group__grid grid homework-list__grid">
        <HomeworkCard
            v-for="homework in homeworks"
            :key="homework.id"
            :homework="homework"
            v-bind="cardProps"
        >
            <template #actions="slotProps">
                <slot name="actions" v-bind="slotProps" />
            </template>
            <template #submission-form="slotProps">
                <slot name="submission-form" v-bind="slotProps" />
            </template>
        </HomeworkCard>
    </div>

    <div v-else class="homework-list__empty">
        <div :class="['homework-list__empty-inner', emptyClass]">
            <slot name="empty">
                <AppEmptyState icon="files" :title="emptyText" :description="emptyDescription" />
            </slot>
        </div>
    </div>
</template>

<style scoped>
.homework-list__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: stretch;
    gap: var(--gap-12);
    width: 100%;
    padding: 0 0 var(--padding-12);
}

.homework-list__grid:has(> :only-child) {
    grid-template-columns: minmax(0, 1fr);
}

.homework-list__empty {
    display: flex;
    justify-content: center;
    width: 100%;
    padding: var(--padding-24) 0;
}

.homework-list__empty-inner {
    width: 100%;
    display: flex;
    justify-content: center;
}

@media (max-width: 1040px) {
    .homework-list__grid {
        grid-template-columns: minmax(0, 1fr);
        gap: var(--gap-10);
        padding-bottom: var(--padding-12);
    }

    .homework-list__empty {
        padding: var(--padding-12) 0;
    }
}
</style>
