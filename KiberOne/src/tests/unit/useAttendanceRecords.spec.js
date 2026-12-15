import { describe, it, expect, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import {
    useAttendanceRecords,
    formatTrainerOption
} from '../../features/staff/composables/useAttendanceRecords.js'
import { useAttendanceStore } from '../../features/staff/stores/attendanceStore.js'
import { ref } from 'vue'

describe('useAttendanceRecords', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
    })

    describe('formatTrainerOption', () => {
        it('formats trainer with name', () => {
            expect(formatTrainerOption({ id: 1, name: 'Спринт' })).toEqual({
                label: 'Спринт',
                value: 1
            })
        })

        it('formats trainer with first_name and last_name', () => {
            expect(formatTrainerOption({ id: 2, first_name: 'Иван', last_name: 'Иванов' })).toEqual(
                {
                    label: 'Иван Иванов',
                    value: 2
                }
            )
        })

        it('falls back to default label if name is missing', () => {
            expect(formatTrainerOption({ id: 5 })).toEqual({
                label: 'Тренажер 5',
                value: 5
            })
        })

        it('handles null or empty input', () => {
            expect(formatTrainerOption(null)).toEqual({
                label: '',
                value: ''
            })
        })
    })

    describe('useAttendanceRecords composable', () => {
        it('computes options from attendanceStore.trainers', () => {
            const attendanceStore = useAttendanceStore()
            attendanceStore.trainers = [
                { id: 10, name: 'Тренажер 1' },
                { id: 20, name: 'Тренажер 2' }
            ]

            const values = ref([])
            const { options, trainerOptions } = useAttendanceRecords(values)

            expect(options.value).toEqual([
                { label: 'Тренажер 1', value: 10 },
                { label: 'Тренажер 2', value: 20 }
            ])
            expect(trainerOptions.value).toEqual(options.value)
        })

        it('safely handles records and detects broken records', () => {
            const attendanceStore = useAttendanceStore()
            attendanceStore.records = {
                'user-1': {
                    'trainer-1': {
                        data: {
                            all: {
                                typing_time: '45',
                                typing_speed: '120',
                                typing_accuracy: '95.5'
                            }
                        }
                    }
                }
            }

            const values = ref([
                {
                    user_id: 'user-1',
                    selected_trainer: 'trainer-1',
                    typing_time: '30',
                    typing_speed: '150',
                    typing_accuracy: '95'
                }
            ])

            const { safeGetRecord, isRecordBroken, hasAnyRecordBroken } =
                useAttendanceRecords(values)

            expect(safeGetRecord('user-1', 'trainer-1', 'typing_speed')).toBe('120')
            expect(safeGetRecord('user-1', 'trainer-1', 'typing_time')).toBe('45')
            expect(isRecordBroken(0, 'typing_speed')).toBe(true)
            expect(isRecordBroken(0, 'typing_time')).toBe(true)
            expect(isRecordBroken(0, 'typing_accuracy')).toBe(false)
            expect(hasAnyRecordBroken(0)).toBe(true)
        })

        it('treats a longer typing time as a non-broken record', () => {
            const attendanceStore = useAttendanceStore()
            attendanceStore.records = {
                'user-1': {
                    'trainer-1': {
                        all: {
                            typing_time: '45',
                            typing_speed: '120'
                        }
                    }
                }
            }

            const values = ref([
                {
                    user_id: 'user-1',
                    selected_trainer: 'trainer-1',
                    typing_time: '60',
                    typing_speed: '100'
                }
            ])

            const { isRecordBroken } = useAttendanceRecords(values)
            expect(isRecordBroken(0, 'typing_time')).toBe(false)
            expect(isRecordBroken(0, 'typing_speed')).toBe(false)
        })
    })
})
