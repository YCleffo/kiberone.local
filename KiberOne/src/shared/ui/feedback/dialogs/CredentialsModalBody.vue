<script setup>
import AppQrCode from '@/shared/ui/system/AppQrCode.vue'

defineProps({
    qrValue: { type: String, default: '' },
    qrLabel: { type: String, default: '' },
    qrCaption: { type: String, default: '' }
})
const emit = defineEmits(['close'])
</script>

<template>
    <div class="credentials-modal-body f fdc g24 form__container text-left">
        <slot name="description" />
        <div class="credentials-modal-body__box f fdc g12"><slot /></div>
        <slot name="warning" />
        <div v-if="qrValue" class="credentials-modal-body__box f fdc faic g12">
            <div class="credentials-modal-body__qr f faic fjcc">
                <AppQrCode :value="qrValue" :label="qrLabel" />
            </div>
            <span v-if="qrCaption" class="credentials-modal-body__caption">{{ qrCaption }}</span>
            <slot name="qr-actions" />
        </div>
        <slot name="notice" />
        <AppFormActions
            submit-text="Закрыть"
            submit-type="button"
            submit-variant="primary"
            @submit="emit('close')"
        />
    </div>
</template>

<style scoped>
.credentials-modal-body__box {
    width: 100%;
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--border-control);
}
.credentials-modal-body__qr {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--border-control);
}
.credentials-modal-body__caption {
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    text-align: center;
}
</style>
