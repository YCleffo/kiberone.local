<script setup>
import { ref, watch } from 'vue'
import AppLoading from '@/shared/ui/feedback/status/AppLoading.vue'
import { getFileExtension } from '@/shared/media/fileHelpers.js'

const props = defineProps({
    type: { type: String, required: true },
    url: { type: String, required: true },
    name: { type: String, default: '' }
})

const TEXT_LIMIT = 1024 * 1024
const PDF_LIMIT = 50 * 1024 * 1024
const loading = ref(false)
const message = ref('')
const text = ref('')
const truncated = ref(false)
const pdfUrl = ref('')

async function readFile(response, limit) {
    const reader = response.body?.getReader()
    const chunks = []
    let remaining = limit
    let limited = false
    if (reader) {
        try {
            while (true) {
                const { done, value } = await reader.read()
                if (done) break
                chunks.push(value.subarray(0, remaining))
                if (value.length > remaining) {
                    limited = true
                    await reader.cancel()
                    break
                }
                remaining -= value.length
            }
        } finally {
            reader.releaseLock()
        }
    }
    return { blob: new Blob(chunks), limited }
}

function decodeText(buffer, limited) {
    const bytes = new Uint8Array(buffer)
    if (bytes[0] === 255 && bytes[1] === 254) return new TextDecoder('utf-16le').decode(bytes)
    if (bytes[0] === 254 && bytes[1] === 255) return new TextDecoder('utf-16be').decode(bytes)
    try {
        return new TextDecoder('utf-8', { fatal: true }).decode(bytes, { stream: limited })
    } catch {
        return new TextDecoder('windows-1251').decode(bytes)
    }
}

watch(
    () => [props.type, props.url, props.name],
    async ([type, url, name], _, onCleanup) => {
        const controller = new AbortController()
        let active = true
        let objectUrl = ''
        const timeout = setTimeout(() => controller.abort('timeout'), 30000)
        onCleanup(() => {
            active = false
            clearTimeout(timeout)
            controller.abort()
            if (objectUrl) URL.revokeObjectURL(objectUrl)
        })

        loading.value = true
        message.value = ''
        text.value = ''
        truncated.value = false
        pdfUrl.value = ''

        try {
            if (type === 'pdf' && navigator.pdfViewerEnabled === false) {
                message.value = 'Браузер не поддерживает встроенный просмотр PDF. Скачайте файл.'
                return
            }

            const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin' })
            if (!response.ok) throw new Error('File request failed')
            const contentType = response.headers.get('content-type') || ''
            if (contentType.includes('text/html') && !['html', 'htm'].includes(getFileExtension(name))) {
                throw new Error('Unexpected HTML response')
            }

            const { blob, limited } = await readFile(response, type === 'pdf' ? PDF_LIMIT : TEXT_LIMIT)
            controller.signal.throwIfAborted()

            if (type === 'pdf') {
                if (limited) {
                    message.value = 'PDF слишком большой для предпросмотра. Скачайте файл.'
                    return
                }
                const signature = await blob.slice(0, 1024).text()
                if (!signature.includes('%PDF-')) throw new Error('Invalid PDF')
                controller.signal.throwIfAborted()
                objectUrl = URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }))
                pdfUrl.value = objectUrl
            } else {
                const buffer = await blob.arrayBuffer()
                controller.signal.throwIfAborted()
                text.value = decodeText(buffer, limited)
                truncated.value = limited
            }
        } catch {
            if (active) {
                message.value = 'Не удалось загрузить содержимое файла. Попробуйте скачать его.'
                controller.abort()
            }
        } finally {
            clearTimeout(timeout)
            if (active) {
                loading.value = false
            }
        }
    },
    { immediate: true }
)
</script>

<template>
    <div class="document-preview f fdc">
        <AppLoading v-if="loading" text="Загрузка файла…" />
        <p v-else-if="message" class="document-preview-status" role="status">{{ message }}</p>
        <iframe v-else-if="pdfUrl" :src="pdfUrl" :title="name" class="document-preview-pdf" />
        <template v-else>
            <p v-if="truncated" class="document-preview-status" role="status">
                Показан первый 1 МБ файла. Полная версия доступна для скачивания.
            </p>
            <pre v-if="text" class="document-preview-text" tabindex="0">{{ text }}</pre>
            <p v-else class="document-preview-status">Файл пуст.</p>
        </template>
    </div>
</template>

<style scoped>
.document-preview {
    flex: 1;
    width: 100%;
    height: 100%;
    min-width: 0;
    min-height: 0;
    overflow: hidden;
    border-radius: var(--ui-radius);
    color: var(--file-preview-document-text);
    background: var(--file-preview-document-bg);
}

.document-preview > .app-loading,
.document-preview-status {
    padding: var(--padding-12);
    text-align: center;
}

.document-preview-text {
    flex: 1;
    min-height: 0;
    margin: 0;
    padding: var(--padding-12);
    overflow: auto;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    font-family: monospace;
    font-size: var(--font-size-14);
    line-height: 1.5;
    user-select: text;
}

.document-preview-pdf {
    flex: 1;
    width: 100%;
    min-height: 0;
    border: 0;
}
</style>
