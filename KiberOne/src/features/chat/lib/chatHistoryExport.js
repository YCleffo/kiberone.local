import { isAudioFileItem } from '@/shared/media/useFileItems.js'

const MAX_INLINE_TEXT_LENGTH = 120000
const EXPORT_SHAPE_TOKENS = {
    '--ui-radius': '12px',
    '--ui-pill-radius': '9999px',
    '--padding-7': '7px',
    '--padding-8': '8px',
    '--padding-10': '10px',
    '--padding-12': '12px',
    '--padding-14': '14px',
    '--padding-18': '18px',
    '--padding-20': '20px',
    '--padding-24': '24px',
    '--padding-32': '32px',
    '--padding-60': '60px'
}

const getExportShapeTokens = () => {
    if (typeof window === 'undefined' || typeof window.getComputedStyle !== 'function') {
        return EXPORT_SHAPE_TOKENS
    }
    const style = window.getComputedStyle(document.documentElement)
    return Object.fromEntries(
        Object.entries(EXPORT_SHAPE_TOKENS).map(([token, fallback]) => [
            token,
            style.getPropertyValue(token).trim() || fallback
        ])
    )
}

const escapeHtml = (value) =>
    String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')

const safeFileName = (value) =>
    String(value || 'chat')
        .trim()
        .replace(/[\\/:*?"<>|]+/g, '-')
        .replace(/\s+/g, ' ')
        .slice(0, 70) || 'chat'

const normalizeUrl = (url, baseUrl) => {
    const raw = String(url || '').trim()
    if (!raw || raw === 'none') return ''

    try {
        return new URL(raw, baseUrl || window.location.origin).href
    } catch {
        return raw
    }
}

const getExtension = (value) => {
    const clean = String(value || '')
        .split('?')[0]
        .split('#')[0]
    const dot = clean.lastIndexOf('.')
    return dot === -1 ? '' : clean.slice(dot + 1).toLowerCase()
}

const isImage = (attachment) => {
    const mime = String(attachment.mime || attachment.mime_type || '').toLowerCase()
    return (
        mime.startsWith('image/') ||
        ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp'].includes(
            getExtension(attachment.name || attachment.url)
        )
    )
}

const isVideo = (attachment) => {
    if (isAudioFileItem(attachment)) return false
    const mime = String(attachment.mime || attachment.mime_type || '').toLowerCase()
    return (
        mime.startsWith('video/') ||
        ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv'].includes(
            getExtension(attachment.name || attachment.url)
        )
    )
}

const isAudio = (attachment) => {
    const mime = String(attachment.mime || attachment.mime_type || '').toLowerCase()
    return (
        isAudioFileItem(attachment) || mime.startsWith('audio/') ||
        ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac'].includes(
            getExtension(attachment.name || attachment.url)
        )
    )
}

const getMessageDate = (message) => {
    const raw = message.created_at || message.date || ''
    const date = new Date(String(raw).replace(' ', 'T'))
    return Number.isNaN(date.getTime()) ? null : date
}

const formatDate = (message) => {
    const date = getMessageDate(message)
    if (!date) return ''
    return date.toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    })
}

const getAuthorName = (message) => {
    if (message.direction === 'to') return 'Вы'
    return message.user?.name || message.author || message.sender_name || 'Собеседник'
}

const getMessageAttachments = (message, baseUrl) => {
    const list = Array.isArray(message.attachments) ? message.attachments : []
    const normalized = list
        .map((attachment, index) => {
            const url = normalizeUrl(
                attachment.url ||
                    attachment.download_url ||
                    attachment.media_url ||
                    attachment.preview,
                baseUrl
            )
            if (!url) return null
            return {
                ...attachment,
                url,
                name:
                    attachment.name ||
                    attachment.original_name ||
                    attachment.file_name ||
                    `Файл ${index + 1}`
            }
        })
        .filter(Boolean)

    if (normalized.length) return normalized

    const fallbackUrl = normalizeUrl(message.media_url, baseUrl)
    if (!fallbackUrl) return []

    return [
        {
            url: fallbackUrl,
            name: fallbackUrl.split('/').pop() || 'Файл'
        }
    ]
}

const renderAttachment = (attachment) => {
    const url = escapeHtml(attachment.url)
    const name = escapeHtml(attachment.name || 'Файл')

    if (isImage(attachment)) {
        return `<a class="attachment attachment--image" href="${url}" target="_blank" rel="noopener"><img src="${url}" alt="${name}"><span>${name}</span></a>`
    }

    if (isVideo(attachment)) {
        return `<div class="attachment attachment--media"><video src="${url}" controls preload="metadata"></video><a href="${url}" target="_blank" rel="noopener">${name}</a></div>`
    }

    if (isAudio(attachment)) {
        return `<div class="attachment attachment--audio"><audio src="${url}" controls preload="metadata"></audio><a href="${url}" target="_blank" rel="noopener">${name}</a></div>`
    }

    return `<a class="attachment attachment--file" href="${url}" target="_blank" rel="noopener"><span class="file-icon">📎</span><span>${name}</span></a>`
}

const renderMessage = (message, baseUrl) => {
    const directionClass = message.direction === 'to' ? 'message--sent' : 'message--received'
    const text = String(message.text || '').slice(0, MAX_INLINE_TEXT_LENGTH)
    const attachments = getMessageAttachments(message, baseUrl)
    const attachmentHtml = attachments.length
        ? `<div class="attachments">${attachments.map(renderAttachment).join('')}</div>`
        : ''
    const quote = message.reply_to
        ? `<div class="quote"><b>Ответ ${escapeHtml(message.reply_to.author || '')}</b><span>${escapeHtml(message.reply_to.text || 'Сообщение')}</span></div>`
        : ''
    const forwarded = message.forwarded_from
        ? `<div class="forwarded">Переслано от ${escapeHtml(message.forwarded_from.author || 'участника')}</div>`
        : ''

    return `
        <article class="message ${directionClass}" data-search="${escapeHtml(`${getAuthorName(message)} ${text} ${attachments.map((a) => a.name).join(' ')}`.toLowerCase())}">
            <div class="bubble">
                <div class="meta"><b>${escapeHtml(getAuthorName(message))}</b><time>${escapeHtml(formatDate(message))}</time></div>
                ${quote}
                ${forwarded}
                ${text ? `<div class="text">${escapeHtml(text).replace(/\n/g, '<br>')}</div>` : ''}
                ${attachmentHtml}
            </div>
        </article>`
}

function createChatHistoryExportHtml({ chat, messages = [], baseUrl = '' } = {}) {
    const sortedMessages = [...messages].sort((a, b) => {
        const aDate = getMessageDate(a)?.getTime() || Number(a.id || 0)
        const bDate = getMessageDate(b)?.getTime() || Number(b.id || 0)
        return aDate - bDate
    })

    const exportedAt = new Date().toLocaleString('ru-RU')
    const chatName = chat?.name || 'Чат'
    const title = `История чата — ${chatName}`
    const body = sortedMessages.map((message) => renderMessage(message, baseUrl)).join('\n')
    const shapeTokensCss = Object.entries(getExportShapeTokens())
        .map(([token, value]) => `${token}:${value}`)
        .join(';')

    return `<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${escapeHtml(title)}</title>
<style>
:root{--bg:#101827;--panel:#172235;--panel2:#1e2b42;--text:#eef4ff;--muted:#96a3b8;--brand:#2f7dff;--sent:#2260ff;--recv:#26354d;--border:rgba(255,255,255,.12);${shapeTokensCss}}
*{box-sizing:border-box}body{margin:0;font-family:Inter,Arial,sans-serif;background:radial-gradient(circle at top left,rgba(47,125,255,.28),transparent 34rem),var(--bg);color:var(--text)}
.header{position:sticky;top:0;z-index:5;padding:var(--padding-18) clamp(var(--padding-14),3vw,var(--padding-32));background:rgba(16,24,39,.84);backdrop-filter:blur(16px);border-bottom:1px solid var(--border)}
.header__top{display:flex;gap:12px;justify-content:space-between;align-items:center;flex-wrap:wrap}.brand{display:flex;flex-direction:column;gap:4px}.brand h1{margin:0;font-size:clamp(20px,3vw,34px)}.brand span{color:var(--muted);font-size:13px}
.controls{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.controls input{min-width:min(420px,82vw);height:42px;border:1px solid var(--border);border-radius:var(--ui-radius);padding:0 var(--padding-14);background:var(--panel);color:var(--text);outline:none}.controls button{height:42px;border:0;border-radius:var(--ui-radius);padding:0 var(--padding-14);background:var(--brand);color:#fff;font-weight:800;cursor:pointer}.controls button.secondary{background:var(--panel2)}
.stats{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.pill{padding:var(--padding-7) var(--padding-10);border-radius:var(--ui-pill-radius);background:rgba(255,255,255,.08);color:var(--muted);font-size:12px}.pill b{color:var(--text)}
.chat{width:min(960px,100%);margin:0 auto;padding:var(--padding-24) clamp(var(--padding-12),3vw,var(--padding-32)) var(--padding-60)}.message{display:flex;margin:8px 0}.message--sent{justify-content:flex-end}.message--received{justify-content:flex-start}.bubble{max-width:min(720px,86%);padding:var(--padding-12) var(--padding-14);border-radius:var(--ui-radius);background:var(--recv);box-shadow:0 10px 30px rgba(0,0,0,.18)}.message--sent .bubble{background:linear-gradient(135deg,var(--sent),#4f8dff)}
.meta{display:flex;gap:14px;justify-content:space-between;align-items:center;margin-bottom:6px;color:rgba(255,255,255,.78);font-size:12px}.meta b{font-size:13px;color:#fff}.text{white-space:normal;word-break:break-word;line-height:1.45}.quote,.forwarded{margin:0 0 8px;padding:var(--padding-8) var(--padding-10);border-left:3px solid rgba(255,255,255,.5);border-radius:var(--ui-radius);background:rgba(0,0,0,.14);font-size:12px}.quote span{display:block;margin-top:3px;color:rgba(255,255,255,.8)}
.attachments{display:grid;gap:8px;margin-top:10px}.attachment{display:flex;gap:8px;align-items:center;color:#fff;text-decoration:none}.attachment--image{display:block}.attachment--image img,.attachment--media video{display:block;max-width:min(420px,100%);max-height:420px;border-radius:var(--ui-radius);object-fit:cover}.attachment--image span,.attachment--media a,.attachment--audio a{display:block;margin-top:6px;color:rgba(255,255,255,.82);font-size:12px}.attachment--audio audio{width:100%;max-width:420px}.attachment--file{padding:var(--padding-10);border-radius:var(--ui-radius);background:rgba(0,0,0,.18)}
.empty{padding:var(--padding-60) var(--padding-20);text-align:center;color:var(--muted)}body.light{--bg:#eef3ff;--panel:#fff;--panel2:#e6eeff;--text:#132033;--muted:#64748b;--recv:#fff;--border:rgba(15,23,42,.12)}body.light .bubble{color:var(--text)}body.light .message--sent .bubble{color:#fff}body.light .meta b{color:inherit}body.light .message--received .meta{color:var(--muted)}
.hidden{display:none!important}@media print{.header{position:static}.controls{display:none}.chat{width:100%;padding:var(--padding-12)}.bubble{box-shadow:none}}
</style>
</head>
<body>
<header class="header">
    <div class="header__top">
        <div class="brand">
            <h1>${escapeHtml(chatName)}</h1>
            <span>Экспорт истории KiberOne · ${escapeHtml(exportedAt)}</span>
        </div>
        <div class="controls">
            <input id="search" type="search" placeholder="Поиск по истории, авторам и файлам">
            <button class="secondary" id="themeBtn" type="button">Светлая тема</button>
            <button id="printBtn" type="button">Печать</button>
        </div>
    </div>
    <div class="stats">
        <span class="pill">Сообщений: <b id="visibleCount">${sortedMessages.length}</b>/<b>${sortedMessages.length}</b></span>
        <span class="pill">Файлы: <b>${sortedMessages.reduce((count, message) => count + getMessageAttachments(message, baseUrl).length, 0)}</b></span>
        <span class="pill">Источник: <b>${escapeHtml(baseUrl || 'локальный файл')}</b></span>
    </div>
</header>
<main class="chat" id="chat">
${body || '<div class="empty">В истории чата нет сообщений</div>'}
</main>
<script>
(function(){
    var search = document.getElementById('search');
    var visibleCount = document.getElementById('visibleCount');
    var messages = Array.prototype.slice.call(document.querySelectorAll('.message'));
    var themeBtn = document.getElementById('themeBtn');
    var printBtn = document.getElementById('printBtn');

    function applySearch(){
        var q = (search.value || '').trim().toLowerCase();
        var count = 0;
        messages.forEach(function(item){
            var ok = !q || (item.getAttribute('data-search') || '').indexOf(q) !== -1;
            item.classList.toggle('hidden', !ok);
            if (ok) count += 1;
        });
        visibleCount.textContent = String(count);
    }

    search.addEventListener('input', applySearch);
    themeBtn.addEventListener('click', function(){
        document.body.classList.toggle('light');
        themeBtn.textContent = document.body.classList.contains('light') ? 'Тёмная тема' : 'Светлая тема';
    });
    printBtn.addEventListener('click', function(){ window.print(); });
})();
</script>
</body>
</html>`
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
