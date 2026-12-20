import { describe, expect, it } from 'vitest'
import {
    buildMessageRows, buildMessageLayout, captureMessageAnchor, restoreMessageAnchor,
    messageRowKey, rowIndexAtOffset, visibleMessageRange
} from '@/features/chat/lib/virtualMessageLayout.js'

function messages(start, end) {
    return Array.from({ length: end - start + 1 }, (_, index) => {
        const id = index + start
        return { id, date: '2026-12-19T10:00:00+05:00', text: 'message '.repeat(id % 8 + 1) }
    })
}

describe('virtual message layout', () => {
    it('renders only the viewport and its overscan while preserving the full scroll height', () => {
        const layout = buildMessageLayout(buildMessageRows(messages(1, 500)))
        for (const offset of [0, layout.totalHeight / 2, layout.totalHeight - 720]) {
            const range = visibleMessageRange(layout, offset, 720)
            expect(range.end - range.start).toBeLessThan(60)
            expect(range.start).toBeLessThanOrEqual(rowIndexAtOffset(layout, offset))
            expect(range.end).toBeGreaterThan(rowIndexAtOffset(layout, offset + 720))
            expect(range.before + layout.offsets[range.end] - layout.offsets[range.start] + range.after)
                .toBe(layout.totalHeight)
        }
    })

    it('keeps the first message in place when older messages from the same day are prepended', () => {
        const previous = buildMessageLayout(buildMessageRows(messages(101, 200)))
        const next = buildMessageLayout(buildMessageRows(messages(1, 200)))
        const anchor = captureMessageAnchor(previous, 0)
        expect(anchor.key).toBe(messageRowKey(101))
        expect(restoreMessageAnchor(anchor, previous, next, 0))
            .toBe(next.offsets[next.indexes.get(anchor.key)] + anchor.offset)
    })

    it('compensates for changing measured heights and falls back to a surviving message after deletion', () => {
        const rows = buildMessageRows(messages(1, 10))
        const previous = buildMessageLayout(rows)
        const offset = previous.offsets[previous.indexes.get(messageRowKey(5))] + 12
        const anchor = captureMessageAnchor(previous, offset)
        const resized = buildMessageLayout(rows, new Map([[messageRowKey(1), 500]]))
        expect(restoreMessageAnchor(anchor, previous, resized, offset))
            .toBe(resized.offsets[resized.indexes.get(anchor.key)] + 12)

        const removed = buildMessageLayout(buildMessageRows(messages(6, 10)))
        const neighbor = messageRowKey(6)
        expect(restoreMessageAnchor(anchor, previous, removed, offset))
            .toBe(removed.offsets[removed.indexes.get(neighbor)] + offset - previous.offsets[previous.indexes.get(neighbor)])
    })

    it('uses school calendar dates and retains messages whose creation date is missing', () => {
        const rows = buildMessageRows([
            { id: 1, date: '2026-12-18T18:59:00Z' },
            { id: 2, date: '2026-12-18T19:00:00Z' },
            { id: 3 }
        ], new Date('2026-12-19T10:00:00+05:00'))
        expect(rows.filter((row) => row.type === 'day').map((row) => row.label))
            .toEqual(['вчера', 'сегодня', 'Без даты'])
        expect(rows.filter((row) => row.type === 'message').map((row) => row.message.id)).toEqual([1, 2, 3])
        expect(visibleMessageRange(buildMessageLayout([]), 0, 720)).toEqual({start: 0, end: 0, before: 0, after: 0})
    })
})
