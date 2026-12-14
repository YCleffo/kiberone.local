const resolveBody = (source) => {
    if (!source || typeof source !== 'object') return null
    if (source.response?.data && typeof source.response.data === 'object') {
        return source.response.data
    }
    if (
        source.data &&
        typeof source.data === 'object' &&
        !Array.isArray(source.data) &&
        ('success' in source.data ||
            'error' in source.data ||
            'status' in source.data ||
            'code' in source.data ||
            'message' in source.data)
    ) {
        return source.data
    }
    return source
}

const readChallengeToken = (body, data, error) => {
    const candidate =
        data.challengeToken ??
        data.challenge_token ??
        data.challenge ??
        error.challengeToken ??
        error.challenge_token ??
        error.challenge ??
        body.challengeToken ??
        body.challenge_token ??
        body.challenge
    return candidate ? String(candidate) : null
}

const readCode = (body, data, error) => {
    const candidate = error.code ?? data.code ?? body.code ?? ''
    return String(candidate || '').toLowerCase()
}

const readMessage = (body, data, error) => {
    return (
        error.message ||
        data.message ||
        body.message ||
        body.error?.message ||
        ''
    )
}

const hasRequiredFlag = (body, data, error) => {
    return [
        body.twoFactorRequired,
        body.two_factor_required,
        body.requires_2fa,
        body.requiresTwoFactor,
        data.twoFactorRequired,
        data.two_factor_required,
        data.requires_2fa,
        data.requiresTwoFactor,
        error.twoFactorRequired,
        error.two_factor_required
    ].some((value) => value === true)
}

const TOTP_REQUIRED_CODES = new Set([
    'totp_required',
    'two_factor_required',
    '2fa_required',
    'totp_challenge',
    'mfa_required'
])

export const extractTotpChallenge = (source) => {
    const body = resolveBody(source)
    if (!body || typeof body !== 'object') return null

    const data = body.data && typeof body.data === 'object' ? body.data : {}
    const error = body.error && typeof body.error === 'object' ? body.error : {}
    const code = readCode(body, data, error)
    const required = TOTP_REQUIRED_CODES.has(code) || hasRequiredFlag(body, data, error)

    if (!required) return null

    return {
        requiresTwoFactor: true,
        code: code || 'totp_required',
        challengeToken: readChallengeToken(body, data, error),
        message: readMessage(body, data, error) || 'Введите код двухфакторной аутентификации'
    }
}

export const isTotpRelatedResponse = (source) => {
    if (extractTotpChallenge(source)) return true
    const body = resolveBody(source)
    if (!body || typeof body !== 'object') return false

    const data = body.data && typeof body.data === 'object' ? body.data : {}
    const error = body.error && typeof body.error === 'object' ? body.error : {}
    const code = readCode(body, data, error)
    if (
        code.includes('totp') ||
        code.includes('2fa') ||
        code.includes('two_factor') ||
        code.includes('twofactor')
    ) {
        return true
    }

    return hasRequiredFlag(body, data, error)
}

export const readTotpErrorMessage = (source, fallback = 'Не удалось подтвердить код') => {
    const body = resolveBody(source)
    if (!body || typeof body !== 'object') return fallback
    const data = body.data && typeof body.data === 'object' ? body.data : {}
    const error = body.error && typeof body.error === 'object' ? body.error : {}
    return readMessage(body, data, error) || fallback
}
