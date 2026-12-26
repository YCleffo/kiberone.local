import { ATTENDANCE_STATUS, isPresentStatus } from '@/shared/lib/attendanceStatus.js'
export function formatAttendanceDate(date) {
    if (!(date instanceof Date) || Number.isNaN(date.getTime())) return ''
    const year = date.getFullYear()
    const month = String(date.getMonth() + 1).padStart(2, '0')
    const day = String(date.getDate()).padStart(2, '0')
    return `${year}-${month}-${day}`
}

export function normalizeAttendancePresence(record = null) {
    if (record?.status) {
        const present = isPresentStatus(record.status) ? 1 : 0
        return { present, absent: 1 - present }
    }
    const hasFieldValue = (value) =>
        value !== null && value !== undefined && value.toString().trim() !== ''
    const rawPresent = record?.present
    const rawAbsent = record?.absent
    let present
    let absent
    if (Number(rawPresent) === 0 && Number(rawAbsent) === 0 && hasFieldValue(rawAbsent)) {
        return { present: 1, absent: 0 }
    }
    if (hasFieldValue(rawPresent)) {
        present = Number(rawPresent) === 1 ? 1 : 0
    } else if (hasFieldValue(rawAbsent)) {
        present = Number(rawAbsent) === 1 ? 0 : 1
    } else {
        present = 1
    }
    absent = hasFieldValue(rawAbsent)
        ? (Number(rawAbsent) === 1 ? 1 : 0)
        : (present === 1 ? 0 : 1)
    if (present === 1) absent = 0
    if (present === 0 && absent === 0) absent = 1
    return { present, absent }
}

export function createAttendanceRow(student, record = null, context = {}) {
    const { present, absent } = normalizeAttendancePresence(record)
    const status = record?.status || (present === 1 ? ATTENDANCE_STATUS.PRESENT : ATTENDANCE_STATUS.ABSENT)
    const date = record?.date ||
        (context.selectedDate instanceof Date ? formatAttendanceDate(context.selectedDate) : '')
    return {
        id: record?.id || '',
        student_id: student.id,
        studentId: student.id,
        user_id: student.id,
        group_id: record?.group_id || context.selectedGroupId || student.group_id || '',
        date,
        status,
        present,
        absent,
        additional_cyberon: record?.additional_cyberon ?? '',
        penalty: record?.penalty ?? '',
        penalty_count: record?.penalty_count ?? '',
        cyberon: record?.cyberon ?? '',
        restorative: record?.restorative ?? 0,
        created_by_staff_id: record?.created_by_staff_id ?? null,
        updated_by_staff_id: record?.updated_by_staff_id ?? null,
        created_by_staff_name: record?.created_by_staff_name ?? '',
        updated_by_staff_name: record?.updated_by_staff_name ?? '',
        created_at: record?.created_at ?? null,
        updated_at: record?.updated_at ?? null,
        isChecked: present === 1
    }
}
