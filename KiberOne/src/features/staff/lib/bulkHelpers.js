const unwrap = (input) => {
    let current = input
    if (current?.response?.data) current = current.response.data
    else if (
        current?.data &&
        typeof current.data === 'object' &&
        !Array.isArray(current.data) &&
        ('success' in current || 'data' in current || 'error' in current)
    ) {
        current = current.data
    }
    if (Array.isArray(current)) return current
    if (!current || typeof current !== 'object') return {}

    for (let depth = 0; depth < 2; depth += 1) {
        if (
            current &&
            typeof current === 'object' &&
            !Array.isArray(current) &&
            current.data &&
            typeof current.data === 'object'
        ) {
            current = current.data
        }
    }
    return current
}

const toArray = (value) => {
    if (Array.isArray(value)) return value
    if (value && typeof value === 'object') {
        for (const key of ['rows', 'items', 'list', 'results', 'preview']) {
            if (Array.isArray(value[key])) return value[key]
        }
    }
    return []
}

const firstText = (...values) => {
    for (const value of values) {
        if (value !== null && value !== undefined && String(value).trim() !== '') {
            return String(value)
        }
    }
    return ''
}

const toNumber = (value) => {
    if (value === null || value === undefined || value === '') return null
    const numeric = Number(value)
    return Number.isFinite(numeric) ? numeric : null
}

export const defaultExportFilename = (type, format = 'csv') => {
    const prefix = type === 'groups' ? 'groups' : 'students'
    const extension =
        String(format || 'csv')
            .trim()
            .toLowerCase() === 'xlsx'
            ? 'xlsx'
            : 'csv'
    return `${prefix}.${extension}`
}

export const parseFilenameFromContentDisposition = (headerValue, fallback = 'export.csv') => {
    const header = String(headerValue || '')
    if (!header) return fallback

    const utf8Match = header.match(/filename\*=UTF-8''([^;]+)/i)
    if (utf8Match?.[1]) {
        try {
            return decodeURIComponent(utf8Match[1].replace(/^"|"$/g, ''))
        } catch {
            return utf8Match[1].replace(/^"|"$/g, '')
        }
    }

    const simpleMatch = header.match(/filename="?([^";]+)"?/i)
    if (simpleMatch?.[1]) return simpleMatch[1].trim()
    return fallback
}

export const triggerBlobDownload = (blob, filename = 'export.csv') => {
    if (typeof document === 'undefined' || typeof URL === 'undefined') return
    const objectUrl = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = objectUrl
    link.download = filename
    link.style.display = 'none'
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    setTimeout(() => {
        URL.revokeObjectURL(objectUrl)
    }, 1000)
}

export const normalizeCredentials = (input) => {
    let root = unwrap(input)
    if (!root || typeof root !== 'object') return []

    const list = Array.isArray(root)
        ? root
        : toArray(root).length > 0
          ? toArray(root)
          : Array.isArray(root.credentials)
            ? root.credentials
            : Array.isArray(root.passwords)
              ? root.passwords
              : Array.isArray(root.students)
                ? root.students
                : []

    const sourceList =
        list.length > 0 ? list : root.email || root.tempPassword || root.temp_password ? [root] : []

    return sourceList.map((item, index) => {
        const source = item && typeof item === 'object' ? item : {}
        const groupSource = source.group
        const groupName =
            typeof groupSource === 'string'
                ? groupSource
                : groupSource && typeof groupSource === 'object'
                  ? groupSource.name
                  : ''
        const fullNameDirect = firstText(
            source.full_name,
            source.fullName,
            source.name,
            [source.first_name, source.last_name].filter(Boolean).join(' ').trim()
        )
        return {
            id: source.id ?? source.student_id ?? source.user_id ?? `credential-${index}`,
            email: firstText(source.email, source.login, source.username),
            fullName: fullNameDirect,
            group: firstText(groupName, source.group_name, source.groupName),
            tempPassword: firstText(
                source.tempPassword,
                source.temp_password,
                source.password,
                source.generated_password
            )
        }
    })
}

const formatImportError = (error, index) => {
    if (error === null || error === undefined) return ''
    if (typeof error === 'string') return error
    if (typeof error === 'object') {
        const row = firstText(error.row, error.line, error.index, error.number)
            ? `Строка ${firstText(error.row, error.line, error.index, error.number)}: `
            : ''
        const message = firstText(
            error.message,
            error.error,
            error.details,
            Array.isArray(error.errors) ? error.errors.filter(Boolean).join(', ') : '',
            typeof error.errors === 'object' && error.errors
                ? Object.values(error.errors).flat().filter(Boolean).join(', ')
                : ''
        )
        if (message) return `${row}${message}`
        try {
            return `${row}${JSON.stringify(error)}`
        } catch {
            return `${row}Ошибка в строке ${index + 1}`
        }
    }
    return String(error)
}

export const normalizeImportResult = (input) => {
    const root = unwrap(input)
    const data = root && typeof root === 'object' ? root : {}
    const previewSource =
        data.preview && typeof data.preview === 'object' && !Array.isArray(data.preview)
            ? data.preview
            : null
    const statsSource =
        (data.summary && typeof data.summary === 'object' ? data.summary : null) ||
        (data.stats && typeof data.stats === 'object' ? data.stats : null) ||
        data

    const rowsSource =
        previewSource?.rows ??
        previewSource?.items ??
        data.preview_rows ??
        data.rows ??
        data.items ??
        data.valid_rows ??
        data.preview ??
        []
    const rows = toArray(rowsSource).map((row, index) => {
        if (row && typeof row === 'object') return { ...row, _index: index }
        return { value: row, _index: index }
    })

    const isPreview = Boolean(
        data.dry_run === true ||
        data.dryRun === true ||
        data.preview !== undefined ||
        previewSource !== null ||
        data.is_preview === true
    )

    const errorsSource =
        data.errors ??
        data.error_rows ??
        data.validation_errors ??
        statsSource.errors ??
        previewSource?.errors ??
        previewSource?.validation_errors ??
        []
    const rawErrors = Array.isArray(errorsSource)
        ? errorsSource
        : errorsSource && typeof errorsSource === 'object'
          ? Object.entries(errorsSource).flatMap(([key, value]) =>
                Array.isArray(value)
                    ? value.map((message) => ({ row: key, message }))
                    : [{ row: key, message: value }]
            )
          : []
    const errors = rawErrors.map(formatImportError).filter(Boolean)

    const message = firstText(data.message, previewSource?.message, statsSource?.message)

    const previewCreated = toNumber(statsSource.would_create)
    const previewUpdated = toNumber(statsSource.would_update)
    const summary = {
        total:
            toNumber(statsSource.total) ??
            toNumber(statsSource.total_rows) ??
            toNumber(statsSource.count) ??
            toNumber(previewSource?.total) ??
            (rows.length + errors.length || 0),
        created:
            (isPreview ? previewCreated : null) ??
            toNumber(statsSource.created) ??
            toNumber(statsSource.imported) ??
            toNumber(statsSource.added) ??
            toNumber(previewSource?.created) ??
            null,
        updated:
            (isPreview ? previewUpdated : null) ??
            toNumber(statsSource.updated) ??
            toNumber(statsSource.modified) ??
            toNumber(previewSource?.updated) ??
            null,
        skipped: toNumber(statsSource.skipped) ?? toNumber(previewSource?.skipped) ?? null,
        valid:
            toNumber(statsSource.valid) ??
            toNumber(statsSource.valid_rows) ??
            toNumber(previewSource?.valid) ??
            null,
        invalid:
            toNumber(statsSource.invalid) ??
            toNumber(statsSource.error_count) ??
            toNumber(previewSource?.invalid) ??
            (errors.length > 0 ? errors.length : null),
        failed:
            toNumber(statsSource.failed) ??
            toNumber(statsSource.errors_count) ??
            (errors.length > 0 ? errors.length : null)
    }

    return {
        isPreview,
        message,
        summary,
        rows,
        errors,
        credentials: normalizeCredentials(data),
        hasResult:
            Boolean(message) ||
            rows.length > 0 ||
            errors.length > 0 ||
            Boolean(isPreview) ||
            Object.values(summary).some((value) => value !== null && value !== 0)
    }
}

export const formatCredentialsForCopy = (credentials = []) => {
    return credentials
        .map((item) => {
            const name = item.fullName ? `${item.fullName} — ` : ''
            const group = item.group ? ` (${item.group})` : ''
            return `${name}${item.email}${group}: ${item.tempPassword}`
        })
        .join('\n')
}

export const buildCredentialQrValue = (credential) => {
    if (!credential) return ''
    const parts = [`Логин: ${credential.email || ''}`]
    if (credential.tempPassword) parts.push(`Пароль: ${credential.tempPassword}`)
    return parts.join('\n')
}

export const sortBulkRows = (rows, sort, getValue) => {
    const list = [...(rows || [])]
    if (!sort?.key) return list
    const direction = sort.direction === 'desc' ? -1 : 1
    const collator = new Intl.Collator('ru-RU', { numeric: true, sensitivity: 'base' })
    return list.sort((a, b) => {
        const left = getValue(a, sort.key)
        const right = getValue(b, sort.key)
        if (typeof left === 'number' && typeof right === 'number') {
            return (left - right) * direction
        }
        return collator.compare(String(left ?? ''), String(right ?? '')) * direction
    })
}
