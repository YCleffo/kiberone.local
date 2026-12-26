export const studentPrimaryLinks = [
    { to: '/student-home', text: 'Дневник', icon: 'calendar' },
    { to: '/typing', text: 'Тренажёр печати', icon: 'keyboard' },
    { to: '/chat', text: 'Чат', icon: 'chat' }
]

export const primaryLinks = (role, absentCount) => {
    if (role === 'student') return studentPrimaryLinks
    if (role === 'parent') {
        return [
            { to: '/parent-home', text: 'Кабинет', icon: 'calendar' },
            { to: '/progress', text: 'Успеваемость', icon: 'chart' },
            { to: '/homework-parent', text: 'Домашние задания', icon: 'homework' }
        ]
    }
    return [
        { to: '/home', text: 'Календарь', icon: 'calendar' },
        { to: '/attendance', text: 'Посещаемость', icon: 'attendance' },
        { to: '/restorative', text: 'Восстановительные', count: absentCount, icon: 'restorative' }
    ]
}

export const studentMenuLinks = [
    { to: '/homework-student', text: 'Домашние задания', icon: 'homework' },
    { to: '/progress', text: 'Успеваемость', icon: 'chart' },
    { to: '/cyberon', text: 'Кибероны', icon: 'cyberon' },
    { to: '/notifications', text: 'Уведомления', icon: 'notification' },
    { to: '/quiz', text: 'Квиз', icon: 'quiz' },
    { to: '/mafia', text: 'Мафия', icon: 'mafia' },
    { to: '/gartic', text: 'Gartic Phone', icon: 'palette' },
    { to: '/cps', text: 'Тест скорости кликов', icon: 'cursor-on' },
    { to: '/settings', text: 'Настройки', icon: 'settings' }
]
