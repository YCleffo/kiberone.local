export const PLACEHOLDER_EMAIL_DOMAIN = 'kiberone.local'
export const PLACEHOLDER_EMAIL_SUFFIX = `@${PLACEHOLDER_EMAIL_DOMAIN}`

export const isPlaceholderEmail = (email) => {
    if (typeof email !== 'string') return false
    const normalized = email.trim().toLowerCase()
    return (
        normalized.length > PLACEHOLDER_EMAIL_SUFFIX.length &&
        normalized.endsWith(PLACEHOLDER_EMAIL_SUFFIX)
    )
}
