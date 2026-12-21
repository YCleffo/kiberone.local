export async function requestChatMedia({ audio = true, video = false } = {}) {
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        throw new Error(
            'Для доступа к микрофону и камере откройте сайт через HTTPS в поддерживаемом браузере.'
        )
    }
    const devices = [audio && 'microphone', video && 'camera'].filter(Boolean)
    const requested = audio && video ? 'микрофону и камере' : video ? 'камере' : 'микрофону'
    const permissionMessage = `Разрешите доступ к ${requested} в настройках сайта рядом с адресной строкой и повторите попытку.`
    const policy = document.permissionsPolicy || document.featurePolicy
    for (const device of devices) {
        if (policy?.allowsFeature && !policy.allowsFeature(device)) {
            throw new Error(
                'Доступ к микрофону или камере запрещён настройками сайта. Обратитесь к администратору.'
            )
        }
        // Some browsers do not expose camera/microphone permissions through this API.
        const permission = navigator.permissions?.query
            ? await navigator.permissions.query({ name: device }).catch(() => null)
            : null
        if (permission?.state === 'denied') throw new Error(permissionMessage)
    }
    try {
        return await navigator.mediaDevices.getUserMedia({ audio, video })
    } catch (error) {
        if (error?.name === 'NotAllowedError' || error?.name === 'SecurityError') {
            throw new Error(permissionMessage, { cause: error })
        }
        if (error?.name === 'NotFoundError') {
            throw new Error('Подключите микрофон или камеру и повторите попытку.', { cause: error })
        }
        if (error?.name === 'NotReadableError') {
            throw new Error(
                'Не удалось включить устройство. Проверьте подключение и закройте приложения, которые его используют.',
                { cause: error }
            )
        }
        throw new Error(
            'Не удалось получить доступ к устройствам. Проверьте разрешения браузера.',
            { cause: error }
        )
    }
}
