const mapping = {
    name: 'a',
    unified: 'b',
    non_qualified: 'c',
    has_img_apple: 'd',
    has_img_google: 'e',
    has_img_twitter: 'f',
    has_img_facebook: 'h',
    keywords: 'j',
    emoticons: 'l',
    text: 'm',
    short_names: 'n',
    added_in: 'o'
}

const buildSearch = (emoji) => {
    const search = []

    var addToSearch = (strings, split) => {
        if (!strings) {
            return
        }

        ; (Array.isArray(strings) ? strings : [strings]).forEach((string) => {
            ; (split ? string.split(/[-|_|\s]+/) : [string]).forEach((s) => {
                s = s.toLowerCase()

                if (search.indexOf(s) == -1) {
                    search.push(s)
                }
            })
        })
    }

    addToSearch(emoji.short_names, true)
    addToSearch(emoji.name, true)
    addToSearch(emoji.keywords, false)
    addToSearch(emoji.emoticons, false)

    return search.join(',')
}

const uncompress = (data) => {
    const newEmojis = {}
    for (let id in data.emojis) {
        let emoji = data.emojis[id]
        let updatedEmoji = { ...emoji }
        for (let key in mapping) {
            const oldKey = mapping[key]
            updatedEmoji[key] = emoji[oldKey]
            delete updatedEmoji[oldKey]
        }
        if (!updatedEmoji.short_names) updatedEmoji.short_names = []
        updatedEmoji.short_names.unshift(id)
        updatedEmoji.text = updatedEmoji.text || ''
        updatedEmoji.added_in = Number(updatedEmoji.added_in || 6).toFixed(1)
        updatedEmoji.search = buildSearch(updatedEmoji)
        newEmojis[id] = updatedEmoji
    }
    const newData = {
        ...data,
        emojis: newEmojis
    }
    return newData
}

export { buildSearch, uncompress }
