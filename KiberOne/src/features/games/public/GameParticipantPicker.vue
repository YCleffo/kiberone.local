<script setup>
import { computed, onMounted, ref } from 'vue'
import { useGroupsStore } from '@/features/staff/public/groups.js'
import { useStudentDirectoryStore } from '@/features/staff/public/studentDirectory.js'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppInput from '@/shared/ui/forms/fields/AppInput.vue'
import AppCheckbox from '@/shared/ui/forms/choices/AppCheckbox.vue'
import AppDataTable from '@/shared/ui/display/AppDataTable.vue'

const props = defineProps({
    excludedIds: { type: Array, default: () => [] },
    limit: { type: Number, default: 100 },
    initialGroup: { type: [Number, String], default: '' },
    groupSelect: Boolean,
    allowGuests: { type: Boolean, default: true }
})
const participants = defineModel({ type: Array, required: true })
const directory = useStudentDirectoryStore()
const groupStore = useGroupsStore()
const filter = ref(String(props.initialGroup || ''))
const search = ref('')
const guest = ref('')
const loading = ref(false)
const error = ref('')
const checkedGroups = ref([])
const columns = [
    { key: 'selected', label: '', width: 48, align: 'center' },
    { key: 'name', label: 'Ученик', width: '2fr' },
    { key: 'group', label: 'Группа', width: '1fr' }
]
const selected = computed(() => new Set(participants.value.map(person => person.id)))
const rows = computed(() => directory.students
    .map(student => ({
        id: `student-${student.id}`,
        name: [student.first_name, student.last_name].filter(Boolean).join(' '),
        groupId: String(student.current_membership?.group_id || ''),
        group: groupStore.getGroupById(student.current_membership?.group_id)?.name || '—'
    }))
    .filter(person => !props.excludedIds.includes(person.id) &&
        (!filter.value || person.groupId === filter.value) &&
        (!props.groupSelect || !checkedGroups.value.length || checkedGroups.value.includes(person.groupId)) &&
        person.name.toLowerCase().includes(search.value.trim().toLowerCase())))

async function load() {
    loading.value = true
    error.value = ''
    try {
        await Promise.all([groupStore.loadGroups(), directory.loadStudents()])
    } catch {
        error.value = 'Не удалось загрузить список учеников.'
    } finally {
        loading.value = false
    }
}

function remove(id) {
    participants.value = participants.value.filter(person => person.id !== id)
}

function toggle(person) {
    if (selected.value.has(person.id)) remove(person.id)
    else if (participants.value.length < props.limit) {
        participants.value = [...participants.value, { id: person.id, name: person.name }]
    }
}

function isGroupChecked(groupId) {
    return checkedGroups.value.includes(String(groupId))
}

function toggleGroup(groupId) {
    const key = String(groupId)
    if (isGroupChecked(key)) {
        checkedGroups.value = checkedGroups.value.filter(item => item !== key)
        const ids = new Set(
            directory.students
                .filter(student => String(student.current_membership?.group_id || '') === key)
                .map(student => `student-${student.id}`)
        )
        participants.value = participants.value.filter(person => !ids.has(person.id))
        return
    }
    checkedGroups.value = [...checkedGroups.value, key]
    const room = props.limit - participants.value.length
    if (room <= 0) return
    const additions = directory.students
        .filter(student => String(student.current_membership?.group_id || '') === key)
        .map(student => ({
            id: `student-${student.id}`,
            name: [student.first_name, student.last_name].filter(Boolean).join(' ')
        }))
        .filter(person => !selected.value.has(person.id))
        .slice(0, room)
    participants.value = [...participants.value, ...additions]
}

function addVisible() {
    const available = rows.value.filter(person => !selected.value.has(person.id))
    participants.value = [...participants.value, ...available.slice(0, props.limit - participants.value.length)
        .map(({ id, name }) => ({ id, name }))]
}

function addGuest() {
    const name = guest.value.trim()
    if (!name || participants.value.length >= props.limit) return
    participants.value = [...participants.value, { id: `guest-${globalThis.crypto?.randomUUID?.() || Date.now()}`, name }]
    guest.value = ''
}

onMounted(load)
</script>

<template>
    <div class="game-participant-picker f fdc g12">
        <form v-if="allowGuests" class="f faic g12 fw" @submit.prevent="addGuest">
            <AppInput v-model="guest" class="game-picker-input" placeholder="Имя гостя" aria-label="Имя гостя" maxlength="100" />
            <AppButton type="submit" variant="secondary" icon="plus" :disabled="!guest.trim() || participants.length >= limit">Добавить</AppButton>
        </form>
        <div v-if="participants.length" class="f faic g6 fw">
            <AppButton v-for="person in participants" :key="person.id" variant="secondary" size="sm"
                icon="close" icon-position="right" :icon-size="12"
                :aria-label="`Удалить ${person.name}`" @click="remove(person.id)">
                {{ person.name }}
            </AppButton>
        </div>
        <div v-if="groupSelect" class="f faic g6 fw" aria-label="Группы">
            <label
                v-for="group in groupStore.groups"
                :key="group.id"
                class="game-picker-group f faic g6 pointer u__s"
            >
                <AppCheckbox
                    :model-value="isGroupChecked(group.id)"
                    :aria-label="`Группа ${group.name}`"
                    @update:model-value="toggleGroup(group.id)"
                />
                <span>{{ group.name }}</span>
            </label>
        </div>
        <div v-else class="f faic g6 fw" aria-label="Учебные группы">
            <AppButton :variant="filter === '' ? 'primary' : 'secondary'" size="sm" @click="filter = ''">Все ученики</AppButton>
            <AppButton v-for="group in groupStore.groups" :key="group.id" size="sm"
                :variant="filter === String(group.id) ? 'primary' : 'secondary'" @click="filter = String(group.id)">
                {{ group.name }}
            </AppButton>
        </div>
        <div class="f faic g12 fw">
            <AppInput v-model="search" class="game-picker-input" placeholder="Поиск ученика" aria-label="Поиск ученика" />
            <AppButton variant="secondary" :disabled="!rows.some(person => !selected.has(person.id)) || participants.length >= limit"
                @click="addVisible">Выбрать всех</AppButton>
            <span>{{ participants.length }} выбрано</span>
        </div>
        <div v-if="error" class="f faic g12" role="alert">
            {{ error }} <AppButton variant="secondary" @click="load">Повторить</AppButton>
        </div>
        <AppDataTable class="game-participant-table" :columns="columns" :rows="rows" :loading="loading" empty-title="Ученики не найдены">
            <template #cell-selected="{ row }">
                <AppCheckbox :model-value="selected.has(row.id)" :disabled="!selected.has(row.id) && participants.length >= limit"
                    :aria-label="`Выбрать ${row.name}`" @update:model-value="toggle(row)" />
            </template>
        </AppDataTable>
    </div>
</template>

<style scoped>
.game-participant-table { max-height: 260px; }
.game-picker-input { flex: 1 1 200px; width: auto; min-width: 0; }
.game-picker-group {
    padding: var(--padding-4) var(--padding-12);
    border-radius: var(--ui-pill-radius);
    background: var(--surface-subtle);
    font-size: var(--font-size-13);
    white-space: nowrap;
}
</style>
