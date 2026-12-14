import fs from 'node:fs'
import path from 'node:path'
import process from 'node:process'

const ROOT = process.cwd()
const SRC_DIR = path.join(ROOT, 'src')
const TEXT_INPUT_TYPES = new Set(['', 'text', 'search', 'password', 'email', 'tel', 'url'])

const findVueFiles = (dir) => {
    const files = []
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const fullPath = path.join(dir, entry.name)
        if (entry.isDirectory()) {
            files.push(...findVueFiles(fullPath))
        } else if (entry.isFile() && entry.name.endsWith('.vue')) {
            files.push(fullPath)
        }
    }
    return files
}

const lineNumberAt = (content, index) => content.slice(0, index).split(/\r\n|\r|\n/).length

const findTagEnd = (content, start) => {
    let quote = null
    for (let index = start; index < content.length; index += 1) {
        const char = content[index]
        if (quote) {
            if (char === quote) {
                quote = null
            }
            continue
        }
        if (char === '"' || char === "'") {
            quote = char
            continue
        }
        if (char === '>') {
            return index
        }
    }
    return -1
}

const hasAttr = (tag, attrName) => {
    const escaped = attrName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
    const pattern = new RegExp(`(?:^|\\s)(?:${escaped}|:${escaped}|v-bind:${escaped})\\s*=`, 'u')
    return pattern.test(tag)
}

const getAttrValue = (tag, attrName) => {
    const escaped = attrName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
    const pattern = new RegExp(
        `(?:^|\\s)${escaped}\\s*=\\s*(?:"([^"]*)"|'([^']*)'|([^\\s>]+))`,
        'u'
    )
    const match = tag.match(pattern)
    return match?.[1] ?? match?.[2] ?? match?.[3] ?? ''
}

const needsAutocomplete = (tagName, tag) => {
    if (tagName === 'select' || tagName === 'textarea') {
        return true
    }
    const type = getAttrValue(tag, 'type').toLowerCase()
    return TEXT_INPUT_TYPES.has(type)
}

const scanFile = (filePath) => {
    const rawContent = fs.readFileSync(filePath, 'utf8')
    const content = rawContent.replace(/<!--[\s\S]*?-->/gu, (match) => ' '.repeat(match.length))
    const errors = []
    const tagStartPattern = /<(input|select|textarea)\b/gu
    let match

    while ((match = tagStartPattern.exec(content))) {
        const start = match.index
        const end = findTagEnd(content, start)
        if (end === -1) {
            continue
        }
        const tagName = match[1]
        const tag = content.slice(start, end + 1)
        const missing = []

        if (!hasAttr(tag, 'id')) {
            missing.push('id')
        }
        if (!hasAttr(tag, 'name')) {
            missing.push('name')
        }
        if (needsAutocomplete(tagName, tag) && !hasAttr(tag, 'autocomplete')) {
            missing.push('autocomplete')
        }

        if (missing.length > 0) {
            errors.push({
                line: lineNumberAt(rawContent, start),
                missing,
                tag: tag.replace(/\s+/gu, ' ').trim()
            })
        }

        tagStartPattern.lastIndex = end + 1
    }

    return errors
}

const allErrors = []
for (const filePath of findVueFiles(SRC_DIR)) {
    const relativePath = path.relative(ROOT, filePath)
    for (const error of scanFile(filePath)) {
        allErrors.push({ file: relativePath, ...error })
    }
}

if (allErrors.length > 0) {
    console.error('Form attribute check failed:')
    for (const error of allErrors) {
        console.error(
            `${error.file}:${error.line} missing ${error.missing.join(', ')} :: ${error.tag}`
        )
    }
    process.exit(1)
}

console.log('Form attribute check passed.')
