<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import { getApiErrorMessage, unwrapApiData } from '@/shared/lib/http/apiHelpers.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import {
    buildCredentialQrValue,
    defaultExportFilename,
    formatCredentialsForCopy,
    normalizeCredentials,
    normalizeImportResult,
    parseFilenameFromContentDisposition,
    triggerBlobDownload
} from '@/features/staff/lib/bulkHelpers.js'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppLoading from '@/shared/ui/feedback/status/AppLoading.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'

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
        const normalizedFormat = String(format || 'csv').toLowerCase() === 'xlsx' ? 'xlsx' : 'csv'
        const formatLabel = normalizedFormat === 'xlsx' ? 'XLSX' : 'CSV'
        const url = isStudents ? apiConfig.bulkStudentsExport : apiConfig.bulkGroupsExport
        const params = { format: normalizedFormat }
        if (isStudents && exportGroupId.value) params.group_id = exportGroupId.value
        const response = await api.get(url, {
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
    } catch (error) {
        const formatLabel = String(format || 'csv').toLowerCase() === 'xlsx' ? 'XLSX' : 'CSV'
        errorMessage.value = getApiErrorMessage(error, `Не удалось скачать ${formatLabel}-файл.`)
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

const importEndpoint = computed(() =>
    importType.value === 'students' ? apiConfig.bulkStudentsImport : apiConfig.bulkGroupsImport
)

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
        const response = await api.post(importEndpoint.value, buildImportFormData(dryRun), {
            suppressErrorModal: true
        })
        const normalized = normalizeImportResult(response.data)
        if (dryRun) {
            previewResult.value = normalized
        } else {
            importResult.value = normalized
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
const sortCollator = new Intl.Collator('ru-RU', { numeric: true, sensitivity: 'base' })

const sortRows = (rows, sort, getValue) => {
    const list = [...(rows || [])]
    if (!sort?.key) return list
    const direction = sort.direction === 'desc' ? -1 : 1
    return list.sort((a, b) => {
        const left = getValue(a, sort.key)
        const right = getValue(b, sort.key)
        if (typeof left === 'number' && typeof right === 'number') {
            return (left - right) * direction
        }
        return sortCollator.compare(String(left ?? ''), String(right ?? '')) * direction
    })
}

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
    sortRows(previewResult.value?.rows || [], previewSort.value, (row, key) => row?.[key] ?? '')
)

const sortedCredentials = computed(() =>
    sortRows(credentials.value || [], credentialSort.value, (row, key) => {
        if (key === 'fullName') return row?.fullName || ''
        if (key === 'email') return row?.email || ''
        if (key === 'group') return row?.group || ''
        if (key === 'tempPassword') return row?.tempPassword || ''
        return ''
    })
)

// Сброс паролей
const passwordMode = ref('group')
const passwordGroupId = ref('')
const studentGroupFilter = ref('')
const students = ref([])
const studentsLoading = ref(false)
const selectedStudentIds = ref([])
const isResettingPasswords = ref(false)
const credentials = ref([])
const credentialsMessage = ref('')
const copyStatus = ref('')

const extractStudents = (response) => {
    const data = unwrapApiData(response, [])
    if (Array.isArray(data)) return data
    if (Array.isArray(data?.students)) return data.students
    if (Array.isArray(data?.data)) return data.data
    return []
}

const loadStudents = async () => {
    studentsLoading.value = true
    try {
        const response = await api.get(apiConfig.users, {
            params: { limit: 10000 },
            suppressErrorModal: true
        })
        students.value = extractStudents(response)
    } catch {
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
    copyStatus.value = ''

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
                const response = await api.post(apiConfig.bulkResetPasswords, payload, {
                    suppressErrorModal: true
                })
                const list = normalizeCredentials(response.data)
                credentials.value = list
                if (list.length > 0) {
                    credentialsMessage.value = `Сгенерировано новых паролей: ${list.length}. Пароли не сохраняются в системе — скопируйте или распечатайте их сейчас.`
                    selectedStudentIds.value = []
                    return true
                }
                errorMessage.value = 'Пароли сброшены, но сервер не вернул список учётных данных.'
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
    try {
        if (navigator?.clipboard?.writeText) {
            await navigator.clipboard.writeText(text)
        }
        copyStatus.value = 'Все логины и пароли скопированы в буфер обмена.'
    } catch {
        copyStatus.value =
            'Не удалось скопировать автоматически. Выделите таблицу и скопируйте вручную.'
    }
}

const clearCredentials = () => {
    credentials.value = []
    credentialsMessage.value = ''
    copyStatus.value = ''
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
</script>

<template>
    <div class="bulk-page f fdc g24 h-100">
        <div class="scrollbar h-100 f fdc g24 bulk-scroll">
            <div class="bulk-toolbar f fdc g12 bulk-no-print">
                <AppTabs v-model="activeTab" :items="tabs" aria-label="Разделы массовых операций" />
                <div v-if="statusMessage" class="bulk-alert bulk-alert--success" role="status">
                    {{ statusMessage }}
                </div>
                <div v-if="errorMessage" class="bulk-alert bulk-alert--error" role="alert">
                    {{ errorMessage }}
                </div>
            </div>

            <template v-if="activeTab === 'export'">
                <section
                    class="bulk-card f fdc g12 bulk-no-print"
                    aria-labelledby="bulk-export-title"
                >
                    <h3 id="bulk-export-title" class="bulk-card-title">
                        Экспорт данных в CSV или XLSX
                    </h3>
                    <p class="bulk-text">
                        Выгрузите список учеников или групп в формате CSV или XLSX. Для учеников
                        можно выбрать конкретную группу или выгрузить всех.
                    </p>
                    <div class="bulk-export-grid">
                        <AppSelect
                            id="bulk-export-group"
                            v-model="exportGroupId"
                            name="export_group_id"
                            label="Группа для экспорта учеников"
                            :options="groupOptions"
                            :searchable="true"
                            :disabled="isExporting"
                        />
                        <div class="f faic g12 fw-w bulk-export-actions">
                            <AppButton
                                variant="primary"
                                class="h-44 px-24"
                                :loading="isExporting"
                                :disabled="isExporting"
                                @click="downloadExport('students', 'csv')"
                            >
                                Экспорт учеников (CSV)
                            </AppButton>
                            <AppButton
                                variant="secondary"
                                class="h-44 px-24"
                                :loading="isExporting"
                                :disabled="isExporting"
                                @click="downloadExport('students', 'xlsx')"
                            >
                                Экспорт учеников (XLSX)
                            </AppButton>
                            <AppButton
                                variant="secondary"
                                class="h-44 px-24"
                                :loading="isExporting"
                                :disabled="isExporting"
                                @click="downloadExport('groups', 'csv')"
                            >
                                Экспорт групп (CSV)
                            </AppButton>
                            <AppButton
                                variant="secondary"
                                class="h-44 px-24"
                                :loading="isExporting"
                                :disabled="isExporting"
                                @click="downloadExport('groups', 'xlsx')"
                            >
                                Экспорт групп (XLSX)
                            </AppButton>
                        </div>
                    </div>
                </section>
            </template>

            <template v-else-if="activeTab === 'import'">
                <section
                    class="bulk-card f fdc g12 bulk-no-print"
                    aria-labelledby="bulk-import-title"
                >
                    <h3 id="bulk-import-title" class="bulk-card-title">Импорт CSV или XLSX</h3>
                    <p class="bulk-text">
                        Загрузите CSV или XLSX-файл, проверьте предварительный просмотр (dry run) и
                        затем выполните импорт. Ошибки по строкам будут показаны после проверки.
                    </p>

                    <div class="bulk-import-controls f fdc g12">
                        <div
                            class="bulk-radio-row f faic g12 fw-w"
                            role="group"
                            aria-label="Тип импортируемых данных"
                        >
                            <AppButton
                                :variant="importType === 'students' ? 'primary' : 'outline'"
                                class="h-40 px-12 f-s-13"
                                @click="
                                    () => {
                                        resetImportFile()
                                        importType = 'students'
                                    }
                                "
                            >
                                Ученики
                            </AppButton>
                            <AppButton
                                :variant="importType === 'groups' ? 'primary' : 'outline'"
                                class="h-40 px-12 f-s-13"
                                @click="
                                    () => {
                                        resetImportFile()
                                        importType = 'groups'
                                    }
                                "
                            >
                                Группы
                            </AppButton>
                        </div>

                        <AppSelect
                            v-if="importType === 'students'"
                            id="bulk-import-group"
                            v-model="importGroupId"
                            name="import_group_id"
                            label="Группа для зачисления учеников (необязательно)"
                            :options="groupOptions"
                            :searchable="true"
                            :disabled="isImporting || isPreviewing"
                        />

                        <div class="bulk-file-field f fdc g6">
                            <label for="bulk-import-file" class="bulk-file-label"
                                >CSV или XLSX-файл</label
                            >
                            <input
                                id="bulk-import-file"
                                :key="fileInputKey"
                                type="file"
                                name="import_file"
                                accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                class="bulk-file-input"
                                aria-label="Выберите CSV или XLSX-файл для импорта"
                                @change="onFileChange"
                            />
                            <span v-if="importFile" class="bulk-text">
                                Выбран файл: {{ importFile.name }}
                            </span>
                        </div>

                        <div class="f faic g12 fw-w bulk-actions-row">
                            <AppButton
                                variant="secondary"
                                class="h-44 px-24"
                                :loading="isPreviewing"
                                :disabled="!importFile || isPreviewing || isImporting"
                                @click="submitImport(true)"
                            >
                                Проверить (dry run)
                            </AppButton>
                            <AppButton
                                variant="primary"
                                class="h-44 px-24"
                                :loading="isImporting"
                                :disabled="!importFile || isPreviewing || isImporting"
                                @click="submitImport(false)"
                            >
                                Импортировать
                            </AppButton>
                            <AppButton
                                variant="outline"
                                class="h-44 px-24"
                                :disabled="isPreviewing || isImporting"
                                @click="resetImportFile"
                            >
                                Очистить
                            </AppButton>
                        </div>
                    </div>

                    <div v-if="importError" class="bulk-alert bulk-alert--error" role="alert">
                        {{ importError }}
                    </div>

                    <div
                        v-if="previewResult"
                        class="bulk-result f fdc g12"
                        role="region"
                        aria-labelledby="bulk-preview-title"
                    >
                        <h4 id="bulk-preview-title" class="bulk-subtitle">
                            Предварительный просмотр
                        </h4>
                        <div v-if="previewResult.message" class="bulk-text">
                            {{ previewResult.message }}
                        </div>
                        <div class="bulk-counts f faic g12 fw-w">
                            <AppBadge>Всего: {{ previewResult.summary.total }}</AppBadge>
                            <AppBadge v-if="previewResult.summary.valid !== null" variant="success">
                                Корректных: {{ previewResult.summary.valid }}
                            </AppBadge>
                            <AppBadge
                                v-if="previewResult.summary.invalid || previewResult.summary.failed"
                                variant="danger"
                            >
                                С ошибками:
                                {{ previewResult.summary.invalid ?? previewResult.summary.failed }}
                            </AppBadge>
                            <AppBadge v-if="previewResult.summary.created !== null">
                                Будет создано: {{ previewResult.summary.created }}
                            </AppBadge>
                            <AppBadge v-if="previewResult.summary.updated !== null">
                                Будет обновлено: {{ previewResult.summary.updated }}
                            </AppBadge>
                        </div>

                        <div
                            v-if="previewResult.rows.length > 0 && previewColumns.length > 0"
                            class="bulk-table-wrap"
                        >
                            <table class="bulk-table">
                                <thead>
                                    <tr>
                                        <th
                                            v-for="column in previewColumns"
                                            :key="column"
                                            scope="col"
                                            class="is-sortable"
                                            :class="{ 'is-active': previewSort.key === column }"
                                            @click="togglePreviewSort(column)"
                                        >
                                            <span>{{ column }}</span>
                                            <span class="bulk-sort-mark" aria-hidden="true">
                                                {{
                                                    previewSort.key === column
                                                        ? previewSort.direction === 'asc'
                                                            ? '▲'
                                                            : '▼'
                                                        : '↕'
                                                }}
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in sortedPreviewRows" :key="row._index">
                                        <td
                                            v-for="column in previewColumns"
                                            :key="`${row._index}-${column}`"
                                        >
                                            {{ row[column] ?? '—' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p
                            v-else-if="
                                previewResult.rows.length === 0 && previewResult.errors.length === 0
                            "
                            class="bulk-muted"
                        >
                            Строк для предпросмотра нет.
                        </p>

                        <ul
                            v-if="previewResult.errors.length > 0"
                            class="bulk-errors f fdc g6"
                            aria-label="Ошибки предварительной проверки"
                        >
                            <li
                                v-for="(item, index) in previewResult.errors"
                                :key="`preview-error-${index}`"
                            >
                                {{ item }}
                            </li>
                        </ul>
                    </div>

                    <div
                        v-if="importResult"
                        class="bulk-result f fdc g12"
                        role="status"
                        aria-labelledby="bulk-import-result-title"
                    >
                        <h4 id="bulk-import-result-title" class="bulk-subtitle">
                            Результат импорта
                        </h4>
                        <div v-if="importResult.message" class="bulk-text">
                            {{ importResult.message }}
                        </div>
                        <div class="bulk-counts f faic g12 fw-w">
                            <AppBadge>Всего: {{ importResult.summary.total }}</AppBadge>
                            <AppBadge
                                v-if="importResult.summary.created !== null"
                                variant="success"
                            >
                                Создано: {{ importResult.summary.created }}
                            </AppBadge>
                            <AppBadge v-if="importResult.summary.updated !== null">
                                Обновлено: {{ importResult.summary.updated }}
                            </AppBadge>
                            <AppBadge v-if="importResult.summary.skipped !== null">
                                Пропущено: {{ importResult.summary.skipped }}
                            </AppBadge>
                            <AppBadge v-if="importResult.summary.failed" variant="danger">
                                Ошибок: {{ importResult.summary.failed }}
                            </AppBadge>
                            <AppBadge v-if="importResult.summary.invalid" variant="danger">
                                Некорректных: {{ importResult.summary.invalid }}
                            </AppBadge>
                        </div>
                        <ul
                            v-if="importResult.errors.length > 0"
                            class="bulk-errors f fdc g6"
                            aria-label="Ошибки импорта"
                        >
                            <li
                                v-for="(item, index) in importResult.errors"
                                :key="`import-error-${index}`"
                            >
                                {{ item }}
                            </li>
                        </ul>
                    </div>
                </section>
            </template>

            <template v-else>
                <section
                    class="bulk-card f fdc g12 bulk-no-print"
                    aria-labelledby="bulk-passwords-title"
                >
                    <h3 id="bulk-passwords-title" class="bulk-card-title">
                        Массовый сброс паролей
                    </h3>
                    <p class="bulk-text">
                        Сгенерируйте новые временные пароли для группы или выбранных учеников.
                        Пароли показываются один раз и не сохраняются в браузере.
                    </p>

                    <div
                        class="bulk-radio-row f faic g12 fw-w"
                        role="group"
                        aria-label="Способ выбора учеников"
                    >
                        <AppButton
                            :variant="passwordMode === 'group' ? 'primary' : 'outline'"
                            class="h-40 px-12 f-s-13"
                            @click="passwordMode = 'group'"
                        >
                            По группе
                        </AppButton>
                        <AppButton
                            :variant="passwordMode === 'students' ? 'primary' : 'outline'"
                            class="h-40 px-12 f-s-13"
                            @click="passwordMode = 'students'"
                        >
                            Выбрать учеников
                        </AppButton>
                    </div>

                    <template v-if="passwordMode === 'group'">
                        <AppSelect
                            id="bulk-password-group"
                            v-model="passwordGroupId"
                            name="group_id"
                            label="Группа"
                            placeholder="Выберите группу"
                            :options="groupOptionsRequired"
                            :searchable="true"
                            :disabled="isResettingPasswords"
                        />
                    </template>

                    <template v-else>
                        <AppSelect
                            id="bulk-password-student-filter"
                            v-model="studentGroupFilter"
                            name="student_group_filter"
                            label="Фильтр по группе"
                            :options="groupOptions"
                            :searchable="true"
                            :disabled="studentsLoading"
                        />

                        <div class="bulk-students-box f fdc g6">
                            <div class="f faic fjcsb g12 fw-w">
                                <div class="f faic g6">
                                    <AppCheckbox
                                        id="bulk-select-all-students"
                                        name="select_all_students"
                                        :model-value="allFilteredSelected"
                                        :disabled="filteredStudents.length === 0 || studentsLoading"
                                        aria-label="Выбрать всех учеников"
                                        @update:model-value="toggleAllFiltered"
                                    />
                                    <span class="bulk-text">Выбрать всех в списке</span>
                                </div>
                                <span class="bulk-text"
                                    >Выбрано: {{ selectedStudentIds.length }}</span
                                >
                            </div>

                            <AppLoading v-if="studentsLoading" text="Загрузка учеников..." />
                            <p v-else-if="filteredStudents.length === 0" class="bulk-muted">
                                Ученики не найдены.
                            </p>
                            <ul v-else class="bulk-students-list scrollbar f fdc g6">
                                <li
                                    v-for="student in filteredStudents"
                                    :key="student.id ?? student.user_id"
                                    class="bulk-student-row f faic fjcsb g12"
                                >
                                    <div class="f faic g12 min-w-0">
                                        <AppCheckbox
                                            :id="`bulk-student-${student.id ?? student.user_id}`"
                                            :name="`bulk_student_${student.id ?? student.user_id}`"
                                            :model-value="
                                                isStudentSelected(student.id ?? student.user_id)
                                            "
                                            :aria-label="`Выбрать ученика ${getStudentName(student)}`"
                                            :disabled="isResettingPasswords"
                                            @update:model-value="
                                                (checked) =>
                                                    toggleStudent(
                                                        student.id ?? student.user_id,
                                                        checked
                                                    )
                                            "
                                        />
                                        <div class="f fdc min-w-0">
                                            <strong class="bulk-student-name">{{
                                                getStudentName(student)
                                            }}</strong>
                                            <span class="bulk-text">{{
                                                student.email || 'Эл. почта не указана'
                                            }}</span>
                                        </div>
                                    </div>
                                </li>
                            </ul>
                        </div>
                    </template>

                    <div class="f faic g12 fw-w bulk-actions-row">
                        <AppButton
                            variant="danger"
                            class="h-44 px-24"
                            :loading="isResettingPasswords"
                            :disabled="isResettingPasswords"
                            @click="resetPasswords"
                        >
                            Сбросить пароли
                        </AppButton>
                    </div>
                </section>
            </template>

            <section
                v-if="credentials.length > 0"
                class="bulk-card bulk-credentials-card f fdc g12"
                aria-labelledby="bulk-credentials-title"
            >
                <div class="f faic fjcsb g12 fw-w">
                    <div class="f fdc g6">
                        <h3 id="bulk-credentials-title" class="bulk-card-title">
                            Новые учётные данные
                        </h3>
                        <p class="bulk-text">{{ credentialsMessage }}</p>
                    </div>
                    <div class="f faic g12 fw-w bulk-no-print bulk-actions-row">
                        <AppButton
                            variant="secondary"
                            class="h-40 px-12 f-s-13"
                            @click="copyAllCredentials"
                        >
                            Копировать все
                        </AppButton>
                        <AppButton
                            variant="primary"
                            class="h-40 px-12 f-s-13"
                            @click="printCredentials"
                        >
                            Печать
                        </AppButton>
                        <AppButton
                            variant="outline"
                            class="h-40 px-12 f-s-13"
                            @click="clearCredentials"
                        >
                            Очистить
                        </AppButton>
                    </div>
                </div>

                <div
                    v-if="copyStatus"
                    class="bulk-alert bulk-no-print"
                    role="status"
                    aria-live="polite"
                >
                    {{ copyStatus }}
                </div>

                <div class="bulk-table-wrap">
                    <table class="bulk-table bulk-credentials-table">
                        <thead>
                            <tr>
                                <th scope="col">№</th>
                                <th
                                    v-for="column in [
                                        { key: 'fullName', label: 'ФИО' },
                                        { key: 'email', label: 'Логин / Email' },
                                        { key: 'group', label: 'Группа' },
                                        { key: 'tempPassword', label: 'Временный пароль' }
                                    ]"
                                    :key="column.key"
                                    scope="col"
                                    class="is-sortable"
                                    :class="{ 'is-active': credentialSort.key === column.key }"
                                    @click="toggleCredentialSort(column.key)"
                                >
                                    <span>{{ column.label }}</span>
                                    <span class="bulk-sort-mark" aria-hidden="true">
                                        {{
                                            credentialSort.key === column.key
                                                ? credentialSort.direction === 'asc'
                                                    ? '▲'
                                                    : '▼'
                                                : '↕'
                                        }}
                                    </span>
                                </th>
                                <th scope="col" class="bulk-no-print">QR для входа</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(credential, index) in sortedCredentials"
                                :key="credential.id || `${credential.email}-${index}`"
                            >
                                <td>{{ index + 1 }}</td>
                                <td>{{ credential.fullName || '—' }}</td>
                                <td>{{ credential.email || '—' }}</td>
                                <td>{{ credential.group || '—' }}</td>
                                <td>
                                    <code class="bulk-password">{{ credential.tempPassword }}</code>
                                </td>
                                <td class="bulk-no-print">
                                    <div v-if="qrComponent" class="bulk-qr">
                                        <component
                                            :is="qrComponent"
                                            :value="buildCredentialQrValue(credential)"
                                            :label="`QR-код для входа: ${credential.email || 'ученик'}`"
                                        />
                                    </div>
                                    <span v-else class="bulk-muted">Логин и пароль в таблице</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.bulk-page {
    color: var(--blue__white);
    min-height: 0;
}

.bulk-scroll {
    padding-bottom: 84px;
}

.bulk-toolbar,
.bulk-card {
    padding: 16px;
    border-radius: var(--border-radius-30);
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.bulk-card-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: var(--blue__white);
}

.bulk-subtitle {
    margin: 0;
    font-size: 13px;
    font-weight: 700;
    color: var(--blue__white);
}

.bulk-text,
.bulk-muted {
    margin: 0;
    font-size: 12px;
    color: var(--blue__white-mutted-7);
    line-height: 1.4;
}

.bulk-alert {
    padding: 10px 14px;
    border-radius: var(--border-radius-12);
    background: var(--surface-raised);
    color: var(--blue__white);
    font-size: 12px;
}

.bulk-alert--success {
    background: var(--surface-selected);
    color: var(--status-success-text);
}

.bulk-alert--error {
    background: var(--surface-selected);
    color: var(--status-danger-text);
}

.bulk-export-grid {
    display: grid;
    grid-template-columns: minmax(220px, 320px) 1fr;
    gap: 10px;
    align-items: end;
}

.bulk-export-grid > * {
    min-width: 0;
}

.bulk-export-actions {
    align-self: center;
}

.bulk-file-field {
    padding: 10px;
    border-radius: var(--border-radius-12);
    background: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.bulk-file-label {
    font-size: 12px;
    font-weight: 700;
    color: var(--blue__white);
}

.bulk-file-input {
    color: var(--blue__white);
    font-size: 12px;
}

.bulk-result {
    padding: 10px;
    border-radius: var(--border-radius-12);
    background: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.bulk-counts {
    font-size: 11px;
}

.bulk-errors {
    margin: 0;
    padding: 10px;
    list-style: none;
    border-radius: var(--border-radius-12);
    background: var(--surface-primary);
    color: var(--status-danger-text);
    font-size: 11.5px;
    max-height: 220px;
    overflow-y: auto;
}

.bulk-table-wrap {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.bulk-table {
    width: 100%;
    min-width: 520px;
    border-collapse: collapse;
    color: var(--blue__white);
    font-size: 12px;
}

.bulk-table th,
.bulk-table td {
    padding: 8px 10px;
    text-align: left;
    vertical-align: middle;
}

.bulk-table th {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: var(--blue__white-mutted-6);
    box-shadow: inset 0 -1px 0 var(--divider-color);
    white-space: nowrap;
}

.bulk-table th.is-sortable {
    cursor: pointer;
    user-select: none;
    transition: color var(--app-transition-speed) var(--motion-ease-standard);
}

.bulk-table th.is-sortable:hover,
.bulk-table th.is-active {
    color: var(--blue__white);
}

.bulk-sort-mark {
    display: inline-block;
    margin-left: 4px;
    font-size: 8px;
    line-height: 1;
    opacity: 0.45;
}

.bulk-table th.is-active .bulk-sort-mark {
    opacity: 1;
}

.bulk-table td {
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.bulk-table tbody tr:last-child td {
    box-shadow: none;
}

.bulk-students-box {
    padding: 10px;
    border-radius: var(--border-radius-12);
    background: var(--surface-raised);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.bulk-students-list {
    margin: 0;
    padding: 0;
    list-style: none;
    max-height: 300px;
}

.bulk-student-row {
    padding: 8px 10px;
    border-radius: 12px;
    background: var(--surface-primary);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
}

.bulk-student-name {
    font-size: 12px;
    color: var(--blue__white);
    overflow-wrap: anywhere;
}

.bulk-password {
    font-family: monospace;
    font-size: 12px;
    color: var(--blue__white);
    background: var(--surface-control);
    padding: 4px 8px;
    border-radius: 8px;
}

.bulk-qr {
    max-width: 140px;
}

@media (max-width: 900px) {
    .bulk-export-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 640px) {
    .bulk-page {
        gap: 12px;
    }

    .bulk-scroll {
        gap: 12px;
        padding-bottom: 84px;
    }

    .bulk-toolbar,
    .bulk-card {
        padding: 12px;
        border-radius: 24px;
    }

    .bulk-card {
        gap: 8px;
    }

    .bulk-card-title {
        font-size: 13.5px;
    }

    .bulk-subtitle {
        font-size: 12px;
    }

    .bulk-text,
    .bulk-muted {
        font-size: 11px;
    }

    .bulk-toolbar :deep(.app-tabs__item) {
        min-height: 34px;
        padding: 0 10px;
        font-size: 10px;
        white-space: normal;
        text-align: center;
    }

    .bulk-card :deep(.app-select-label),
    .bulk-card :deep(.app-input-label) {
        font-size: 10px;
    }

    .bulk-card :deep(.app-select-trigger) {
        min-height: 40px;
        height: 40px;
        padding: 0 10px;
        font-size: 12px;
    }

    .bulk-card :deep(.app-select-placeholder) {
        font-size: 12px;
    }

    .bulk-export-actions {
        width: 100%;
        gap: 6px;
    }

    .bulk-export-actions .btn {
        flex: 1 1 100%;
        width: 100%;
        height: 38px !important;
        min-height: 38px;
        padding: 0 10px;
        font-size: 10.5px;
        white-space: normal;
        line-height: 1.15;
    }

    .bulk-radio-row {
        width: 100%;
        gap: 6px;
    }

    .bulk-radio-row .btn {
        flex: 1 1 120px;
        height: 36px !important;
        min-height: 36px;
        padding: 0 8px;
        font-size: 10.5px;
    }

    .bulk-actions-row {
        width: 100%;
        gap: 6px;
    }

    .bulk-actions-row .btn {
        flex: 1 1 140px;
        height: 38px !important;
        min-height: 38px;
        padding: 0 10px;
        font-size: 10.5px;
        white-space: normal;
        line-height: 1.15;
    }

    .bulk-file-field,
    .bulk-result,
    .bulk-students-box {
        padding: 8px;
    }

    .bulk-file-input {
        font-size: 11px;
        max-width: 100%;
    }

    .bulk-file-input::file-selector-button {
        margin-right: 8px;
        padding: 6px 10px;
        border: none;
        border-radius: 999px;
        background-color: var(--interactive-color);
        color: var(--white);
        font-family: var(--kiberone-font-family);
        font-size: 9.5px;
        font-weight: 700;
        text-transform: uppercase;
        cursor: pointer;
    }

    .bulk-students-list {
        max-height: 260px;
    }

    .bulk-table-wrap {
        margin: 0 -4px;
    }

    .bulk-table {
        min-width: 480px;
        font-size: 11px;
    }

    .bulk-table th,
    .bulk-table td {
        padding: 6px 8px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .bulk-page * {
        transition: none !important;
        animation: none !important;
    }
}

@media print {
    .bulk-no-print {
        display: none !important;
    }

    .bulk-scroll {
        overflow: visible !important;
        padding: 0 !important;
    }

    .bulk-card,
    .bulk-credentials-card {
        box-shadow: none !important;
        padding: 0 !important;
        background: var(--white) !important;
    }

    .bulk-table-wrap {
        overflow: visible !important;
    }

    .bulk-credentials-table {
        min-width: 0 !important;
        font-size: var(--font-size-12) !important;
    }
}
</style>
