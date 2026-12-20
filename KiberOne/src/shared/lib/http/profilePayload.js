export function withProfileAvatar(fields, avatar) {
    if (!avatar) return fields
    const form = new FormData()
    Object.entries(fields).forEach(([key, value]) => {
        if (Array.isArray(value)) {
            value.forEach((item) => form.append(`${key}[]`, item))
        } else if (value !== undefined) {
            form.append(key, value ?? '')
        }
    })
    form.append('avatar', avatar, avatar.name || 'avatar.png')
    return form
}
