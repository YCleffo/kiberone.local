import { toSchoolCalendarDate } from '@/shared/lib/dateHelpers.js'
import { getMessageFileItems, isVisualFileItem } from '@/shared/media/useFileItems.js'

export const messageRowKey = (id) => `message:${id}`

export function buildMessageRows(messages, now = new Date()) {
    const groups = new Map()
    const today = toSchoolCalendarDate(now)
    const yesterday = new Date(today)
    yesterday.setDate(today.getDate() - 1)
    for (const message of messages) {
        const date = toSchoolCalendarDate(message.date ?? message.created_at)
        const key = date?.toDateString() || 'unknown'
        if (!groups.has(key)) {
            const label = !date ? 'Без даты'
                : key === today.toDateString() ? 'сегодня'
                : key === yesterday.toDateString() ? 'вчера'
                : date.toLocaleDateString('ru-RU', {
                    day: '2-digit',
                    month: 'long',
                    ...(date.getFullYear() !== today.getFullYear() ? { year: 'numeric' } : {})
                })
            groups.set(key, { key, label, messages: [] })
        }
        groups.get(key).messages.push(message)
    }
    const rows = []
    for (const group of groups.values()) {
        rows.push({ key: `day:${group.key}`, type: 'day', label: group.label, following: rows.length > 0 })
        group.messages.forEach((message, index) => {
            rows.push({
                key: messageRowKey(message.id),
                type: 'message',
                label: group.label,
                message,
                lastInDay: index === group.messages.length - 1
            })
        })
    }
    return rows
}

export function estimateMessageRowHeight(row, width = 720) {
    if (row.type === 'day') return row.following ? 72 : 50

    const message = row.message
    const text = String(message.text || '')
    const lineLength = Math.max(16, Math.floor(Math.min(400, width * 0.7) / 8))
    const lines = text ? text.split('\n').reduce((count, line) => count + Math.max(1, Math.ceil(line.length / lineLength)), 0) : 0
    const files = getMessageFileItems(message)
    const visualCount = files.filter(isVisualFileItem).length
    const mediaHeight = visualCount ? Math.ceil(visualCount / 2) * 260 + (visualCount === 1 ? 40 : 0) : 0
    return Math.max(
        42,
        32 + lines * 20 + mediaHeight + (files.length - visualCount) * 70 +
            (message.reply_to ? 60 : 0) + (message.forwarded_from ? 64 : 0) +
            (message._failed ? 40 : 0) + (row.lastInDay ? 0 : 6)
    )
}

export function buildMessageLayout(rows, heights = new Map(), width = 720) {
    const offsets = [0]
    const indexes = new Map()
    for (let index = 0; index < rows.length; index++) {
        const row = rows[index]
        indexes.set(row.key, index)
        const height = heights.get(row.key) || estimateMessageRowHeight(row, width)
        offsets.push(offsets[index] + height)
    }
    return { rows, offsets, indexes, totalHeight: offsets[offsets.length - 1] }
}

export function rowIndexAtOffset(layout, offset) {
    if (!layout.rows.length) return -1
    let low = 0
    let high = layout.rows.length - 1
    while (low < high) {
        const middle = Math.floor((low + high) / 2)
        if (layout.offsets[middle + 1] <= offset) low = middle + 1
        else high = middle
    }
    return low
}

export function visibleMessageRange(layout, offset, viewportHeight, overscan = 600) {
    if (!layout.rows.length) return { start: 0, end: 0, before: 0, after: 0 }
    const start = rowIndexAtOffset(layout, Math.max(0, offset - overscan))
    const end = rowIndexAtOffset(layout, offset + viewportHeight + overscan) + 1
    return {
        start,
        end,
        before: layout.offsets[start],
        after: layout.totalHeight - layout.offsets[end]
    }
}

// Use the first visible message instead of a date separator that may remain at the
// very top when older messages from the same day are inserted below that separator.
export function captureMessageAnchor(layout, offset) {
    let index = rowIndexAtOffset(layout, offset)
    if (index < 0) return null
    if (layout.rows[index].type === 'day' && index + 1 < layout.rows.length) index++
    return { key: layout.rows[index].key, index, offset: offset - layout.offsets[index] }
}

export function restoreMessageAnchor(anchor, previous, next, offset) {
    if (!anchor) return offset
    const match = next.indexes.get(anchor.key)
    if (match !== undefined) return next.offsets[match] + anchor.offset

    // A cached page may be trimmed or a message deleted. Keep a surviving neighbor
    // in the same position if the old and new windows still overlap.
    for (let index = anchor.index + 1; index < previous.rows.length; index++) {
        const nextIndex = next.indexes.get(previous.rows[index].key)
        if (nextIndex !== undefined) return next.offsets[nextIndex] + offset - previous.offsets[index]
    }
    for (let index = anchor.index - 1; index >= 0; index--) {
        const nextIndex = next.indexes.get(previous.rows[index].key)
        if (nextIndex !== undefined) return next.offsets[nextIndex] + offset - previous.offsets[index]
    }
    return offset
}
