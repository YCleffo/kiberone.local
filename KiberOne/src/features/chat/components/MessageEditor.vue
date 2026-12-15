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

const handlePaste = (event) => {
    event.preventDefault()
    const text = event.clipboardData.getData('text/plain')

    const selection = window.getSelection()
    if (!selection.rangeCount) return
    const range = selection.getRangeAt(0)
    range.deleteContents()

    const textNode = document.createTextNode(text)
    range.insertNode(textNode)

    range.setStartAfter(textNode)
    range.collapse(true)
    selection.removeAllRanges()
    selection.addRange(range)

    updateContent()
}

const keepFocus = () => {
    if (editor.value) {
        editor.value.focus()
    }
}

const clear = () => {
    if (editor.value) {
        editor.value.innerHTML = ''
    }
}

const insertText = (text) => {
    if (!editor.value) return
    editor.value.focus()

    const selection = window.getSelection()
    if (!selection.rangeCount) {
        editor.value.innerText += text
    } else {
        const range = selection.getRangeAt(0)
        range.deleteContents()
        const textNode = document.createTextNode(text)
        range.insertNode(textNode)
        range.setStartAfter(textNode)
        range.collapse(true)
        selection.removeAllRanges()
        selection.addRange(range)
    }
    updateContent()
}

const setInnerText = (text) => {
    if (editor.value) {
        editor.value.innerText = text
    }
}

watch(
    () => props.modelValue,
    (newVal) => {
        if (editor.value && editor.value.innerText !== newVal) {
            editor.value.innerText = newVal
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
})

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleGlobalKeydown, true)
})
</script>

<template>
    <div class="f fdc g6 w-100">
        <div class="message__input__text relative">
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

            <transition name="move__rigrht">
                <div v-if="showPlaceholder" class="placeholder" @click="keepFocus">
                    Введите сообщение...
                </div>
            </transition>
        </div>
    </div>
</template>
