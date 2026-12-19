import { describe, expect, it } from 'vitest'
import { normalizeProgressPayload } from '@/features/progress/lib/progressHelpers.js'

describe('normalizeProgressPayload', () => {
    it('normalizes envelope with summary, modules and deadlines', () => {
        const result = normalizeProgressPayload({
            success: true,
            data: {
                summary: {
                    student_name: 'Иван Иванов',
                    group_name: 'Python-1',
                    attendance_rate: 80,
                    total_lessons: 10,
                    present: 8,
                    absent: 2,
                    homework_total: 4,
                    homework_checked: 2
                },
                modules: [
                    {
                        id: 1,
                        module_name: 'Основы Python',
                        completed_lessons: 3,
                        total_lessons: 5,
                        status: 'active'
                    },
                    {
                        id: 2,
                        name: 'Циклы',
                        completed_lessons: 4,
                        total_lessons: 4,
                        status: 'completed'
                    }
                ],
                upcoming_deadlines: [
                    {
                        id: 9,
                        homework_title: 'Списки',
                        deadline: '2026-02-01T12:00:00',
                        module_name: 'Циклы',
                        lesson_number: 4
                    }
                ],
                recent_lessons: [
                    {
                        id: 7,
                        starts_at: '2026-01-20T10:00:00',
                        status: 'completed',
                        module_name: 'Циклы',
                        lesson_number: 4
                    }
                ]
            }
        })

        expect(result.summary.studentName).toBe('Иван Иванов')
        expect(result.summary.groupName).toBe('Python-1')
        expect(result.modules).toHaveLength(2)
        expect(result.modules[0].progress).toBe(60)
        expect(result.modules[1].progress).toBe(100)
        expect(result.summary.modulesCompleted).toBe(1)
        expect(result.summary.averageProgress).toBe(80)
        expect(result.attendance).toEqual({ total: 10, present: 8, absent: 2, rate: 80 })
        expect(result.homework.total).toBe(4)
        expect(result.homework.checked).toBe(2)
        expect(result.homework.rate).toBe(50)
        expect(result.upcomingDeadlines[0].title).toBe('Списки')
        expect(result.recentLessons[0].moduleName).toBe('Циклы')
        expect(result.hasContent).toBe(true)
    })

    it('derives attendance and homework stats from arrays and missing fields', () => {
        const result = normalizeProgressPayload({
            data: {
                attendance: [
                    { status: 'present' },
                    { status: 'present' },
                    { status: 'absent' },
                    { status: 'present' }
                ],
                homework_stats: {
                    total: 5,
                    completed: 3
                },
                modules: []
            }
        })

        expect(result.attendance.total).toBe(4)
        expect(result.attendance.present).toBe(3)
        expect(result.attendance.rate).toBe(75)
        expect(result.homework.total).toBe(5)
        expect(result.homework.completed).toBe(3)
        expect(result.homework.pending).toBe(2)
        expect(result.homework.rate).toBe(60)
    })

    it('counts late students as present and excused absences as absent', () => {
        const result = normalizeProgressPayload({
            attendance: [
                { status: 'present' },
                { status: 'late' },
                { status: 'absent' },
                { status: 'excused' }
            ]
        })
        expect(result.attendance).toEqual({ total: 4, present: 2, absent: 2, rate: 50 })
    })

    it('supports actual backend progress service shape', () => {
        const result = normalizeProgressPayload({
            success: true,
            data: {
                student: { id: 1, full_name: 'Пётр Петров' },
                summary: {
                    lessons_total: 12,
                    attendance_rate: 75,
                    attendance: {
                        total: 8,
                        present: 5,
                        late: 1,
                        absent: 2,
                        excused: 0,
                        visits: 6,
                        rate: 75
                    },
                    homework: {
                        assigned: 4,
                        submitted: 3,
                        accepted: 2,
                        pending: 1,
                        overdue: 1,
                        submission_rate: 75
                    },
                    modules_count: 1,
                    avg_module_progress: 50
                },
                modules: [
                    {
                        id: 10,
                        group_name: 'Python-2',
                        module_name: 'Функции',
                        status: 'active',
                        lessons_total: 8,
                        lessons_conducted: 4,
                        lessons_completed: 4,
                        percent: 50
                    }
                ],
                upcoming_deadlines: [
                    {
                        homework_assignment_id: 3,
                        title: 'Рекурсия',
                        deadline_at: '2026-02-10 12:00:00',
                        module_name: 'Функции',
                        lesson_number: 5,
                        status: 'not_submitted'
                    }
                ],
                recent_attendance: [
                    {
                        lesson_id: 7,
                        lesson_number: 5,
                        starts_at: '2026-02-01 10:00:00',
                        lesson_status: 'completed',
                        module_name: 'Функции',
                        status: 'late',
                        is_visit: true
                    }
                ]
            }
        })

        expect(result.summary.studentName).toBe('Пётр Петров')
        expect(result.summary.groupName).toBe('Python-2')
        expect(result.modules[0].completedLessons).toBe(4)
        expect(result.modules[0].totalLessons).toBe(8)
        expect(result.modules[0].progress).toBe(50)
        expect(result.attendance.present).toBe(6)
        expect(result.attendance.rate).toBe(75)
        expect(result.homework.total).toBe(4)
        expect(result.homework.completed).toBe(3)
        expect(result.homework.checked).toBe(2)
        expect(result.homework.rate).toBe(75)
        expect(result.upcomingDeadlines[0].title).toBe('Рекурсия')
        expect(result.recentLessons[0].status).toBe('completed')
        expect(result.recentLessons[0].attendanceStatus).toBe('late')
    })

    it('returns empty structure for failed envelope', () => {
        const result = normalizeProgressPayload({ success: false, error: { message: 'err' } })
        expect(result.modules).toEqual([])
        expect(result.hasContent).toBe(false)
    })
})
