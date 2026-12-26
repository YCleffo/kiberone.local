<script setup>
// Единый выбор учеников/групп для staff-экранов: тот же паттерн, что в игровом
// GameParticipantPicker (пилюли групп + поиск + таблица с чекбоксами), чтобы
// выбор учеников и групп выглядел одинаково во всех разделах.
import { computed, onMounted, ref } from 'vue'
import { useGroupsStore } from '@/features/staff/public/groups.js'
import { useStudentDirectoryStore } from '@/features/staff/public/studentDirectory.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'

const props = defineProps({
    mode: { type: String, default: 'students' }, // students | group
    excludedIds: { type: Array, default: () => [] },
    searchPlaceholder: { type: String, default: 'Поиск ученика' }
})
const selectedIds = defineModel({ type: Array, default: () => [] })
const groupModel = defineModel('group', { type: [Number, String], default: '' })
const directory = useStudentDirectoryStore()
const groupStore = useGroupsStore()
const filter = ref('')
const search = ref('')
const loading = ref(false)
const error = ref('')

const selected = computed(() => new Set(selectedIds.value.map(Number)))
const isGroupMode = computed(() => props.mode === 'group')
const hasOptions = computed(() => isGroupMode.value ? groupStore.groups.length > 0 : directory.students.length > 0)

const groupRows = computed(() => groupStore.groups
    .map(group => ({ id: String(group.id), name: group.name }))
    .filter(group => group.name.toLowerCase().includes(search.value.trim().toLowerCase())))

const studentRows = computed(() => directory.students
    .map(student => ({
        id: String(student.id),
        name: [student.first_name, student.last_name].filter(Boolean).join(' '),
        groupId: String(student.current_membership?.group_id || ''),
        group: groupStore.getGroupById(student.current_membership?.group_id)?.name || '—'
    }))
    .filter(student => !props.excludedIds.map(String).includes(student.id) &&
        (!filter.value || student.groupId === filter.value) &&
        student.name.toLowerCase().includes(search.value.trim().toLowerCase())))

const columns = computed(() => (isGroupMode.value
    ? [
        { key: 'selected', label: '', width: 48, align: 'center' },
        { key: 'name', label: 'Группа', width: '1fr' }
    ]
    : [
        { key: 'selected', label: '', width: 48, align: 'center' },
        { key: 'name', label: 'Ученик', width: '2fr' },
        { key: 'group', label: 'Группа', width: '1fr' }
    ]))

async function load() {
    loading.value = true
    error.value = ''
    try {
        await Promise.all([groupStore.loadGroups(), directory.loadStudents()])
    } catch {
        error.value = 'Не удалось загрузить список.'
    } finally {
        loading.value = false
    }
}

function toggleStudent(row) {
    const next = selectedIds.value.map(String)
    if (next.includes(row.id)) {
        selectedIds.value = next.filter(id => id !== row.id)
    } else {
        selectedIds.value = [...next, row.id]
    }
}

function pickGroup(row) {
    groupModel.value = String(groupModel.value) === row.id ? '' : row.id
}

function isSelected(row) {
    return isGroupMode.value ? String(groupModel.value) === row.id : selected.value.has(Number(row.id))
}

onMounted(load)
</script>

<template>
    <div class="staff-student-picker f fdc g12">
        <div v-if="!loading && !error && !isGroupMode && hasOptions && groupStore.groups.length" class="f faic g6 fw" aria-label="Учебные группы">
            <AppButton :variant="filter === '' ? 'primary' : 'secondary'" size="sm" @click="filter = ''">Все</AppButton>
            <AppButton v-for="group in groupStore.groups" :key="group.id" size="sm"
                :variant="filter === String(group.id) ? 'primary' : 'secondary'" @click="filter = String(group.id)">
                {{ group.name }}
            </AppButton>
        </div>
        <div v-if="!loading && !error && hasOptions" class="f faic g12 fw">
            <AppInput v-model="search" class="staff-student-picker__input" :placeholder="searchPlaceholder"
                :aria-label="searchPlaceholder" />
            <span v-if="!isGroupMode">{{ selectedIds.length }} выбрано</span>
        </div>
        <div v-if="error" class="f faic g12" role="alert">
            {{ error }} <AppButton variant="secondary" @click="load">Повторить</AppButton>
        </div>
        <AppDataTable v-else :columns="columns" :rows="isGroupMode ? groupRows : studentRows" :loading="loading"
            :empty-title="hasOptions ? 'Ничего не найдено' : isGroupMode ? 'Нет групп' : 'Нет учеников'" class="staff-student-picker__table">
            <template #cell-selected="{ row }">
                <AppCheckbox v-if="!isGroupMode" :model-value="isSelected(row)"
                    :aria-label="`Выбрать ${row.name}`" @update:model-value="toggleStudent(row)" />
                <AppButton v-else variant="secondary" size="sm" :class="{ 'is-active': isSelected(row) }"
                    :aria-pressed="isSelected(row)" :aria-label="`Выбрать группу ${row.name}`" @click="pickGroup(row)">
                    {{ isSelected(row) ? '✓' : '' }}
                </AppButton>
            </template>
        </AppDataTable>
    </div>
</template>

<style scoped>
.staff-student-picker__input { flex: 1 1 200px; width: auto; min-width: 0; }
.staff-student-picker__table { max-height: 320px; }
</style>