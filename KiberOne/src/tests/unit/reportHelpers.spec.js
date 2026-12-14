import { describe, expect, it } from 'vitest'
import { normalizeReportPayload } from '@/features/staff/lib/reportHelpers.js'

describe('normalizeReportPayload', () => {
    it('normalizes key variants from report response', () => {
        const result = normalizeReportPayload({
            success: true,
            data: {
                attendance_by_groups: [
                    {
                        group_id: 1,
                        group_name: 'Группа А',
                        total_lessons: 10,
                        present: 8,
                        absent: 2
                    }
                ],
                attendance: {
                    by_modules: [
                        { module_id: 2, module_name: 'Модуль 1', total: 5, present: 4, absent: 1 }
                    ],
                    by_tutors: [
                        { tutor_id: 3, tutor_name: 'Петров', total: 8, present: 6, absent: 2 }
                    ]
                },
                module_completion: [
                    {
                        module_id: 2,
                        module_name: 'Модуль 1',
                        completed_lessons: 4,
                        total_lessons: 5
                    }
                ],
                homework_stats: {
                    total: 20,
                    checked: 15,
                    pending: 5,
                    overdue: 2
                },
                stuck_reviews: [
                    {
                        id: 5,
                        homework_title: 'Проект',
                        student_name: 'Иван',
                        group_name: 'Группа А',
                        hours_overdue: 30,
                        deadline: '2026-01-01T10:00:00',
                        status: 'pending'
                    }
                ]
            }
        })

        expect(result.attendanceByGroups).toHaveLength(1)
        expect(result.attendanceByGroups[0].label).toBe('Группа А')
        expect(result.attendanceByGroups[0].rate).toBe(80)
        expect(result.attendanceByModules[0].label).toBe('Модуль 1')
        expect(result.attendanceByTutors[0].label).toBe('Петров')
        expect(result.moduleCompletion[0].rate).toBe(80)
        expect(result.homework).toHaveLength(1)
        expect(result.homework[0].total).toBe(20)
        expect(result.homework[0].checked).toBe(15)
        expect(result.stuckReviews[0].homeworkTitle).toBe('Проект')
        expect(result.stuckReviews[0].stuckHours).toBe(30)
        expect(result.summary.attendanceRate).toBe(80)
        expect(result.summary.stuckReviewsCount).toBe(1)
        expect(result.hasContent).toBe(true)
    })

    it('supports actual AdminReportsService response shape', () => {
        const result = normalizeReportPayload({
            success: true,
            data: {
                summary: {
                    attendance_rate: 90,
                    attendance_total: 20,
                    modules_avg_progress: 65,
                    modules_count: 2,
                    homework: {
                        assigned: 12,
                        submissions: 9,
                        accepted: 7,
                        pending: 2,
                        overdue: 1,
                        submission_rate: 75,
                        acceptance_rate: 58
                    },
                    stuck_reviews_count: 1
                },
                attendance: {
                    by_groups: [
                        {
                            group_id: 1,
                            group_name: 'Группа Б',
                            total: 10,
                            present: 8,
                            late: 1,
                            absent: 1,
                            visits: 9,
                            rate: 90
                        }
                    ],
                    by_modules: [],
                    by_tutors: []
                },
                module_completion: {
                    total: 2,
                    avg_progress: 65,
                    items: [
                        {
                            id: 5,
                            group_name: 'Группа Б',
                            module_name: 'Алгоритмы',
                            lessons_total: 10,
                            lessons_conducted: 6,
                            lessons_completed: 5,
                            percent: 60
                        }
                    ]
                },
                homework: {
                    assigned: 12,
                    submissions: 9,
                    accepted: 7,
                    pending: 2,
                    overdue: 1,
                    revision_required: 0,
                    not_submitted: 3,
                    submission_rate: 75,
                    acceptance_rate: 58
                },
                stuck_reviews: {
                    threshold_hours: 48,
                    count: 1,
                    items: [
                        {
                            submission_id: 44,
                            status: 'submitted',
                            hours_waiting: 51.5,
                            student_name: 'Иван Иванов',
                            homework_title: 'Массивы',
                            deadline_at: '2026-01-01 10:00:00',
                            group_name: 'Группа Б'
                        }
                    ]
                }
            }
        })

        expect(result.attendanceByGroups[0].present).toBe(9)
        expect(result.attendanceByGroups[0].rate).toBe(90)
        expect(result.moduleCompletion).toHaveLength(1)
        expect(result.moduleCompletion[0].completed).toBe(6)
        expect(result.moduleCompletion[0].rate).toBe(60)
        expect(result.homework).toHaveLength(1)
        expect(result.homework[0].total).toBe(12)
        expect(result.homework[0].checked).toBe(7)
        expect(result.homework[0].rate).toBe(58)
        expect(result.stuckReviews).toHaveLength(1)
        expect(result.stuckReviews[0].stuckHours).toBe(51.5)
        expect(result.stuckReviews[0].homeworkTitle).toBe('Массивы')
        expect(result.summary.attendanceRate).toBe(90)
        expect(result.summary.moduleCompletionRate).toBe(65)
        expect(result.summary.homeworkTotal).toBe(12)
        expect(result.summary.stuckReviewsCount).toBe(1)
    })

    it('handles empty or failed payloads', () => {
        const failed = normalizeReportPayload({ success: false, data: { anything: true } })
        expect(failed.hasContent).toBe(false)
        expect(failed.attendanceByGroups).toEqual([])
        expect(failed.stuckReviews).toEqual([])
    })
})
