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
const isStepCompleted = ref(Boolean(initialData.value?.id))

const setSelected = () => {
    selectedDay.value = null
    isStepCompleted.value = false
}

const selectDay = (day) => {
    if (selectedDay.value === day) {
        selectedDay.value = null
    } else {
        selectedDay.value = day
    }
}

const completeStep = () => {
    if (selectedDay.value && groupTime.value) {
        isStepCompleted.value = true
    }
}

const isSelectedDay = (day) => {
    return selectedDay.value === day
}

const selectStudent = (student) => {
    const index = selectedStudents.value.findIndex((s) => s.id === student.id)
    if (index !== -1) {
        selectedStudents.value.splice(index, 1)
    } else {
        selectedStudents.value.push(student)
    }
}

const isSelectedStudent = (student) => {
    return selectedStudents.value.some((s) => s.id === student.id)
}

const students = computed(() => studentDirectoryStore.students)

const snapshotForm = () => ({
    day: selectedDay.value || '',
    time: groupTime.value || '12:00',
    students: selectedStudents.value.map((s) => s.id).sort((a, b) => a - b),
    stepCompleted: isStepCompleted.value
})

const { isDirty, resetDirty } = useDirtySnapshot(snapshotForm, {
    customIsDirty: (current, initial) => {
        if (!editingGroupId.value) {
            return !!selectedDay.value || selectedStudents.value.length > 0 || isStepCompleted.value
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

const submitGroup = async () => {
    if (!rosterReady.value || isSubmitting.value) return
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

    const initialData = props.group || modalStore.currentModalData?.group || modalStore.params?.group
    if (initialData) {
        const grp = initialData
        editingGroupId.value = grp.id
        groupTime.value = grp.time || '12:00'
        selectedDay.value = grp.day || null
        isStepCompleted.value = true

        if (studentDirectoryStore.students && studentDirectoryStore.students.length > 0) {
            selectedStudents.value = studentDirectoryStore.students.filter(
                (s) => Number(s.current_membership?.group_id ?? s.group_id) === Number(grp.id)
            )
        }
        resetDirty()
    }
    rosterReady.value = true
}

onMounted(loadRoster)
</script>

<template>
    <form @submit.prevent="submitGroup" class="f fdc g24 form__container form">
        <div class="f fdc g12 falis w-100 mobile__vertical__gap">
            <div class="f faic fjcsb w-100 g12 mobile__wrap"
                :class="{ d__none__important: !selectedDay || !groupTime }">
                <div class="f g12 faic fjcc w-100">
                    <span>Название группы </span>
                    <AppButton type="button" variant="primary" class="f-s-16 del f-g-1" @click="setSelected()">
                        {{ selectedDay + ' ' + groupTime }}
                        <AppIcon name="close-small" color="var(--white)" />
                    </AppButton>
                </div>
                <div class="f g12 faic fjcc w-100">
                    <span>Количество учеников </span>
                    <p class="btn btn__blue f-s-16 f-g-1">{{ selectedStudents.length }}</p>
                </div>
            </div>
            <div class="f fdc g12 falis w-100" :class="{ d__none__important: isStepCompleted }">
                <span>День</span>
                <div class="f g12 falis w-100 fw">
                    <AppButton v-for="day in localizedDaysOfWeek" :key="day" type="button" variant="primary" class="day f-g-1"
                        @click="selectDay(day)" :class="{
                            selected: isSelectedDay(day)
                        }">
                        {{ day }}
                    </AppButton>
                </div>
            </div>
            <div class="f fdc g12 falis w-100" :class="{ d__none__important: isStepCompleted }">
                <span>Время</span>
                <div class="f g12 falis w-100 fw select__hour">
                    <AppTimePicker v-model="groupTime" />
                </div>
                <AppButton v-if="selectedDay" type="button" variant="primary" class="w-100 h-44" @click="completeStep">
                    Готово
                </AppButton>
            </div>
        </div>
        <span class="w-100 f fjcs" :class="{ d__none__important: !isStepCompleted }">Ученики</span>
        <div v-if="rosterReady && isStepCompleted" class="scroll users__grid height">
            <button class="f faic g6 fjcsb users__grid__item pointer w-100 h-55" v-for="(student, index) in students"
                :key="student.id" type="button" :aria-pressed="isSelectedStudent(student)"
                @click="selectStudent(student)" :class="{ selected: isSelectedStudent(student) }">
                <span class="f faic g6">
                    <span>{{ index + 1 }}.</span>
                    <span>{{ student.first_name }} {{ student.last_name }}</span>
                </span>
            </button>
        </div>
        <AppButton v-if="!rosterReady && !rosterLoading" type="button" variant="secondary" @click="loadRoster">
            Загрузить список учеников
        </AppButton>
        <AppFormActions
            :loading="isSubmitting"
            :disabled="!rosterReady || !isStepCompleted"
            :submit-text="editingGroupId ? 'Сохранить' : 'Добавить'"
        />
    </form>
</template>
<style scoped>
.btn:hover svg {
    opacity: 1;
}

.btn.del:hover {
    color: var(--red);
    background-color: var(--red);
}

.btn svg {
    position: absolute;
    opacity: 0;
    transition: opacity var(--app-transition-speed);
}

.scroll.height {
    height: auto;
    flex: 1 1 auto;
    min-height: 0;
}

.scroll {
    height: 0;
    border-radius: var(--border-radius-24);
}
.group-selected-count {
    min-height: var(--control-height-medium);
    padding-inline: var(--padding-24);
    border-radius: var(--control-radius);
    background-color: var(--interactive-color);
    color: var(--text-on-accent);
}
</style>
