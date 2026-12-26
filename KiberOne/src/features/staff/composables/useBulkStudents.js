import {
    downloadBulkData,
    importBulkData,
    bulkResetPasswords,
    fetchUsers
} from '@/features/staff/services/staffApi.js'
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useToastStore } from '@/shared/stores/interface/toastStore.js'
import { useCopyToClipboard } from '@/shared/lib/composables/useCopyToClipboard.js'
import {
    defaultExportFilename,
    formatCredentialsForCopy,
    normalizeCredentials,
    normalizeImportResult,
    parseFilenameFromContentDisposition,
    sortBulkRows,
    triggerBlobDownload
} from '@/features/staff/lib/bulkHelpers.js'

export function useBulkStudents() {
    const qrModules = import.meta.glob('../../../shared/ui/system/AppQrCode.vue')
    const qrComponent = shallowRef(null)

    const groupsStore = useGroupsStore()

    const activeTab = ref('export')
    const tabs = [
        { value: 'export', label: 'Экспорт CSV/XLSX' },
        { value: 'import', label: 'Импорт CSV/XLSX' },
        { value: 'passwords', label: 'Сброс паролей' }
    ]

    const groupOptions = computed(() => [
        { value: '', label: 'Все группы' },
        ...(groupsStore.groups || []).map((group) => ({
            value: String(group.id),
            label: group.name || `Группа ${group.id}`
        }))
    ])

    const groupOptionsRequired = computed(() =>
        groupOptions.value.filter((option) => option.value !== '')
    )

    const statusMessage = ref('')
    const errorMessage = ref('')

    const clearMessages = () => {
        statusMessage.value = ''
        errorMessage.value = ''
    }

    // Экспорт
    const exportGroupId = ref('')
    const isExporting = ref(false)

    const downloadExport = async (type, format = 'csv') => {
        if (isExporting.value) return
        clearMessages()
        isExporting.value = true
        try {
            const isStudents = type === 'students'
            const normalizedFormat =
                String(format || 'csv').toLowerCase() === 'xlsx' ? 'xlsx' : 'csv'
            const formatLabel = normalizedFormat === 'xlsx' ? 'XLSX' : 'CSV'
            const params = { format: normalizedFormat }
            if (isStudents && exportGroupId.value) params.group_id = exportGroupId.value
            const response = await downloadBulkData(type, {
                params,
                responseType: 'blob',
                suppressErrorModal: true
            })
            const blob = response.data instanceof Blob ? response.data : new Blob([response.data])
            const disposition =
                response.headers?.['content-disposition'] ||
                response.headers?.['Content-Disposition'] ||
                ''
            const filename = parseFilenameFromContentDisposition(
                disposition,
                defaultExportFilename(type, normalizedFormat)
            )
            triggerBlobDownload(blob, filename)
            statusMessage.value = isStudents
                ? `Файл учеников (${formatLabel}) сформирован и скачан.`
                : `Файл групп (${formatLabel}) сформирован и скачан.`
            useToastStore().addToast({ message: statusMessage.value })
        } catch (error) {
            const formatLabel = String(format || 'csv').toLowerCase() === 'xlsx' ? 'XLSX' : 'CSV'
            errorMessage.value = getApiErrorMessage(
                error,
                `Не удалось скачать ${formatLabel}-файл.`
            )
        } finally {
            isExporting.value = false
        }
    }

    // Импорт
    const importType = ref('students')
    const importGroupId = ref('')
    const importFile = ref(null)
    const fileInputKey = ref(0)
    const isPreviewing = ref(false)
    const isImporting = ref(false)
    const previewResult = ref(null)
    const importResult = ref(null)
    const importError = ref('')

    const onFileChange = (event) => {
        const file = event?.target?.files?.[0] || null
        importFile.value = file
        previewResult.value = null
        importResult.value = null
        importError.value = ''
    }

    const resetImportFile = () => {
        importFile.value = null
        previewResult.value = null
        importResult.value = null
        importError.value = ''
        fileInputKey.value += 1
    }

    const buildImportFormData = (dryRun) => {
        const formData = new FormData()
        formData.append('file', importFile.value, importFile.value?.name || 'import.csv')
        formData.append('dry_run', dryRun ? '1' : '0')
        if (importType.value === 'students' && importGroupId.value) {
            formData.append('group_id', importGroupId.value)
        }
        return formData
    }

    const submitImport = async (dryRun) => {
        if (!importFile.value) {
            importError.value = 'Выберите CSV или XLSX-файл для импорта.'
            return
        }
        const busy = dryRun ? isPreviewing : isImporting
        if (busy.value) return
        clearMessages()
        importError.value = ''
        if (dryRun) {
            isPreviewing.value = true
            previewResult.value = null
        } else {
            isImporting.value = true
            importResult.value = null
        }
        try {
            const response = await importBulkData(importType.value, buildImportFormData(dryRun), {
                suppressErrorModal: true
            })
            const normalized = normalizeImportResult(response.data)
            if (dryRun) {
                previewResult.value = normalized
            } else {
                importResult.value = normalized
                const { created, updated } = normalized.summary
                if (created > 0 || updated > 0) {
                    useToastStore().addToast({ message: `Импорт завершён. Добавлено: ${created || 0}, обновлено: ${updated || 0}` })
                }
                if (importType.value === 'students' && normalized.credentials.length > 0) {
                    credentials.value = normalized.credentials
                    credentialsMessage.value = `Импортировано учеников с новыми временными паролями: ${normalized.credentials.length}. Пароли не сохраняются в системе — скопируйте, распечатайте или сохраните QR-коды сейчас.`
                }
                if (importType.value === 'groups') {
                    await groupsStore.loadGroups(true).catch(() => {})
                }
            }
        } catch (error) {
            importError.value = getApiErrorMessage(
                error,
                dryRun
                    ? 'Не удалось выполнить предварительную проверку.'
                    : 'Не удалось импортировать данные.'
            )
        } finally {
            if (dryRun) isPreviewing.value = false
            else isImporting.value = false
        }
    }

    const previewColumns = computed(() => {
        const rows = previewResult.value?.rows || []
        const first = rows.find((row) => row && typeof row === 'object')
        if (!first) return []
        return Object.keys(first)
            .filter((key) => !key.startsWith('_'))
            .slice(0, 8)
    })

    const previewSort = ref({ key: '', direction: 'asc' })
    const credentialSort = ref({ key: '', direction: 'asc' })
    const toggleSortState = (state, key) => {
        if (state.value.key === key) {
            state.value = { key, direction: state.value.direction === 'asc' ? 'desc' : 'asc' }
            return
        }
        state.value = { key, direction: 'asc' }
    }

    const togglePreviewSort = (key) => toggleSortState(previewSort, key)
    const toggleCredentialSort = (key) => toggleSortState(credentialSort, key)

    const sortedPreviewRows = computed(() =>
        sortBulkRows(
            previewResult.value?.rows || [],
            previewSort.value,
            (row, key) => row?.[key] ?? ''
        )
    )

    const sortedCredentials = computed(() =>
        sortBulkRows(credentials.value || [], credentialSort.value, (row, key) => {
            if (key === 'fullName') return row?.fullName || ''
            if (key === 'email') return row?.email || ''
            if (key === 'group') return row?.group || ''
            if (key === 'tempPassword') return row?.tempPassword || ''
            return ''
        })
    )

    const previewTableColumns = computed(() =>
        previewColumns.value.map((column) => {
            const active = previewSort.value.key === column
            return {
                key: column,
                label: column,
                sortable: true,
                headerClass: { 'is-active': active },
                ariaSort: active
                    ? previewSort.value.direction === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : 'none',
                format: (row) => row?.[column] ?? '—'
            }
        })
    )

    const credentialTableColumns = computed(() => {
        const columns = [
            { key: 'index', label: '№', sortable: false },
            { key: 'fullName', label: 'ФИО', sortable: true },
            { key: 'email', label: 'Логин / Email', sortable: true },
            { key: 'group', label: 'Группа', sortable: true },
            { key: 'tempPassword', label: 'Временный пароль', sortable: true },
            {
                key: 'qr',
                label: 'QR для входа',
                sortable: false,
                headerClass: 'bulk-no-print',
                class: 'bulk-no-print'
            }
        ]
        return columns.map((column) => {
            const active = credentialSort.value.key === column.key
            return {
                ...column,
                headerClass: [
                    column.headerClass,
                    {
                        'is-sortable': column.sortable,
                        'is-active': active
                    }
                ],
                ariaSort: column.sortable
                    ? active
                        ? credentialSort.value.direction === 'asc'
                            ? 'ascending'
                            : 'descending'
                        : 'none'
                    : undefined,
                format:
                    column.sortable && column.key !== 'tempPassword'
                        ? (row) => row?.[column.key] || '—'
                        : undefined
            }
        })
    })

    const credentialRowKey = (row, index) => row.id || `${row.email}-${index}`

    // Сброс паролей
    const passwordMode = ref('group')
    const passwordGroupId = ref('')
    const studentGroupFilter = ref('')
    const students = ref([])
    const studentsLoading = ref(false)
    const studentsError = ref(false)
    const selectedStudentIds = ref([])
    const isResettingPasswords = ref(false)
    const credentials = ref([])
    const credentialsMessage = ref('')
    const {
        feedback: copyStatus,
        copy: copyCredentials,
        clear: clearCopyStatus
    } = useCopyToClipboard({ duration: 0 })

    const extractStudents = (response) => {
        const data = unwrapApiData(response, [])
        if (Array.isArray(data)) return data
        if (Array.isArray(data?.students)) return data.students
        if (Array.isArray(data?.data)) return data.data
        return []
    }

    const loadStudents = async () => {
        studentsLoading.value = true
        studentsError.value = false
        try {
            const response = await fetchUsers({
                params: { limit: 10000 },
                suppressErrorModal: true
            })
            students.value = extractStudents(response)
        } catch {
            studentsError.value = true
            students.value = []
        } finally {
            studentsLoading.value = false
        }
    }

    const getStudentGroupId = (student) =>
        student?.current_membership?.group_id ?? student?.group_id ?? student?.group?.id ?? null

    const filteredStudents = computed(() => {
        if (!studentGroupFilter.value) return students.value
        return students.value.filter(
            (student) => String(getStudentGroupId(student)) === String(studentGroupFilter.value)
        )
    })

    const getStudentName = (student) =>
        `${student?.first_name || ''} ${student?.last_name || ''}`.trim() ||
        student?.full_name ||
        student?.email ||
        `Ученик ${student?.id}`

    const isStudentSelected = (studentId) => selectedStudentIds.value.includes(Number(studentId))

    const toggleStudent = (studentId, checked) => {
        const id = Number(studentId)
        if (!Number.isFinite(id)) return
        if (checked) {
            if (!selectedStudentIds.value.includes(id)) {
                selectedStudentIds.value = [...selectedStudentIds.value, id]
            }
        } else {
            selectedStudentIds.value = selectedStudentIds.value.filter((item) => item !== id)
        }
    }

    const allFilteredSelected = computed(
        () =>
            filteredStudents.value.length > 0 &&
            filteredStudents.value.every((student) =>
                selectedStudentIds.value.includes(Number(student.id ?? student.user_id))
            )
    )

    const toggleAllFiltered = (checked) => {
        if (!checked) {
            selectedStudentIds.value = []
            return
        }
        selectedStudentIds.value = filteredStudents.value
            .map((student) => Number(student.id ?? student.user_id))
            .filter((id) => Number.isFinite(id))
    }

    const resetPasswords = async () => {
        if (isResettingPasswords.value) return
        clearMessages()
        clearCopyStatus()

        if (passwordMode.value === 'group' && !passwordGroupId.value) {
            errorMessage.value = 'Выберите группу для сброса паролей.'
            return
        }
        if (passwordMode.value === 'students' && selectedStudentIds.value.length === 0) {
            errorMessage.value = 'Выберите хотя бы одного ученика.'
            return
        }

        const targetLabel =
            passwordMode.value === 'group'
                ? `учеников группы «${groupOptions.value.find((item) => item.value === String(passwordGroupId.value))?.label || passwordGroupId.value}»`
                : `выбранных учеников (${selectedStudentIds.value.length})`

        await confirmAction({
            title: 'Сбросить пароли?',
            message: `Будут сгенерированы новые временные пароли для ${targetLabel}. Текущие сессии этих учеников будут завершены.`,
            variant: 'danger',
            confirmText: 'Сбросить пароли',
            action: async () => {
                isResettingPasswords.value = true
                try {
                    const payload =
                        passwordMode.value === 'group'
                            ? { group_id: Number(passwordGroupId.value) }
                            : { student_ids: selectedStudentIds.value.map(Number) }
                    const response = await bulkResetPasswords(payload, {
                        suppressErrorModal: true
                    })
                    const list = normalizeCredentials(response.data)
                    credentials.value = list
                    if (list.length > 0) {
                        credentialsMessage.value = `Сгенерировано новых паролей: ${list.length}. Пароли не сохраняются в системе — скопируйте или распечатайте их сейчас.`
                        selectedStudentIds.value = []
                        useToastStore().addToast({ message: `Новых паролей: ${list.length}` })
                        return true
                    }
                    errorMessage.value =
                        'Пароли сброшены, но сервер не вернул список учётных данных.'
                    return false
                } catch (error) {
                    errorMessage.value = getApiErrorMessage(error, 'Не удалось сбросить пароли.')
                    return false
                } finally {
                    isResettingPasswords.value = false
                }
            }
        })
    }

    const copyAllCredentials = async () => {
        if (credentials.value.length === 0) return
        const text = formatCredentialsForCopy(credentials.value)
        await copyCredentials(
            text,
            'Все логины и пароли скопированы в буфер обмена.',
            'Не удалось скопировать автоматически. Выделите таблицу и скопируйте вручную.'
        )
    }

    const clearCredentials = () => {
        credentials.value = []
        credentialsMessage.value = ''
        clearCopyStatus()
    }

    const printCredentials = () => {
        if (typeof window !== 'undefined') window.print()
    }

    const loadQrComponent = async () => {
        const loader = Object.values(qrModules)[0]
        if (!loader) return
        try {
            const module = await loader()
            qrComponent.value = module?.default || null
        } catch {
            qrComponent.value = null
        }
    }

    onMounted(async () => {
        void loadQrComponent()
        await Promise.allSettled([groupsStore.loadGroups(), loadStudents()])
    })

    onBeforeUnmount(() => {
        credentials.value = []
    })

    return {
        qrComponent,
        activeTab,
        tabs,
        groupOptions,
        groupOptionsRequired,
        statusMessage,
        errorMessage,
        exportGroupId,
        isExporting,
        downloadExport,
        importType,
        importGroupId,
        importFile,
        fileInputKey,
        isPreviewing,
        isImporting,
        previewResult,
        importResult,
        importError,
        onFileChange,
        resetImportFile,
        submitImport,
        previewColumns,
        previewSort,
        credentialSort,
        togglePreviewSort,
        toggleCredentialSort,
        sortedPreviewRows,
        sortedCredentials,
        previewTableColumns,
        credentialTableColumns,
        credentialRowKey,
        passwordMode,
        passwordGroupId,
        studentGroupFilter,
        students, studentsLoading, studentsError, loadStudents,
        selectedStudentIds,
        isResettingPasswords,
        credentials,
        credentialsMessage,
        copyStatus,
        filteredStudents,
        getStudentName,
        isStudentSelected,
        toggleStudent,
        allFilteredSelected,
        toggleAllFiltered,
        resetPasswords,
        copyAllCredentials,
        clearCredentials,
        printCredentials
    }
}
