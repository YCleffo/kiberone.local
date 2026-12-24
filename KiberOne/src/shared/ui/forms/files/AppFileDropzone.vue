<template>
    <div
        class="app-file-dropzone"
        :class="[
            `app-file-dropzone--${variant}`,
            {
                'app-file-dropzone--drag-active': isDragActive,
                'app-file-dropzone--disabled': disabled || loading,
                'app-file-dropzone--has-files': filesList.length > 0,
                'app-file-dropzone--has-error': Boolean(displayError)
            }
        ]"
    >
        <AppFileInput
            :id="inputId"
            ref="fileInputRef"
            :name="name"
            :accept="accept"
            :multiple="multiple"
            :disabled="disabled || loading"
            :aria-label="ariaLabel"
            class="app-file-dropzone__input"
            @change="onFileInputChange"
        />

        <div v-if="variant === 'compact'" class="app-file-dropzone__compact f faic fjcsb g12">
            <div class="f faic g12 min-w-0 flex-1">
                <AppButton
                    type="button"
                    variant="secondary"
                    size="md"
                    class="app-file-dropzone__compact-btn f faic g6 flex-shrink-0"
                    :disabled="disabled || loading"
                    v-vibrate="10"
                    @click="triggerFileInput"
                >
                    <AppIcon name="download" size="18" />
                    <span>{{ computedTitle }}</span>
                </AppButton>

                <div
                    v-if="filesList.length > 0"
                    class="app-file-dropzone__compact-info f faic g8 min-w-0"
                >
                    <span class="app-file-dropzone__compact-name text-truncate">
                        {{
                            filesList.length === 1
                                ? filesList[0].name
                                : `Выбрано файлов: ${filesList.length}`
                        }}
                    </span>
                    <span
                        v-if="filesList.length === 1 && filesList[0].size"
                        class="app-file-dropzone__compact-size"
                    >
                        ({{ formatSize(filesList[0].size) }})
                    </span>
                    <AppButton
                        v-if="clearable && !disabled && !loading"
                        type="button"
                        class="app-file-dropzone__compact-clear pointer f faic fjcc"
                        aria-label="Удалить файл"
                        title="Удалить"
                        @click.stop="clearFiles"
                    >
                        <AppIcon name="cross" size="14" />
                    </AppButton>
                </div>
                <span v-else class="app-file-dropzone__compact-placeholder text-truncate">
                    {{ hint || 'Файл не выбран' }}
                </span>
            </div>
        </div>

        <div
            v-else
            tabindex="0"
            role="button"
            :aria-disabled="disabled || loading"
            :aria-label="ariaLabel"
            class="app-file-dropzone__zone f fdc faic fjcc pointer u__s"
            @dragenter.prevent="onDragEnter"
            @dragover.prevent="onDragOver"
            @dragleave.prevent="onDragLeave"
            @drop.prevent="onDrop"
            @click="triggerFileInput"
            @keydown.enter.prevent="triggerFileInput"
            @keydown.space.prevent="triggerFileInput"
        >
            <div class="app-file-dropzone__icon-container f faic fjcc mb-2">
                <AppSpinner v-if="loading" size="md" />
                <AppIcon v-else name="download" size="32" />
            </div>

            <p class="app-file-dropzone__title m-0 mb-1">
                {{ computedTitle }}
            </p>

            <span v-if="computedHint" class="app-file-dropzone__hint mb-1">
                {{ computedHint }}
            </span>
            <span v-if="accept && accept !== '*'" class="app-file-dropzone__formats">
                Форматы: {{ formatAcceptList(accept) }}
            </span>
        </div>

        <div v-if="displayError" class="app-file-dropzone__error f faic g6 mt-2">
            <AppIcon name="cross" size="14" color="var(--main-color-red)" />
            <span>{{ displayError }}</span>
        </div>

        <div
            v-if="showPreview && variant !== 'compact' && filesList.length > 0"
            class="app-file-dropzone__previews f fdc g8 mt-3"
        >
            <div
                v-for="(fileItem, index) in filesList"
                :key="fileItem.key || index"
                class="app-file-dropzone__card f faic fjcsb g12"
            >
                <div class="f faic g12 min-w-0 flex-1">
                    <div class="app-file-dropzone__thumb f faic fjcc flex-shrink-0">
                        <img
                            v-if="fileItem.previewUrl"
                            :src="fileItem.previewUrl"
                            :alt="fileItem.name"
                            class="app-file-dropzone__thumb-img"
                        />
                        <AppIcon v-else name="download" size="20" />
                    </div>

                    <div class="f fdc min-w-0 flex-1">
                        <span
                            class="app-file-dropzone__card-name text-truncate"
                            :title="fileItem.name"
                        >
                            {{ fileItem.name }}
                        </span>
                        <span v-if="fileItem.size" class="app-file-dropzone__card-size">
                            {{ formatSize(fileItem.size) }}
                        </span>
                    </div>
                </div>

                <AppButton
                    v-if="clearable && !disabled && !loading"
                    type="button"
                    class="app-file-dropzone__card-remove pointer f faic fjcc flex-shrink-0"
                    aria-label="Удалить файл"
                    title="Удалить файл"
                    v-vibrate="15"
                    @click.stop="removeFile(index)"
                >
                    <AppIcon name="cross" size="14" />
                </AppButton>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppSpinner from '@/shared/ui/feedback/status/AppSpinner.vue'
import AppFileInput from './AppFileInput.vue'
import { formatFileSize } from '@/shared/media/fileHelpers.js'

const props = defineProps({
    modelValue: {
        type: [Object, Array, String],
        default: null
    },
    multiple: {
        type: Boolean,
        default: false
    },
    accept: {
        type: String,
        default: '*'
    },
    maxSizeMb: {
        type: Number,
        default: 25
    },
    maxFiles: {
        type: Number,
        default: 10
    },
    title: {
        type: String,
        default: ''
    },
    placeholder: {
        type: String,
        default: ''
    },
    hint: {
        type: String,
        default: ''
    },
    variant: {
        type: String,
        default: 'dropzone',
        validator: (val) => ['dropzone', 'compact'].includes(val)
    },
    disabled: {
        type: Boolean,
        default: false
    },
    loading: {
        type: Boolean,
        default: false
    },
    showPreview: {
        type: Boolean,
        default: true
    },
    clearable: {
        type: Boolean,
        default: true
    },
    id: {
        type: String,
        default: ''
    },
    name: {
        type: String,
        default: ''
    },
    ariaLabel: {
        type: String,
        default: 'Загрузка файла'
    },
    errorMessage: {
        type: String,
        default: ''
    }
})

const emit = defineEmits(['update:modelValue', 'change', 'files-dropped', 'error', 'remove'])

const fileInputRef = ref(null)
const isDragActive = ref(false)
const localError = ref('')
const previewUrls = ref(new Map())

const inputId = computed(() => props.id || `file-input-${Math.random().toString(36).slice(2, 9)}`)

const computedTitle = computed(() => {
    if (props.title) return props.title
    if (props.placeholder) return props.placeholder
    if (props.variant === 'compact') return 'Выбрать файл'
    return props.multiple
        ? 'Перетащите файлы сюда или кликните для выбора'
        : 'Перетащите файл сюда или кликните для выбора'
})

const computedHint = computed(() => {
    if (props.hint) return props.hint
    if (props.multiple) {
        return `До ${props.maxFiles} файлов, каждый до ${props.maxSizeMb} МБ`
    }
    return `Максимальный размер: ${props.maxSizeMb} МБ`
})

const displayError = computed(() => props.errorMessage || localError.value)

const formatSize = (bytes) => formatFileSize(bytes)

const formatAcceptList = (acceptStr) => {
    if (!acceptStr || acceptStr === '*') return ''
    return acceptStr
        .split(',')
        .map((s) => s.trim().replace(/^\./, '').replace(/\/\*$/, ''))
        .join(', ')
}

// Convert modelValue to standard file items array with previews
const filesList = computed(() => {
    const val = props.modelValue
    if (!val) return []

    const list = Array.isArray(val) ? val : [val]

    return list.map((item, idx) => {
        if (item instanceof File) {
            let previewUrl = previewUrls.value.get(item)
            if (!previewUrl && item.type.startsWith('image/')) {
                previewUrl = URL.createObjectURL(item)
                previewUrls.value.set(item, previewUrl)
            }
            return {
                raw: item,
                name: item.name,
                size: item.size,
                type: item.type,
                previewUrl,
                key: `${item.name}-${item.size}-${idx}`
            }
        }
        if (typeof item === 'string') {
            return {
                raw: item,
                name: item.split('/').pop() || item,
                size: null,
                previewUrl: item.match(/\.(jpeg|jpg|png|webp|gif|svg)$/i) ? item : null,
                key: `${item}-${idx}`
            }
        }
        if (item && typeof item === 'object') {
            return {
                raw: item,
                name: item.name || item.filename || 'Файл',
                size: item.size || null,
                previewUrl: item.previewUrl || item.preview || item.url || null,
                key: item.id || `${item.name}-${idx}`
            }
        }
        return {
            raw: item,
            name: 'Файл',
            size: null,
            previewUrl: null,
            key: idx
        }
    })
})

const revokePreviews = () => {
    for (const url of previewUrls.value.values()) {
        try {
            URL.revokeObjectURL(url)
        } catch {
            // Ignore revoke errors
        }
    }
    previewUrls.value.clear()
}

const triggerFileInput = () => {
    if (props.disabled || props.loading) return
    fileInputRef.value?.click()
}

const validateFile = (file) => {
    if (!(file instanceof File)) return null

    // Check size
    const maxSizeBytes = props.maxSizeMb * 1024 * 1024
    if (file.size > maxSizeBytes) {
        return `Файл «${file.name}» превышает лимит ${props.maxSizeMb} МБ.`
    }

    // Check accept format
    if (props.accept && props.accept !== '*') {
        const acceptTokens = props.accept.split(',').map((t) => t.trim().toLowerCase())
        const fileName = file.name.toLowerCase()
        const fileType = (file.type || '').toLowerCase()

        const isMatch = acceptTokens.some((token) => {
            if (token.startsWith('.')) {
                return fileName.endsWith(token)
            }
            if (token.endsWith('/*')) {
                const prefix = token.slice(0, -1)
                return fileType.startsWith(prefix)
            }
            return fileType === token
        })

        if (!isMatch) {
            return `Формат файла «${file.name}» не поддерживается.`
        }
    }

    return null
}

const processSelectedFiles = (fileList) => {
    if (!fileList || fileList.length === 0) return

    localError.value = ''
    const filesArray = Array.from(fileList)

    // Validate files
    for (const file of filesArray) {
        const error = validateFile(file)
        if (error) {
            localError.value = error
            emit('error', error)
            return
        }
    }

    if (props.multiple) {
        const currentList = Array.isArray(props.modelValue)
            ? [...props.modelValue]
            : props.modelValue
              ? [props.modelValue]
              : []

        const remainingSlots = Math.max(0, props.maxFiles - currentList.length)
        if (remainingSlots <= 0) {
            localError.value = `Максимальное количество файлов: ${props.maxFiles}`
            emit('error', localError.value)
            return
        }

        const toAdd = filesArray.slice(0, remainingSlots)
        const updated = [...currentList, ...toAdd]

        emit('update:modelValue', updated)
        emit('change', updated)
        emit('files-dropped', toAdd)
    } else {
        const singleFile = filesArray[0]
        emit('update:modelValue', singleFile)
        emit('change', singleFile)
        emit('files-dropped', [singleFile])
    }

    if (fileInputRef.value) {
        fileInputRef.value?.clear?.()
    }
}

const onFileInputChange = (event) => {
    const files = event.target.files
    processSelectedFiles(files)
}

const onDragEnter = () => {
    if (props.disabled || props.loading) return
    isDragActive.value = true
}

const onDragOver = () => {
    if (props.disabled || props.loading) return
    isDragActive.value = true
}

const onDragLeave = () => {
    isDragActive.value = false
}

const onDrop = (event) => {
    isDragActive.value = false
    if (props.disabled || props.loading) return

    const files = event.dataTransfer?.files
    if (files && files.length > 0) {
        processSelectedFiles(files)
    }
}

const removeFile = (index) => {
    if (props.disabled || props.loading) return

    localError.value = ''
    if (props.multiple && Array.isArray(props.modelValue)) {
        const copy = [...props.modelValue]
        const removed = copy.splice(index, 1)[0]
        emit('remove', removed, index)
        emit('update:modelValue', copy)
        emit('change', copy)
    } else {
        emit('remove', props.modelValue, 0)
        emit('update:modelValue', null)
        emit('change', null)
    }
}

const clearFiles = () => {
    if (props.disabled || props.loading) return
    localError.value = ''
    emit('update:modelValue', props.multiple ? [] : null)
    emit('change', props.multiple ? [] : null)
    if (fileInputRef.value) {
        fileInputRef.value?.clear?.()
    }
}

watch(
    () => props.modelValue,
    (newVal) => {
        if (!newVal || (Array.isArray(newVal) && newVal.length === 0)) {
            revokePreviews()
        }
    }
)

onBeforeUnmount(() => {
    revokePreviews()
})

defineExpose({
    triggerFileInput,
    clearFiles,
    filesList,
    fileInputRef
})
</script>


<style scoped>
.app-file-dropzone {
    width: 100%;
    position: relative;
}

.app-file-dropzone__input {
    display: none;
}

.app-file-dropzone__zone {
    box-shadow: inset 0 0 0 1px var(--border-control);
    border-radius: var(--ui-radius);
    padding: var(--padding-24) var(--padding-24);
    background: var(--surface-control);
    text-align: center;
    min-height: var(--textarea-min-height-sm);
    color: var(--text-primary);
    transition:
        box-shadow var(--app-transition-speed) var(--motion-ease-standard),
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        transform var(--app-transition-speed) var(--motion-ease-standard);
    outline: none;
    box-sizing: border-box;
}

.app-file-dropzone__zone:focus-visible {
    box-shadow: inset 0 0 0 2px var(--focus-ring-color);
    background: var(--surface-hover);
}

.app-file-dropzone--drag-active .app-file-dropzone__zone {
    box-shadow: inset 0 0 0 2px var(--interactive-color);
    background: var(--surface-hover);
    transform: scale(1.01);
}

.app-file-dropzone--has-error .app-file-dropzone__zone {
    box-shadow: 0 0 0 2px var(--main-color-red, var(--status-danger-token)) inset;
}

.app-file-dropzone--disabled {
    opacity: 0.55;
    pointer-events: none;
}

.app-file-dropzone__icon-container {
    width: var(--avatar-size-lg);
    height: var(--avatar-size-lg);
    border-radius: 100%;
    background: var(--transparent);
    color: var(--interactive-color);
    transition:
        transform var(--app-transition-speed) var(--motion-ease-standard),
        background-color var(--app-transition-speed) var(--motion-ease-standard),
        color var(--app-transition-speed) var(--motion-ease-standard);
}

.app-file-dropzone--drag-active .app-file-dropzone__icon-container {
    background: var(--interactive-color);
    color: var(--text-on-interactive);
    transform: translateY(-3px);
}

.app-file-dropzone__title {
    font-size: var(--font-size-15);
    font-weight: 700;
    color: var(--text-primary);
    line-height: 1.3;
}

.app-file-dropzone__hint {
    font-size: var(--font-size-12);
    color: var(--text-secondary);
    line-height: 1.3;
}

.app-file-dropzone__formats {
    font-size: var(--font-size-11);
    color: var(--gray);
    opacity: 0.85;
    line-height: 1.2;
}

.app-file-dropzone__error {
    font-size: var(--font-size-13);
    font-weight: 600;
    color: var(--main-color-red);
}

.app-file-dropzone__previews {
    width: 100%;
}

.app-file-dropzone__card {
    padding: var(--padding-6) var(--padding-12);
    background: var(--surface-raised);
    border-radius: var(--ui-radius);
    transition:
        background-color var(--motion-duration-standard) var(--motion-ease-standard),
        border-color var(--motion-duration-standard) var(--motion-ease-standard);
    box-shadow: inset 0 0 0 1px var(--border-color-card, var(--white-mutted-08));
}

.app-file-dropzone__thumb {
    width: var(--avatar-size-md);
    height: var(--avatar-size-md);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--interactive-color);
    overflow: hidden;
}

.app-file-dropzone__thumb-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.app-file-dropzone__card-name {
    font-size: var(--font-size-13);
    font-weight: 600;
    color: var(--text-primary);
    line-height: 1.25;
}

.app-file-dropzone__card-size {
    font-size: var(--font-size-11);
    color: var(--text-secondary);
    margin-top: var(--gap-2);
}

.app-file-dropzone__card-remove {
    width: var(--avatar-size-sm);
    height: var(--avatar-size-sm);
    border-radius: var(--ui-radius);
    background: var(--transparent);
    color: var(--interactive-color);
    opacity: 0.7;
    transition:
        opacity var(--motion-duration-quick) var(--motion-ease-standard),
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        color var(--motion-duration-quick) var(--motion-ease-standard);
}

.app-file-dropzone__compact {
    width: 100%;
}

.app-file-dropzone__compact-info {
    font-size: var(--font-size-14);
    color: var(--text-primary);
    font-weight: 500;
}

.app-file-dropzone__compact-name {
    max-width: var(--popup-max-width);
}

.app-file-dropzone__compact-size {
    font-size: var(--font-size-12);
    color: var(--interactive-color);
    opacity: 0.7;
}

.app-file-dropzone__compact-clear {
    width: var(--avatar-size-xs);
    height: var(--avatar-size-xs);
    border-radius: var(--ui-radius);
    background: var(--transparent);
    color: var(--interactive-color);
    opacity: 0.7;
    transition:
        opacity var(--motion-duration-quick) var(--motion-ease-standard),
        color var(--motion-duration-quick) var(--motion-ease-standard);
}

.app-file-dropzone__compact-placeholder {
    font-size: var(--font-size-13);
    color: var(--interactive-color);
    opacity: 0.6;
}

@media (prefers-reduced-motion: reduce) {
    .app-file-dropzone__zone,
    .app-file-dropzone__icon-container {
        transition: none;
    }

    .app-file-dropzone--drag-active .app-file-dropzone__zone,
    .app-file-dropzone--drag-active .app-file-dropzone__icon-container {
        transform: none;
    }
}
</style>
