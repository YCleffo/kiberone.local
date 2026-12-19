export const ATTENDANCE_STATUS = Object.freeze({
    PRESENT: 'present',
    ABSENT: 'absent',
    LATE: 'late',
    EXCUSED: 'excused'
})

export const isPresentStatus = (status) =>
    status === ATTENDANCE_STATUS.PRESENT || status === ATTENDANCE_STATUS.LATE

export const isAbsentStatus = (status) =>
    status === ATTENDANCE_STATUS.ABSENT || status === ATTENDANCE_STATUS.EXCUSED
