<script setup>
import { ref } from 'vue'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useAttendanceRecords } from '@/features/staff/composables/useAttendanceRecords.js'
import AttendanceStudentLine from './AttendanceStudentLine.vue'

const props = defineProps({
    filteredStudents: {
        type: Array,
        required: true
    },
    attendanceValues: {
        type: Array,
        required: true
    },
    selectedStudentIds: {
        type: Array,
        default: () => []
    }
})

const emit = defineEmits([
    'open-view-student',
    'open-edit-student',
    'attendance-change',
    'update:item',
    'toggle-student-selection'
])

const attendanceStore = useAttendanceStore()

const openStudentId = ref(null)
const mobileCont = ref(null)
const DROPDOWN_HEIGHT = 655

const { safeGetRecord, isRecordBroken, hasAnyRecordBroken, options } = useAttendanceRecords(
    () => props.attendanceValues
)

const isStudentSelected = (student) => {
    return props.selectedStudentIds.map(String).includes(String(student.id))
}

const toggleDropdownStudent = (studentId, event) => {
    openStudentId.value = openStudentId.value === studentId ? null : studentId

    if (event?.currentTarget) {
        const dropdownElement = event.currentTarget.closest('.mobile__group__dropdown')
        if (dropdownElement) {
            scrollToTop(dropdownElement)
        }
    }
}

const scrollToTop = (dropdownElement) => {
    const container = mobileCont.value
    if (!dropdownElement || !container) return

    setTimeout(() => {
        const dropdownRect = dropdownElement.getBoundingClientRect()
        const containerRect = container.getBoundingClientRect()

        const newScrollTop = container.scrollTop + (dropdownRect.top - containerRect.top) - 6

        container.scrollTo({
            top: newScrollTop,
            behavior: 'smooth'
        })

        const dropdownBottomPosition = newScrollTop + DROPDOWN_HEIGHT
        if (dropdownBottomPosition > container.scrollHeight) {
            container.scrollTo({
                top: container.scrollHeight - containerRect.height,
                behavior: 'smooth'
            })
        }
    }, 50)
}

const handleAttendanceChange = (index, isPresent) => {
    emit('attendance-change', { index, isPresent })
}

const handleTimeBlur = (index) => {
    const att = props.attendanceValues[index]
    if (att && att.selected_trainer && att.user_id) {
        attendanceStore.fetchRecords(att.selected_trainer, att.user_id)
    }
}

const updateItemValue = (index, field, value) => {
    emit('update:item', { index, field, value })
}

defineExpose({
    mobileCont
})
</script>

<template>
    <div class="attendance__modile f fdc g6 w-100 scroll" ref="mobileCont">
        <AttendanceStudentLine v-for="(student, index) in filteredStudents" :key="student.id" mode="mobile"
            :student="student" :index="index" :attendance-value="attendanceValues[index]"
            :is-selected="isStudentSelected(student)" :options="options" :is-record-broken="isRecordBroken"
            :safe-get-record="safeGetRecord" :has-any-record-broken="hasAnyRecordBroken(index)"
            :is-open="openStudentId === student.id" @toggle-dropdown="toggleDropdownStudent"
            @toggle-student-selection="(val) => emit('toggle-student-selection', val)"
            @open-view-student="(val) => emit('open-view-student', val)"
            @open-edit-student="(val) => emit('open-edit-student', val)" @attendance-change="
                (payload) => handleAttendanceChange(payload.index, payload.isPresent)
            " @update-item="(payload) => updateItemValue(payload.index, payload.field, payload.value)"
            @handle-time-blur="handleTimeBlur" />
    </div>
</template>
