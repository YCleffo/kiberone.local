<script setup>
import AppFormDialog from '@/shared/ui/feedback/dialogs/AppFormDialog.vue'
import ImageCropControls from './ImageCropControls.vue'
import { computed, ref, onMounted, nextTick } from 'vue'
import { useImageCropper } from '@/shared/lib/composables/useImageCropper.js'
import { getFileNameParts } from '@/shared/media/fileHelpers.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useErrorModalStore } from '@/shared/stores/interface/errorModalStore.js'

const props = defineProps({
    fileObj: {
        type: Object,
        required: true
    }
})

const emit = defineEmits(['save', 'close'])

const imageRef = ref(null)
const toastStore = useToastStore()
const errorModalStore = useErrorModalStore()
const tempFileName = ref('')
let initialCrop = null
const cropChanged = ref(false)
const closed = ref(false)
const isSaving = ref(false)

const parts = getFileNameParts(props.fileObj.name)
tempFileName.value = parts.base

const normalizeCrop = (data) =>
    data &&
    JSON.stringify(
        ['x', 'y', 'width', 'height', 'rotate', 'scaleX', 'scaleY'].map(
            (key) => Math.round((data[key] ?? 0) * 1000) / 1000
        )
    )
const { init, getCroppedCanvas, getCropData, rotate, flip, zoom, reset, isReady } = useImageCropper(imageRef, {
    onReady: () => {
        initialCrop = normalizeCrop(getCropData())
        cropChanged.value = false
    },
    onCrop: (event) => {
        const crop = normalizeCrop(event.detail)
        if (initialCrop === null) initialCrop = crop
        cropChanged.value = crop !== initialCrop
    }
})
onMounted(() => nextTick(init))

const handleSave = async () => {
    if (isSaving.value || closed.value) return
    isSaving.value = true
    try {
        const canvas = getCroppedCanvas()
        if (!canvas) throw new Error('Изображение ещё не готово')
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'))
        if (!blob) throw new Error('Не удалось обработать изображение')
        const fullName = (tempFileName.value.trim() || parts.base || 'Изображение') + '.png'
        const newFile = new File([blob], fullName, { type: 'image/png' })
        const preview = canvas.toDataURL('image/png')
        closed.value = true
        toastStore.addToast({ message: 'Изображение отредактировано' })
        emit('save', { file: newFile, preview, name: fullName })
    } catch (error) {
        errorModalStore.openErrorModal(error.message || 'Не удалось обработать изображение')
    } finally {
        isSaving.value = false
    }
}

const isDirty = computed(
    () => !closed.value && (tempFileName.value !== parts.base || cropChanged.value)
)

const { checkSafety } = useFormSafety(isDirty, null, { guardModalClose: false })

const closeDirectly = () => {
    closed.value = true
    emit('close')
}

const requestClose = () => {
    if (!isSaving.value) return checkSafety(closeDirectly)
}
</script>

<template>
    <AppFormDialog
        class="crop-image-modal"
        title="Редактировать файл"
        width="900px"
        :back-action="requestClose"
        @close="requestClose"
    >
        <div class="crop-image-body f fdc g12">
            <AppInput
                id="crop-image-file-name"
                v-model="tempFileName"
                name="crop_image_file_name"
                type="text"
                label="Название файла"
                placeholder="Введите название файла"
                autocomplete="off"
                aria-label="Название файла"
                @keydown.enter="handleSave"
            />

            <div class="file-crop-stage">
                <img ref="imageRef" :src="props.fileObj.preview" />
            </div>
            <ImageCropControls
                :disabled="!isReady || isSaving"
                @rotate="rotate"
                @flip="flip"
                @zoom="zoom"
            />
        </div>
        <template #actions>
            <div class="f g12 w-100">
                <AppButton
                    variant="outline"
                    size="md"
                    class="w-100"
                    :disabled="!isReady || isSaving"
                    @click="reset"
                >
                    Сбросить
                </AppButton>
                <AppButton
                    variant="primary"
                    size="md"
                    class="w-100"
                    :loading="isSaving"
                    :disabled="!isReady"
                    @click="handleSave"
                >
                    Сохранить
                </AppButton>
            </div>
        </template>
    </AppFormDialog>
</template>
<style scoped>
.crop-image-body {
    min-height: 0;
}
.file-crop-stage {
    width: min(100%, calc(58dvh / var(--ui-scale, 1)));
    aspect-ratio: 1;
    align-self: center;
    border-radius: var(--ui-radius);
    background: var(--surface-control);
    touch-action: none;
    overflow: hidden;
}
</style>
