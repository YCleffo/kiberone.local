export function normalizeAppSelectOption(raw) {
    if (raw && typeof raw === 'object' && !Array.isArray(raw)) {
        const value = Object.prototype.hasOwnProperty.call(raw, 'value')
            ? raw.value
            : Object.prototype.hasOwnProperty.call(raw, 'id')
              ? raw.id
              : Object.prototype.hasOwnProperty.call(raw, 'key')
                ? raw.key
                : raw.label
        const labelSource = Object.prototype.hasOwnProperty.call(raw, 'label')
            ? raw.label
            : Object.prototype.hasOwnProperty.call(raw, 'name')
              ? raw.name
              : value
        const label = String(labelSource ?? '')
        return {
            value,
            label,
            searchText: String(raw.searchText ?? raw.keywords ?? label),
            disabled: Boolean(raw.disabled),
            created: Boolean(raw.created),
            raw
        }
    }
    const label = String(raw ?? '')
    return {
        value: raw,
        label,
        searchText: label,
        disabled: false,
        created: false,
        raw: { value: raw, label }
    }
}

export function getAppSelectValueKey(value, trackBy) {
    const resolved = trackBy && value && typeof value === 'object'
        ? value?.[trackBy]
        : value
    if (resolved === null) return 'null'
    if (resolved === undefined) return 'undefined'
    const type = typeof resolved
    if (type === 'string') return `s:${resolved}`
    if (type === 'number') return Number.isNaN(resolved) ? 'n:nan' : `n:${resolved}`
    if (type === 'boolean') return `b:${resolved ? 1 : 0}`
    if (type === 'bigint') return `bi:${resolved.toString()}`
    if (type === 'object') {
        try {
            return `o:${JSON.stringify(resolved)}`
        } catch {
            return `o:${String(resolved)}`
        }
    }
    return `${type}:${String(resolved)}`
}

export function areAppSelectValuesSame(left, right, trackBy) {
    return getAppSelectValueKey(left, trackBy) === getAppSelectValueKey(right, trackBy)
}

export function toAppSelectSearchToken(value) {
    return String(value ?? '').trim().toLowerCase()
}
