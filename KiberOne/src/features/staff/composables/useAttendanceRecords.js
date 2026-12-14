import { computed } from 'vue'
import { useAttendanceStore } from '../stores/attendanceStore'

export const formatTrainerOption = (trainer) => {
    if (!trainer) return { label: '', value: '' }
    const fullName = [trainer.first_name, trainer.last_name].filter(Boolean).join(' ').trim()
    const label = trainer.name || fullName || trainer.title || `Тренажер ${trainer.id}`
    const value = trainer.value ?? trainer.id ?? trainer.name ?? label

    return {
        label,
        value
    }
}

export const getTrainerOption = formatTrainerOption

export function useAttendanceRecords(attendanceValuesGetter) {
    const attendanceStore = useAttendanceStore()
    const isRecords = computed(() => attendanceStore.records || null)
    const trainerOptions = computed(() => {
        return (attendanceStore.trainers || []).map(formatTrainerOption)
    })

    const getRecordForStudent = (user_id, trainerId, field) => {
        if (!user_id || !trainerId) {
            return '---'
        }

        if (!isRecords.value || !isRecords.value[user_id] || !isRecords.value[user_id][trainerId]) {
            return '---'
        }

        const rawTrainerRecords = isRecords.value[user_id][trainerId]
        const trainerRecords = rawTrainerRecords?.data ?? rawTrainerRecords
        if (!trainerRecords || typeof trainerRecords !== 'object') {
            return '---'
        }

        const durationRecords = Object.entries(trainerRecords)
            .filter(([duration]) => duration !== 'all' && duration.trim() !== '')
            .sort(([left], [right]) => Number(right) - Number(left))

        const list =
            typeof attendanceValuesGetter === 'function'
                ? attendanceValuesGetter()
                : attendanceValuesGetter.value || attendanceValuesGetter

        const student = list?.find((s) => s.user_id === user_id)
        const duration = student?.typing_time ? student.typing_time.toString().trim() : ''

        let record = null
        if (duration && trainerRecords[duration]) {
            record = trainerRecords[duration]
        } else if (field === 'typing_time' && durationRecords.length > 0) {
            record = durationRecords[0][1]
        } else if (trainerRecords['all']) {
            record = trainerRecords['all']
        } else if (durationRecords.length > 0) {
            record = durationRecords[0][1]
        }

        if (!record) return '---'

        if (field === 'typing_time') {
            return record.typing_time === 'all' ? '---' : record.typing_time
        }

        return record[field] ?? '---'
    }

    const safeGetRecord = (user_id, trainerId, field) => {
        if (!user_id || !trainerId) return '---'
        try {
            return getRecordForStudent(user_id, trainerId, field)
        } catch {
            return '---'
        }
    }

    const isRecordBroken = (index, field) => {
        const list =
            typeof attendanceValuesGetter === 'function'
                ? attendanceValuesGetter()
                : attendanceValuesGetter.value || attendanceValuesGetter

        const att = list?.[index]
        if (!att || !att.selected_trainer || !att.user_id) return false
        const currentVal = Number(att[field])
        if (isNaN(currentVal) || currentVal <= 0) return false

        const recStr = safeGetRecord(att.user_id, att.selected_trainer, field)
        if (recStr === '---' || recStr === '—') {
            return true
        }
        const recVal = Number(recStr)
        if (isNaN(recVal) || recVal <= 0) return false

        return currentVal > recVal
    }

    const hasAnyRecordBroken = (index) => {
        return (
            isRecordBroken(index, 'typing_time') ||
            isRecordBroken(index, 'typing_typed') ||
            isRecordBroken(index, 'typing_speed') ||
            isRecordBroken(index, 'typing_accuracy') ||
            isRecordBroken(index, 'typed_word')
        )
    }

    return {
        safeGetRecord,
        isRecordBroken,
        hasAnyRecordBroken,
        trainerOptions,
        options: trainerOptions
    }
}
