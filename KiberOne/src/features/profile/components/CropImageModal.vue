<script setup>
import { computed, ref, onMounted, onBeforeUnmount, nextTick } from 'vue'
import Cropper from 'cropperjs'
import 'cropperjs/dist/cropper.css'
import { getFileNameParts } from '@/shared/media/fileHelpers.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'

const props = defineProps({
    fileObj: {
        type: Object,
        required: true
    }
})

const emit = defineEmits(['save', 'close'])

const imageRef = ref(null)
const tempFileName = ref('')
const originalExt = ref('')
let cropper = null
let cropperReady = false
const cropChanged = ref(false)
const pointerStartedOnBackdrop = ref(false)

// Initialize filename and extension on mount
const parts = getFileNameParts(props.fileObj.name)
tempFileName.value = parts.base
originalExt.value = parts.ext

onMounted(() => {
    nextTick(() => {
        if (imageRef.value) {
            cropper = new Cropper(imageRef.value, {
                aspectRatio: 1,
                viewMode: 1,
                dragMode: 'move',
                autoCropArea: 1,
                ready: () => {
                    cropperReady = true
                    cropChanged.value = false
                },
                crop: () => {
                    if (cropperReady) cropChanged.value = true
                }
            })
        }
    })
})

onBeforeUnmount(() => {
    if (cropper) {
        cropper.destroy()
        cropper = null
    }
})

const handleSave = () => {
    if (!cropper) return

    const canvas = cropper.getCroppedCanvas({
        width: 800,
        height: 800
    })

    const dataUrl = canvas.toDataURL('image/png')

    canvas.toBlob((blob) => {
        if (blob) {
            // Reconstruct name. Use user typed name if not empty, otherwise original base name.
            const baseName = tempFileName.value.trim() || parts.base
            const fullName = baseName + originalExt.value

            const newFile = new File([blob], fullName, { type: 'image/png' })
            emit('save', {
                file: newFile,
                preview: dataUrl,
                name: fullName
            })
        }
    }, 'image/png')
}

const isDirty = computed(() => tempFileName.value !== parts.base || cropChanged.value)

useFormSafety(isDirty)

const closeDirectly = () => emit('close')

const requestClose = async () => {
    if (!isDirty.value) {
        closeDirectly()
        return
    }

    await confirmAction({
        title: 'Несохраненные изменения',
        message: 'Изменения изображения не сохранены. Закрыть окно без сохранения?',
        variant: 'warning',
        confirmText: 'Закрыть',
        action: () => {
            closeDirectly()
        }
    })
}

const handleBackdropPointerDown = (event) => {
    pointerStartedOnBackdrop.value = event.target === event.currentTarget
}

const handleBackdropClick = (event) => {
    const shouldClose = pointerStartedOnBackdrop.value && event.target === event.currentTarget
    pointerStartedOnBackdrop.value = false
    if (shouldClose) requestClose()
}
</script>

<template>
    <div class="modal modal__open f faic fjcc">
        <div
            class="modal__overlay"
            @pointerdown="handleBackdropPointerDown"
            @click="handleBackdropClick"
        />
        <div class="modal__content f fdc g12 z-2">
            <AppModalHeader
                title="Редактировать файл"
                :sticky="false"
                header-class="p-0 mb-3 bg-transparent"
                @close="requestClose"
            />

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

            <div class="cropper-container mb-3">
                <img ref="imageRef" :src="props.fileObj.preview" />
            </div>

            <div class="f g12">
                <AppButton variant="primary" class="w-100 h-44" @click="handleSave">
                    Сохранить
                </AppButton>
                <AppButton variant="secondary" class="red w-100 h-44" @click="requestClose">
                    Отмена
                </AppButton>
            </div>
        </div>
    </div>
</template>
<style scoped>
.rename-input-container {
    color: var(--interactive-color);
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: var(--gap-6);
    margin-bottom: var(--padding-16);
}

.rename-input-field {
    width: 100%;
    background: var(--white-mutted-05);
    border-radius: var(--ui-radius);
    padding: var(--padding-12) var(--padding-12);
    font-size: var(--font-size-16);
    outline: none;
    transition: all var(--app-transition-speed) var(--motion-ease-standard);
}

.rename-input-field:focus {
    background: var(--white-mutted-08);
    box-shadow: 0 0 8px var(--accent-cyan-glow);
}

.cropper-container {
    max-height: 400px;
    overflow: hidden;
}

.modal__content {
    background: var(--surface-primary);
    color: var(--interactive-color);
    border-radius: var(--ui-radius);
    padding: var(--padding-24);
    width: calc(94vw / var(--ui-scale, 1));
    z-index: 4;
}

.modal__overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 2;
    background: var(--black-mutted-4);
    width: calc(100dvw / var(--ui-scale, 1));
    height: calc(100dvh / var(--ui-scale, 1));
}

.modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 99999999;
}
</style>
