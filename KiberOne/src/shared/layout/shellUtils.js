export function getShellUserName(userStore, parentStore) {
    if (userStore.user) {
        return [userStore.user.first_name, userStore.user.last_name].filter(Boolean).join(' ')
    }
    if (parentStore.parent) {
        return [parentStore.parent.first_name, parentStore.parent.last_name].filter(Boolean).join(' ')
    }
    return ''
}

export function getShellAvatars(userStore, parentStore) {
    return userStore.user?.avatar || parentStore.parent?.avatar || ''
}

export function getShellPageTitle(route, role, groupCount, absentCount) {
    let title = route.meta.title || 'Страница'
    if (role === 'tutor') {
        if (route.path === '/students') title += ` — ${groupCount}`
        if (route.path === '/restorative') title += ` — ${absentCount}`
    }
    return title
}
