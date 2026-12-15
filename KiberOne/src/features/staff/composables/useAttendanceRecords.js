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

    const getOverallTrainerRecord = (user_id, trainerId) => {
        if (!user_id || !trainerId) return null
        const rawTrainerRecords = isRecords.value?.[user_id]?.[trainerId]
        if (!rawTrainerRecords) return null
        const trainerRecords = rawTrainerRecords?.data ?? rawTrainerRecords
        if (!trainerRecords || typeof trainerRecords !== 'object') return null
        if (trainerRecords.all && typeof trainerRecords.all === 'object') {
            return trainerRecords.all
        }
        if (
            trainerRecords.typing_time !== undefined ||
            trainerRecords.typing_speed !== undefined ||
            trainerRecords.typing_accuracy !== undefined ||
            trainerRecords.typing_typed !== undefined ||
            trainerRecords.typed_word !== undefined
        ) {
            return trainerRecords
        }
        return null
    }

    const getRecordForStudent = (user_id, trainerId, field) => {
        const record = getOverallTrainerRecord(user_id, trainerId)
        if (!record) return '---'

        const value = record[field]
        if (value === null || value === undefined) return '---'
        if (field === 'typing_time' && String(value).trim().toLowerCase() === 'all') {
            return '---'
        }
        const text = String(value).trim()
        return text === '' ? '---' : text
    }

    const safeGetRecord = (user_id, trainerId, field) => {
        if (!user_id || !trainerId) return '---'
        try {
            return getRecordForStudent(user_id, trainerId, field)
        } catch {
            return '---'
        }
    }

    const parseValue = (value, field) => {
        if (value === null || value === undefined) return NaN
        const text = String(value).trim().replace(',', '.')
        if (!text || text === '---' || text === '—') return NaN
        if (field === 'typing_time' && text.includes(':')) {
            const parts = text.split(':')
            if (parts.length !== 2) return NaN
            const minutes = Number(parts[0])
            const seconds = Number(parts[1])
            if (!Number.isFinite(minutes) || !Number.isFinite(seconds)) return NaN
            return minutes * 60 + seconds
        }
        const parsed = Number(text)
        return Number.isFinite(parsed) ? parsed : NaN
    }

    const isRecordBroken = (index, field) => {
        const list =
            typeof attendanceValuesGetter === 'function'
                ? attendanceValuesGetter()
                : attendanceValuesGetter.value || attendanceValuesGetter

        const att = list?.[index]
        if (!att || !att.selected_trainer || !att.user_id) return false
        const currentVal = parseValue(att[field], field)
        if (isNaN(currentVal) || currentVal <= 0) return false

        const recStr = safeGetRecord(att.user_id, att.selected_trainer, field)
        if (recStr === '---' || recStr === '—') {
            return true
        }
        const recVal = parseValue(recStr, field)
        if (isNaN(recVal) || recVal <= 0) return false

        if (field === 'typing_time') {
            return currentVal < recVal
        }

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
