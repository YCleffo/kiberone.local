const mapping = {
    name: 'a',
    unified: 'b',
    non_qualified: 'c',
    keywords: 'j',
    emoticons: 'l',
    text: 'm',
    short_names: 'n',
    added_in: 'o'
}

const normalizeSearch = (value) =>
    String(value ?? '').normalize('NFKC').toLocaleLowerCase('ru-RU').replaceAll('ё', 'е').trim()

const searchWords = (value) => normalizeSearch(value).split(/[\s,|_-]+/u).filter(Boolean)

const buildSearch = (emoji) => {
    const phrases = [emoji.name, ...(emoji.short_names || []), ...(emoji.keywords || []), ...(emoji.emoticons || [])]
        .map(normalizeSearch)
        .filter(Boolean)

    return [...new Set(phrases.flatMap((phrase) => [phrase, ...searchWords(phrase)]))]
}

const uncompress = (data) => {
    const newEmojis = {}
    const aliasesById = new Map()
    for (const [alias, id] of Object.entries(data.aliases || {})) {
        if (!aliasesById.has(id)) aliasesById.set(id, [])
        aliasesById.get(id).push(alias)
    }
    for (let id in data.emojis) {
        let emoji = data.emojis[id]
        let updatedEmoji = { ...emoji }
        for (let key in mapping) {
            const oldKey = mapping[key]
            updatedEmoji[key] = emoji[oldKey]
            delete updatedEmoji[oldKey]
        }
        updatedEmoji.id = id
        updatedEmoji.short_names = [...new Set([id, ...(updatedEmoji.short_names || []), ...(aliasesById.get(id) || [])])]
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

export { buildSearch, normalizeSearch, searchWords, uncompress }
