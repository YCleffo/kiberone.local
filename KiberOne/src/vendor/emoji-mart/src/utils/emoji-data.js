import { intersect } from './index'
import { uncompress, buildSearch } from './data'

export class EmojiIndex {
    constructor(data, { emojisToShowFilter } = {}) {
        this._data = uncompress(data)
        this._emojisFilter = emojisToShowFilter || null

        this._emojis = {}

        this._categories = []
        this._searchIndex = {}
        this.buildIndex()
    }

    buildIndex() {
        let allCategories = this._data.categories

        allCategories.forEach((categoryData) => {
            if (!this.isCategoryNeeded(categoryData.id)) {
                return
            }
            let category = {
                id: categoryData.id,
                name: categoryData.name,
                emojis: []
            }
            categoryData.emojis.forEach((emojiId) => {
                let emoji = this.addEmoji(emojiId)
                if (emoji) {
                    category.emojis.push(emoji)
                }
            })
            if (category.emojis.length) {
                this._categories.push(category)
            }
        })
    }

    findEmoji(emoji) {
        let matches = emoji.match()

        if (matches) {
            emoji = matches[1]
        }

        if (this._data.aliases.hasOwnProperty.call(emoji)) {
            emoji = this._data.aliases[emoji]
        }

        return this._emojis[emoji] || null
    }

    categories() {
        return this._categories
    }

    emoji(emojiId) {
        if (this._data.aliases.hasOwnProperty.call(emojiId)) {
            emojiId = this._data.aliases[emojiId]
        }
        let emoji = this._emojis[emojiId]
        if (!emoji) {
            throw new Error('Не удается найти эмодзи по идентификатору: ' + emojiId)
        }
        return emoji
    }

    firstEmoji() {
        let emoji = this._emojis[Object.keys(this._emojis)[0]]
        if (!emoji) {
            throw new Error('Не удается получить первый эмодзи')
        }
        return emoji
    }

    hasEmoji(emojiId) {
        if (this._data.aliases.hasOwnProperty.call(emojiId)) {
            emojiId = this._data.aliases[emojiId]
        }
        if (this._emojis[emojiId]) {
            return true
        }
        return false
    }

    search(value, maxResults) {
        maxResults || (maxResults = 75)
        if (!value.length) {
            return null
        }
        if (value == '-' || value == '-1') {
            return [this.emoji('-1')]
        }

        let values = value.toLowerCase().split(/[\s|,|\-|_]+/)

        if (values.length > 2) {
            values = [values[0], values[1]]
        }

        let allResults = values
            .map((value) => {
                let emojis = this._emojis
                let currentIndex = this._searchIndex
                let length = 0

                for (let charIndex = 0; charIndex < value.length; charIndex++) {
                    const char = value[charIndex]
                    length++

                    currentIndex[char] || (currentIndex[char] = {})
                    currentIndex = currentIndex[char]

                    if (!currentIndex.results) {
                        let scores = {}
                        currentIndex.results = []
                        currentIndex.emojis = {}

                        for (let emojiId in emojis) {
                            let emoji = emojis[emojiId]
                            let search = emoji._data.search
                            let sub = value.substr(0, length)
                            let subIndex = search.indexOf(sub)
                            if (subIndex != -1) {
                                let score = subIndex + 1
                                if (sub == emojiId) score = 0

                                currentIndex.results.push(emoji)
                                currentIndex.emojis[emojiId] = emoji

                                scores[emojiId] = score
                            }
                        }
                        currentIndex.results.sort((a, b) => {
                            var aScore = scores[a.id],
                                bScore = scores[b.id]
                            return aScore - bScore
                        })
                    }

                    emojis = currentIndex.emojis
                }
                return currentIndex.results
            })
            .filter((a) => a)

        let results
        if (allResults.length > 1) {
            results = intersect.apply(null, allResults)
        } else if (allResults.length) {
            results = allResults[0]
        } else {
            results = []
        }
        if (results && results.length > maxResults) {
            results = results.slice(0, maxResults)
        }
        return results
    }

    addCustomEmoji(customEmoji) {
        let emojiData = Object.assign({}, customEmoji, {
            id: customEmoji.short_names[0],
            custom: true
        })
        if (!emojiData.search) {
            emojiData.search = buildSearch(emojiData)
        }
        let emoji = new EmojiData(emojiData)
        this._emojis[emoji.id] = emoji
        return emoji
    }

    addEmoji(emojiId) {
        let data = this._data.emojis[emojiId]

        if (!this.isEmojiNeeded(data)) {
            return false
        }

        let emoji = new EmojiData(data)
        this._emojis[emojiId] = emoji

        return emoji
    }

    isCategoryNeeded() {
        return true
    }

    isEmojiNeeded(emoji) {
        if (this._emojisFilter) {
            return this._emojisFilter(emoji)
        }
        return true
    }
}

const SKINS = ['1F3FB', '1F3FC', '1F3FD', '1F3FE', '1F3FF']

export class EmojiData {
    constructor(data) {
        this._data = Object.assign({}, data)
        this._sanitized = sanitize(this._data)
        for (let key in this._sanitized) {
            this[key] = this._sanitized[key]
        }
        this.short_names = this._data.short_names || (this._data.id ? [this._data.id] : [])
        this.short_name = this.short_names[0] || this._data.id || ''
        this._skins = null
        if (this._data.skin_variations) {
            this._skins = []
            for (let skinIdx in SKINS) {
                let skinKey = SKINS[skinIdx]
                let variationData = this._data.skin_variations[skinKey]
                if (variationData) {
                    let skinData = Object.assign({}, data, variationData)
                    delete skinData.skin_variations
                    skinData['skin_tone'] = parseInt(skinIdx) + 2
                    this._skins.push(new EmojiData(skinData))
                } else {
                    this._skins.push(this)
                }
            }
        }
    }

    getSkin(skin) {
        if (this._skins && skin > 1 && this._skins[skin - 2]) {
            return this._skins[skin - 2]
        }
        return this
    }
}

export class EmojiView {
    constructor(emoji, set, fallback, emojiTooltip) {
        this._emoji = emoji
        this._set = set
        this._fallback = fallback

        this.canRender = this._canRender()
        this.content = this._content()
        this.title = emojiTooltip === true ? emoji.short_name : null
    }

    getEmoji() {
        return this._emoji ? this._emoji : null
    }

    _canRender() {
        return this._hasEmoji() || this._hasFallback()
    }

    _hasFallback() {
        return typeof this._fallback == 'function'
    }

    _content() {
        if (this._hasEmoji()) {
            return ''
        }
        return this._hasFallback() ? this._fallback(this.getEmoji()) : null
    }

    _hasEmoji() {
        var hasImage = false
        if (this._set) {
            hasImage = this._emoji['has_img_' + this._set]
        }
        return hasImage
    }

    _emojiType() {
        if (this._hasEmoji()) {
            return 'image'
        }
        return 'fallback'
    }
}

export function sanitize(emoji) {
    var { name, short_names, emoticons, unified, custom, imageUrl, skin_variations, skin_tone } =
            emoji,
        id = emoji.id || (short_names && short_names[0]) || '',
        colons = `:${id}:`

    if (custom) {
        return {
            id,
            name,
            colons,
            emoticons,
            custom,
            imageUrl
        }
    }

    return {
        id,
        name,
        colons,
        emoticons,
        unified: unified ? unified.toLowerCase() : '',
        skin_variations: skin_variations || null,
        skin_tone: skin_tone || 1
    }
}
