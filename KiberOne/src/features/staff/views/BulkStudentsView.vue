<script setup>
import { useBulkStudents } from '../composables/useBulkStudents.js'
import { buildCredentialQrValue } from '@/features/staff/lib/bulkHelpers.js'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppSelect from '@/shared/ui/forms/choices/AppSelect.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppLoading from '@/shared/ui/feedback/status/AppLoading.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppFileInput from '@/shared/ui/forms/files/AppFileInput.vue'

const {
    qrComponent, activeTab, tabs, groupOptions, groupOptionsRequired, statusMessage,
    errorMessage, exportGroupId, isExporting, downloadExport, importType, importGroupId,
    importFile, fileInputKey, isPreviewing, isImporting, previewResult, importResult,
    importError, onFileChange, resetImportFile, submitImport, previewColumns, previewSort,
    credentialSort, togglePreviewSort, toggleCredentialSort, sortedPreviewRows,
    sortedCredentials, previewTableColumns, credentialTableColumns, credentialRowKey,
    passwordMode, passwordGroupId, studentGroupFilter, studentsLoading, selectedStudentIds,
    isResettingPasswords, credentials, credentialsMessage, copyStatus, filteredStudents,
    getStudentName, isStudentSelected, toggleStudent, allFilteredSelected, toggleAllFiltered,
    resetPasswords, copyAllCredentials, clearCredentials, printCredentials
} = useBulkStudents()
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
                        Загрузите CSV или XLSX-файл и проверьте его перед импортом. Проверка покажет
                        ошибки по строкам и предстоящие изменения.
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
                            <AppFileInput
                                id="bulk-import-file"
                                :key="fileInputKey"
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
                                Проверить файл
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

                        <AppDataTable
                            v-if="previewResult.rows.length > 0 && previewColumns.length > 0"
                            class="bulk-table-wrap bulk-table"
                            :columns="previewTableColumns"
                            :rows="sortedPreviewRows"
                            row-key="_index"
                            @header-click="(column) => togglePreviewSort(column.key)"
                        >
                            <template #header="{ column }">
                                <span>{{ column.label }}</span>
                                <span
                                    class="app-data-table__sort-mark app-data-table__sort-mark--hint"
                                    aria-hidden="true"
                                >
                                    {{
                                        previewSort.key === column.key
                                            ? previewSort.direction === 'asc'
                                                ? '▲'
                                                : '▼'
                                            : '↕'
                                    }}
                                </span>
                            </template>
                        </AppDataTable>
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

                <AppDataTable
                    class="bulk-table-wrap bulk-table bulk-credentials-table"
                    :columns="credentialTableColumns"
                    :rows="sortedCredentials"
                    :row-key="credentialRowKey"
                    @header-click="(column) => toggleCredentialSort(column.key)"
                >
                    <template #header="{ column }">
                        <span>{{ column.label }}</span>
                        <span
                            v-if="column.sortable"
                            class="app-data-table__sort-mark app-data-table__sort-mark--hint"
                            aria-hidden="true"
                        >
                            {{
                                credentialSort.key === column.key
                                    ? credentialSort.direction === 'asc'
                                        ? '▲'
                                        : '▼'
                                    : '↕'
                            }}
                        </span>
                    </template>
                    <template #cell-index="{ index }">{{ index + 1 }}</template>
                    <template #cell-tempPassword="{ row }">
                        <code class="bulk-password">{{ row.tempPassword }}</code>
                    </template>
                    <template #cell-qr="{ row }">
                        <div v-if="qrComponent" class="bulk-qr">
                            <component
                                :is="qrComponent"
                                :value="buildCredentialQrValue(row)"
                                :label="'QR-код для входа: ' + (row.email || 'ученик')"
                            />
                        </div>
                        <span v-else class="bulk-muted">Логин и пароль в таблице</span>
                    </template>
                </AppDataTable>
            </section>
        </div>
    </div>
</template>

<style scoped src="./BulkStudentsView-scoped.css"></style>
