<script setup>
import AppIcon from '@/shared/ui/system/AppIcon.vue'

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
            class="attachment-button pointer f faic fjcc"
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
                <label class="attachment-menu__action f faic fjcc g6 pointer">
                    <AppIcon name="attach-image" />
                    <p>Фото</p>
                    <input
                        id="chat-attachment-image"
                        name="chat_attachment_image"
                        type="file"
                        accept="image/*"
                        title="Фото"
                        aria-label="Прикрепить фото"
                        hidden
                        @change="(e) => emit('change', e, 'image')"
                        multiple
                    />
                </label>
                <label class="attachment-menu__action f faic fjcc g6 pointer">
                    <AppIcon name="attach-audio" />
                    <p>Музыка</p>
                    <input
                        id="chat-attachment-audio"
                        name="chat_attachment_audio"
                        type="file"
                        accept="audio/*"
                        title="Музыка"
                        aria-label="Прикрепить музыку"
                        hidden
                        @change="(e) => emit('change', e, 'audio')"
                        multiple
                    />
                </label>
                <label class="attachment-menu__action f faic fjcc g6 pointer">
                    <AppIcon name="attach-video" />
                    <p>Видео</p>
                    <input
                        id="chat-attachment-video"
                        name="chat_attachment_video"
                        type="file"
                        accept="video/*"
                        title="Видео"
                        aria-label="Прикрепить видео"
                        hidden
                        @change="(e) => emit('change', e, 'video')"
                        multiple
                    />
                </label>
                <label class="attachment-menu__action f faic fjcc g6 pointer">
                    <AppIcon name="attach-doc" />
                    <p>Документы</p>
                    <input
                        id="chat-attachment-document"
                        name="chat_attachment_document"
                        type="file"
                        accept=".pdf,.doc,.docx,.txt"
                        title="Документы"
                        aria-label="Прикрепить документы"
                        hidden
                        @change="(e) => emit('change', e, 'document')"
                        multiple
                    />
                </label>
            </div>
        </transition>
    </div>
</template>
