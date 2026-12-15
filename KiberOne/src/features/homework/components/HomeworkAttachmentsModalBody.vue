<script setup>
import { computed, ref, watch } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import ContextMenu from '@/shared/ui/navigation/menus/ContextMenu.vue'
import FileItemsView from '@/shared/media/FileItemsView.vue'
import { useFileItems } from '@/shared/media/useFileItems.js'
import { useSelectionSet } from '@/shared/lib/composables/useSelectionSet.js'
import { useContextMenuStore } from '@/shared/ui/navigation/stores/contextMenuStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { buildPreviewFileNode, downloadFileItem } from '@/shared/media/filePreviewHelpers.js'
import { getFileNameParts } from '@/shared/media/fileHelpers.js'

const props = defineProps({
    attachments: { type: Array, default: () => [] },
    modelValue: { type: Array, default: () => [] },
    initialViewMode: {
        type: String,
        default: 'list',
        validator: (value) => ['list', 'grid'].includes(value)
    },
    selectable: { type: Boolean, default: true },
    showActions: { type: Boolean, default: true },
    previewable: { type: Boolean, default: true },
    downloadable: { type: Boolean, default: true },
    editable: { type: Boolean, default: false },
    deletable: { type: Boolean, default: false },
    emptyText: { type: String, default: 'Файлы не прикреплены' }
})

const emit = defineEmits([
    'update:modelValue',
    'select',
    'open',
    'download',
    'edit',
    'rename',
    'remove',
    'change-view'
])

const modalStore = useModalStore()
const menuStore = useContextMenuStore()

const viewMode = ref(props.initialViewMode)
const editingId = ref(null)
const editName = ref('')
const localNames = ref({})
const { fileItems: normalizedFiles } = useFileItems(() => props.attachments, {
    nameOverrides: localNames
})

const {
    selectedIds,
    selectedItems: selectedFiles,
    isAllSelected,
    setSelectedIds,
    clearSelection,
    deselectAll,
    toggleSelect: toggleSelectionItem,
    selectSingle: selectSingleItem,
    toggleSelectAll: toggleSelectionAll
} = useSelectionSet(() => normalizedFiles.value, {
    initialSelected: props.modelValue,
    onChange: (ids, files) => {
        emit('update:modelValue', ids)
        emit('select', files)
    }
})

watch(
    () => props.modelValue,
    (ids) => {
        setSelectedIds(ids, { notify: false })
    }
)

const canEdit = computed(() => props.editable && selectedFiles.value.length === 1)
const canDelete = computed(() => props.deletable && selectedFiles.value.length > 0)

const toggleViewMode = () => {
    viewMode.value = viewMode.value === 'list' ? 'grid' : 'list'
    emit('change-view', viewMode.value)
}

const toggleSelect = (file) => {
    if (!props.selectable) return
    toggleSelectionItem(file)
}

const selectSingle = (file) => {
    if (!props.selectable) return
    selectSingleItem(file)
}

const toggleSelectAll = () => {
    if (!props.selectable) return
    toggleSelectionAll(normalizedFiles.value)
}

const openFile = (file) => {
    if (!file.url) return
    selectSingle(file)
    emit('open', file)

    if (props.previewable) {
        modalStore.openPreview(buildPreviewFileNode(file), file.url)
        return
    }

    window.open(file.url, '_blank', 'noopener,noreferrer')
}

const downloadFile = (file) => {
    if (!file.url || !props.downloadable) return
    emit('download', file)
    downloadFileItem(file)
}

const startEdit = (file) => {
    if (!props.editable) return
    selectSingle(file)
    editingId.value = file.id
    editName.value = getFileNameParts(file.name).base || file.name
    emit('edit', file)
}

const saveEdit = (file) => {
    if (editingId.value !== file.id) return
    const nextBaseName = editName.value.trim()
    editingId.value = null
    if (!nextBaseName) return

    const extension = getFileNameParts(file.name).ext
    const nextName = `${nextBaseName}${extension}`
    if (nextName === file.name) return

    localNames.value = { ...localNames.value, [file.id]: nextName }
    emit('rename', { file, name: nextName })
}

const cancelEdit = () => {
    editingId.value = null
}

const removeSelected = () => {
    if (!canDelete.value) return
    const files = selectedFiles.value
    emit('remove', files)
    clearSelection()
}

const removeFile = (file) => {
    if (!props.deletable) return
    emit('remove', [file])
    deselectAll([file])
}

const showContextMenu = (event, file) => {
    selectSingle(file)

    const items = []
    if (props.previewable && file.url) {
        items.push({ label: 'Открыть', action: () => openFile(file) })
    }
    if (props.downloadable && file.url) {
        items.push({ label: 'Скачать', action: () => downloadFile(file) })
    }
    if (props.editable) {
        items.push({ label: 'Переименовать', action: () => startEdit(file) })
    }
    if (props.deletable) {
        items.push({ label: 'Удалить', action: () => removeFile(file) })
    }

    if (items.length) {
        menuStore.showMenu(event, items, file)
    }
}

const handleFileContextMenu = ({ event, file }) => {
    showContextMenu(event, file)
}
</script>

<template>
    <section class="homework-attachments-modal f fdc g12 p-24 w-100">
        <header v-if="normalizedFiles.length" class="homework-attachments-toolbar f faic fjcsb g12">
            <AppButton
                v-if="selectable"
                variant="secondary"
                class="f faic g6"
                @click="toggleSelectAll"
            >
                <span class="file-item-select homework-attachments-check relative">
                    <AppIcon name="checkbox-frame" size="22" />
                    <AppIcon
                        name="checkbox-check"
                        size="22"
                        class="file-item-check-active"
                        :class="{ active: isAllSelected }"
                    />
                </span>
                {{ isAllSelected ? 'Снять выбор' : 'Выбрать все' }}
            </AppButton>

            <div class="homework-attachments-actions f faic g6">
                <AppButton
                    v-if="canEdit"
                    type="button"
                    class="file-item-action-btn homework-attachments-icon-btn f faic fjcc"
                    aria-label="Переименовать"
                    title="Переименовать"
                    @click="startEdit(selectedFiles[0])"
                >
                    <AppIcon name="edit" size="18" />
                </AppButton>
                <AppButton
                    v-if="canDelete"
                    type="button"
                    class="file-item-action-btn homework-attachments-icon-btn is-danger f faic fjcc"
                    aria-label="Удалить"
                    title="Удалить"
                    @click="removeSelected"
                >
                    <AppIcon name="trash" size="18" />
                </AppButton>
                <AppButton variant="secondary" class="f faic g6" @click="toggleViewMode">
                    <AppIcon :name="viewMode === 'list' ? 'grid' : 'list'" size="18" />
                    {{ viewMode === 'list' ? 'Карточки' : 'Список' }}
                </AppButton>
            </div>
        </header>

        <FileItemsView
            :files="normalizedFiles"
            :view-mode="viewMode"
            :selected-ids="selectedIds"
            :selectable="selectable"
            :show-actions="showActions"
            :previewable="previewable"
            :downloadable="downloadable"
            :editable="editable"
            :deletable="deletable"
            :editing-id="editingId"
            :edit-name="editName"
            :empty-text="emptyText"
            @toggle-select="toggleSelect"
            @open="openFile"
            @download="downloadFile"
            @start-edit="startEdit"
            @update:edit-name="editName = $event"
            @save-edit="saveEdit"
            @cancel-edit="cancelEdit"
            @remove="removeFile"
            @contextmenu="handleFileContextMenu"
        />

        <teleport to="body">
            <ContextMenu />
        </teleport>
    </section>
</template>

<style scoped>
.homework-attachment-link {
    color: var(--accent-color);
    text-decoration: none;
    font-size: 14px;
    transition: opacity var(--motion-duration-quick);
}

.homework-attachment-link:hover {
    opacity: 0.75;
}

.homework-attachments-modal {
    min-width: min(760px, 90vw);
    max-width: 920px;
}

.homework-attachments-toolbar {
    flex-wrap: wrap;
}

.homework-attachments-actions {
    margin-left: auto;
}

@media (max-width: 768px) {
    .homework-attachments-modal {
        min-width: 0;
        padding: var(--padding-12);
    }

    .homework-attachments-toolbar,
    .homework-attachments-actions {
        width: 100%;
    }

    .homework-attachments-actions {
        justify-content: space-between;
        margin-left: 0;
    }
}
</style>
