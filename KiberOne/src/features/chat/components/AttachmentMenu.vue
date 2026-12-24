<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppFileInput from '@/shared/ui/forms/files/AppFileInput.vue'
import AppDropdown from '@/shared/ui/navigation/menus/AppDropdown.vue'

const props = defineProps({
    modelValue: { type: Boolean, required: true }
})

const emit = defineEmits(['update:modelValue', 'change'])
const inputs = new Map()
const attachmentTypes = [
    { type: 'image', label: 'Фото', icon: 'attach-image', accept: 'image/*' },
    { type: 'audio', label: 'Музыка', icon: 'attach-audio', accept: 'audio/*' },
    { type: 'video', label: 'Видео', icon: 'attach-video', accept: 'video/*' },
    { type: 'document', label: 'Документы', icon: 'attach-doc', accept: '.pdf,.doc,.docx,.txt' }
]

function registerInput(type, input) {
    if (input) inputs.set(type, input)
    else inputs.delete(type)
}

function selectFile(type) {
    inputs.get(type)?.click()
    emit('update:modelValue', false)
}

function handleEscape(event) {
    if (!props.modelValue) return
    event.preventDefault()
    event.stopPropagation()
    emit('update:modelValue', false)
}
</script>

<template>
    <div class="attachment-menu-anchor if f-sh" @keydown.esc="handleEscape">
        <AppDropdown
            :model-value="modelValue"
            menu-class="chat-attachment-menu"
            menu-top="auto"
            @update:model-value="emit('update:modelValue', $event)"
        >
            <template #header="{ isOpen }">
                <AppButton
                    type="button"
                    variant="ghost"
                    size="sm"
                    icon-only
                    :aria-expanded="isOpen"
                    aria-label="Прикрепить файл"
                    hint-u="Прикрепить файл"
                >
                    <AppIcon name="paperclip" size="18" />
                </AppButton>
            </template>
            <AppButton
                v-for="item in attachmentTypes"
                :key="item.type"
                type="button"
                variant="unstyled"
                class="content__menu__item f faic w-100"
                @click="selectFile(item.type)"
            >
                <AppIcon :name="item.icon" size="16" />
                <span class="content__menu__label">{{ item.label }}</span>
            </AppButton>
        </AppDropdown>
        <AppFileInput
            v-for="item in attachmentTypes"
            :id="`chat-attachment-${item.type}`"
            :key="item.type"
            :ref="(input) => registerInput(item.type, input)"
            :name="`chat_attachment_${item.type}`"
            :accept="item.accept"
            :aria-label="item.label"
            hidden
            multiple
            @change="emit('change', $event, item.type)"
        />
    </div>
</template>
