const PLACEHOLDER_EMAIL_DOMAIN = 'kiberone.local'
export const PLACEHOLDER_EMAIL_SUFFIX = `@${PLACEHOLDER_EMAIL_DOMAIN}`

export const isPlaceholderEmail = (email) => {
    if (typeof email !== 'string') return false
    const normalized = email.trim().toLowerCase()
    return (
        normalized.length > PLACEHOLDER_EMAIL_SUFFIX.length &&
        normalized.endsWith(PLACEHOLDER_EMAIL_SUFFIX)
    )
}

export function maskProfileEmail(value) {
    const email = String(value || '').trim()
    if (!email || isPlaceholderEmail(email)) return 'Почта не указана'
    const at = email.lastIndexOf('@')
    if (at <= 0) return 'Почта не указана'
    const local = Array.from(email.slice(0, at))
    const visible = Math.floor(local.length / 2)
    return local.slice(0, visible).join('') + '•'.repeat(local.length - visible) + email.slice(at)
}
