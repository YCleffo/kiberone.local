const DEFAULT_ONLINE_PRESENCE_TTL_MS = 2 * 60 * 1000

export function parseStaffPresenceTime(value) {
    if (!value) return 0
    const numeric = Number(value)
    if (Number.isFinite(numeric) && numeric > 0) {
        return numeric > 1000000000000 ? numeric : numeric * 1000
    }
    const parsed = new Date(String(value).replace(' ', 'T')).getTime()
    return Number.isNaN(parsed) ? 0 : parsed
}

export function isStaffPresenceFresh(
    value,
    ttlMs = DEFAULT_ONLINE_PRESENCE_TTL_MS,
    now = Date.now()
) {
    const lastSeenAt = parseStaffPresenceTime(value)
    return lastSeenAt > 0 && now - lastSeenAt <= ttlMs
}

export function isEntityOnline(entity, presenceMap, ttlMs = DEFAULT_ONLINE_PRESENCE_TTL_MS) {
    if (!entity?.id) return false
    const presence =
        presenceMap?.[entity.id] || presenceMap?.[String(entity.id)]
    if (presence && Object.prototype.hasOwnProperty.call(presence, 'is_online')) {
        if (!presence.is_online) return false
        return !presence.last_visit || isStaffPresenceFresh(presence.last_visit, ttlMs)
    }
    const hasOnlineFlag = Boolean(Number(entity?.is_online ?? entity?.online ?? 0))
    const lastVisit = entity?.last_visit || entity?.last_seen_at || entity?.updated_at
    return hasOnlineFlag && isStaffPresenceFresh(lastVisit, ttlMs)
}
