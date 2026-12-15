<script setup>
import { nextTick, ref, watch } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { formatFileSize } from '@/shared/media/fileHelpers.js'

const props = defineProps({
    files: { type: Array, default: () => [] },
    viewMode: {
        type: String,
        default: 'list',
        validator: (value) => ['list', 'grid'].includes(value)
    },
    selectedIds: { type: Object, default: () => new Set() },
    selectable: { type: Boolean, default: true },
    showActions: { type: Boolean, default: true },
    previewable: { type: Boolean, default: true },
    downloadable: { type: Boolean, default: true },
    editable: { type: Boolean, default: false },
    deletable: { type: Boolean, default: false },
    retryable: { type: Boolean, default: false },
    imageEditable: { type: Boolean, default: false },
    editingId: { type: [String, Number], default: null },
    editName: { type: String, default: '' },
    emptyText: { type: String, default: 'Файлы не прикреплены' },
    tone: {
        type: String,
        default: 'default',
        validator: (value) => ['default', 'attached'].includes(value)
    }
})

const emit = defineEmits([
    'toggle-select',
    'open',
    'download',
    'start-edit',
    'update:editName',
    'save-edit',
    'cancel-edit',
    'remove',
    'retry',
    'edit-image',
    'contextmenu'
])

const editInputRef = ref(null)

const isSelected = (file) =>
    props.selectedIds?.has(String(file.id)) || props.selectedIds?.has(file.id)
const getPreviewUrl = (file) => file.preview || file.url || ''
const getExtensionLabel = (file) => (file.extension || 'FILE').slice(0, 5).toUpperCase()
const getSizeLabel = (file) =>
    file.sizeFormatted || file.formattedSize || file.sizeLabel || formatFileSize(file.size)
const getItemClass = (file) => ({
    selected: isSelected(file),
    'is-grid': props.viewMode === 'grid',
    'is-loading': file.status === 'uploading',
    'has-error': file.status === 'error'
})

const focusEditInput = () => {
    nextTick(() => {
        const el = Array.isArray(editInputRef.value) ? editInputRef.value[0] : editInputRef.value
        if (el && typeof el.focus === 'function') {
            el.focus()
            el.select()
        }
    })
}

watch(
    () => props.editingId,
    (id) => {
        if (id !== null && id !== undefined) focusEditInput()
    }
)
</script>

<template>
    <div
        v-if="files.length"
        :class="[
            viewMode === 'grid' ? 'file-items-view-grid' : 'file-items-view-list',
            `file-items-view--${tone}`,
            'w-100'
        ]"
    >
        <article
            v-for="file in files"
            :key="file.id"
            class="file-item-card"
            role="button"
            tabindex="0"
            :class="getItemClass(file)"
            @click="emit('toggle-select', file)"
            @dblclick.stop="emit('open', file)"
            @keydown.enter.prevent="emit('open', file)"
            @keydown.space.prevent="emit('toggle-select', file)"
            @contextmenu.prevent="emit('contextmenu', { event: $event, file })"
        >
            <span
                v-if="selectable"
                class="file-item-select relative"
                @click.stop="emit('toggle-select', file)"
            >
                <AppIcon name="checkbox-frame" size="22" />
                <AppIcon
                    name="checkbox-check"
                    size="22"
                    class="file-item-check-active"
                    :class="{ active: isSelected(file) }"
                />
            </span>

            <span class="file-item-preview f faic fjcc">
                <img
                    v-if="file.isImage && getPreviewUrl(file)"
                    :src="getPreviewUrl(file)"
                    :alt="file.name"
                    class="file-item-thumb"
                />
                <span v-else class="file-item-icon-wrap f faic fjcc">
                    <AppIcon :name="file.icon" size="38" viewBox="0 0 20 24" />
                    <span class="file-item-icon-ext">{{ getExtensionLabel(file) }}</span>
                </span>

                <span
                    v-if="file.status === 'uploading'"
                    class="file-item-upload-overlay f faic fjcc"
                >
                    {{ file.progress }}%
                </span>
            </span>

            <span class="file-item-info">
                <span v-if="editingId === file.id" class="file-item-edit f faic g4" @click.stop>
                    <input
                        :id="`file-item-name-${file.id}`"
                        ref="editInputRef"
                        :value="editName"
                        :name="`file_item_name_${file.id}`"
                        type="text"
                        class="file-item-input"
                        autocomplete="off"
                        placeholder="Название файла"
                        aria-label="Название файла"
                        @input="emit('update:editName', $event.target.value)"
                        @keydown.enter.stop="emit('save-edit', file)"
                        @keydown.esc.stop="emit('cancel-edit')"
                        @keydown.space.stop
                        @blur="emit('save-edit', file)"
                    />
                    <span class="file-item-ext">{{
                        file.extension ? `.${file.extension}` : ''
                    }}</span>
                </span>
                <span v-else class="file-item-name" :title="file.name">{{ file.name }}</span>
                <span class="file-item-meta">
                    {{ file.extension ? file.extension.toUpperCase() : 'FILE' }}
                    <template v-if="file.size"> · {{ getSizeLabel(file) }}</template>
                </span>
            </span>

            <span v-if="showActions" class="file-item-actions f faic g6" @click.stop>
                <AppButton
                    v-if="retryable && file.status === 'error'"
                    type="button"
                    class="file-item-action-btn f faic fjcc"
                    aria-label="Повторить"
                    title="Повторить"
                    @click="emit('retry', file)"
                >
                    <AppIcon name="refresh" size="18" />
                </AppButton>
                <AppButton
                    v-if="previewable && file.url"
                    type="button"
                    class="file-item-action-btn f faic fjcc"
                    aria-label="Открыть"
                    title="Открыть"
                    @click="emit('open', file)"
                >
                    <AppIcon name="eye" size="18" />
                </AppButton>
                <AppButton
                    v-if="downloadable && file.url"
                    type="button"
                    class="file-item-action-btn f faic fjcc"
                    aria-label="Скачать"
                    title="Скачать"
                    @click="emit('download', file)"
                >
                    <AppIcon name="download" size="18" />
                </AppButton>
                <AppButton
                    v-if="imageEditable && file.isImage && file.status !== 'error'"
                    type="button"
                    class="file-item-action-btn f faic fjcc"
                    aria-label="Редактировать изображение"
                    title="Редактировать изображение"
                    @click="emit('edit-image', file)"
                >
                    <AppIcon name="edit" size="18" />
                </AppButton>
                <AppButton
                    v-if="editable"
                    type="button"
                    class="file-item-action-btn f faic fjcc"
                    aria-label="Переименовать"
                    title="Переименовать"
                    @click="emit('start-edit', file)"
                >
                    <AppIcon name="edit" size="18" />
                </AppButton>
                <AppButton
                    v-if="deletable"
                    type="button"
                    class="file-item-action-btn is-danger f faic fjcc"
                    aria-label="Удалить"
                    title="Удалить"
                    @click="emit('remove', file)"
                >
                    <AppIcon name="trash" size="18" />
                </AppButton>
            </span>
        </article>
    </div>

    <div v-else class="file-items-empty f faic fjcc">
        {{ emptyText }}
    </div>
</template>
<style scoped>
.file-items-view-list {
    display: grid;
    gap: var(--gap-6);
}

.file-items-view-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(168px, 1fr));
    gap: var(--gap-12);
}

.file-item-card {
    width: 100%;
    min-height: 76px;
    display: grid;
    grid-template-columns: auto 48px minmax(0, 1fr) auto;
    align-items: center;
    gap: var(--gap-12);
    padding: var(--padding-12);
    border-radius: 8px;
    background: var(--surface-raised);
    color: var(--text-primary);
    text-align: left;
    cursor: pointer;
    transition:
        border-color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard),
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        transform var(--motion-duration-quick) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--black-mutted-1);
}

.file-item-card:hover,
.file-item-card:focus-visible {
    box-shadow:
        inset 0 0 0 1px var(--main-color-mutted-4),
        0 8px 20px var(--main-color-mutted-1);
    outline: none;
}

.file-item-card.selected {
    background: var(--main-color-mutted-1);
    box-shadow:
        inset 0 0 0 1px var(--main-color-mutted-3),
        0 6px 18px var(--main-color-mutted-1);
}

.file-item-card.is-grid {
    min-height: 184px;
    grid-template-columns: 1fr auto;
    grid-template-rows: auto 72px minmax(48px, 1fr) auto;
    align-items: start;
}

.file-item-card.is-grid .file-item-preview {
    grid-column: 1 / -1;
    justify-self: center;
}

.file-item-card.is-grid .file-item-info {
    grid-column: 1 / -1;
    align-items: center;
    text-align: center;
}

.file-item-card.is-grid .file-item-actions {
    grid-column: 1 / -1;
    justify-content: center;
}

.file-item-select {
    width: 22px;
    height: 22px;
    color: var(--blue__white);
    flex-shrink: 0;
}

.file-item-check-active {
    position: absolute;
    inset: 0;
    opacity: 0;
    color: var(--interactive-color);
    transition: opacity var(--motion-duration-quick) var(--motion-ease-standard);
}

.file-item-check-active.active {
    opacity: 1;
}

.file-item-preview {
    position: relative;
    width: 48px;
    height: 48px;
    border-radius: 8px;
    overflow: hidden;
    background: var(--surface-subtle);
    color: var(--interactive-color);
}

.file-item-thumb {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.file-item-icon-wrap {
    position: relative;
    width: 42px;
    height: 52px;
}

.file-item-icon-ext {
    position: absolute;
    left: 50%;
    bottom: 8px;
    transform: translateX(-50%);
    max-width: 32px;
    padding: var(--padding-6) var(--padding-6);
    border-radius: 4px;
    background: var(--main-color);
    color: var(--white);
    font-size: 8px;
    font-weight: 800;
    line-height: 1;
}

.file-item-upload-overlay {
    position: absolute;
    inset: 0;
    z-index: 1;
    background: var(--black-mutted-6);
    color: var(--white);
    font-size: 12px;
    font-weight: 700;
}

.file-item-info {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: var(--gap-6);
}

.file-item-name {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--text-primary);
    font-weight: 700;
    font-size: 14px;
}

.file-item-meta,
.file-item-ext {
    color: var(--text-secondary);
    font-size: 12px;
}

.file-item-edit {
    min-width: 0;
}

.file-item-input {
    min-width: 0;
    width: 100%;
    background: var(--transparent);
    color: var(--text-primary);
    font: inherit;
    font-weight: 700;
    outline: none;
    box-shadow: inset 0 -1px 0 var(--main-color);
}

.file-item-actions {
    flex-shrink: 0;
}

.file-item-action-btn {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    background: var(--surface-raised);
    color: var(--blue__white);
    cursor: pointer;
    transition:
        border-color var(--motion-duration-quick) var(--motion-ease-standard),
        color var(--motion-duration-quick) var(--motion-ease-standard),
        background-color var(--motion-duration-quick) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--black-mutted-1);
}

.file-item-action-btn:hover,
.file-item-action-btn:focus-visible {
    background: var(--main-color-mutted-1);
    color: var(--interactive-color);
    outline: none;
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-4);
}

.file-item-action-btn.is-danger:hover,
.file-item-action-btn.is-danger:focus-visible {
    background: var(--status-danger-file-soft);
    color: var(--red);
    box-shadow: inset 0 0 0 1px var(--red);
}

.file-item-card.is-loading {
    opacity: 0.8;
}

.file-item-card.has-error {
    box-shadow:
        inset 0 0 0 1px var(--status-danger-file-outline),
        0 6px 18px var(--status-danger-file-faint);
}

.file-items-empty {
    min-height: 120px;
    border-radius: 8px;
    color: var(--text-secondary);
    font-size: 14px;
    box-shadow: inset 0 0 0 1px var(--black-mutted-2);
}

.file-items-view--attached .file-item-card {
    min-height: 76px;
    background: var(--surface-primary);
    color: var(--white);
    box-shadow:
        inset 0 0 0 1px var(--white-mutted-1),
        0 0 0 1px var(--white-mutted-1) inset;
}

.file-items-view--attached .file-item-card:hover,
.file-items-view--attached .file-item-card:focus-visible {
    box-shadow:
        inset 0 0 0 1px var(--main-color-mutted-3),
        0 8px 20px var(--main-color-mutted-1);
}

.file-items-view--attached .file-item-name,
.file-items-view--attached .file-item-input {
    color: var(--white);
}

.file-items-view--attached .file-item-meta,
.file-items-view--attached .file-item-ext {
    color: var(--white-mutted);
}

.file-items-view--attached .file-item-preview {
    width: 60px;
    height: 60px;
    background: var(--white-mutted-05);
    box-shadow: 0 0 0 1px var(--white-mutted-1) inset;
}

.file-items-view--attached .file-item-thumb {
    object-fit: contain;
}

.file-items-view--attached .file-item-action-btn {
    border-radius: var(--border-radius-50);
    background: var(--transparent);
    color: var(--white-mutted);
}

.file-items-view--attached .file-item-action-btn:hover,
.file-items-view--attached .file-item-action-btn:focus-visible {
    background: var(--white-mutted-1);
    color: var(--white);
}

@media (max-width: 680px) {
    .file-item-card {
        grid-template-columns: auto 44px minmax(0, 1fr);
    }

    .file-item-actions {
        grid-column: 1 / -1;
        justify-content: flex-end;
    }
}
</style>
