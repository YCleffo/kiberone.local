export function encryptText(text) {
    return typeof text === 'string' ? text : String(text ?? '')
}

export function decryptText(encryptedText) {
    return typeof encryptedText === 'string' ? encryptedText : ''
}
