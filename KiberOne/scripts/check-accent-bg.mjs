import { readdir, readFile } from 'node:fs/promises'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import postcss from 'postcss'

const root = fileURLToPath(new URL('../src/', import.meta.url))
const accent = /var\(\s*--(?:accent-color|interactive-color|main-color(?:-mutted-[\w-]+|-site(?:-\d+)?)?|blue__white(?:-mutted-[\w-]+)?|blue-solid(?:-mutted-[\w-]+)?|parent-accent|cpv-accent(?:-soft)?|student-chart-accent(?:-soft)?|theme-preview-accent)(?=[\s,)])/i
const results = []

// Reviewed accent use on controls, progress indicators and status marks.
// Match the exact declaration so a changed fill is reported for review.
const reviewed = new Map([
    ["app/app-shell/AppFloatingActions.vue | .app-floating-actions .floating-action-btn | background: var(--main-color)", 'control'],
    ["app/app-shell/AppFloatingActions.vue | .app-floating-actions.app-floating-actions--menu-open .menu-toggle-btn | background-color: var(--interactive-color)", 'control'],
    ["app/app-shell/AppShellBase-scoped.css | .mobile-menu-toggle | background-color: var(--interactive-color)", 'control'],
    ["features/chat/forms/ChatForm.vue | .chat-wizard .checkBoxActive.active | background-color: var(--interactive-color)", 'control'],
    ["features/legal/views/LegalDocumentsView.vue | .legal-page__nav a.active | background: var(--main-color)", 'control'],
    ["features/media/components/video/VideoTransportControls.vue | .video-settings-chip.is-active | background: var(--main-color)", 'control'],
    ["features/profile/components/ProfileEditorCore-scoped.css | .checkBoxActive.active | background-color: var(--interactive-color)", 'control'],
    ["features/profile/components/ProfileEditorCore-scoped.css | .avatar-file-action | background-color: var(--interactive-color)", 'control'],
    ["features/staff/views/ActivityLogView-scoped.css | .activity-date-pill.active | background-color: var(--interactive-color)", 'control'],
    ["features/staff/views/AttendanceView-global.css | .module-opener-btn | background: var(--main-color)", 'control'],
    ["features/staff/views/BulkStudentsView-scoped.css | .bulk-file-input::file-selector-button | background-color: var(--interactive-color)", 'control'],
    ["features/typing/TypingTrainerView-scoped.css | .typing-trainer__primary-btn | background: var(--accent-color)", 'control'],
    ["shared/styles/base.css | .pagination-btn.active | background: var(--main-color)", 'control'],
    ["shared/styles/base.css | .action-btn.edit-btn | background-color: var(--interactive-color)", 'control'],
    ["shared/styles/base.css | .action-btn.open-btn | background-color: var(--main-color)", 'control'],
    ["shared/styles/base.css | .app-chip--active | background: var(--accent-color)", 'control'],
    ["shared/ui/actions/AppButton.vue | .btn--primary | background-color: var(--accent-color)", 'control'],
    ["shared/ui/actions/AppButton.vue | .btn--primary:not(:disabled, .is-disabled, .active, .selected):hover | background-color: color-mix(in srgb, var(--accent-color) 91%, var(--text-on-interactive))", 'control'],
    ["shared/ui/forms/choices/AppCheckbox.vue | .checkbox-wrapper input:checked + .checkbox-container | background-color: var(--interactive-color)", 'control'],
    ["shared/ui/forms/choices/AppRadioGroup.vue | .radio-circle-inner | background-color: var(--interactive-color)", 'control'],
    ["shared/ui/forms/choices/AppSwitch.vue | .app-switch--checked | background-color: var(--interactive-color)", 'control'],
    ["shared/ui/navigation/controls/AppTabs.vue | .app-tabs__item--active, .app-tabs__item.active | background-color: var(--interactive-color)", 'control'],
    ["shared/ui/navigation/controls/AppTabs.vue | .app-tabs--pills .app-tabs__item--active, .app-tabs--pills .app-tabs__item.active | background-color: var(--accent-color)", 'control'],
    ["shared/ui/navigation/lists/mobile-list.css | .mobile__group__dropdown .dropdown__menu .btn--primary | background-color: var(--interactive-color)", 'control'],
    ["features/chat/styles/chat.css | .collapsed-progress-bar | background: var(--main-color)", 'progress'],
    ["features/chat/styles/chat.css | .chat-global-player .volume-range::-webkit-slider-thumb | background: var(--main-color)", 'progress'],
    ["features/chat/styles/chat.css | .chat-global-player .volume-range::-moz-range-thumb | background: var(--main-color)", 'progress'],
    ["features/chat/styles/chat.css | .chat-global-player .timeline-range | background: linear-gradient( to right, var(--main-color) 0%, var(--main-color) var(--progress, 0%), var(--surface-control) var(--progress, 0%), var(--surface-control) 100% )", 'progress'],
    ["features/chat/styles/chat.css | .chat-global-player.is-floating .volume-range | background: linear-gradient( to right, var(--main-color) 0%, var(--main-color) var(--progress, 0%), var(--surface-control) var(--progress, 0%), var(--surface-control) 100% )", 'progress'],
    ["features/cps/CpsTestView.vue | .cps-progress > div | background: var(--interactive-color)", 'progress'],
    ["features/mafia/MafiaView.css | .mafia-progress > div | background: var(--interactive-color)", 'progress'],
    ["features/media/components/video/ChatPreviewVideoPlayer-global.css | .chat-video-player .tone-slider-playhead | background: var(--cpv-accent)", 'progress'],
    ["features/media/components/video/VideoTransportControls.vue | .video-volume-range::-webkit-slider-thumb | background: var(--main-color)", 'progress'],
    ["features/media/components/video/VideoTransportControls.vue | .video-volume-range::-moz-range-thumb | background: var(--main-color)", 'progress'],
    ["features/progress/views/ProgressView.vue | .progress-fill | background: var(--interactive-color)", 'progress'],
    ["features/settings/views/SettingsView-global.css | .settings-slider-input | background: linear-gradient( to right, var(--main-color-site) 0%, var(--main-color-site) var(--progress, 0%), var(--surface-control) var(--progress, 0%), var(--surface-control) 100% )", 'progress'],
    ["features/staff/components/AttendanceModuleControl.vue | .module-progress-fill | background: var(--interactive-color)", 'progress'],
    ["features/staff/components/ModuleCard.vue | .module-progress-fill | background-color: var(--interactive-color)", 'progress'],
    ["shared/styles/layout.css | *::-webkit-scrollbar-thumb | background-color: var(--interactive-color)", 'progress'],
    ["shared/ui/display/AppScrollTrack.vue | .app-scroll-track::-webkit-slider-thumb | background: var(--interactive-color)", 'progress'],
    ["shared/ui/display/AppScrollTrack.vue | .app-scroll-track::-moz-range-thumb | background: var(--interactive-color)", 'progress'],
    ["shared/ui/feedback/status/FileUploadStatus.vue | .progress-bar | background: var(--interactive-color)", 'progress'],
    ["features/notifications/components/NotificationCard.vue | .history-item.unread .history-item__icon | background: var(--interactive-color)", 'indicator'],
    ["features/profile/components/ActiveSessionsPanel.vue | .session-row--current .session-device-icon | background: var(--main-color)", 'indicator'],
    ["features/profile/components/ProfileViewBase.vue | .profile-badge__dot | background: var(--blue__white-mutted-4)", 'indicator'],
    ["features/typing/TypingKeyboard.vue | .typing-key--home::after | background: var(--interactive-color)", 'indicator'],
    ["features/typing/TypingKeyboard.vue | .typing-key--next | background: var(--accent-color)", 'indicator'],
    ["features/typing/TypingKeyboard.vue | .typing-key--pressed | background: var(--interactive-color)", 'indicator'],
    ["features/typing/TypingStage.vue | .typing-stage__caret | background: var(--interactive-color)", 'indicator'],
    ["features/typing/TypingTrainerView-scoped.css | .typing-legend--wpm | background: var(--interactive-color)", 'indicator'],
    ["shared/styles/base.css | .hr__blue | background-color: var(--interactive-color)", 'indicator'],
    ["shared/styles/base.css | .horizontal__line.blue | background-color: var(--interactive-color)", 'indicator'],
    ["shared/styles/layout.css | .nav__shadow__mobile | background: var(--interactive-color)", 'indicator'],
    ["shared/styles/layout.css | .nav__shadow | background: var(--interactive-color)", 'indicator'],
    ["shared/ui/display/AppBadge.vue | .app-badge--primary | background-color: var(--accent-color)", 'indicator'],
    ["shared/ui/forms/files/AppFileDropzone.vue | .app-file-dropzone--drag-active .app-file-dropzone__icon-container | background: var(--interactive-color)", 'indicator'],
    ["shared/ui/navigation/controls/SettingsChoiceOverlay.vue | .choice-theme-preview::after | background: var(--theme-preview-accent, var(--accent-color))", 'indicator'],
    ["shared/ui/navigation/lists/SearchResultItem.vue | .search-result-online-indicator | background-color: var(--interactive-color)", 'indicator'],
    ["shared/ui/system/CustomCursor.vue | .custom-cursor.custom-cursor-secondary, .custom-cursor-secondary | background-color: var(--interactive-color)", 'indicator'],
    ["vendor/emoji-mart/css/emoji-mart.css | .emoji-mart-anchor-bar | background-color: var(--interactive-color)", 'indicator'],
    ["vendor/emoji-mart/css/emoji-mart.css | .emoji-mart-emoji-selected:before | background-color: var(--interactive-color)", 'indicator'],
])
const normalize = value => value.replace(/\s+/g, ' ').trim()

async function scan(dir) {
    for (const entry of await readdir(dir, { withFileTypes: true })) {
        const file = path.join(dir, entry.name)
        if (entry.isDirectory()) {
            if (!['tests', 'Solar icons'].includes(entry.name)) await scan(file)
            continue
        }
        if (!/\.(css|vue|js|ts)$/.test(file)) continue
        const source = await readFile(file, 'utf8')
        const relative = path.relative(root, file).replaceAll('\\', '/')
        const blocks = file.endsWith('.css') ? [{ text: source, offset: 0 }] : file.endsWith('.vue') ?
            [...source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/gi)].map(match => ({
                text: match[1], offset: source.slice(0, match.index + match[0].indexOf(match[1])).split('\n').length - 1
            })) : []

        for (const block of blocks) {
            postcss.parse(block.text, { from: file }).walkDecls(declaration => {
                if (!/^(?:background(?:-color|-image)?|--[\w-]*(?:background|-bg)[\w-]*)$/i.test(declaration.prop)) return
                if (!accent.test(declaration.value)) return
                results.push({ file: relative, line: declaration.source.start.line + block.offset,
                    selector: declaration.parent.selector || declaration.parent.name || '',
                    value: `${declaration.prop}: ${declaration.value}` })
            })
        }

        if (!file.endsWith('.css')) {
            const withoutStyles = file.endsWith('.vue') ? source.replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi, match => match.replace(/[^\n]/g, ' ')) : source
            withoutStyles.split('\n').forEach((line, index) => {
                if (/\bbackground(?:Color|Image|-color|-image)?\s*[:=]/i.test(line) && accent.test(line)) {
                    results.push({ file: relative, line: index + 1, selector: 'dynamic', value: line.trim() })
                }
            })
        }
    }
}

await scan(root)
results.sort((a, b) => a.file.localeCompare(b.file) || a.line - b.line)
for (const hit of results) {
    const key = `${hit.file} | ${normalize(hit.selector)} | ${normalize(hit.value)}`
    hit.review = reviewed.get(key) || 'review-required'
}
const unreviewed = results.filter(hit => hit.review === 'review-required')
if (process.argv.includes('--json')) console.log(JSON.stringify(results, null, 2))
else {
    for (const hit of results) console.log(`${hit.file}:${hit.line} | ${normalize(hit.selector)} | ${normalize(hit.value)} | ${hit.review}`)
    console.log(`\n${results.length} accent background declarations; ${unreviewed.length} require review`)
}
if (process.argv.includes('--check') && unreviewed.length) process.exitCode = 1
