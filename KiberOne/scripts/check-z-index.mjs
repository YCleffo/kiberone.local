import assert from 'node:assert/strict'
import { readFileSync, readdirSync } from 'node:fs'
import { dirname, join, relative, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import postcss from 'postcss'
import { chromium } from 'playwright'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const frontend = join(root, 'KiberOne/src')
const backend = join(root, 'KiberOneYii2/backend')
const read = path => readFileSync(path, 'utf8')

function sourceFiles(directory) {
    return readdirSync(directory, { withFileTypes: true }).flatMap(entry => {
        if (['vendor', 'node_modules', 'runtime', 'assets', 'tests'].includes(entry.name)) return []
        const path = join(directory, entry.name)
        return entry.isDirectory() ? sourceFiles(path) : [path]
    })
}

const declarations = []
const variables = new Set()
function checkStyles(css, path, lineOffset = 0) {
    const sheet = postcss.parse(css, { from: path })
    sheet.walkDecls(declaration => {
        if (declaration.prop.startsWith('--')) variables.add(declaration.prop)
        if (declaration.prop === 'z-index' || /--.*z-index$/.test(declaration.prop) || /--z-/.test(declaration.prop)) {
            declarations.push({ path, value: declaration.value, line: declaration.source.start.line + lineOffset })
        }
    })
}

for (const path of [...sourceFiles(frontend), ...sourceFiles(backend)]) {
    if (!/\.(css|vue|js|php)$/.test(path) || path.endsWith('.min.js') || path.endsWith('.min.css')) continue
    const content = read(path)
    if (path.endsWith('.css')) checkStyles(content, path)
    if (path.endsWith('.vue')) {
        for (const match of content.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)) {
            checkStyles(match[1], path, content.slice(0, match.index).split('\n').length - 1)
        }
    }
    if (!path.endsWith('.css')) {
        for (const match of content.matchAll(/\bzIndex\s*:\s*(-?\d+(?:\.\d+)?)/g)) {
            declarations.push({ path, value: match[1], line: content.slice(0, match.index).split('\n').length })
        }
        // Generated CSS and literal inline style declarations outside Vue style blocks.
        const inlineSource = path.endsWith('.vue')
            ? content.replace(/<style\b[^>]*>[\s\S]*?<\/style>/g, block => block.replace(/[^\n]/g, ' '))
            : content
        for (const match of inlineSource.matchAll(/(?<![\w-])z-index\s*:\s*([^;\n"'<>}]+)/g)) {
            declarations.push({ path, value: match[1].trim(), line: inlineSource.slice(0, match.index).split('\n').length })
        }
    }
}

for (const { path, line, value } of declarations) {
    const location = relative(root, path) + ':' + line
    const values = value.trim().match(/^var\((--[\w-]+)(?:,\s*(-?\d+))?\)$/)
    if (values) {
        assert.ok(values[2] !== undefined || variables.has(values[1]), location + ': undefined layer variable ' + value)
        if (values[2] === undefined) continue
    }
    const literal = values ? values[2] : value.trim()
    if (['auto', 'inherit', 'initial', 'unset', 'revert', 'revert-layer'].includes(literal)) continue
    assert.ok(/^-?\d+$/.test(literal) && Number(literal) >= -2147483648 && Number(literal) <= 2147483647,
        location + ': invalid z-index ' + value)
}
console.log('Layer declarations checked:', declarations.length)

const browser = await chromium.launch({ headless: true })
try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
    const adminCss = ['admin-tokens.css', 'myStyle.css', 'layout-home.css', 'dashboard.css', 'database.css', 'admin-responsive.css'].map(name => read(join(backend, 'web/css', name))).join('\n')
    const themes = JSON.parse(read(join(backend, 'config/admin-themes.json')))
    const sprite = read(join(backend, 'views/layouts/_icon_sprite.php')).split('?>')[1]
    const adminCheckbox = (head = false) => '<label class="' + (head ? 'checkbox-label-all' : 'checkbox-container') + '"><input type="checkbox" checked><svg class="checkbox-icon checkbox-icon--frame"><use href="#icon-checkbox-frame"/></svg><svg class="checkbox-icon checkbox-icon--check"><use href="#icon-checkbox-check"/></svg></label>'
    const frontCheckbox = '<label class="checkbox-wrapper"><input type="checkbox" class="hidden-checkbox" checked><span class="checkbox-container"><span class="checkbox-active active">✓</span></span></label>'
    const frontCss = read(join(frontend, 'shared/styles/tokens.css')) + read(join(frontend, 'shared/styles/tables.css')) +
        read(join(frontend, 'shared/ui/forms/choices/AppCheckbox.vue')).match(/<style scoped>([\s\S]*?)<\/style>/)[1]
    const rootTokens = theme => ':root{' + Object.entries(themes[theme].tokens).map(([key, value]) => key + ':' + value).join(';') + '}'
    for (const width of [1440, 390]) {
        await page.setViewportSize({ width, height: 900 })
        for (const theme of ['light', 'dark', 'hanok']) {
            const rows = Array.from({ length: 20 }, (_, i) => '<tr><td>Row ' + i + '</td><td>' + adminCheckbox() + '</td></tr>').join('')
            await page.setContent('<style>' + adminCss + rootTokens(theme) + '</style>' + sprite +
                '<div class="crud-index"><div class="table__overflow" style="height:260px;max-height:260px;flex:none"><div class="grid-view"><table class="table"><thead><tr><th>Title</th><th>' +
                adminCheckbox(true) + '</th></tr></thead><tbody>' + rows + '</tbody></table></div></div></div>')
            await assertHeaderOnTop('.table__overflow', '.table thead', '.table tbody tr:nth-child(3) .checkbox-container', '.table thead .checkbox-label-all')
        }
        for (const theme of ['light', 'dark']) {
            const rows = Array.from({ length: 20 }, (_, i) => '<div class="app-data-table__row"><div class="app-data-table__cell app-data-table__cell--summary">Row ' + i + '</div><div class="app-data-table__cell app-data-table__cell--selection">' + frontCheckbox + '</div></div>').join('')
            await page.setContent('<style>' + frontCss + '</style><div class="app-data-table-frame" style="height:260px"><div class="app-data-table app-data-table--sticky" style="--data-table-columns: 1fr 1fr"><div class="app-data-table__row app-data-table__row--head"><div class="app-data-table__cell app-data-table__cell--head">Title</div><div class="app-data-table__cell app-data-table__cell--head">' + frontCheckbox + '</div></div>' + rows + '</div></div>')
            await page.evaluate(value => document.documentElement.dataset.theme = value, theme)
            if (width > 1040) {
                await assertHeaderOnTop('.app-data-table', '.app-data-table__row--head', '.app-data-table__row:nth-child(4) .checkbox-container', '.app-data-table__row--head .checkbox-wrapper')
            } else {
                assert.equal(await page.locator('.app-data-table__row--head').isVisible(), false)
                const control = page.locator('.app-data-table__row:nth-child(4) .checkbox-wrapper')
                await control.click()
                assert.equal(await control.locator('input').isChecked(), false)
            }
        }
    }
    console.log('Frontend and backend: all 10 table stacking and interaction scenarios passed.')

    async function assertHeaderOnTop(scrollSelector, headerSelector, bodySelector, headControlSelector) {
        const result = await page.evaluate(({ scrollSelector, headerSelector, bodySelector }) => {
            const scroll = document.querySelector(scrollSelector)
            const header = document.querySelector(headerSelector)
            const checkbox = document.querySelector(bodySelector)
            // A transformed/positioned child must remain below the sticky header.
            checkbox.style.position = 'relative'
            checkbox.style.zIndex = '999'
            const target = checkbox.getBoundingClientRect()
            const top = header.getBoundingClientRect()
            scroll.scrollTop += target.top + target.height / 2 - (top.top + top.height / 2)
            const box = checkbox.getBoundingClientRect()
            const head = header.getBoundingClientRect()
            const x = box.left + box.width / 2
            const y = box.top + box.height / 2
            const hit = document.elementFromPoint(x, y)
            const background = getComputedStyle(header).backgroundColor
            return { overlap: y > head.top && y < head.bottom, headerOnTop: header.contains(hit), opaque: background !== 'transparent' && !background.startsWith('rgba('), scrollTop: scroll.scrollTop }
        }, { scrollSelector, headerSelector, bodySelector })
        assert.ok(result.scrollTop > 0 && result.overlap && result.headerOnTop && result.opaque, JSON.stringify({ headerSelector, ...result }))
        const control = page.locator(headControlSelector)
        const input = control.locator('input')
        const before = await input.isChecked()
        await control.click()
        assert.notEqual(await input.isChecked(), before, 'Header checkbox must remain interactive')
    }
} finally {
    await browser.close()
}
