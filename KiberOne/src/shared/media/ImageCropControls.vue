<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'

defineProps({ disabled: Boolean })
const emit = defineEmits(['rotate', 'flip', 'zoom'])
const controls = [
    { label: '−90°', hint: 'Повернуть влево', event: 'rotate', value: -90 },
    { label: '+90°', hint: 'Повернуть вправо', event: 'rotate', value: 90 },
    { label: '↔', hint: 'Отразить по горизонтали', event: 'flip', value: 'horizontal' },
    { label: '↕', hint: 'Отразить по вертикали', event: 'flip', value: 'vertical' },
    { label: '−', hint: 'Уменьшить', event: 'zoom', value: -0.1 },
    { label: '+', hint: 'Увеличить', event: 'zoom', value: 0.1 }
]
</script>

<template>
    <div class="image-crop-controls f faic fjcc g6 fw-w">
        <AppButton
            v-for="control in controls"
            :key="control.hint"
            variant="outline"
            size="sm"
            class="image-crop-control"
            :aria-label="control.hint"
            :hint-u="control.hint"
            :disabled="disabled"
            @click="emit(control.event, control.value)"
        >
            {{ control.label }}
        </AppButton>
    </div>
</template>

<style scoped>
.image-crop-control.btn {
    width: var(--control-height-medium);
    min-width: var(--control-height-medium);
    height: var(--control-height-medium);
    padding: 0;
    font-size: var(--font-size-14);
}
</style>
