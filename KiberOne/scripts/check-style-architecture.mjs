import fs from 'node:fs'
import path from 'node:path'
import postcss from 'postcss'

const root = path.resolve(import.meta.dirname, '..')
const sourceRoot = path.join(root, 'src')
const globalStylesRoot = path.join(sourceRoot, 'shared', 'styles')
const allowedGlobalStyles = new Set([
    'animations.css',
    'base.css',
    'fonts.css',
    'forms.css',
    'layout.css',
    'main.css',
    'tables.css',
    'tokens.css',
    'utilities.css'
])
const errors = []
const hardcodedColorPattern =
    /#[0-9a-f]{3,8}\b|rgba?\(|(?:^|[\s,(])(?:white|black|red|blue|green|transparent)(?=$|[\s,);])/i
const hardcodedDurationPattern = /(?:^|[\s,])(?:\d*\.)?\d+(?:ms|s)\b/i
const hardcodedEasingPattern =
    /cubic-bezier\(|(?:^|[\s,])(?:ease|ease-in|ease-out|ease-in-out|linear)(?=$|[\s,;])/i
const borderPropertyPattern =
    /^border(?:-(?:top|right|bottom|left)(?:-(?:color|style|width))?|-(?:color|style|width))?$/
const radiusPropertyPattern =
    /^border(?:-(?:top|bottom|start|end)-(?:left|right|start|end))?-radius$/
const paddingPropertyPattern =
    /^padding(?:-(?:top|right|bottom|left|inline|block|inline-start|inline-end|block-start|block-end))?$/
const isValidRadiusValue = (value) => {
    if (value === '0' || value === '100%' || value === 'inherit') return true
    const parts = value.split(/\s+/)
    return (
        parts.length <= 4 &&
        parts.every(
            (part) =>
                part === '0' ||
                part === 'var(--ui-radius)' ||
                part === 'var(--ui-message-radius)' ||
                part === 'var(--ui-close-frame-radius)' ||
                part === 'var(--ui-pill-radius)'
        )
    )
}
const hasRawPaddingValue = (value) => {
    const withoutTokens = value.replace(/var\(--[\w-]+\)/g, '').replace(/\b0\b/g, '')
    return /\d/.test(withoutTokens)
}
const allowedMediaQueries = new Set([
    '(max-width: 1580px)',
    '(max-width: 1440px)',
    '(max-width: 1240px)',
    '(max-width: 1040px)',
    'screen and (max-width: 1040px)',
    '(max-width: 768px)',
    '(max-width: 540px)',
    '(max-width: 420px)',
    '(min-width: 769px)',
    '(min-width: 1041px)',
    '(min-width: 1241px)',
    '(min-width: 769px) and (max-width: 1240px)',
    '(max-height: 590px)',
    '(prefers-reduced-motion: reduce)',
    '(hover: hover) and (pointer: fine)',
    'print'
])
const validateMediaQueries = (rootNode, relative, lineOffset = 0) => {
    rootNode.walkAtRules('media', (atRule) => {
        const params = atRule.params.trim()
        if (!allowedMediaQueries.has(params)) {
            const line = lineOffset + (atRule.source?.start?.line ?? 1)
            errors.push(
                `${relative}:${line}: медиа-запрос вне единой шкалы брейкпоинтов (@media ${params})`
            )
        }
    })
}

const walk = (directory) =>
    fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const entryPath = path.join(directory, entry.name)
        return entry.isDirectory() ? walk(entryPath) : [entryPath]
    })

const sourceFiles = walk(sourceRoot)
const cssFiles = sourceFiles.filter((file) => file.endsWith('.css'))
const searchableSource = sourceFiles
    .filter((file) => /\.(?:css|js|ts|vue)$/.test(file))
    .map((file) => fs.readFileSync(file, 'utf8'))
    .join('\n')
const definedVariables = new Set(
    [...searchableSource.matchAll(/--([\w-]+)\s*:/g)].map((match) => match[1])
)

for (const file of sourceFiles.filter((candidate) => /\.(?:css|js|ts|vue)$/.test(candidate))) {
    const relative = path.relative(root, file).replaceAll('\\', '/')
    const source = fs.readFileSync(file, 'utf8')
    for (const match of source.matchAll(/var\(--([\w-]+)(\s*,)?/g)) {
        if (!definedVariables.has(match[1]) && !match[2]) {
            const line = source.slice(0, match.index).split('\n').length
            errors.push(
                `${relative}:${line}: переменная --${match[1]} не определена и не имеет fallback`
            )
        }
    }
}

for (const file of cssFiles) {
    const relative = path.relative(root, file).replaceAll('\\', '/')
    if (relative.startsWith('src/vendor/')) continue

    if (path.dirname(file) === globalStylesRoot && !allowedGlobalStyles.has(path.basename(file))) {
        errors.push(`${relative}: неглобальный CSS лежит в shared/styles`)
    }

    if (
        relative !== 'src/shared/styles/main.css' &&
        !searchableSource.includes(path.basename(file))
    ) {
        errors.push(`${relative}: файл стилей не связан ни с одним владельцем`)
    }

    const rootNode = postcss.parse(fs.readFileSync(file, 'utf8'), { from: file })
    validateMediaQueries(rootNode, relative)
    rootNode.walkDecls((declaration) => {
        const line = declaration.source?.start?.line ?? 1

        const isBorderReset =
            declaration.prop === 'border' && /^(?:0|none)\b/.test(declaration.value.trim())
        const isScrollbarRule =
            typeof declaration.parent?.selector === 'string' &&
            declaration.parent.selector.includes('::-webkit-scrollbar')

        if (
            relative !== 'src/shared/styles/tokens.css' &&
            !isBorderReset &&
            !isScrollbarRule &&
            borderPropertyPattern.test(declaration.prop)
        ) {
            errors.push(`${relative}:${line}: рамка должна быть box-shadow`)
        }

        if (
            relative !== 'src/shared/styles/tokens.css' &&
            radiusPropertyPattern.test(declaration.prop) &&
            !isValidRadiusValue(declaration.value.trim())
        ) {
            errors.push(
                `${relative}:${line}: border-radius должен использовать var(--ui-radius), var(--ui-message-radius), var(--ui-close-frame-radius), var(--ui-pill-radius), 100%, 0 или inherit`
            )
        }

        if (
            relative !== 'src/shared/styles/tokens.css' &&
            paddingPropertyPattern.test(declaration.prop) &&
            hasRawPaddingValue(declaration.value.trim())
        ) {
            errors.push(`${relative}:${line}: padding должен использовать токены --padding-*`)
        }

        if (
            relative !== 'src/shared/styles/tokens.css' &&
            hardcodedColorPattern.test(declaration.value)
        ) {
            errors.push(`${relative}:${line}: цвет текста должен использовать токен из tokens.css`)
        }

        if (
            relative !== 'src/shared/styles/tokens.css' &&
            /^(?:animation|transition)(?:-[\w-]+)?$/.test(declaration.prop) &&
            (hardcodedDurationPattern.test(declaration.value) ||
                hardcodedEasingPattern.test(declaration.value))
        ) {
            errors.push(
                `${relative}:${line}: motion duration, delay, and easing must use tokens from tokens.css`
            )
        }

        if (
            /^(?:padding(?:-(?:top|right|bottom|left))?|(?:row-|column-)?gap)$/.test(
                declaration.prop
            )
        ) {
            for (const match of declaration.value.matchAll(/(?<![-\w.])(\d+)px\b/g)) {
                const value = Number(match[1])
                if (value > 0 && value <= 40 && ![6, 12, 24].includes(value)) {
                    errors.push(`${relative}:${line}: отступ ${value}px вне шкалы 6/12/24`)
                }
            }
        }

        if (
            /View\.styles\.css$/.test(file) &&
            declaration.prop === 'display' &&
            /flex/.test(declaration.value)
        ) {
            let parent = declaration.parent?.parent
            let responsive = false
            while (parent) {
                responsive ||= parent.type === 'atrule' && parent.name === 'media'
                parent = parent.parent
            }
            if (!responsive) {
                errors.push(`${relative}:${line}: статический flex должен задаваться классом f/if`)
            }
        }
    })
}

// Vue style blocks must follow the same color/border rules as global CSS
let staticInlineStyleCount = 0
for (const file of sourceFiles.filter((candidate) => candidate.endsWith('.vue'))) {
    const relative = path.relative(root, file).replaceAll('\\', '/')
    if (relative.startsWith('src/vendor/')) continue
    const source = fs.readFileSync(file, 'utf8')
    for (const match of source.matchAll(/<[^>]+\sstyle=(?:"[^"]*"|'[^']*'|[^\s>]+)/gu)) {
        staticInlineStyleCount += 1
        const line = source.slice(0, match.index).split('\n').length
        errors.push(
            `${relative}:${line}: статический inline style запрещён — вынесите правила в класс или используйте динамический :style`
        )
    }
    for (const match of source.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)) {
        const styleSource = match[1]
        const offset = source.slice(0, match.index).split('\n').length
        let rootNode
        try {
            rootNode = postcss.parse(styleSource, { from: file })
        } catch (error) {
            errors.push(`${relative}: ${error.message}`)
            continue
        }
        validateMediaQueries(rootNode, relative, offset - 1)
        rootNode.walkDecls((declaration) => {
            const line = offset + (declaration.source?.start?.line ?? 1)
            if (borderPropertyPattern.test(declaration.prop) && !(declaration.prop === 'border' && /^(?:0|none)\b/.test(declaration.value.trim()))) {
                errors.push(`${relative}:${line}: рамка должна быть box-shadow`)
            }
            if (
                radiusPropertyPattern.test(declaration.prop) &&
                !isValidRadiusValue(declaration.value.trim())
            ) {
                errors.push(
                    `${relative}:${line}: border-radius должен использовать var(--ui-radius), var(--ui-message-radius), var(--ui-close-frame-radius), var(--ui-pill-radius), 100%, 0 или inherit`
                )
            }
            if (
                paddingPropertyPattern.test(declaration.prop) &&
                hasRawPaddingValue(declaration.value.trim())
            ) {
                errors.push(`${relative}:${line}: padding должен использовать токены --padding-*`)
            }
            if (
                /^(?:animation|transition)(?:-[\w-]+)?$/.test(declaration.prop) &&
                (hardcodedDurationPattern.test(declaration.value) ||
                    hardcodedEasingPattern.test(declaration.value))
            ) {
                errors.push(`${relative}:${line}: motion duration, delay, and easing must use tokens from tokens.css`)
            }
            if (hardcodedColorPattern.test(declaration.value)) {
                errors.push(`${relative}:${line}: цвет текста должен использовать токен из tokens.css`)
            }
        })
    }
}

const tokenFile = path.join(globalStylesRoot, 'tokens.css')
const tokenRoot = postcss.parse(fs.readFileSync(tokenFile, 'utf8'), { from: tokenFile })
for (const node of tokenRoot.nodes) {
    if (node.type !== 'rule') continue
    if (!(node.selectors ?? []).every((selector) => selector.startsWith(':root'))) {
        errors.push(
            `tokens.css:${node.source?.start?.line ?? 1}: tokens.css may only contain :root theme rules`
        )
    }
    node.walkDecls((declaration) => {
        if (!declaration.prop.startsWith('--')) {
            errors.push(
                `tokens.css:${declaration.source?.start?.line ?? 1}: tokens.css may only declare variables`
            )
        }
    })
}
const parseOpaqueColor = (value) => {
    const hex = value.match(/^#([0-9a-f]{6})$/i)?.[1]
    if (hex) return [0, 2, 4].map((offset) => Number.parseInt(hex.slice(offset, offset + 2), 16))
    const rgb = value.match(/^rgb\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)$/i)
    return rgb ? rgb.slice(1).map(Number) : null
}
const luminance = (rgb) => {
    const channels = rgb.map((channel) => {
        const value = channel / 255
        return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
    })
    return channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722
}
const contrast = (foreground, background) => {
    const values = [luminance(foreground), luminance(background)].sort((a, b) => b - a)
    return (values[0] + 0.05) / (values[1] + 0.05)
}
const themeTokens = (theme) => {
    const tokens = new Map()
    const collect = (selector) => {
        tokenRoot.walkRules((rule) => {
            if (!(rule.selectors ?? []).includes(selector)) return
            rule.walkDecls(/^--/, (declaration) =>
                tokens.set(declaration.prop, declaration.value.trim())
            )
        })
    }
    collect(':root')
    collect(`:root[data-theme='${theme}']`)
    const resolve = (name, seen = new Set()) => {
        if (seen.has(name)) return null
        seen.add(name)
        const value = tokens.get(name)
        const reference = value?.match(/^var\((--[\w-]+)\)$/)?.[1]
        return reference ? resolve(reference, seen) : value
    }
    return resolve
}

for (const theme of ['light', 'dark', 'darkPurple']) {
    const resolve = themeTokens(theme)
    for (const [foregroundToken, backgroundToken] of [
        ['--text-primary', '--surface-primary'],
        ['--text-secondary', '--surface-primary'],
        ['--text-on-accent', '--main-color'],
        ['--status-success-text', '--surface-primary'],
        ['--status-warning-text', '--surface-primary'],
        ['--status-danger-text', '--surface-primary']
    ]) {
        const foreground = parseOpaqueColor(resolve(foregroundToken) ?? '')
        const background = parseOpaqueColor(resolve(backgroundToken) ?? '')
        if (!foreground || !background) {
            errors.push(
                `tokens.css: тема ${theme} не задаёт непрозрачную пару ${foregroundToken}/${backgroundToken}`
            )
            continue
        }
        const ratio = contrast(foreground, background)
        if (ratio < 4.5) {
            errors.push(
                `tokens.css: контраст ${foregroundToken}/${backgroundToken} в теме ${theme} равен ${ratio.toFixed(2)}:1`
            )
        }
    }
}

for (const file of sourceFiles.filter((candidate) => candidate.endsWith('.vue'))) {
    const source = fs.readFileSync(file, 'utf8')
    if (/<!--\s*<style\b/i.test(source)) {
        errors.push(`${path.relative(root, file)}: component style is commented out`)
    }
    for (const match of source.matchAll(/<style[^>]+src="([^"]+)"/g)) {
        const reference = match[1]
        const target = reference.startsWith('@/')
            ? path.join(sourceRoot, reference.slice(2))
            : path.resolve(path.dirname(file), reference)
        if (!fs.existsSync(target)) {
            errors.push(`${path.relative(root, file)}: отсутствует style src ${reference}`)
        }
    }
}

const mainStylesSource = fs.readFileSync(path.join(globalStylesRoot, 'main.css'), 'utf8')
for (const file of allowedGlobalStyles) {
    if (file === 'main.css') continue
    if (!mainStylesSource.includes(`@import './${file}';`)) {
        errors.push(`src/shared/styles/main.css: global style ${file} is not enabled`)
    }
}

if (errors.length > 0) {
    console.error(errors.join('\n'))
    process.exit(1)
}

console.log(
    `Style architecture: OK (${cssFiles.length} CSS files checked, ${staticInlineStyleCount} static inline styles reported)`
)
