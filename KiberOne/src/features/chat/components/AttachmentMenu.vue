<script setup>
import { ref } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppFileInput from '@/shared/ui/forms/files/AppFileInput.vue'

const imageInputRef = ref(null)
const audioInputRef = ref(null)
const videoInputRef = ref(null)
const documentInputRef = ref(null)

defineProps({
    showAttachmentMenu: {
        type: Boolean,
        required: true
    }
})

const emit = defineEmits(['change'])
</script>

<template>
    <div class="attachment-menu-anchor">
        <AppButton
            type="button"
            variant="ghost"
            size="sm"
            icon-only
            title="Прикрепить файл"
            aria-label="Прикрепить файл"
        >
            <AppIcon name="paperclip" />
        </AppButton>
        <transition name="attachment-fade">
            <div
                v-if="showAttachmentMenu"
                class="attachment-menu f faic g6"
            >
                <AppButton
                    type="button"
                    variant="ghost"
                    size="sm"
                    icon-only
                    title="Фото"
                    aria-label="Прикрепить фото"
                    @click="imageInputRef?.click()"
                >
                    <AppIcon name="attach-image" />
                </AppButton>
                <AppFileInput
                    ref="imageInputRef"
                    id="chat-attachment-image"
                    name="chat_attachment_image"
                    accept="image/*"
                    title="Фото"
                    aria-label="Прикрепить фото"
                    hidden
                    @change="(e) => emit('change', e, 'image')"
                    multiple
                />
                <AppButton
                    type="button"
                    variant="ghost"
                    size="sm"
                    icon-only
                    title="Музыка"
                    aria-label="Прикрепить музыку"
                    @click="audioInputRef?.click()"
                >
                    <AppIcon name="attach-audio" />
                </AppButton>
                <AppFileInput
                    ref="audioInputRef"
                    id="chat-attachment-audio"
                    name="chat_attachment_audio"
                    accept="audio/*"
                    title="Музыка"
                    aria-label="Прикрепить музыку"
                    hidden
                    @change="(e) => emit('change', e, 'audio')"
                    multiple
                />
                <AppButton
                    type="button"
                    variant="ghost"
                    size="sm"
                    icon-only
                    title="Видео"
                    aria-label="Прикрепить видео"
                    @click="videoInputRef?.click()"
                >
                    <AppIcon name="attach-video" />
                </AppButton>
                <AppFileInput
                    ref="videoInputRef"
                    id="chat-attachment-video"
                    name="chat_attachment_video"
                    accept="video/*"
                    title="Видео"
                    aria-label="Прикрепить видео"
                    hidden
                    @change="(e) => emit('change', e, 'video')"
                    multiple
                />
                <AppButton
                    type="button"
                    variant="ghost"
                    size="sm"
                    icon-only
                    title="Документы"
                    aria-label="Прикрепить документы"
                    @click="documentInputRef?.click()"
                >
                    <AppIcon name="attach-doc" />
                </AppButton>
                <AppFileInput
                    ref="documentInputRef"
                    id="chat-attachment-document"
                    name="chat_attachment_document"
                    accept=".pdf,.doc,.docx,.txt"
                    title="Документы"
                    aria-label="Прикрепить документы"
                    hidden
                    @change="(e) => emit('change', e, 'document')"
                    multiple
                />
            </div>
        </transition>
    </div>
</template>


<style scoped>
.attachment-fade-enter-active,
.attachment-fade-leave-active {
    transition: opacity var(--motion-duration-quick) linear;
}

.attachment-fade-enter-from,
.attachment-fade-leave-to {
    opacity: 0;
}
</style>
