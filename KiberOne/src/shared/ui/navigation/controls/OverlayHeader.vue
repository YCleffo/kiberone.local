<script setup>
import AppIcon from '@/shared/ui/system/AppIcon.vue'
defineProps({ title: { type: String, default: '' }, showBack: { type: Boolean, default: true } })
const emit = defineEmits(['back'])
</script>
<template>
    <div class="overlay-header f faic">
        <AppButton v-if="showBack" class="btn-back f faic g4 pointer u__s" @click="emit('back')">
            <AppIcon name="arrow-down" class="chevron-right rotated-left" />
            <span>Назад</span>
        </AppButton>
        <span class="overlay-title u__s">{{ title }}</span>
    </div>
</template>
<style scoped>
.overlay-header {
    position: relative;
    min-height: var(--control-height-standard);
    padding: 0 var(--padding-12);
    background: var(--surface-primary);
    box-shadow: inset 0 -1px 0 var(--divider-color);
    justify-content: center;
}
.btn-back {
    position: absolute;
    left: var(--padding-12);
    top: 50%;
    transform: translateY(-50%);
    background: var(--transparent);
    color: var(--interactive-color);
    font-size: var(--font-size-13);
    font-weight: 600;
}
.overlay-title {
    font-size: var(--font-size-15);
    font-weight: 700;
    color: var(--interactive-color);
    text-align: center;
    flex: 1;
}
.rotated-left {
    transform: rotate(90deg);
}
</style>
