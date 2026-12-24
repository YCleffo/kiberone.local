<script setup>
import { computed, ref, watch, onMounted, onBeforeUnmount } from 'vue'

const props = defineProps({
    modelValue: {
        type: String,
        default: ''
    },
    editingMessage: {
        type: Object,
        default: null
    }
})

const emit = defineEmits(['update:modelValue', 'keydown-enter'])

const editor = ref(null)
let lastEditorRange = null
const normalizedModelValue = computed(() =>
    String(props.modelValue ?? '')
        .replace(/\u00A0/g, ' ')
        .replace(/\u200B/g, '')
        .trim()
)
const showPlaceholder = computed(() => !normalizedModelValue.value && !props.editingMessage)

const updateContent = () => {
    if (editor.value) {
        emit('update:modelValue', editor.value.innerText)
    }
}

const onEditorKeyDown = (event) => {
    if (event.key === 'Enter' && !event.shiftKey && !event.ctrlKey) {
        event.preventDefault()
        emit('keydown-enter')
    }
}

const containsRange = (range) =>
    Boolean(range && editor.value?.contains(range.startContainer) && editor.value?.contains(range.endContainer))

const rememberSelection = () => {
    const selection = window.getSelection()
    const range = selection?.rangeCount ? selection.getRangeAt(0) : null
    if (containsRange(range)) lastEditorRange = range.cloneRange()
}

const handlePaste = (event) => {
    event.preventDefault()
    insertText(event.clipboardData?.getData('text/plain') || '')
}

const keepFocus = () => {
    if (editor.value) {
        editor.value.focus({ preventScroll: true })
    }
}

const clear = () => {
    if (editor.value) {
        editor.value.innerHTML = ''
        lastEditorRange = null
    }
}

const insertText = (text) => {
    if (!editor.value || !text) return

    if (editor.value.childNodes.length === 1 && editor.value.firstChild.nodeName === 'BR') {
        clear()
    }

    const selection = window.getSelection()
    let range = selection?.rangeCount ? selection.getRangeAt(0) : null
    if (!containsRange(range)) range = lastEditorRange
    if (!containsRange(range)) {
        range = document.createRange()
        range.selectNodeContents(editor.value)
        range.collapse(false)
    } else {
        range = range.cloneRange()
    }

    editor.value.focus({ preventScroll: true })
    range.deleteContents()
    const textNode = document.createTextNode(text)
    range.insertNode(textNode)
    range.setStartAfter(textNode)
    range.collapse(true)
    selection?.removeAllRanges()
    selection?.addRange(range)
    lastEditorRange = range.cloneRange()
    updateContent()
}

const setInnerText = (text) => {
    if (editor.value) {
        editor.value.innerText = text
        lastEditorRange = null
    }
}

watch(
    () => props.modelValue,
    (newVal) => {
        if (editor.value && editor.value.innerText !== newVal) {
            setInnerText(newVal)
        }
    }
)

defineExpose({
    keepFocus,
    clear,
    insertText,
    setInnerText,
    editorRef: editor
})

// ─── Постоянный фокус ─────────────────────────────────────────
// При нажатии любой буквенно-цифровой клавиши фокус переходит в поле ввода
const handleGlobalKeydown = (e) => {
    if (!editor.value) return
    // Игнорируем если уже в поле, в input/textarea, при нажатии Ctrl/Alt/Meta/Escape/F-кнопок
    if (document.activeElement === editor.value) return
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return
    if (document.activeElement?.isContentEditable) return
    if (e.ctrlKey || e.altKey || e.metaKey) return
    if (e.key === 'Escape' || e.key === 'Tab' || e.key.startsWith('F') || e.key === 'Enter') return
    if (e.key.length !== 1) return // только печатаемые символы

    editor.value.focus()
    // Устанавливаем курсор в конец
    const range = document.createRange()
    const sel = window.getSelection()
    range.selectNodeContents(editor.value)
    range.collapse(false)
    sel.removeAllRanges()
    sel.addRange(range)
}

onMounted(() => {
    window.addEventListener('keydown', handleGlobalKeydown, true)
    document.addEventListener('selectionchange', rememberSelection)
})

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleGlobalKeydown, true)
    document.removeEventListener('selectionchange', rememberSelection)
})
</script>

<template>
    <div class="f fdc g6 w-100">
        <div class="message__input__text f faic relative">
            <div
                id="chat-message-editor"
                ref="editor"
                contenteditable="true"
                class="message__input w-100 scrollbar scrollbar--hidden"
                role="textbox"
                aria-label="Введите сообщение"
                aria-multiline="true"
                @keydown="onEditorKeyDown"
                @paste="handlePaste"
                @input="updateContent"
            />

            <transition name="k-fade">
                <div v-if="showPlaceholder" class="placeholder f faic" @click="keepFocus">
                    Введите сообщение...
                </div>
            </transition>
        </div>
    </div>
</template>
