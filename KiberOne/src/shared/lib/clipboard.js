/**
 * Универсальное копирование текста в буфер обмена.
 *
 * Использует асинхронный Clipboard API, а при его отсутствии (или после
 * ошибки) — скрытый textarea + document.execCommand('copy').
 * Никогда не отклоняется: резолвится в true, только когда текст действительно
 * попал в буфер обмена.
 *
 * @param {unknown} text — текст для копирования
 * @returns {Promise<boolean>} — успешно ли скопировано
 */
export async function copyToClipboard(text) {
    const value = text == null ? '' : String(text)
    if (!value) return false

    if (navigator?.clipboard?.writeText) {
        try {
            await navigator.clipboard.writeText(value)
            return true
        } catch {
            // падаем в legacy-путь ниже
        }
    }

    return legacyCopy(value)
}

function legacyCopy(text) {
    const textarea = document.createElement('textarea')
    textarea.value = text
    textarea.setAttribute('readonly', '')
    textarea.style.position = 'fixed'
    textarea.style.top = '0'
    textarea.style.left = '0'
    textarea.style.opacity = '0'
    document.body.appendChild(textarea)
    textarea.focus()
    textarea.select()
    textarea.setSelectionRange(0, text.length)
    try {
        return document.execCommand('copy')
    } catch {
        return false
    } finally {
        document.body.removeChild(textarea)
    }
}