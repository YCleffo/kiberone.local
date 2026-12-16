<template>
    <AppInput
        :id="newPasswordId"
        :model-value="newPassword"
        type="password"
        :name="newPasswordName"
        :autocomplete="autocomplete"
        :placeholder="newPasswordPlaceholder"
        :required="required"
        :minlength="minlength"
        :label="newPasswordLabel"
        :error="newPasswordError"
        class="restore-field"
        @update:model-value="emit('update:newPassword', $event)"
    />

    <AppInput
        :id="confirmPasswordId"
        :model-value="confirmPassword"
        type="password"
        :name="confirmPasswordName"
        :autocomplete="autocomplete"
        :placeholder="confirmPasswordPlaceholder"
        :required="required"
        :minlength="minlength"
        :label="confirmPasswordLabel"
        :error="confirmPasswordError"
        class="restore-field"
        @update:model-value="emit('update:confirmPassword', $event)"
    />
</template>

<script setup>
defineProps({
    newPassword: {
        type: String,
        default: ''
    },
    confirmPassword: {
        type: String,
        default: ''
    },
    newPasswordId: {
        type: String,
        default: 'new-password'
    },
    confirmPasswordId: {
        type: String,
        default: 'confirm-password'
    },
    newPasswordName: {
        type: String,
        default: 'newPassword'
    },
    confirmPasswordName: {
        type: String,
        default: 'confirmPassword'
    },
    newPasswordLabel: {
        type: String,
        default: 'Новый пароль'
    },
    confirmPasswordLabel: {
        type: String,
        default: 'Повторите новый пароль'
    },
    newPasswordPlaceholder: {
        type: String,
        default: '******************'
    },
    confirmPasswordPlaceholder: {
        type: String,
        default: '******************'
    },
    minlength: {
        type: [Number, String],
        default: 8
    },
    required: {
        type: Boolean,
        default: true
    },
    autocomplete: {
        type: String,
        default: 'new-password'
    },
    newPasswordError: {
        type: String,
        default: ''
    },
    confirmPasswordError: {
        type: String,
        default: ''
    }
})

const emit = defineEmits(['update:newPassword', 'update:confirmPassword'])
</script>
