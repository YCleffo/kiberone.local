import {
    formatSchoolDateTimeForPicker,
    formatSchoolDateTimeForRequest
} from '@/shared/lib/dateHelpers.js'
import { ATTENDANCE_STATUS } from '@/shared/lib/attendanceStatus.js'
import { confirmAction } from '@/shared/lib/composables/useConfirm.js'
import { useAttendanceKeyboardNav } from '@/features/staff/views/attendance/useAttendanceKeyboardNav.js'

export function useAttendanceRecords({
    errorModalStore,
    toastStore,
    attendanceStore,
    groupModulesStore,
    lessonsStore,
    currentLesson,
    isAttendanceLoading,
    recordsError,
    attendanceVersion,
    selectedDate,
    attendanceValues,
    currentFocus,
    selectedGroupId,
    selectedModule,
    stickyLeft,
    stickyTop,
    stickyRight,
    stickyBottom,
    isDirty,
    markAttendanceDirty,
    selectedGroup,
    filteredStudents,
    formatDateForRequest,
    createAttendanceRow
}) {
    const handleModuleChange = async (groupModule) => {
        if (!groupModule) return
        selectedModule.value = groupModule
        await handleDateSelection({ preferSelectedModule: true })
    }

    const resolveTargetModule = (groupModules, selected, preferSelectedModule) => {
        const matched = selected
            ? groupModules.find((m) => Number(m.id) === Number(selected.id))
            : null
        if (
            matched &&
            (preferSelectedModule || matched.status === 'active' || matched.status === 'planned')
        ) {
            return matched
        }
        if (!preferSelectedModule) {
            const activeOrPlanned =
                groupModules.find((m) => m.status === 'active') ||
                groupModules.find((m) => m.status === 'planned')
            if (activeOrPlanned) return activeOrPlanned
        }
        return matched || groupModules[0] || null
    }

    const handleDateSelection = async ({ preferSelectedModule = false } = {}) => {
        if (!selectedGroupId.value || !selectedDate.value) {
            return
        }

        const formattedDate = formatDateForRequest(selectedDate.value)
        const loadId = ++attendanceVersion.load
        isAttendanceLoading.value = true
        recordsError.value = false

        try {
            const groupModules = await groupModulesStore.loadGroupModules(selectedGroupId.value)
            if (loadId !== attendanceVersion.load) return

            const modulesError = groupModulesStore.loadErrors?.[selectedGroupId.value]
            if (modulesError) throw modulesError
            if (!groupModules || groupModules.length === 0) {
                attendanceValues.value = []
                isDirty.value = false
                isAttendanceLoading.value = false
                return
            }

            const allLessons = await lessonsStore.loadGroupLessons(selectedGroupId.value)
            if (loadId !== attendanceVersion.load) return
            const lessonsError = lessonsStore.groupLoadErrors?.[selectedGroupId.value]
            if (lessonsError) throw lessonsError

            const selectedGm = selectedModule.value
                ? groupModules.find((m) => Number(m.id) === Number(selectedModule.value.id))
                : null
            const lessonsOnDate = allLessons.filter(
                (lesson) =>
                    lesson.starts_at &&
                    formatSchoolDateTimeForPicker(lesson.starts_at).slice(0, 10) === formattedDate
            )

            let targetLesson = null
            let targetModule = selectedGm

            if (selectedGm) {
                targetLesson =
                    lessonsOnDate.find(
                        (lesson) => Number(lesson.group_module_id) === Number(selectedGm.id)
                    ) || null
            }

            if (!targetLesson && !preferSelectedModule) {
                const fallbackLesson = lessonsOnDate[0] || null
                if (fallbackLesson) {
                    targetLesson = fallbackLesson
                    targetModule =
                        groupModules.find(
                            (m) => Number(m.id) === Number(fallbackLesson.group_module_id)
                        ) || selectedGm
                }
            }

            if (!targetLesson) {
                targetModule = resolveTargetModule(
                    groupModules,
                    selectedModule.value,
                    preferSelectedModule
                )
                if (!targetModule) {
                    attendanceValues.value = []
                    isDirty.value = false
                    isAttendanceLoading.value = false
                    return
                }

                const groupTime = selectedGroup.value?.time || '18:00'
                const startsAt = `${formattedDate} ${groupTime.length === 5 ? groupTime + ':00' : groupTime}`
                const createRes = await lessonsStore.createLesson(targetModule.id, {
                    starts_at: formatSchoolDateTimeForRequest(startsAt)
                })
                if (loadId !== attendanceVersion.load) return
                targetLesson = createRes?.data?.id
                    ? createRes.data
                    : lessonsStore
                          .getLessons(targetModule.id)
                          .find(
                              (l) =>
                                  l.starts_at &&
                                  formatSchoolDateTimeForPicker(l.starts_at).slice(0, 10) ===
                                      formattedDate
                          ) || null
            }

            if (!targetLesson) {
                throw new Error('Не удалось определить урок')
            }

            selectedModule.value = targetModule || selectedModule.value
            currentLesson.value = targetLesson
            lessonsStore.setCurrentLesson(targetLesson)

            const loadedAttendance = await attendanceStore.loadLessonAttendance(targetLesson.id)
            if (loadId !== attendanceVersion.load) return

            const students = filteredStudents.value
            const recordsByStudent = new Map()
            loadedAttendance.forEach((entry) => {
                const key = entry.student_id
                if (!recordsByStudent.has(key)) {
                    recordsByStudent.set(key, [])
                }
                recordsByStudent.get(key).push(entry)
            })

            attendanceValues.value = students.map((student) => {
                const dayRecords = recordsByStudent.get(student.id) || []
                const record = dayRecords[0]
                if (!student.id) {
                    return null
                }
                return createAttendanceRow(
                    student,
                    record || { lesson_id: targetLesson.id, date: formattedDate }
                )
            })
            isDirty.value = false
        } catch {
            if (loadId !== attendanceVersion.load) return

            attendanceValues.value = []
            isDirty.value = false
            recordsError.value = true
        } finally {
            if (loadId === attendanceVersion.load) {
                isAttendanceLoading.value = false
            }
        }
    }

    const { setFocus, handleKeyNavigation } = useAttendanceKeyboardNav({
        currentFocus,
        filteredStudents,
        stickyLeft,
        stickyTop,
        stickyRight,
        stickyBottom
    })

    const getCurrentTime = () => {
        return new Date().toLocaleTimeString('ru-RU', {
            hour: '2-digit',
            minute: '2-digit'
        })
    }

    const handleAttendanceChange = (index, isPresent) => {
        if (!attendanceValues.value[index]) return

        markAttendanceDirty()
        attendanceValues.value[index].status = isPresent
            ? ATTENDANCE_STATUS.PRESENT
            : ATTENDANCE_STATUS.ABSENT
        if (isPresent) {
            attendanceValues.value[index].present = 1
            attendanceValues.value[index].absent = 0
        } else {
            attendanceValues.value[index].present = 0
            attendanceValues.value[index].absent = 1
        }
        attendanceValues.value[index].isChecked = isPresent
    }

    const handleUpdateItem = ({ index, field, value }) => {
        if (!attendanceValues.value[index]) return
        markAttendanceDirty()
        attendanceValues.value[index][field] = value
    }

    const submitAttendance = async () => {
        if (!selectedGroupId.value || !selectedDate.value) {
            errorModalStore.openErrorModal('Выберите группу и дату перед сохранением!')
            return
        }

        const formattedAttendance = attendanceValues.value
            .filter((att) => att && (att.student_id || att.user_id))
            .map((attendance) => ({
                student_id: attendance.student_id || attendance.user_id,
                status:
                    attendance.status ||
                    (attendance.present === 1
                        ? ATTENDANCE_STATUS.PRESENT
                        : attendance.absent === 1
                          ? ATTENDANCE_STATUS.ABSENT
                          : ATTENDANCE_STATUS.PRESENT),
                cyberon: Number(attendance.cyberon) || 0,
                penalty: Number(attendance.penalty) || 0,
                additional_cyberon: Number(attendance.additional_cyberon) || 0,
                penalty_count: Number(attendance.penalty_count) || 0,
                restorative: Number(attendance.restorative) ? 1 : 0
            }))

        try {
            if (!currentLesson.value?.id) {
                errorModalStore.openErrorModal('Урок не выбран!')
                return
            }

            const savedVersion = attendanceVersion.edit
            const savedLessonId = currentLesson.value.id
            const savedModuleId = currentLesson.value.group_module_id
            const result = await attendanceStore.saveLessonAttendance(
                savedLessonId,
                formattedAttendance
            )
            if (result && result.success !== false) {
                if (
                    savedVersion === attendanceVersion.edit &&
                    currentLesson.value?.id === savedLessonId
                ) {
                    isDirty.value = false
                }
                await Promise.all([
                    groupModulesStore.loadGroupModules(selectedGroupId.value, true),
                    lessonsStore.loadGroupLessons(selectedGroupId.value, true),
                    savedModuleId
                        ? lessonsStore.loadLessons(savedModuleId, true)
                        : Promise.resolve([])
                ])
                const refreshedLesson = lessonsStore
                    .getGroupLessons(selectedGroupId.value)
                    .find((lesson) => Number(lesson.id) === Number(savedLessonId))
                if (refreshedLesson) {
                    currentLesson.value = refreshedLesson
                    lessonsStore.setCurrentLesson(refreshedLesson)
                }
                if (selectedModule.value) {
                    const refreshedModule = groupModulesStore
                        .getModulesByGroup(selectedGroupId.value)
                        .find((module) => Number(module.id) === Number(selectedModule.value.id))
                    if (refreshedModule) {
                        selectedModule.value = refreshedModule
                    }
                }
                toastStore.addToast({ message: 'Посещаемость сохранена' })
            } else if (result) {
                errorModalStore.openErrorModal(
                    result.message || 'Ошибка при сохранении посещаемости.'
                )
            }
        } catch {
            errorModalStore.openErrorModal('Ошибка сохранения посещаемости.')
        }
    }

    const confirmSubmitAttendance = async () => {
        const rowsCount = attendanceValues.value.filter((att) => att && att.user_id).length
        if (rowsCount === 0) {
            errorModalStore.openErrorModal('Нет строк посещаемости для сохранения.')
            return
        }

        await confirmAction({
            title: 'Сохранить посещаемость?',
            variant: 'primary',
            confirmText: 'Сохранить',
            message: `Точно сохранить посещаемость? Будет отправлено строк: ${rowsCount}.`,
            action: async () => {
                await submitAttendance()
            }
        })
    }

    return {
        handleModuleChange,
        handleDateSelection,
        setFocus,
        handleKeyNavigation,
        getCurrentTime,
        handleAttendanceChange,
        handleUpdateItem,
        confirmSubmitAttendance
    }
}
