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

const emit = defineEmits([
    'change',
    'mouse-move',
    'mouse-leave',
    'mouse-move-menu',
    'mouse-leave-menu'
])
</script>

<template>
    <div>
        <AppButton
            type="button"
            variant="ghost"
            size="sm"
            icon-only
            @mousemove="emit('mouse-move')"
            @mouseleave="emit('mouse-leave')"
        >
            <AppIcon name="paperclip" />
        </AppButton>
        <transition name="move__bottom">
            <div
                v-if="showAttachmentMenu"
                class="attachment-menu f fdc g6"
                @mousemove="emit('mouse-move-menu')"
                @mouseleave="emit('mouse-leave-menu')"
            >
                <AppButton
                    type="button"
                    variant="primary"
                    size="sm"
                    class="attachment-menu__action f faic fjcc g6"
                    @click="imageInputRef?.click()"
                >
                    <AppIcon name="attach-image" />
                    <span>Фото</span>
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
                    variant="primary"
                    size="sm"
                    class="attachment-menu__action f faic fjcc g6"
                    @click="audioInputRef?.click()"
                >
                    <AppIcon name="attach-audio" />
                    <span>Музыка</span>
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
                    variant="primary"
                    size="sm"
                    class="attachment-menu__action f faic fjcc g6"
                    @click="videoInputRef?.click()"
                >
                    <AppIcon name="attach-video" />
                    <span>Видео</span>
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
                    variant="primary"
                    size="sm"
                    class="attachment-menu__action f faic fjcc g6"
                    @click="documentInputRef?.click()"
                >
                    <AppIcon name="attach-doc" />
                    <span>Документы</span>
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
