import fs from 'node:fs'
import path from 'node:path'
import process from 'node:process'

const projectRoot = process.cwd()
const spritePath = path.join(projectRoot, 'src/shared/ui/system/AppIconSprite.vue')
const solarRoot = process.env.SOLAR_ICONS_DIR || path.join(projectRoot, 'src/assets/icons')

if (!fs.existsSync(solarRoot)) {
    throw new Error(`Solar icons directory not found: ${solarRoot}`)
}

const ICON_MAP = {
    'admin-panel': 'security/shield-user',
    'arrow-down': 'arrows/alt-arrow-down',
    'attach-audio': 'video/music-note',
    'attach-doc': 'files/file-text',
    'attach-image': 'video/gallery',
    'attach-video': 'video/videocamera',
    attendance: 'time/calendar-mark',
    'attendance-alt': 'notes/clipboard-check',
    'audio-collapse': 'arrows-action/minimize-square-minimalistic',
    'audio-equalizer': 'settings/tuning-2',
    'audio-expand': 'arrows-action/maximize-square-minimalistic',
    'audio-next': 'video/skip-next',
    'audio-prev': 'video/skip-previous',
    'audio-repeat': 'video/repeat',
    'audio-repeat-one': 'video/repeat-one',
    'audio-volume-high': 'video/volume-loud',
    'audio-volume-mute': 'video/volume-cross',
    'back-arrow': 'arrows/arrow-left',
    bell: 'notifications/bell',
    birthday: 'ui/gift',
    calendar: 'time/calendar',
    'call-audio': 'call/phone-rounded',
    'call-mic': 'video/microphone',
    chat: 'messages/chat-round-line',
    'chat-add': 'messages/chat-round-add',
    check: 'ui/check',
    checkmark: 'ui/check',
    'check-circle': 'ui/check-circle',
    'check-double': 'messages/check-read',
    'checkbox-check': 'ui/check',
    'checkbox-frame': 'ui/square-dashed',
    clock: 'time/clock-circle',
    'clock-off': 'time/alarm-turn-off',
    close: 'ui/close',
    'close-cross': 'ui/close',
    'close-modal': 'ui/close-square',
    'close-small': 'ui/close',
    cross: 'ui/close',
    'cursor-off': 'devices/mouse-minimalistic',
    'cursor-on': 'ui/cursor',
    cyberon: 'money/wallet-money',
    'dots-horizontal': 'ui/menu-dots',
    download: 'arrows-action/download',
    edit: 'messages/pen',
    eye: 'security/eye',
    'eye-slash': 'security/eye-closed',
    'file-ai': 'files/file-figma',
    'file-avi': 'files/file-video-camera',
    'file-bmp': 'video/gallery',
    'file-crd': 'files/file',
    'file-csv': 'files/file-spreadsheet',
    'file-dll': 'files/file-cog',
    'file-doc': 'files/file-text',
    'file-docx': 'files/file-text',
    'file-dwg': 'files/file-figma',
    'file-eps': 'files/file-figma',
    'file-exe': 'files/file-terminal',
    'file-flv': 'files/file-video-camera',
    'file-gif': 'video/gallery',
    'file-html': 'files/file-code',
    'file-iso': 'files/file-zip',
    'file-javs': 'files/file-code',
    'file-jpeg': 'video/gallery',
    'file-mdb': 'files/file-spreadsheet',
    'file-mid': 'video/music-note-2',
    'file-mov': 'files/file-video-camera',
    'file-mp3': 'video/music-note-2',
    'file-mp4': 'files/file-video-camera',
    'file-mpeg': 'files/file-video-camera',
    'file-pdf': 'files/file-text',
    'file-png': 'video/gallery',
    'file-ppt': 'files/file-text',
    'file-ps': 'files/file-figma',
    'file-psd': 'files/file-figma',
    'file-pub': 'files/file-text',
    'file-rar': 'files/file-zip',
    'file-raw': 'video/gallery',
    'file-rss': 'files/file-code',
    'file-svg': 'files/file-figma',
    'file-tiff': 'video/gallery',
    'file-txt': 'files/file-text',
    'file-wav': 'video/music-note-2',
    'file-wma': 'video/music-note-2',
    'file-xml': 'files/file-code',
    'file-xsl': 'files/file-code',
    'file-zip': 'files/file-zip',
    files: 'files/file',
    filter: 'ui/filter',
    'filter-open': 'tools/filters',
    folder: 'folders/folder',
    'frame-square': 'ui/square-dashed',
    'fullscreen-cursors-off': 'video/quit-full-screen',
    'fullscreen-cursors-on': 'video/full-screen',
    'fullscreen-frame': 'video/full-screen-square',
    'fullscreen-off': 'video/quit-full-screen',
    'fullscreen-on': 'video/full-screen',
    'fullscreen-on-cursors': 'video/full-screen',
    grid: 'settings/grid-2x2',
    group: 'users/users-group-two-rounded',
    homework: 'notes/notebook',
    keyboard: 'devices/keyboard',
    link: 'text-formatting/link',
    list: 'list/list',
    lk: 'users/user-circle',
    logout: 'arrows-action/logout',
    'mail-placeholder': 'messages/letter-unread',
    'menu-close': 'ui/close',
    'menu-dots': 'ui/menu-dots',
    minus: 'ui/minus',
    'modal-frame': 'ui/square-dashed',
    module: 'school/book',
    monitor: 'devices/monitor',
    moon: 'weather/moon',
    note: 'notes/notes',
    notification: 'notifications/notification-unread',
    palette: 'tools/palette',
    paperclip: 'messages/paperclip-rounded',
    pause: 'video/pause',
    play: 'video/play',
    plus: 'ui/add',
    refresh: 'arrows/refresh',
    'reset-icon': 'arrows/restart',
    restorative: 'time/calendar-add',
    search: 'search/magnifier',
    'search-close': 'search/magnifier-zoom-out',
    security: 'security/shield-check',
    send: 'messages/plane',
    settings: 'settings/settings',
    smiley: 'faces/smile-circle',
    'square-checkbox': 'ui/square-dashed',
    students: 'users/users-group-rounded',
    sun: 'weather/sun',
    task: 'notes/clipboard-list',
    'theme-red': 'tools/palette',
    trash: 'ui/trash-bin-trash',
    'user-add': 'users/user-plus',
    'user-check': 'users/user-check',
    'volume-high': 'video/volume-loud',
    'volume-low': 'video/volume-small',
    'volume-mute': 'video/volume-cross'
}

const PRESERVED_CUSTOM_ICONS = [
    'close-frame',
    'pitch-minor',
    'pitch-major',
    'pitch-fifth',
    'pitch-up',
    'pitch-down',
    'reverb-room',
    'reverb-hall',
    'reverb-church',
    'reverb-cathedral',
    'reverb-tunnel'
]

const existingSprite = fs.readFileSync(spritePath, 'utf8')
const customSymbols = new Map()
for (const name of PRESERVED_CUSTOM_ICONS) {
    const match = existingSprite.match(
        new RegExp(`<symbol\\s+id="icon-${name}"[\\s\\S]*?<\\/symbol>`)
    )
    if (!match) {
        throw new Error(`Preserved icon symbol not found in sprite: icon-${name}`)
    }
    customSymbols.set(name, match[0])
}

const renderSolarIcon = (name, sourcePath) => {
    const svg = fs.readFileSync(sourcePath, 'utf8')
    const innerMatch = svg.match(/<svg[^>]*>([\s\S]*?)<\/svg>/)
    if (!innerMatch) {
        throw new Error(`Invalid SVG: ${sourcePath}`)
    }
    const inner = innerMatch[1]
        .replaceAll('#1C274C', 'currentColor')
        .replaceAll('stroke-width="1.5"', 'stroke-width="inherit"')
        .trim()
        .split(/\r?\n/)
        .map((line) => `            ${line.trim()}`)
        .join('\n')

    return `            <symbol id="icon-${name}" viewBox="0 0 24 24" fill="none" overflow="visible">\n${inner}\n            </symbol>`
}

const missingSources = []
const symbols = []
const usedNames = new Set()

for (const [name, solarPath] of Object.entries(ICON_MAP)) {
    const [category, filename] = solarPath.split('/')
    const flatPath = path.join(solarRoot, `${filename}.svg`)
    const sourcePath = fs.existsSync(flatPath)
        ? flatPath
        : path.join(solarRoot, category, 'Linear', `${filename}.svg`)
    if (!fs.existsSync(sourcePath)) {
        missingSources.push(`${name} -> ${solarPath} (${sourcePath})`)
        continue
    }
    usedNames.add(name)
    symbols.push(renderSolarIcon(name, sourcePath))
}

for (const name of PRESERVED_CUSTOM_ICONS) {
    usedNames.add(name)
    symbols.push(
        customSymbols
            .get(name)
            .split(/\r?\n/)
            .map((line) => `            ${line.trim()}`)
            .join('\n')
    )
}

if (missingSources.length > 0) {
    console.error('Missing Solar icons:')
    for (const line of missingSources) console.error(` - ${line}`)
    process.exit(1)
}

const output = `<template>
    <svg class="app-icon-sprite d__none" aria-hidden="true" focusable="false">
        <defs>
${symbols.join('\n')}
        </defs>
    </svg>
</template>

<script setup></script>
<style scoped>
.app-icon-sprite {
    position: absolute;
    width: 0;
    height: 0;
    overflow: hidden;
}
</style>
`

fs.writeFileSync(spritePath, output, 'utf8')
console.log(`Icon sprite generated: ${usedNames.size} icons`)
