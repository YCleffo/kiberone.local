import { describe, it, expect } from 'vitest'
import { ref, reactive } from 'vue'
import {
    STUDENT_CONTRACT_OPTIONS,
    STUDENT_STATUS_OPTIONS,
    EMPTY_STUDENT_GROUP,
    createStudentGroupOptions,
    buildStudentPayload,
    useStudentFormOptions
} from '@/features/student/composables/useStudentFormPayload.js'

describe('useStudentFormPayload', () => {
    it('provides standard contract and status options', () => {
        expect(STUDENT_CONTRACT_OPTIONS).toEqual([
            { label: 'Да', value: 'Да' },
            { label: 'Нет', value: 'Нет' }
        ])
        expect(STUDENT_STATUS_OPTIONS).toEqual([
            { label: 'Активный', value: 'Активный' },
            { label: 'Неактивный', value: 'Неактивный' }
        ])
    })

    it('createStudentGroupOptions adds empty group at the start', () => {
        const groups = [
            { id: 1, name: 'Первая группа' },
            { id: 2, name: 'Вторая группа' }
        ]

        const options = createStudentGroupOptions(groups)
        expect(options.length).toBe(3)
        expect(options[0]).toEqual({
            label: EMPTY_STUDENT_GROUP.name,
            value: EMPTY_STUDENT_GROUP.id
        })
        expect(options[1]).toEqual({ label: 'Первая группа', value: 1 })
    })

    it('sends a balance snapshot only for an explicit recalibration, including zero', () => {
        const state = { cyberon_recalibration: ref('') }
        const student = { cyberons: 820, cyberon_recalibration_id: 7 }
        const ordinary = buildStudentPayload(state, student)
        expect(ordinary).not.toHaveProperty('cyberon_recalibration')
        expect(ordinary).not.toHaveProperty('expected_cyberons')
        expect(ordinary).not.toHaveProperty('expected_recalibration_id')

        state.cyberon_recalibration.value = '0'
        expect(buildStudentPayload(state, student)).toMatchObject({
            cyberon_recalibration: 0,
            expected_cyberons: 820,
            expected_recalibration_id: 7
        })
    })

    it('buildStudentPayload maps formState refs into backend format', () => {
        const formState = {
            first_name: ref('Алексей'),
            last_name: ref('Иванов'),
            birthdate: ref('2012-04-10'),
            selectedDate: ref(null),
            group_id: ref(5),
            status: ref('Активный'),
            contract: ref('Да'),
            full_name_of_parents: ref('Иванова Мария'),
            phone_number: ref('+79991234567'),
            email: ref('ivanov@test.local'),
            password: ref('pass123')
        }

        const payload = buildStudentPayload(formState)
        expect(payload).toEqual({
            first_name: 'Алексей',
            last_name: 'Иванов',
            birthdate: '2012-04-10',
            group_id: 5,
            status: 'Активный',
            contract: 'Да',
            full_name_of_parents: 'Иванова Мария',
            phone_number: '+79991234567',
            email: 'ivanov@test.local',
            password: 'pass123'
        })
    })

    it('buildStudentPayload prioritizes selectedDate formatted date', () => {
        const formState = {
            first_name: ref('Тест'),
            last_name: ref('Тестов'),
            birthdate: ref(''),
            selectedDate: ref(new Date('2015-08-20')),
            getFormattedDate: (d) => `${d.getFullYear()}-08-20`,
            group_id: ref(1),
            status: ref(''),
            contract: ref(''),
            full_name_of_parents: ref(''),
            phone_number: ref(''),
            email: ref(''),
            password: ref('')
        }

        const payload = buildStudentPayload(formState)
        expect(payload.birthdate).toBe('2015-08-20')
    })

    it('sends null for an omitted birthday instead of an invalid SQL date', () => {
        const payload = buildStudentPayload({
            birthdate: ref(''),
            selectedDate: ref(null)
        })

        expect(payload.birthdate).toBeNull()
        expect(payload.contract).toBe('Нет')
        expect(payload.status).toBe('Неактивный')
    })

    it('useStudentFormOptions returns reactive optionsGroup for groupsStore', () => {
        const groupsStore = reactive({
            groups: [{ id: 10, name: 'Web Dev' }]
        })

        const { optionsGroup, optionsContract, optionsStatus } = useStudentFormOptions(groupsStore)
        expect(optionsGroup.value.length).toBe(2)
        expect(optionsGroup.value[1].label).toBe('Web Dev')
        expect(optionsContract).toBe(STUDENT_CONTRACT_OPTIONS)
        expect(optionsStatus).toBe(STUDENT_STATUS_OPTIONS)
    })
})
