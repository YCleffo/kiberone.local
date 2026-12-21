<script setup>
import { formatFileSize } from '@/shared/media/fileHelpers.js'
import { computed } from 'vue'
import { normalizeFileItem } from '@/shared/media/useFileItems.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const props = defineProps({
    attachments: {
        type: Array,
        required: true,
        default: () => []
    }
})

const emit = defineEmits(['remove', 'retry', 'edit-image'])

const fileItems = computed(() =>
    props.attachments.filter(Boolean).map((source, index) => ({
        ...normalizeFileItem(source, index),
        source
    }))
)

const getPreviewUrl = (file) => file.preview || file.url || ''
const getExtensionLabel = (file) => (file.extension || 'file').slice(0, 4).toUpperCase()
const getSizeLabel = (file) => {
    if (file.sizeFormatted) return file.sizeFormatted
    if (file.formattedSize) return file.formattedSize
    if (file.sizeLabel) return file.sizeLabel
    return file.size ? formatFileSize(file.size) : ''
}
const isVisualPreview = (file) => Boolean((file.isImage || file.isVideo) && getPreviewUrl(file))
</script>

<template>
    <div v-if="fileItems.length > 0" class="attached-files f faic">
        <div
            v-for="file in fileItems"
            :key="file.id"
            class="attached-file"
            :class="{
                'is-uploading': file.status === 'uploading',
                'has-error': file.status === 'error'
            }"
        >
            <img
                v-if="isVisualPreview(file)"
                :src="getPreviewUrl(file)"
                :alt="file.name"
                class="attached-file__media"
            />
            <div v-else class="attached-file__icon f fdc faic fjcc">
                <AppIcon :name="file.icon || 'file-txt'" :size="34" />
                <span class="attached-file__ext">{{ getExtensionLabel(file) }}</span>
            </div>

            <span v-if="getSizeLabel(file)" class="attached-file__size">
                {{ getSizeLabel(file) }}
            </span>

            <span v-if="file.status === 'uploading'" class="attached-file__progress">
                {{ file.progress }}%
            </span>

            <AppButton
                v-if="file.status === 'error'"
                type="button"
                variant="ghost"
                size="sm"
                icon-only
                class="attached-file__btn attached-file__btn--retry"
                aria-label="Повторить"
                title="Повторить"
                @click.stop="emit('retry', file.source.id ?? file.id)"
            >
                <AppIcon name="refresh" :size="14" />
            </AppButton>

            <AppButton
                type="button"
                variant="ghost"
                size="sm"
                icon-only
                class="attached-file__btn attached-file__btn--remove"
                aria-label="Удалить"
                title="Удалить"
                @click.stop="emit('remove', file.source.id ?? file.id)"
            >
                <AppIcon name="trash" :size="14" />
            </AppButton>
            <AppButton
                v-if="
                    file.isImage &&
                    file.source.preview &&
                    file.status !== 'uploading' &&
                    !file.source.mediaId
                "
                type="button"
                variant="ghost"
                size="sm"
                icon-only
                class="attached-file__btn attached-file__btn--edit"
                aria-label="Редактировать изображение"
                title="Редактировать изображение"
                @click.stop="emit('edit-image', file.source)"
            >
                <AppIcon name="edit" :size="14" />
            </AppButton>
        </div>
    </div>
</template>

<style scoped>
.attached-files {
    width: 100%;
    min-width: 0;
    flex-wrap: nowrap;
    gap: var(--gap-6);
    overflow-x: auto;
    padding-bottom: var(--padding-4);
}

.attached-file {
    position: relative;
    flex: 0 0 72px;
    width: 72px;
    height: 72px;
    border-radius: var(--ui-radius);
    overflow: hidden;
    background: var(--surface-subtle);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--border-control);
}

.attached-file__media {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.attached-file__icon {
    width: 100%;
    height: 100%;
    gap: var(--gap-4);
}

.attached-file__ext {
    padding: var(--padding-4) var(--padding-6);
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    color: var(--text-primary);
    font-size: var(--font-size-10);
    font-weight: 700;
    line-height: 1;
    box-shadow: inset 0 0 0 1px var(--border-color-card);
}

.attached-file__size {
    position: absolute;
    right: 4px;
    bottom: 4px;
    max-width: calc(100% - 8px);
    padding: var(--padding-4) var(--padding-6);
    border-radius: var(--ui-radius);
    background: var(--black-mutted-6);
    color: var(--white);
    font-size: var(--font-size-10);
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.attached-file__progress {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--black-mutted-6);
    color: var(--white);
    font-size: var(--font-size-12);
    font-weight: 700;
}

.attached-file__btn {
    --icon-button-size: 24px;
    position: absolute;
    top: 4px;
    right: 4px;
    z-index: 2;
    color: var(--white);
    background: var(--black-mutted-6);
}

.attached-file__btn--retry {
    top: 32px;
}
.attached-file__btn--edit {
    left: 4px;
    right: auto;
}

.attached-file.has-error {
    box-shadow: inset 0 0 0 1px var(--status-danger-file-outline);
}
</style>
