<script setup>
import { nextTick, ref } from 'vue'
import AttendanceStudentLine from './AttendanceStudentLine.vue'
import { scrollDropdownIntoView } from '@/shared/ui/navigation/lib/dropdownScroll.js'

const props = defineProps({
    filteredStudents: {
        type: Array,
        required: true
    },
    attendanceValues: {
        type: Array,
        required: true
    },
    selectionMode: Boolean,
    selectedStudentIds: {
        type: Array,
        default: () => []
    },
    canGenerateLoginLink: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits([
    'open-view-student',
    'open-edit-student',
    'generate-login-link',
    'attendance-change',
    'delete-attendance',
    'update:item',
    'toggle-student-selection'
])

const openStudentId = ref(null)
const mobileCont = ref(null)

const isStudentSelected = (student) => {
    return props.selectedStudentIds.map(String).includes(String(student.id))
}

const toggleDropdownStudent = async (studentId, event) => {
    openStudentId.value = openStudentId.value === studentId ? null : studentId
    if (!openStudentId.value) return

    const dropdownElement = event?.target?.closest('.mobile__group__dropdown')
    if (!dropdownElement) return

    await nextTick()
    scrollDropdownIntoView(dropdownElement, mobileCont.value, dropdownElement.offsetHeight)
}

const handleAttendanceChange = (index, isPresent) => {
    emit('attendance-change', { index, isPresent })
}

const updateItemValue = (index, field, value) => {
    emit('update:item', { index, field, value })
}

defineExpose({
    mobileCont
})
</script>

<template>
    <div class="attendance__mobile f fdc w-100 scrollbar--hidden" ref="mobileCont">
        <AttendanceStudentLine
            v-for="(student, index) in filteredStudents"
            :key="student.id"
            mode="mobile"
            :student="student"
            :index="index"
            :attendance-value="attendanceValues[index]"
            :selection-mode="selectionMode"
            :is-selected="isStudentSelected(student)"
            :is-open="openStudentId === student.id"
            :can-generate-login-link="canGenerateLoginLink"
            @toggle-dropdown="toggleDropdownStudent"
            @toggle-student-selection="(val) => emit('toggle-student-selection', val)"
            @open-view-student="(val) => emit('open-view-student', val)"
            @open-edit-student="(val) => emit('open-edit-student', val)"
            @generate-login-link="(val) => emit('generate-login-link', val)"
            @attendance-change="
                (payload) => handleAttendanceChange(payload.index, payload.isPresent)
            "
            @delete-attendance="(payload) => emit('delete-attendance', payload)"
            @update-item="(payload) => updateItemValue(payload.index, payload.field, payload.value)"
        />
    </div>
</template>
