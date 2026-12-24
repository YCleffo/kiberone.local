<script setup>
import { computed } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { useChatStore } from '@/features/chat/stores/chatStore.js'
import { describeMessageReference, getMessageReferenceAuthor } from '../lib/messagePayload.js'

const props = defineProps({
    reference: { type: Object, required: true },
    ownerDirection: { type: String, default: '' },
    contextLabel: { type: String, default: '' },
    clickable: { type: Boolean, default: false }
})
const emit = defineEmits(['activate'])
const chatStore = useChatStore()

const source = computed(() => {
    const reference = props.reference
    const original = (!reference.chat_id || Number(reference.chat_id) === Number(chatStore.currentChat?.id)) &&
        chatStore.messages?.find((message) => String(message.id) === String(reference.id))
    if (!original) return reference
    return {
        ...reference,
        direction: original.direction,
        user_id: original.user_id,
        sender_id: original.sender_id,
        sender_name: original.sender_name,
        user: original.user,
        attachments: reference.attachments || original.attachments
    }
})

const author = computed(() => getMessageReferenceAuthor(
    source.value, chatStore.currentChat, props.ownerDirection, chatStore.students
))
const preview = computed(() => describeMessageReference(source.value))
</script>

<template>
    <component
        :is="clickable ? AppButton : 'span'"
        :type="clickable ? 'button' : undefined"
        class="message-quote f fdc falis g2"
        :class="{ 'message-quote--button': clickable }"
        @click.stop="clickable && emit('activate')"
    >
        <span class="message-quote__author">
            <span v-if="contextLabel" class="message-quote__label">{{ contextLabel }} </span>{{ author }}
        </span>
        <span class="message-quote__preview f faic g4">
            <AppIcon v-if="preview.icon" :name="preview.icon" size="14" />
            <span class="message-quote__text">{{ preview.text }}</span>
        </span>
    </component>
</template>
