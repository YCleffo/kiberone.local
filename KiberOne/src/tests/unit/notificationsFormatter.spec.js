import { describe, expect, it } from 'vitest'
import {
    formatNotificationPayload,
    formatNotificationType,
    getNotificationLink,
    isNotificationUnread
} from '@/features/notifications/lib/notificationsFormatter.js'

describe('notificationsFormatter homework types', () => {
    it('formats Russian labels for homework notification types', () => {
        expect(formatNotificationType('homework_created')).toBe('Новое домашнее задание')
        expect(formatNotificationType('homework_deadline')).toBe('Дедлайн домашнего задания')
        expect(formatNotificationType('homework_checked')).toBe('Домашнее задание проверено')
    })

    it('formats homework_created payload with deadline and lesson', () => {
        const item = {
            type: 'homework_created',
            payload: JSON.stringify({
                homework_title: 'Циклы в Python',
                lesson_number: 3,
                deadline: '2026-01-15T10:00:00'
            })
        }
        const text = formatNotificationPayload(item)
        expect(text).toContain('Циклы в Python')
        expect(text).toContain('Занятие №3')
        expect(text).toContain('Срок сдачи')
    })

    it('formats homework_checked payload with grade and tutor', () => {
        const item = {
            type: 'homework_checked',
            payload: {
                homework_title: 'Массивы',
                grade: 5,
                tutor_name: 'Анна'
            }
        }
        const text = formatNotificationPayload(item)
        expect(text).toContain('Массивы')
        expect(text).toContain('Оценка: 5')
        expect(text).toContain('Проверил: Анна')
    })

    it('formats backend payloads with title/deadline_at/status and student name', () => {
        const created = {
            type: 'homework_created',
            payload: {
                homework_id: 1,
                title: 'Словари',
                deadline_at: '2026-01-20T10:00:00',
                student_name: 'Иван'
            }
        }
        expect(formatNotificationPayload(created)).toContain('Словари')
        expect(formatNotificationPayload(created)).toContain('Ученик: Иван')
        expect(formatNotificationPayload(created)).toContain('Срок сдачи')

        const checked = {
            type: 'homework_checked',
            payload: {
                title: 'Словари',
                status: 'accepted',
                grade: 'accepted',
                student_name: 'Иван'
            }
        }
        const checkedText = formatNotificationPayload(checked)
        expect(checkedText).toContain('Словари')
        expect(checkedText).toContain('Статус: Принято')
    })

    it('builds homework links based on role', () => {
        const item = { type: 'homework_created', payload: '{}' }
        expect(getNotificationLink(item, 'student')).toBe('/homework-student')
        expect(getNotificationLink(item, 'parent')).toBe('/homework-parent')
        expect(getNotificationLink(item, 'tutor')).toBe('/homework-tutor')
        expect(getNotificationLink({ type: 'system', payload: '{}' }, 'student')).toBeNull()
    })

    it('checks read state for boolean and numeric fields', () => {
        expect(isNotificationUnread({ is_read: 0 })).toBe(true)
        expect(isNotificationUnread({ is_read: 1 })).toBe(false)
        expect(isNotificationUnread({ read: true })).toBe(false)
        expect(isNotificationUnread({ read: false })).toBe(true)
    })
})
