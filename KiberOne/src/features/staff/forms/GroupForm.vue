<script setup>
import { ref, computed, onMounted } from 'vue'
import { useModalStore } from '@/app/stores/interface/modalStore.js'
import { useErrorModalStore } from '@/app/stores/interface/errorModalStore.js'
import { useGroupsStore } from '@/features/staff/stores/groupsStore.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useSuccessModalStore } from '@/app/stores/interface/successModalStore.js'
import AppTimePicker from '@/shared/ui/forms/fields/AppTimePicker.vue'
import { useFormSafety } from '@/shared/lib/composables/useFormSafety.js'
import { useDirtySnapshot } from '@/shared/lib/composables/useDirtySnapshot.js'
import { useAsyncAction } from '@/shared/lib/composables/useAsyncAction.js'
import { getApiErrorMessage } from '@/shared/lib/http/apiHelpers.js'

const props = defineProps({
    group: {
        type: Object,
        default: null
    }
})

const successModalStore = useSuccessModalStore()
const errorModalStore = useErrorModalStore()
const modalStore = useModalStore()
const groupsStore = useGroupsStore()
const studentDirectoryStore = useStudentDirectoryStore()

const initialData = computed(
    () => props.group || modalStore.currentModalData?.group || modalStore.params?.group
)

const groupTime = ref(initialData.value?.time || '12:00')
const editingGroupId = ref(initialData.value?.id || null)

const localizedDaysOfWeek = computed(() => ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'])

const selectedDay = ref(initialData.value?.day || null)
const selectedStudents = ref([])
const rosterReady = ref(false)
const rosterLoading = ref(false)
const studentQuery = ref('')

const selectDay = (day) => {
    selectedDay.value = day
}

const selectStudent = (student) => {
    const index = selectedStudents.value.findIndex((s) => s.id === student.id)
    if (index !== -1) {
        selectedStudents.value.splice(index, 1)
    } else {
        selectedStudents.value.push(student)
    }
}

const clearStudents = () => {
    selectedStudents.value = []
}

const isSelectedStudent = (student) => {
    return selectedStudents.value.some((s) => s.id === student.id)
}

const students = computed(() => studentDirectoryStore.students)

const normalizeQuery = (value) =>
    String(value || '')
        .toLowerCase()
        .replace(/ё/g, 'е')
        .trim()

const filteredStudents = computed(() => {
    const query = normalizeQuery(studentQuery.value)
    if (!query) return students.value
    return students.value.filter((student) => {
        const fullName = normalizeQuery(`${student.first_name || ''} ${student.last_name || ''}`)
        const email = normalizeQuery(student.email || '')
        return fullName.includes(query) || email.includes(query)
    })
})

const snapshotForm = () => ({
    day: selectedDay.value || '',
    time: groupTime.value || '12:00',
    students: selectedStudents.value.map((s) => s.id).sort((a, b) => a - b)
})

const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm, {
    customIsDirty: (current, initial) => {
        if (!editingGroupId.value) {
            return !!selectedDay.value || selectedStudents.value.length > 0
        }
        return JSON.stringify(current) !== initial
    }
})
useFormSafety(isDirty)

const { isLoading: isSubmitting, execute: executeSubmitGroup } = useAsyncAction(
    async () => {
        const payload = {
            name: `${selectedDay.value} ${groupTime.value}`,
            day: selectedDay.value,
            time: groupTime.value,
            student_ids: selectedStudents.value.map((s) => s.id)
        }

        let result
        if (editingGroupId.value) {
            result = await groupsStore.updateGroup(editingGroupId.value, payload)
        } else {
            result = await groupsStore.addGroup(payload)
        }

        if (result && result.success) {
            resetDirty()
            modalStore.resetBeforeClose()
            modalStore.closeModal()
            successModalStore.opensuccessModal(
                'Успех',
                editingGroupId.value
                    ? `Группа ${payload.name} успешно обновлена!`
                    : `Группа ${payload.name} успешно создана!`
            )
        } else {
            errorModalStore.openErrorModal(
                result?.message ||
                    (editingGroupId.value
                        ? 'Ошибка при обновлении группы.'
                        : 'Ошибка при создании группы.')
            )
        }
    },
    {
        onError: () => {
            errorModalStore.openErrorModal('Ошибка сети или сервера.')
        }
    }
)

const canSubmit = computed(
    () => rosterReady.value && Boolean(selectedDay.value) && Boolean(groupTime.value)
)

const submitGroup = async () => {
    if (!canSubmit.value || isSubmitting.value) return
    if (!selectedDay.value || !groupTime.value) {
        errorModalStore.openErrorModal('Пожалуйста, выберите день и время.')
        return
    }
    await executeSubmitGroup()
}

const loadRoster = async () => {
    if (rosterLoading.value) return
    rosterLoading.value = true
    try {
        await studentDirectoryStore.loadStudents(true)
    } catch (error) {
        errorModalStore.openErrorModal(
            getApiErrorMessage(error, 'Не удалось загрузить группы и учеников.')
        )
        return
    } finally {
        rosterLoading.value = false
    }

    const initialGroup =
        props.group || modalStore.currentModalData?.group || modalStore.params?.group
    if (initialGroup) {
        editingGroupId.value = initialGroup.id
        groupTime.value = initialGroup.time || '12:00'
        selectedDay.value = initialGroup.day || null

        if (studentDirectoryStore.students && studentDirectoryStore.students.length > 0) {
            selectedStudents.value = studentDirectoryStore.students.filter(
                (s) =>
                    Number(s.current_membership?.group_id ?? s.group_id) === Number(initialGroup.id)
            )
        }
        resetDirty()
    }
    rosterReady.value = true
}

onMounted(loadRoster)
</script>

<template>
    <form @submit.prevent="submitGroup" class="f fdc g12 w-100 form__container form group-form">
        <div class="f fdc g6 falis w-100">
            <span class="app-select-label">День</span>
            <div class="group-day-grid">
                <AppButton
                    v-for="day in localizedDaysOfWeek"
                    :key="day"
                    type="button"
                    class="group-day-btn f faic fjcc"
                    :class="{ selected: selectedDay === day }"
                    @click="selectDay(day)"
                >
                    {{ day }}
                </AppButton>
            </div>
        </div>

        <div class="f fdc g6 falis w-100">
            <span class="app-select-label">Время</span>
            <AppTimePicker v-model="groupTime" />
        </div>

        <div class="f faic fjcsb g12 w-100 group-students-head">
            <span class="group-students-title">Ученики ({{ selectedStudents.length }})</span>
            <AppButton
                v-if="selectedStudents.length > 0"
                class="group-clear-btn f faic fjcc"
                aria-label="Сбросить выбранных учеников"
                hint-u="Сбросить выбранных учеников"
                @click="clearStudents"
            >
                <AppIcon name="reset-icon" size="18" color="var(--white)" />
            </AppButton>
        </div>

        <AppSearchBar
            v-model="studentQuery"
            id="group-form-student-search"
            placeholder="Поиск ученика..."
            aria-label="Поиск ученика"
        />

        <div v-if="rosterReady" class="scrollbar users__grid group-students-grid">
            <button
                v-for="(student, index) in filteredStudents"
                :key="student.id"
                class="f faic g6 fjcsb users__grid__item group-student-item pointer w-100"
                type="button"
                :aria-pressed="isSelectedStudent(student)"
                @click="selectStudent(student)"
                :class="{ selected: isSelectedStudent(student) }"
            >
                <span class="group-student-name f faic g6">
                    <span>{{ index + 1 }}.</span>
                    <span>{{ student.first_name }} {{ student.last_name }}</span>
                </span>
                <AppIcon
                    v-if="isSelectedStudent(student)"
                    name="check"
                    size="18"
                    color="var(--white)"
                />
            </button>
            <div v-if="filteredStudents.length === 0" class="group-students-empty">
                Ученики не найдены
            </div>
        </div>

        <AppButton
            v-if="!rosterReady && !rosterLoading"
            type="button"
            variant="secondary"
            class="w-100 h-44"
            @click="loadRoster"
        >
            Загрузить список учеников
        </AppButton>

        <div class="f g12 w-100 app-form-actions group-form-actions sticky__bottom">
            <AppButton
                type="submit"
                variant="primary"
                class="group-form-submit f faic fjcc"
                :loading="isSubmitting"
                :disabled="!canSubmit"
                :aria-label="editingGroupId ? 'Сохранить' : 'Добавить'"
                :hint-u="editingGroupId ? 'Сохранить' : 'Добавить'"
            >
                <AppIcon v-if="!isSubmitting" name="check" size="24" color="var(--white)" />
            </AppButton>
        </div>
    </form>
</template>

<style scoped>
.group-day-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    justify-items: center;
    gap: var(--gap-6);
}

.group-day-btn {
    width: 38px;
    height: 38px;
    min-width: 38px;
    padding: 0 !important;
    border-radius: var(--border-radius-50) !important;
    font-size: 12px;
    font-weight: 600;
    background-color: var(--surface-control);
    color: var(--interactive-color) !important;
    box-shadow: inset 0 0 0 1px var(--border-control);
}

.group-day-btn.selected {
    background-color: var(--interactive-color);
    color: var(--white) !important;
    box-shadow: none;
}

.group-students-head {
    margin-top: 2px;
}

.group-students-title {
    color: var(--text-primary);
    font-size: 15px;
    font-weight: 600;
}

.group-clear-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px !important;
    height: 36px !important;
    min-width: 36px !important;
    padding: 0 !important;
    border-radius: var(--border-radius-50) !important;
    background-color: var(--red) !important;
    color: var(--white) !important;
}

.group-students-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--gap-6);
    align-items: start;
    align-content: start;
    height: auto;
    flex: 1 1 auto;
    min-height: 120px;
    max-height: 44dvh;
    overflow-y: auto;
    padding-right: 2px;
    border-radius: 0;
}

.group-student-item {
    height: 40px;
    min-height: 40px;
    padding: var(--padding-6) var(--padding-10) !important;
    border-radius: var(--border-radius-12) !important;
    background-color: var(--surface-primary);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--blue__white-mutted-2);
    font-size: 13px;
    text-align: left;
}

.group-student-item.selected {
    background-color: var(--interactive-color);
    color: var(--white);
    box-shadow: none;
}

.group-student-item.selected::after {
    display: none !important;
}

.group-student-name {
    min-width: 0;
    overflow: hidden;
}

.group-student-name > span:last-child {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.group-students-empty {
    grid-column: 1 / -1;
    color: var(--text-secondary);
    font-size: 13px;
    text-align: center;
    padding: 12px;
}

.group-form-actions {
    justify-content: flex-end;
    align-items: center;
}

.group-form-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 48px !important;
    height: 48px !important;
    min-width: 48px !important;
    padding: 0 !important;
    border-radius: var(--border-radius-50) !important;
    background-color: var(--interactive-color) !important;
    color: var(--white) !important;
}

@media all and (max-width: 768px) {
    .group-day-grid {
        gap: 4px;
    }

    .group-day-btn {
        width: 34px;
        height: 34px;
        min-width: 34px;
        font-size: 11px;
        font-weight: 600;
    }

    .group-students-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        max-height: 38dvh;
        gap: 4px;
    }

    .group-student-item {
        height: 36px;
        min-height: 36px;
        padding: var(--padding-4) var(--padding-6) !important;
        font-size: 12px;
    }

    .group-students-title {
        font-size: 14px;
    }
}

@media all and (max-width: 420px) {
    .group-students-grid {
        grid-template-columns: 1fr;
    }
}
</style>
