<script setup>
import { ref } from 'vue'
import FileItemsView from '@/shared/media/FileItemsView.vue'
import { useFileItems } from '@/shared/media/useFileItems.js'
import { getFileNameParts } from '@/shared/media/fileHelpers.js'

const props = defineProps({
    attachments: {
        type: Array,
        required: true,
        default: () => []
    }
})

const emit = defineEmits(['remove', 'retry', 'edit-image'])

const editingNameId = ref(null)
const tempFileName = ref('')
const localNames = ref({})
const { fileItems } = useFileItems(() => props.attachments, {
    nameOverrides: localNames
})

const startRename = (fileObj) => {
    editingNameId.value = fileObj.id
    const parts = getFileNameParts(fileObj.name)
    tempFileName.value = parts.base
}

const saveNewName = (fileObj) => {
    if (!tempFileName.value.trim()) {
        editingNameId.value = null
        return
    }
    const parts = getFileNameParts(fileObj.name)
    localNames.value = {
        ...localNames.value,
        [fileObj.id]: tempFileName.value.trim() + parts.ext
    }
    editingNameId.value = null
}
</script>

<template>
    <div v-if="fileItems.length > 0" class="w-100 f fdc g12">
        <div class="f faic fjcsb w-100 mb-4">
            <span class="text-white-mutted f-s-14">Выбранные файлы ({{ fileItems.length }}):</span>
        </div>
        <FileItemsView
            :files="fileItems"
            view-mode="list"
            tone="attached"
            :selectable="false"
            :previewable="false"
            :downloadable="false"
            editable
            deletable
            retryable
            image-editable
            :editing-id="editingNameId"
            :edit-name="tempFileName"
            @start-edit="startRename"
            @update:edit-name="tempFileName = $event"
            @save-edit="saveNewName"
            @cancel-edit="editingNameId = null"
            @remove="emit('remove', $event.id)"
            @retry="emit('retry', $event.id)"
            @edit-image="emit('edit-image', $event)"
        />
    </div>
</template>
