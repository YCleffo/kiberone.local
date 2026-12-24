import { getMessageFileItems } from '@/shared/media/useFileItems.js'
import { describeMessageReference, getMessageReferenceAuthor } from './messagePayload.js'
import { CHAT_MEDIA_TABS, classifyChatFile, collectChatMedia } from './chatMedia.js'

const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;')

const safeFileName = (value) => String(value || 'chat').trim()
    .replace(/[\\/:*?"<>|]+/g, '-').replace(/\s+/g, ' ').slice(0, 70) || 'chat'

function safeUrl(raw, baseUrl) {
    try {
        const url = new URL(raw, baseUrl || window.location.origin)
        return ['http:', 'https:'].includes(url.protocol) ? url.href : ''
    } catch { return '' }
}

function themeCss() {
    const style = window.getComputedStyle(document.documentElement)
    const tokens = {
        '--bg': ['--surface-primary', '#ebe8e0'],
        '--bubble': ['--surface-selected', '#e3e0da'],
        '--card': ['--surface-raised', '#f4f2ee'],
        '--text': ['--text-primary', '#302820'],
        '--muted': ['--text-secondary', '#6b6259'],
        '--line': ['--divider-color', '#c9c4bb'],
        '--accent': ['--interactive-color', '#513a2a'],
        '--on-accent': ['--text-on-interactive', '#fff']
    }
    const colors = Object.entries(tokens).map(([name, [token, fallback]]) => {
        const value = style.getPropertyValue(token).trim()
        return name + ':' + (value && !/[;{}<>]/.test(value) && CSS.supports('color', value) ? value : fallback)
    })
    const radius = Math.max(0, Math.min(8, parseFloat(style.getPropertyValue('--ui-radius')) || 0))
    const scheme = style.getPropertyValue('--theme-color-scheme').trim() === 'dark' ? 'dark' : 'light'
    return [...colors, '--radius:' + radius + 'px', 'color-scheme:' + scheme].join(';')
}

function renderAttachment(file, baseUrl) {
    const url = escapeHtml(safeUrl(file.url, baseUrl))
    const kind = classifyChatFile(file)
    const name = escapeHtml(kind === 'voice' ? 'Голосовое сообщение' : file.name || 'Файл')
    if (!url) return '<span>Нет</span>'
    const link = '<a href="' + url + '" target="_blank" rel="noopener">' + name + '</a>'
    const media = kind === 'image' ? '<a href="' + url + '" target="_blank" rel="noopener"><img src="' + url + '" alt="' + name + '" loading="lazy"></a>'
        : kind === 'video' ? '<video src="' + url + '" controls preload="metadata"></video>' + link
        : ['voice', 'audio'].includes(kind) ? link + '<audio src="' + url + '" controls preload="none"></audio>'
        : link
    return '<div class="attachment attachment--' + kind + '">' + media + '</div>'
}

function renderMessage(message, baseUrl, chat, messagesById) {
    const author = message.direction === 'to' ? 'Вы' : message.user?.name || message.author || message.sender_name || 'Собеседник'
    const text = String(message.text || '')
    const files = getMessageFileItems(message)
    const date = new Date(String(message.created_at || message.date || '').replace(' ', 'T'))
    const time = Number.isNaN(date.getTime()) ? '' : date.toLocaleString('ru-RU')
    const reference = message.reply_to && (messagesById.get(String(message.reply_to.id)) || message.reply_to)
    const quote = reference ? '<blockquote>' + escapeHtml(getMessageReferenceAuthor(reference, chat, message.direction)) + '<br>' + escapeHtml(describeMessageReference(reference).text) + '</blockquote>' : ''
    const forward = message.forwarded_from ? '<small>Переслано от ' + escapeHtml(message.forwarded_from.author || 'участника') + '</small>' : ''
    return `<article class="message ${message.direction === 'to' ? 'sent' : ''}" data-search="${escapeHtml([author, text, ...files.map(f=>f.name)].join(' ').toLowerCase())}">
    <div class="bubble"><small>${escapeHtml(author)}</small>${quote}${forward}
    ${text ? '<div class="text">' + escapeHtml(text) + '</div>' : ''}
    ${files.length ? '<div class="attachments">' + files.map(file => renderAttachment(file, baseUrl)).join('') + '</div>' : ''}
    <time>${escapeHtml(time)}</time></div></article>`
}

export function createChatHistoryExportHtml({ chat, messages = [], baseUrl = '' } = {}) {
    const sorted = [...messages].sort((a, b) => Number(a.id) - Number(b.id))
    const name = escapeHtml(chat?.name || 'Чат')
    const messagesById = new Map(sorted.map(message => [String(message.id), message]))
    const gallery = collectChatMedia(sorted).reverse().map(file =>
        `<article class="media-item" data-kind="${file.kind}" data-search="${escapeHtml(String(file.name || '').toLowerCase())}">${renderAttachment(file, baseUrl)}</article>`).join('')
    const tabs = [{ value: 'history', label: 'История' }, ...CHAT_MEDIA_TABS.map(tab => tab.value === 'all' ? { ...tab, label: 'Медиа' } : tab)]
    return `<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>${name}</title>
<style>
:root{${themeCss()};scrollbar-color:var(--accent,#513a2a) var(--bg,#ebe8e0)}
*{box-sizing:border-box}[hidden]{display:none!important}body{margin:0;background:var(--bg,#ebe8e0);color:var(--text,#302820);font:14px/1.45 system-ui,sans-serif}
header{position:sticky;top:0;background:var(--bg,#ebe8e0);border-bottom:1px solid var(--line,#c9c4bb);padding:10px 14px;z-index:1}
.toolbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap}h1{font-size:18px;margin:0 auto 0 0}
input,button{font:inherit;color:inherit;background:var(--card,#f4f2ee);border:1px solid var(--line,#c9c4bb);padding:6px 12px;border-radius:var(--radius)}button{cursor:pointer}
nav{display:flex;flex-wrap:wrap;gap:3px;margin-top:8px}nav button{border-radius:999px}nav button[aria-selected="true"]{background:var(--accent,#513a2a);color:var(--on-accent,#fff)}
main{max-width:880px;margin:auto;padding:12px}.message{display:flex;margin:4px 0}.sent{justify-content:flex-end}
.bubble{background:var(--card,#f4f2ee);border-radius:var(--radius);padding:6px 9px;min-width:90px;max-width:min(100%,440px);overflow-wrap:anywhere}.sent .bubble{background:var(--bubble,#e3e0da)}
small,time{color:var(--muted,#6b6259);font-size:11px;display:block}time{text-align:right;margin-top:4px}.text{white-space:pre-wrap}blockquote{margin:4px 0;padding-left:7px;border-left:2px solid var(--accent,#513a2a)}
.attachments{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:4px;margin:4px 0}.attachment{min-width:0;overflow-wrap:anywhere}.attachment--audio,.attachment--voice,.attachment--file,.attachment:only-child{grid-column:1/-1}
img,video{display:block;width:100%;max-height:300px;object-fit:contain;border-radius:var(--radius)}.attachments img,.attachments video{max-width:420px}.attachment--audio,.attachment--voice{min-width:min(280px,100%)}audio{display:block;width:100%;height:34px;margin-top:3px}a{color:var(--accent,#513a2a)}
.media-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:8px}.media-item{padding:8px;background:var(--card,#f4f2ee);border-radius:var(--radius);min-width:0}.empty{text-align:center;color:var(--muted,#6b6259)}
@media print{header{position:static}nav,input,#print{display:none}body{background:white;color:black}}
</style></head><body><header><div class="toolbar"><h1>${name}</h1><input id="search" type="search" placeholder="Поиск"><button id="print">Печать</button></div>
<nav aria-label="Разделы">${tabs.map(tab=>`<button data-tab="${tab.value}" aria-selected="${tab.value === 'history'}">${tab.label}</button>`).join('')}</nav></header>
<main><section id="history">${sorted.map(message=>renderMessage(message, baseUrl, chat, messagesById)).join('')}</section><section id="media" class="media-grid" hidden>${gallery}</section><p id="empty" class="empty" hidden>Нет</p></main>
<script>
const search=document.getElementById('search'), history=document.getElementById('history'), media=document.getElementById('media');
let tab='history';
function update(){
const query=search.value.trim().toLowerCase();
history.hidden=tab!=='history';media.hidden=tab==='history';
let count=0;
for(const item of (tab==='history'?history:media).children){
item.hidden=!(item.dataset.search.includes(query)&&(tab==='history'||tab==='all'||item.dataset.kind===tab));
if(!item.hidden)count++;
}
document.getElementById('empty').hidden=count>0;
for(const button of document.querySelectorAll('[data-tab]'))button.setAttribute('aria-selected',String(button.dataset.tab===tab));
}
for(const button of document.querySelectorAll('[data-tab]'))button.addEventListener('click',()=>{tab=button.dataset.tab;update()});
search.addEventListener('input',update);document.getElementById('print').addEventListener('click',()=>window.print());update();
</script></body></html>`
}

export function downloadChatHistoryHtml({ chat, messages, baseUrl }) {
    const html = createChatHistoryExportHtml({ chat, messages, baseUrl })
    const blob = new Blob([html], { type: 'text/html;charset=utf-8' })
    const url = URL.createObjectURL(blob)
    const stamp = new Date().toISOString().slice(0, 19).replace(/[T:]/g, '-')
    const fileName = `${safeFileName(chat?.name || 'chat')}_${stamp}.html`
    const link = document.createElement('a')
    link.href = url
    link.download = fileName
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.setTimeout(() => URL.revokeObjectURL(url), 1000)
    return fileName
}
