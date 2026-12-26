import { computed, ref } from 'vue'

export function useStudentsDirectoryModel({ combinedData, groupsStore, modalStore }) {
    const searchQuery = ref('')
    const sortColumn = ref(null)
    const sortDirections = ref({})
    const filters = ref({
        groupId: '',
        birthYear: '',
        birthdateMode: 'all',
        contractMode: 'all',
        status: 'all'
    })
    const birthdateFilterOptions = [
        { value: 'all', label: 'День рождения: все' },
        { value: 'has', label: 'Есть дата рождения' },
        { value: 'missing', label: 'Без даты рождения' }
    ]
    const contractFilterOptions = [
        { value: 'all', label: 'Договор: любой' },
        { value: 'yes', label: 'Договор есть' },
        { value: 'no', label: 'Договора нет' }
    ]
    const currentPage = ref(1)

    const getStudentBirthYear = (student) => {
        if (!student?.birthdate) return ''
        const date = new Date(student.birthdate)
        return Number.isNaN(date.getTime()) ? '' : String(date.getFullYear())
    }

    const getStudentGroupId = (student) => student?.current_membership?.group_id ?? null
    const getGroupName = (groupId) => {
        const group = groupsStore.groups.find((item) => Number(item.id) === Number(groupId))
        return group ? group.name : 'Отсутствует'
    }
    const getStudentGroupName = (student) =>
        student?.current_membership?.group_name || getGroupName(getStudentGroupId(student))
    const getStudentStatusLabel = (student) =>
        String(student?.status ?? '').trim() || 'Отсутствует'
    const studentHasContract = (student) => {
        const value = String(student?.contract ?? '').trim().toLowerCase()
        return Boolean(value) && !['нет', 'no', '0', 'false', 'отсутствует'].includes(value)
    }

    const groupFilterOptions = computed(() => [
        { value: '', label: 'Все группы' },
        { value: 'none', label: 'Без группы' },
        ...groupsStore.groups.map((group) => ({ value: String(group.id), label: group.name }))
    ])
    const birthYearFilterOptions = computed(() => {
        const years = new Set()
        combinedData.value.forEach((student) => {
            const year = getStudentBirthYear(student)
            if (year) years.add(year)
        })
        return [
            { value: '', label: 'Год рождения: любой' },
            ...[...years].sort((a, b) => Number(b) - Number(a)).map((year) => ({
                value: year,
                label: `Год рождения: ${year}`
            }))
        ]
    })
    const statusFilterOptions = computed(() => {
        const values = [...new Set(combinedData.value.map(getStudentStatusLabel)).values()].sort(
            (a, b) => a.localeCompare(b, 'ru')
        )
        return [
            { value: 'all', label: 'Статус: любой' },
            ...values.map((value) => ({ value, label: value }))
        ]
    })
    const hasActiveFilters = computed(() => {
        const current = filters.value
        return Boolean(
            current.groupId ||
                current.birthYear ||
                current.birthdateMode !== 'all' ||
                current.contractMode !== 'all' ||
                current.status !== 'all'
        )
    })

    const matchesStudentFilters = (student) => {
        const current = filters.value
        if (current.groupId === 'none') {
            if (student?.current_membership?.group_id) return false
        } else if (current.groupId) {
            if (String(getStudentGroupId(student) ?? '') !== String(current.groupId)) return false
        }
        if (current.birthdateMode === 'has' && !student?.birthdate) return false
        if (current.birthdateMode === 'missing' && student?.birthdate) return false
        if (current.birthYear && getStudentBirthYear(student) !== String(current.birthYear)) {
            return false
        }
        if (current.contractMode === 'yes' && !studentHasContract(student)) return false
        if (current.contractMode === 'no' && studentHasContract(student)) return false
        if (current.status !== 'all' && getStudentStatusLabel(student) !== current.status) {
            return false
        }
        return true
    }

    const filteredAndSortedData = computed(() => {
        let data = [...combinedData.value]
        const query = searchQuery.value.trim().toLowerCase()
        if (query) {
            data = data.filter((student) =>
                [
                    `${student.first_name || ''} ${student.last_name || ''}`,
                    `${student.last_name || ''} ${student.first_name || ''}`
                ].some((name) => name.toLowerCase().includes(query))
            )
        }
        data = data.filter(matchesStudentFilters)
        if (sortColumn.value) {
            const direction = sortDirections.value[sortColumn.value] || 'asc'
            data.sort((a, b) => {
                let valA
                let valB
                switch (sortColumn.value) {
                    case 'name':
                        valA = `${a.first_name || ''} ${a.last_name || ''}`
                        valB = `${b.first_name || ''} ${b.last_name || ''}`
                        break
                    case 'group':
                        valA = getStudentGroupName(a)
                        valB = getStudentGroupName(b)
                        break
                    case 'cyberons':
                        valA = Number(a.cyberons ?? 0)
                        valB = Number(b.cyberons ?? 0)
                        break
                    case 'birthdate':
                        valA = a.birthdate ? new Date(a.birthdate).getTime() : 0
                        valB = b.birthdate ? new Date(b.birthdate).getTime() : 0
                        break
                    case 'status':
                        valA = a.status ? 'Активный' : 'Неактивный'
                        valB = b.status ? 'Активный' : 'Неактивный'
                        break
                    case 'last_visit':
                        valA = a.last_visit ? new Date(String(a.last_visit).replace(' ', 'T')).getTime() : 0
                        valB = b.last_visit ? new Date(String(b.last_visit).replace(' ', 'T')).getTime() : 0
                        break
                    case 'contract':
                        valA = studentHasContract(a) ? 'Да' : 'Нет'
                        valB = studentHasContract(b) ? 'Да' : 'Нет'
                        break
                    default:
                        valA = ''
                        valB = ''
                }
                if (valA < valB) return direction === 'asc' ? -1 : 1
                if (valA > valB) return direction === 'asc' ? 1 : -1
                return 0
            })
        }
        return data
    })

    const itemsPerPage = computed(() => modalStore.itemsPerPage || 100)
    const isPaginationEnabled = computed(
        () => filteredAndSortedData.value.length > itemsPerPage.value
    )
    const totalPages = computed(() =>
        Math.ceil(filteredAndSortedData.value.length / itemsPerPage.value)
    )
    const paginatedData = computed(() => {
        if (!isPaginationEnabled.value) return filteredAndSortedData.value
        const start = (currentPage.value - 1) * itemsPerPage.value
        return filteredAndSortedData.value.slice(start, start + itemsPerPage.value)
    })
    const paginatedDataMobile = computed(() => paginatedData.value)

    const resetFilters = () => {
        searchQuery.value = ''
        sortColumn.value = null
        sortDirections.value = {}
        filters.value = {
            groupId: '',
            birthYear: '',
            birthdateMode: 'all',
            contractMode: 'all',
            status: 'all'
        }
    }

    const sortBy = (column) => {
        if (!column) return
        if (sortColumn.value === column) {
            sortDirections.value[column] =
                sortDirections.value[column] === 'asc' ? 'desc' : 'asc'
        } else {
            sortColumn.value = column
            sortDirections.value[column] = 'asc'
        }
        currentPage.value = 1
    }

    return {
        searchQuery,
        sortColumn,
        sortDirections,
        filters,
        currentPage,
        groupFilterOptions,
        birthYearFilterOptions,
        birthdateFilterOptions,
        contractFilterOptions,
        statusFilterOptions,
        hasActiveFilters,
        filteredAndSortedData,
        filteredAndSortedDataMobile: filteredAndSortedData,
        paginatedData,
        paginatedDataMobile,
        isPaginationEnabled,
        totalPages,
        itemsPerPage,
        getStudentBirthYear,
        getStudentGroupId,
        getStudentGroupName,
        getStudentStatusLabel,
        studentHasContract,
        matchesStudentFilters,
        resetFilters,
        sortBy
    }
}
