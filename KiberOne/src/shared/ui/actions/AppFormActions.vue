<script setup>
import { computed, inject, ref } from 'vue'
import AppDialogActions from './AppDialogActions.vue'

const props = defineProps({
    submitText: {
        type: String,
        default: 'Сохранить'
    },
    cancelText: {
        type: String,
        default: ''
    },
    deleteText: {
        type: String,
        default: ''
    },
    loading: {
        type: Boolean,
        default: false
    },
    disabled: {
        type: Boolean,
        default: false
    },
    disabledDelete: {
        type: Boolean,
        default: false
    },
    disabledCancel: {
        type: Boolean,
        default: false
    },
    submitVariant: {
        type: String,
        default: 'primary'
    },
    cancelVariant: {
        type: String,
        default: 'danger'
    },
    deleteVariant: {
        type: String,
        default: 'danger'
    },
    submitType: {
        type: String,
        default: 'submit'
    },
    size: {
        type: String,
        default: 'large',
        validator: (val) => ['large', 'small'].includes(val)
    },
    height: {
        type: [String, Number],
        default: null
    },
    sticky: {
        type: Boolean,
        default: true
    },
    actionsClass: {
        type: [String, Array, Object],
        default: ''
    },
    confirmDelete: {
        type: Boolean,
        default: false
    },
    confirmTitle: {
        type: String,
        default: 'Подтвердите удаление'
    },
    confirmMessage: {
        type: String,
        default: 'Вы уверены, что хотите выполнить удаление? Это действие нельзя будет отменить.'
    },
    confirmVariant: {
        type: String,
        default: 'danger'
    },
    confirmButtonText: {
        type: String,
        default: 'Удалить'
    },
    deleteLoading: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['submit', 'cancel', 'delete'])
const formId = inject('app-form-id', null)

const isConfirmOpen = ref(false)

const handleDeleteClick = () => {
    if (props.confirmDelete) {
        isConfirmOpen.value = true
    } else {
        emit('delete')
    }
}

const handleConfirmedDelete = () => {
    emit('delete')
}

const computedButtonMetrics = computed(() => {
    const isSmall = props.height === 44 || props.height === '44' || props.size === 'small'
    return {
        size: isSmall ? 'md' : 'lg',
        class: isSmall ? 'w-100' : 'f-s-16 w-100'
    }
})
</script>

<template>
    <AppDialogActions
        class="f g12 w-100 app-form-actions"
        :class="[sticky ? 'sticky__bottom' : '', actionsClass]"
    >
        <slot name="prepend" />

        <slot>
            <AppButton
                v-if="deleteText"
                type="button"
                :variant="deleteVariant"
                :size="computedButtonMetrics.size"
                :class="computedButtonMetrics.class"
                :disabled="loading || disabledDelete"
                @click="handleDeleteClick"
            >
                <slot name="delete-text">{{ deleteText }}</slot>
            </AppButton>

            <AppButton
                v-if="cancelText"
                type="button"
                :variant="cancelVariant"
                :size="computedButtonMetrics.size"
                :class="computedButtonMetrics.class"
                :disabled="loading || disabledCancel"
                @click="emit('cancel')"
            >
                <slot name="cancel-text">{{ cancelText }}</slot>
            </AppButton>

            <AppButton
                v-if="submitText"
                :type="submitType"
                :form="formId"
                :variant="submitVariant"
                :size="computedButtonMetrics.size"
                :class="computedButtonMetrics.class"
                :loading="loading"
                :disabled="disabled"
                @click="emit('submit')"
            >
                <slot name="submit-text">{{ submitText }}</slot>
            </AppButton>
        </slot>

        <slot name="append" />

        <AppConfirmDialog
            v-if="confirmDelete"
            v-model="isConfirmOpen"
            :title="confirmTitle"
            :message="confirmMessage"
            :variant="confirmVariant"
            :confirm-text="confirmButtonText"
            :loading="deleteLoading"
            @confirm="handleConfirmedDelete"
        />
    </AppDialogActions>
</template>
