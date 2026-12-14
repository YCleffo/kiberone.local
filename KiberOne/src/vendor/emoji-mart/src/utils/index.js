import stringFromCodePoint from '../polyfills/stringFromCodePoint'

function unifiedToNative(unified) {
    var unicodes = unified.split('-'),
        codePoints = unicodes.map((u) => `0x${u}`)

    return stringFromCodePoint.apply(null, codePoints)
}

function uniq(arr) {
    return arr.reduce((acc, item) => {
        if (acc.indexOf(item) === -1) {
            acc.push(item)
        }
        return acc
    }, [])
}

function intersect(a, b) {
    const uniqA = uniq(a)
    const uniqB = uniq(b)

    return uniqA.filter((item) => uniqB.indexOf(item) >= 0)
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

export { uniq, intersect, deepMerge, unifiedToNative }
