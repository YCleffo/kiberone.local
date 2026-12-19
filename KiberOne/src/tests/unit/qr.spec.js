import { describe, expect, it } from 'vitest'
import {
    createQrMatrix,
    createQrPath,
    getQrViewBox
} from '../../shared/lib/qr.js'

const expectFinderPattern = (matrix, topRow, leftColumn) => {
    for (let row = 0; row < 7; row += 1) {
        for (let column = 0; column < 7; column += 1) {
            const isOuter = row === 0 || row === 6 || column === 0 || column === 6
            const isInner = row >= 2 && row <= 4 && column >= 2 && column <= 4
            expect(matrix[topRow + row][leftColumn + column]).toBe(isOuter || isInner)
        }
    }
}

const readFormatCopyA = (matrix) => {
    const size = matrix.length
    const bits = []
    for (let index = 0; index < 15; index += 1) {
        let row
        if (index < 6) row = index
        else if (index < 8) row = index + 1
        else row = size - 15 + index
        bits.push(matrix[row][8] ? 1 : 0)
    }
    return bits
}

const readFormatCopyB = (matrix) => {
    const size = matrix.length
    const bits = []
    for (let index = 0; index < 15; index += 1) {
        let column
        if (index < 8) column = size - index - 1
        else if (index < 9) column = 15 - index
        else column = 15 - index - 1
        bits.push(matrix[8][column] ? 1 : 0)
    }
    return bits
}

const bchTypeInfo = (data) => {
    const generator = 0x537
    const bitLength = (value) => value.toString(2).length
    let remainder = data << 10
    while (remainder > 0 && bitLength(remainder) >= bitLength(generator)) {
        remainder ^= generator << (bitLength(remainder) - bitLength(generator))
    }
    return ((data << 10) | remainder) ^ 0x5412
}

describe('qr.js', () => {
    it('builds a standard 21x21 version 1 matrix with finder patterns', () => {
        const matrix = createQrMatrix('Hello')

        expect(matrix).toHaveLength(21)
        expect(matrix.every((row) => row.length === 21)).toBe(true)
        expectFinderPattern(matrix, 0, 0)
        expectFinderPattern(matrix, 0, 14)
        expectFinderPattern(matrix, 14, 0)

        for (let index = 8; index < 13; index += 1) {
            expect(matrix[6][index]).toBe(index % 2 === 0)
            expect(matrix[index][6]).toBe(index % 2 === 0)
        }
    })

    it('encodes UTF-8 credentials within versions 1-10', () => {
        const text = 'Логин: student@example.com\nПароль: Kb1-abcdefghijkl'
        const matrix = createQrMatrix(text)
        const size = matrix.length

        expect(size).toBeGreaterThanOrEqual(21)
        expect(size).toBeLessThanOrEqual(57)
        expect((size - 17) % 4).toBe(0)
        expect(createQrMatrix('a'.repeat(14))).toHaveLength(21)
        expect(createQrMatrix('a'.repeat(15))).toHaveLength(25)
        expect(createQrMatrix('a'.repeat(213))).toHaveLength(57)
    })

    it('writes matching format information copies with valid BCH bits for level M', () => {
        const matrix = createQrMatrix('KiberOne temporary password')

        expect(readFormatCopyA(matrix)).toEqual(readFormatCopyB(matrix))

        const formatValue = readFormatCopyA(matrix).reduce(
            (value, bit, index) => value | (bit << index),
            0
        )
        const validMasks = Array.from({ length: 8 }, (_, mask) => bchTypeInfo(mask))
        expect(validMasks).toContain(formatValue)
    })

    it('throws when data exceeds the supported capacity', () => {
        expect(() => createQrMatrix('a'.repeat(214))).toThrow('too long')
    })

    it('generates an SVG path and quiet-zone viewBox', () => {
        const matrix = createQrMatrix('Hello')
        const path = createQrPath(matrix)

        expect(path.startsWith('M')).toBe(true)
        expect(path).toContain('h1v1h-1z')
        expect(getQrViewBox(matrix.length)).toBe('-4 -4 29 29')
    })
})
