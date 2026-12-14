const QR_MAX_VERSION = 10
const QR_MARGIN = 4
const EC_LEVEL_M_BITS = 0

const RS_BLOCKS_M = {
    1: [[1, 26, 16]],
    2: [[1, 44, 28]],
    3: [[1, 70, 44]],
    4: [[2, 50, 32]],
    5: [[2, 67, 43]],
    6: [[4, 43, 27]],
    7: [[4, 49, 31]],
    8: [
        [2, 60, 38],
        [2, 61, 39]
    ],
    9: [
        [3, 58, 36],
        [2, 59, 37]
    ],
    10: [
        [4, 69, 43],
        [1, 70, 44]
    ]
}

const ALIGNMENT_CENTERS = {
    1: [],
    2: [6, 18],
    3: [6, 22],
    4: [6, 26],
    5: [6, 30],
    6: [6, 34],
    7: [6, 22, 38],
    8: [6, 24, 42],
    9: [6, 26, 46],
    10: [6, 28, 50]
}

const GF_EXP = new Uint8Array(512)
const GF_LOG = new Uint8Array(256)
{
    let value = 1
    for (let index = 0; index < 255; index += 1) {
        GF_EXP[index] = value
        GF_LOG[value] = index
        value <<= 1
        if (value & 0x100) value ^= 0x11d
    }
    for (let index = 255; index < 512; index += 1) {
        GF_EXP[index] = GF_EXP[index - 255]
    }
}

const gfMul = (a, b) => (a === 0 || b === 0 ? 0 : GF_EXP[GF_LOG[a] + GF_LOG[b]])

const buildGeneratorPolynomial = (degree) => {
    let polynomial = [1]
    for (let index = 0; index < degree; index += 1) {
        const next = new Array(polynomial.length + 1).fill(0)
        for (let term = 0; term < polynomial.length; term += 1) {
            next[term] ^= gfMul(polynomial[term], 1)
            next[term + 1] ^= gfMul(polynomial[term], GF_EXP[index])
        }
        polynomial = next
    }
    return polynomial
}

const computeReedSolomon = (data, eccCount) => {
    const generator = buildGeneratorPolynomial(eccCount)
    const remainder = new Array(eccCount).fill(0)

    for (const byte of data) {
        const factor = byte ^ remainder[0]
        for (let index = 0; index < eccCount - 1; index += 1) {
            remainder[index] = remainder[index + 1] ^ gfMul(generator[index + 1], factor)
        }
        remainder[eccCount - 1] = gfMul(generator[eccCount], factor)
    }

    return remainder
}

const bitLength = (value) => {
    let length = 0
    let current = value
    while (current > 0) {
        length += 1
        current >>>= 1
    }
    return length
}

const getBchTypeInfo = (data) => {
    const generator = 0x537
    const mask = 0x5412
    let remainder = data << 10
    while (bitLength(remainder) - bitLength(generator) >= 0) {
        remainder ^= generator << (bitLength(remainder) - bitLength(generator))
    }
    return ((data << 10) | remainder) ^ mask
}

const getBchTypeNumber = (version) => {
    const generator = 0x1f25
    let remainder = version << 12
    while (bitLength(remainder) - bitLength(generator) >= 0) {
        remainder ^= generator << (bitLength(remainder) - bitLength(generator))
    }
    return (version << 12) | remainder
}

const encodeUtf8 = (text) => {
    if (typeof TextEncoder !== 'undefined') {
        return Array.from(new TextEncoder().encode(String(text)))
    }
    const encoded = encodeURIComponent(String(text))
    const bytes = []
    for (let index = 0; index < encoded.length; index += 1) {
        if (encoded[index] === '%') {
            bytes.push(Number.parseInt(encoded.slice(index + 1, index + 3), 16))
            index += 2
        } else {
            bytes.push(encoded.charCodeAt(index))
        }
    }
    return bytes
}

const getDataCodewordCount = (version) =>
    (RS_BLOCKS_M[version] || []).reduce((sum, [count, , dataCount]) => sum + count * dataCount, 0)

const getByteCapacity = (version) => {
    if (!RS_BLOCKS_M[version]) return 0
    const characterCountBits = version <= 9 ? 8 : 16
    const totalBits = getDataCodewordCount(version) * 8
    return Math.floor((totalBits - 4 - characterCountBits) / 8)
}

export const getQrByteCapacity = (version) => getByteCapacity(Number(version))

const chooseVersion = (byteLength) => {
    for (let version = 1; version <= QR_MAX_VERSION; version += 1) {
        if (byteLength <= getByteCapacity(version)) return version
    }
    throw new Error('QR data is too long')
}

const createDataCodewords = (bytes, version) => {
    const totalDataCodewords = getDataCodewordCount(version)
    const bits = []
    const appendBits = (value, length) => {
        for (let index = length - 1; index >= 0; index -= 1) {
            bits.push((value >>> index) & 1)
        }
    }

    appendBits(0b0100, 4)
    appendBits(bytes.length, version <= 9 ? 8 : 16)
    for (const byte of bytes) appendBits(byte, 8)

    const totalBits = totalDataCodewords * 8
    const terminatorLength = Math.min(4, Math.max(0, totalBits - bits.length))
    for (let index = 0; index < terminatorLength; index += 1) bits.push(0)
    while (bits.length % 8 !== 0) bits.push(0)

    const dataCodewords = []
    for (let index = 0; index < bits.length; index += 8) {
        let byte = 0
        for (let bit = 0; bit < 8; bit += 1) {
            byte = (byte << 1) | bits[index + bit]
        }
        dataCodewords.push(byte)
    }

    const padBytes = [0xec, 0x11]
    let padIndex = 0
    while (dataCodewords.length < totalDataCodewords) {
        dataCodewords.push(padBytes[padIndex % 2])
        padIndex += 1
    }

    return dataCodewords
}

const interleaveWithEcc = (dataCodewords, version) => {
    const groups = RS_BLOCKS_M[version]
    const blocks = []
    let offset = 0

    for (const [count, totalCount, dataCount] of groups) {
        for (let index = 0; index < count; index += 1) {
            const data = dataCodewords.slice(offset, offset + dataCount)
            offset += dataCount
            blocks.push({
                data,
                ecc: computeReedSolomon(data, totalCount - dataCount)
            })
        }
    }

    const maxDataLength = Math.max(...blocks.map((block) => block.data.length))
    const maxEccLength = Math.max(...blocks.map((block) => block.ecc.length))
    const result = []

    for (let index = 0; index < maxDataLength; index += 1) {
        for (const block of blocks) {
            if (index < block.data.length) result.push(block.data[index])
        }
    }
    for (let index = 0; index < maxEccLength; index += 1) {
        for (const block of blocks) {
            if (index < block.ecc.length) result.push(block.ecc[index])
        }
    }

    return result
}

const maskMatches = (mask, row, column) => {
    switch (mask) {
        case 0:
            return (row + column) % 2 === 0
        case 1:
            return row % 2 === 0
        case 2:
            return column % 3 === 0
        case 3:
            return (row + column) % 3 === 0
        case 4:
            return (Math.floor(row / 2) + Math.floor(column / 3)) % 2 === 0
        case 5:
            return ((row * column) % 2) + ((row * column) % 3) === 0
        case 6:
            return (((row * column) % 2) + ((row * column) % 3)) % 2 === 0
        case 7:
            return (((row + column) % 2) + ((row * column) % 3)) % 2 === 0
        default:
            return false
    }
}

const drawFormatInfo = (matrix, mask) => {
    const size = matrix.length
    const bits = getBchTypeInfo((EC_LEVEL_M_BITS << 3) | mask)

    for (let index = 0; index < 15; index += 1) {
        const dark = ((bits >>> index) & 1) === 1
        let row
        if (index < 6) row = index
        else if (index < 8) row = index + 1
        else row = size - 15 + index
        matrix[row][8] = dark

        let column
        if (index < 8) column = size - index - 1
        else if (index < 9) column = 15 - index - 1 + 1
        else column = 15 - index - 1
        matrix[8][column] = dark
    }

    matrix[size - 8][8] = true
}

const evaluatePenalty = (matrix) => {
    const size = matrix.length
    let penalty = 0

    const scoreLine = (get) => {
        let runColor = get(0)
        let runLength = 1
        for (let index = 1; index < size; index += 1) {
            const dark = get(index)
            if (dark === runColor) {
                runLength += 1
            } else {
                if (runLength >= 5) penalty += 3 + (runLength - 5)
                runColor = dark
                runLength = 1
            }
        }
        if (runLength >= 5) penalty += 3 + (runLength - 5)

        for (let start = 0; start <= size - 11; start += 1) {
            let pattern = ''
            for (let offset = 0; offset < 11; offset += 1) {
                pattern += get(start + offset) ? '1' : '0'
            }
            if (pattern === '10111010000' || pattern === '00001011101') penalty += 40
        }
    }

    for (let row = 0; row < size; row += 1) {
        scoreLine((column) => matrix[row][column])
    }
    for (let column = 0; column < size; column += 1) {
        scoreLine((row) => matrix[row][column])
    }

    for (let row = 0; row < size - 1; row += 1) {
        for (let column = 0; column < size - 1; column += 1) {
            const value = matrix[row][column]
            if (
                value === matrix[row][column + 1] &&
                value === matrix[row + 1][column] &&
                value === matrix[row + 1][column + 1]
            ) {
                penalty += 3
            }
        }
    }

    let darkCount = 0
    for (let row = 0; row < size; row += 1) {
        for (let column = 0; column < size; column += 1) {
            if (matrix[row][column]) darkCount += 1
        }
    }
    const total = size * size
    const percent = (darkCount * 100) / total
    const previousMultiple = Math.floor(percent / 5) * 5
    const nextMultiple = Math.ceil(percent / 5) * 5
    penalty += (Math.min(Math.abs(previousMultiple - 50), Math.abs(nextMultiple - 50)) / 5) * 10

    return penalty
}

export const createQrMatrix = (text, options = {}) => {
    const bytes = encodeUtf8(String(text ?? ''))
    const version = options.version ? Number(options.version) : chooseVersion(bytes.length)

    if (!Number.isInteger(version) || version < 1 || version > QR_MAX_VERSION) {
        throw new Error('Unsupported QR version')
    }
    if (bytes.length > getByteCapacity(version)) {
        throw new Error('QR data is too long')
    }

    const size = 17 + 4 * version
    const modules = Array.from({ length: size }, () => new Array(size).fill(false))
    const reserved = Array.from({ length: size }, () => new Array(size).fill(false))

    const setFunction = (row, column, dark) => {
        if (row < 0 || row >= size || column < 0 || column >= size) return
        modules[row][column] = Boolean(dark)
        reserved[row][column] = true
    }

    const drawFinder = (topRow, leftColumn) => {
        for (let rowOffset = -1; rowOffset <= 7; rowOffset += 1) {
            for (let columnOffset = -1; columnOffset <= 7; columnOffset += 1) {
                const row = topRow + rowOffset
                const column = leftColumn + columnOffset
                if (row < 0 || row >= size || column < 0 || column >= size) continue
                const isSeparator =
                    rowOffset === -1 || rowOffset === 7 || columnOffset === -1 || columnOffset === 7
                const isOuter =
                    rowOffset === 0 || rowOffset === 6 || columnOffset === 0 || columnOffset === 6
                const isInner =
                    rowOffset >= 2 && rowOffset <= 4 && columnOffset >= 2 && columnOffset <= 4
                setFunction(row, column, !isSeparator && (isOuter || isInner))
            }
        }
    }

    drawFinder(0, 0)
    drawFinder(0, size - 7)
    drawFinder(size - 7, 0)

    for (let index = 8; index < size - 8; index += 1) {
        setFunction(6, index, index % 2 === 0)
        setFunction(index, 6, index % 2 === 0)
    }

    const centers = ALIGNMENT_CENTERS[version]
    for (const rowCenter of centers) {
        for (const columnCenter of centers) {
            if (
                (rowCenter === 6 && columnCenter === 6) ||
                (rowCenter === 6 && columnCenter === size - 7) ||
                (rowCenter === size - 7 && columnCenter === 6)
            ) {
                continue
            }
            for (let rowOffset = -2; rowOffset <= 2; rowOffset += 1) {
                for (let columnOffset = -2; columnOffset <= 2; columnOffset += 1) {
                    const distance = Math.max(Math.abs(rowOffset), Math.abs(columnOffset))
                    setFunction(
                        rowCenter + rowOffset,
                        columnCenter + columnOffset,
                        distance !== 1
                    )
                }
            }
        }
    }

    for (let index = 0; index < 15; index += 1) {
        let row
        if (index < 6) row = index
        else if (index < 8) row = index + 1
        else row = size - 15 + index
        reserved[row][8] = true

        let column
        if (index < 8) column = size - index - 1
        else if (index < 9) column = 15 - index - 1 + 1
        else column = 15 - index - 1
        reserved[8][column] = true
    }
    reserved[size - 8][8] = true
    modules[size - 8][8] = true

    if (version >= 7) {
        const versionBits = getBchTypeNumber(version)
        for (let index = 0; index < 18; index += 1) {
            const dark = ((versionBits >>> index) & 1) === 1
            const row = Math.floor(index / 3)
            const column = (index % 3) + size - 11
            setFunction(row, column, dark)
            setFunction(column, row, dark)
        }
    }

    const dataCodewords = createDataCodewords(bytes, version)
    const codewords = interleaveWithEcc(dataCodewords, version)
    const totalBits = codewords.length * 8

    let bitIndex = 0
    let upward = true
    for (let right = size - 1; right >= 1; right -= 2) {
        if (right === 6) right = 5
        for (let vertical = 0; vertical < size; vertical += 1) {
            const row = upward ? size - 1 - vertical : vertical
            for (let offset = 0; offset < 2; offset += 1) {
                const column = right - offset
                if (reserved[row][column]) continue
                const dark =
                    bitIndex < totalBits
                        ? ((codewords[bitIndex >>> 3] >>> (7 - (bitIndex & 7))) & 1) === 1
                        : false
                modules[row][column] = dark
                bitIndex += 1
            }
        }
        upward = !upward
    }

    let bestMatrix = null
    let bestPenalty = Number.POSITIVE_INFINITY
    for (let mask = 0; mask < 8; mask += 1) {
        const candidate = modules.map((row) => row.slice())
        for (let row = 0; row < size; row += 1) {
            for (let column = 0; column < size; column += 1) {
                if (!reserved[row][column] && maskMatches(mask, row, column)) {
                    candidate[row][column] = !candidate[row][column]
                }
            }
        }
        drawFormatInfo(candidate, mask)
        const penalty = evaluatePenalty(candidate)
        if (penalty < bestPenalty) {
            bestPenalty = penalty
            bestMatrix = candidate
        }
    }

    return bestMatrix
}

export const createQrPath = (matrix) => {
    let path = ''
    for (let row = 0; row < matrix.length; row += 1) {
        for (let column = 0; column < matrix[row].length; column += 1) {
            if (matrix[row][column]) {
                path += `M${column} ${row}h1v1h-1z`
            }
        }
    }
    return path
}

export const getQrViewBox = (matrixSize) => {
    const total = matrixSize + QR_MARGIN * 2
    return `${-QR_MARGIN} ${-QR_MARGIN} ${total} ${total}`
}

export const getQrQuietZone = () => QR_MARGIN
