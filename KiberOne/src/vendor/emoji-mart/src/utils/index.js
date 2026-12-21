function unifiedToNative(unified) {
    if (typeof unified !== 'string' || !/^[0-9a-f]{1,6}(?:-[0-9a-f]{1,6})*$/i.test(unified)) {
        return ''
    }
    const codePoints = unified.split('-').map((code) => Number.parseInt(code, 16))
    if (codePoints.some((code) => code > 0x10ffff || (code >= 0xd800 && code <= 0xdfff))) {
        return ''
    }
    return String.fromCodePoint(...codePoints)
}

function deepMerge(a, b) {
    var o = {}

    for (let key in a) {
        let originalValue = a[key],
            value = originalValue

        if (Object.prototype.hasOwnProperty.call(b, key)) {
            value = b[key]
        }

        if (typeof value === 'object') {
            value = deepMerge(originalValue, value)
        }

        o[key] = value
    }

    return o
}

export { deepMerge, unifiedToNative }
