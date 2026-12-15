<template>
    <div class="admin-summary-grid" :class="gridClass">
        <slot>
            <AppStatCard
                v-for="(item, idx) in items"
                :key="item.id || item.label || idx"
                :label="item.label"
                :value="item.value"
                :hint="item.hint || item.note"
                :is-active="activeId !== null && (item.id === activeId || item.key === activeId)"
                :clickable="clickable || Boolean($attrs.onItemClick)"
                @click="emit('item-click', item)"
            />
        </slot>
    </div>
</template>

<script setup>
import AppStatCard from '@/shared/ui/display/AppStatCard.vue'

defineProps({
    items: {
        type: Array,
        default: () => []
    },
    activeId: {
        type: [String, Number],
        default: null
    },
    clickable: {
        type: Boolean,
        default: false
    },
    gridClass: {
        type: [String, Array, Object],
        default: ''
    }
})

const emit = defineEmits(['item-click'])
</script>
<style scoped>
.admin-summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: var(--gap-12);
}

@media screen and (max-width: 768px) {
    .admin-summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: var(--gap-6);
    }
}
</style>
