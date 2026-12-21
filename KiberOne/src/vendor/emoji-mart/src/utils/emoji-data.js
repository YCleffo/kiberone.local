import { unifiedToNative } from './index'
import { uncompress, buildSearch, normalizeSearch, searchWords } from './data'

const SKINS = ['1F3FB', '1F3FC', '1F3FD', '1F3FE', '1F3FF']
const unicodeKey = (value) => String(value ?? '').replace(/[\uFE0E\uFE0F]/gu, '')

export class EmojiIndex {
    constructor(data, { emojisToShowFilter } = {}) {
        this._data = uncompress(data)
        this._emojisFilter = emojisToShowFilter || null
        this._emojis = Object.create(null)
        this._categories = []
        this._unicode = new Map()
        this.buildIndex()
    }

    buildIndex() {
        for (const categoryData of this._data.categories) {
            if (!this.isCategoryNeeded(categoryData.id)) continue

            const category = { id: categoryData.id, name: categoryData.name, emojis: [] }
            for (const emojiId of categoryData.emojis) {
                const emoji = this.addEmoji(emojiId)
                if (emoji) category.emojis.push(emoji)
            }
            if (category.emojis.length) this._categories.push(category)
        }
    }

    findEmoji(value) {
        const input = String(value ?? '').trim()
        const id = input.replace(/^:(.+):$/, '$1')
        const aliases = this._data.aliases || {}
        const resolvedId = Object.prototype.hasOwnProperty.call(aliases, id) ? aliases[id] : id
        if (this._emojis[resolvedId]) return this._emojis[resolvedId]

        const match = this._unicode.get(unicodeKey(input))
        if (!match) return null
        return match.variation ? match.emoji.getVariation(match.variation) : match.emoji
    }

    categories() {
        return this._categories
    }

    emoji(emojiId) {
        const emoji = this.findEmoji(emojiId)
        if (!emoji) throw new Error(`Unknown emoji: ${emojiId}`)
        return emoji
    }

    firstEmoji() {
        const emoji = this._categories[0]?.emojis[0]
        if (!emoji) throw new Error('Empty emoji catalogue')
        return emoji
    }

    hasEmoji(emojiId) {
        return Boolean(this.findEmoji(emojiId))
    }

    search(value, maxResults = 75) {
        const query = normalizeSearch(value)
        if (!query) return null

        const exact = this.findEmoji(query === '-' ? '-1' : query)
        if (exact?.native && unicodeKey(query) === unicodeKey(exact.native)) return [exact]

        const terms = searchWords(query)
        if (!terms.length) return exact ? [exact] : []

        const results = []
        for (const emoji of Object.values(this._emojis)) {
            if (emoji === exact) {
                results.push({ emoji, score: -1 })
                continue
            }
            const searchable = emoji._data.search
            let score = normalizeSearch(emoji.name) === query ? -0.5 : 0
            let matches = true
            for (const term of terms) {
                let best = Infinity
                for (const candidate of searchable) {
                    if (candidate === term) {
                        best = 0
                        break
                    }
                    if (candidate.startsWith(term)) best = Math.min(best, 1)
                    else if (candidate.includes(term)) best = Math.min(best, 2)
                }
                if (!Number.isFinite(best)) {
                    matches = false
                    break
                }
                score += best
            }
            if (matches) results.push({ emoji, score })
        }
        if (exact && !results.some(({ emoji }) => emoji === exact)) results.unshift({ emoji: exact, score: -1 })
        return results.sort((a, b) => a.score - b.score).slice(0, maxResults).map(({ emoji }) => emoji)
    }

    registerEmoji(emoji) {
        this._emojis[emoji.id] = emoji
        if (emoji.native) this._unicode.set(unicodeKey(emoji.native), { emoji })
        for (const [variation, data] of Object.entries(emoji.skin_variations || {})) {
            const native = unifiedToNative(data.unified)
            if (native) this._unicode.set(unicodeKey(native), { emoji, variation })
        }
        return emoji
    }

    addCustomEmoji(customEmoji) {
        const data = { ...customEmoji, id: customEmoji.short_names[0], custom: true }
        data.search = buildSearch(data)
        return this.registerEmoji(new EmojiData(data))
    }

    addEmoji(emojiId) {
        const data = this._data.emojis[emojiId]
        if (!data || !this.isEmojiNeeded(data)) return false
        return this.registerEmoji(new EmojiData(data))
    }

    isCategoryNeeded() {
        return true
    }

    isEmojiNeeded(emoji) {
        return !this._emojisFilter || this._emojisFilter(emoji)
    }
}

export class EmojiData {
    constructor(data) {
        this._data = { ...data }
        Object.assign(this, sanitize(this._data))
        this.short_names = data.short_names || [this.id]
        this.short_name = this.short_names[0] || this.id
        this._variations = new Map()
    }

    getVariation(variation) {
        const data = this.skin_variations?.[variation]
        if (!data) return this
        if (!this._variations.has(variation)) {
            const skin = SKINS.indexOf(variation) + 2
            this._variations.set(variation, new EmojiData({
                ...this._data,
                ...data,
                skin_variations: null,
                skin_tone: skin > 1 ? skin : 1
            }))
        }
        return this._variations.get(variation)
    }

    getSkin(skin) {
        return this.getVariation(SKINS[skin - 2])
    }
}

export function sanitize(emoji) {
    const { name, short_names, emoticons, unified, custom, imageUrl, skin_variations, skin_tone } = emoji
    const id = emoji.id || short_names?.[0] || ''
    const colons = `:${id}:`
    if (custom) return { id, name, colons, emoticons, custom, imageUrl }

    return {
        id,
        name,
        colons,
        emoticons,
        unified: unified?.toLowerCase() || '',
        native: unifiedToNative(unified),
        skin_variations: skin_variations || null,
        skin_tone: skin_tone || 1
    }
}
