const isBrowser = typeof window !== 'undefined'
const isProduction = import.meta.env.PROD && !import.meta.env.DEV
const shouldShowDebug = import.meta.env.DEV

const readRootToken = (token, fallback) => {
    if (!isBrowser || typeof window.getComputedStyle !== 'function') return fallback
    return window.getComputedStyle(document.documentElement).getPropertyValue(token).trim() || fallback
}

const palette = {
    brand: 'color:#ffde3b;font-size:18px;font-weight:900;letter-spacing:.04em;text-shadow:0 1px 0 #121212;',
    dark: 'color:#111827;font-size:18px;font-weight:900;',
    get title() {
        const radius = readRootToken('--ui-radius', '12px')
        const padding = `${readRootToken('--padding-4', '4px')} ${readRootToken('--padding-8', '8px')}`
        return `color:#ffde3b;background:#111827;padding:${padding};border-radius:${radius};font-weight:900;`
    },
    get badge() {
        const padding = `${readRootToken('--padding-3', '3px')} ${readRootToken('--padding-7', '7px')}`
        const radius = readRootToken('--ui-pill-radius', '9999px')
        return `color:#111827;background:#ffde3b;padding:${padding};border-radius:${radius};font-weight:900;`
    },
    text: 'color:#d7e0ff;font-weight:600;',
    muted: 'color:#94a3b8;',
    info: 'color:#38bdf8;font-weight:800;',
    success: 'color:#22c55e;font-weight:800;',
    warn: 'color:#facc15;font-weight:900;',
    error: 'color:#fb7185;font-weight:900;',
    debug: 'color:#a78bfa;font-weight:800;'
}

const levelMeta = {
    info: { icon: '💡', label: 'Инфо', method: 'info', style: palette.info },
    success: { icon: '✅', label: 'Готово', method: 'log', style: palette.success },
    warn: { icon: '🟡', label: 'Внимание', method: 'warn', style: palette.warn },
    error: { icon: '🧯', label: 'Ошибка', method: 'error', style: palette.error },
    debug: { icon: '🧪', label: 'Отладка', method: 'debug', style: palette.debug }
}

const canUseConsole = () => isBrowser && typeof window.console !== 'undefined'

const getNativeConsole = () => (canUseConsole() ? window.console : null)

const nowLabel = () => {
    try {
        return new Date().toLocaleTimeString('ru-RU', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
        })
    } catch {
        return ''
    }
}

const SENSITIVE_KEY_PATTERN =
    /password|token|secret|authorization|cookie|bearer|ticket|credential|access_token|refresh_token|auth_token/i

const sanitizeValue = (val, depth = 0) => {
    if (val === null || val === undefined) return val
    if (depth > 4) return '[...]'

    if (val instanceof Error) {
        const out = {
            name: val.name,
            message: val.message
        }
        if (val.response?.status) {
            out.status = val.response.status
            out.statusText = val.response.statusText
        }
        if (val.code) {
            out.code = val.code
        }
        return out
    }

    if (typeof val === 'string') {
        return val.replace(/Bearer\s+[A-Za-z0-9-_.~+/]+=*/gi, 'Bearer ********REDACTED********')
    }

    if (Array.isArray(val)) {
        return val.map((elem) => sanitizeValue(elem, depth + 1))
    }

    if (typeof val === 'object') {
        const safe = {}
        for (const [k, v] of Object.entries(val)) {
            if (SENSITIVE_KEY_PATTERN.test(k)) {
                safe[k] = '********REDACTED********'
            } else {
                safe[k] = sanitizeValue(v, depth + 1)
            }
        }
        return safe
    }

    return val
}

const normalizePayload = (items) =>
    items.filter((item) => item !== undefined && item !== null).map((item) => sanitizeValue(item))

const openGroup = (consoleApi, title, meta) => {
    const groupTitle = `%c${meta.icon} KIBERONE%c ${meta.label}%c ${title}`
    const groupArgs = [groupTitle, meta.style, palette.badge, palette.text]

    if (typeof consoleApi.groupCollapsed === 'function') {
        consoleApi.groupCollapsed(...groupArgs)
        return true
    }

    consoleApi[meta.method]?.(...groupArgs)
    return false
}

const closeGroup = (consoleApi, opened) => {
    if (opened && typeof consoleApi.groupEnd === 'function') {
        consoleApi.groupEnd()
    }
}

export const printSchoolConsoleBanner = ({ force = false } = {}) => {
    const consoleApi = getNativeConsole()
    if (!consoleApi || !isProduction) return

    if (!force && window.__KIBERONE_SCHOOL_CONSOLE_BANNER_PRINTED__) return
    window.__KIBERONE_SCHOOL_CONSOLE_BANNER_PRINTED__ = true

    const opened = openGroup(consoleApi, 'Ай-ай-ай, куда лезем?', {
        icon: '▶',
        label: 'SCHOOL',
        method: 'log',
        style: palette.brand
    })

    consoleApi.log('%cУрок №404: консоль открыта, но кнопки руками не трогаем 🙂', palette.text)
    consoleApi.log(
        '%cЕсли ты ученик — возвращайся к заданиям. Если разработчик — добро пожаловать в штаб отладки.',
        palette.muted
    )
    consoleApi.log(
        '%cНашёл баг? Запомни шаги, сделай скрин и передай администратору школы.',
        palette.muted
    )
    closeGroup(consoleApi, opened)
}

const write = (level, title, ...payload) => {
    if (isProduction && !shouldShowDebug) return
    if (level === 'debug' && !shouldShowDebug) return

    const consoleApi = getNativeConsole()
    if (!consoleApi) return

    const meta = levelMeta[level] || levelMeta.info
    const items = normalizePayload(payload)

    if (level === 'error' || level === 'warn') {
        const prefix = `[KIBERONE ${meta.label}] ${title}`
        if (items.length) {
            consoleApi[meta.method]?.(prefix, ...items)
        } else {
            consoleApi[meta.method]?.(prefix)
        }
        return
    }

    const opened = openGroup(consoleApi, title, meta)

    if (items.length) {
        consoleApi[meta.method]?.(...items)
    } else {
        consoleApi[meta.method]?.(`%c${nowLabel()}`, palette.muted)
    }

    closeGroup(consoleApi, opened)
}

export const schoolConsole = {
    info(title, ...payload) {
        write('info', title, ...payload)
    },
    success(title, ...payload) {
        write('success', title, ...payload)
    },
    warn(title, ...payload) {
        write('warn', title, ...payload)
    },
    error(title, ...payload) {
        write('error', title, ...payload)
    },
    debug(title, ...payload) {
        write('debug', title, ...payload)
    },
    group(title, callback, level = 'info') {
        const consoleApi = getNativeConsole()
        if (!consoleApi || typeof callback !== 'function') return

        const meta = levelMeta[level] || levelMeta.info
        const opened = openGroup(consoleApi, title, meta)
        try {
            callback(consoleApi)
        } finally {
            closeGroup(consoleApi, opened)
        }
    }
}

export default schoolConsole
