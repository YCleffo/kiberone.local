<script setup>
import { useModalStore } from '@/shared/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'
import HomeworkAttachmentsModalBody from '@/features/homework/components/HomeworkAttachmentsModalBody.vue'

const props = defineProps({
    attachments: { type: Array, default: () => [] },
    attachedFile: { type: String, default: null }
})

const safeAttachments = () => {
    const list = Array.isArray(props.attachments) ? props.attachments.filter((a) => a && a.url) : []

    if (list.length === 0 && props.attachedFile) {
        return [{ url: props.attachedFile, original_name: 'Прикреплённый файл' }]
    }

    return list
}

const handleClick = () => {
    const files = safeAttachments()
    if (files.length === 0) {
        const errorStore = useErrorModalStore()
        errorStore.openErrorModal('Прикрепленный файл отсутствует', 3000)
    } else {
        const modalStore = useModalStore()
        modalStore.openModal('Прикрепленные файлы', HomeworkAttachmentsModalBody, {
            attachments: files
        })
    }
}
</script>

<template>
    <div class="homework-attachments f fdc g6">
        <AppButton
            variant="secondary"
            class="homework-attachments__button f faic fjcc g6"
            @click="handleClick"
        >
            Прикрепленные файлы
            <AppIcon name="download" color="var(--main-color)" size="18" />
        </AppButton>
    </div>
</template>
