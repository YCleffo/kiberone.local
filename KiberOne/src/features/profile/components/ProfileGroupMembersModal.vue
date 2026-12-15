<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'

const props = defineProps({
    group: {
        type: Object,
        default: null
    },
    groups: {
        type: Array,
        default: () => []
    }
})

const router = useRouter()
const studentDirectoryStore = useStudentDirectoryStore()
const modalStore = useModalStore()
const searchQuery = ref('')
const isLoading = ref(false)
const selectedGroup = ref(props.group || props.groups[0] || null)

const groupId = computed(() => Number(selectedGroup.value?.group_id ?? selectedGroup.value?.id))
const groupName = computed(
    () => selectedGroup.value?.group_name || selectedGroup.value?.name || 'Мои группы'
)
const groupTeacher = computed(
    () =>
        selectedGroup.value?.admin_name ||
        selectedGroup.value?.teacher_name ||
        selectedGroup.value?.tutor_name ||
        ''
)

const members = computed(() => {
    const query = searchQuery.value.trim().toLowerCase()
    if (!selectedGroup.value) return []
    return studentDirectoryStore.students
        .filter((student) => Number(student.group_id) === groupId.value)
        .filter((student) => {
            if (!query) return true
            return `${student.first_name || ''} ${student.last_name || ''} ${student.email || ''}`
                .toLowerCase()
                .includes(query)
        })
})

const studentName = (student) =>
    `${student.first_name || ''} ${student.last_name || ''}`.trim() ||
    student.email ||
    `Ученик ${student.id}`

const studentInitials = (student) => {
    const initials = [student.first_name, student.last_name]
        .filter(Boolean)
        .map((value) => String(value).trim().charAt(0).toUpperCase())
        .join('')
    return initials || 'У'
}

const openStudentProfile = async (student) => {
    modalStore.closeModal()
    await router.push({ name: 'chat-profile', params: { userId: student.id } })
}

onMounted(async () => {
    isLoading.value = true
    try {
        await studentDirectoryStore.loadStudents(true)
    } finally {
        isLoading.value = false
    }
})
</script>

<template>
    <section class="profile-group-members f fdc g12">
        <div v-if="groups.length > 1" class="profile-group-switcher f g6">
            <AppButton
                v-for="item in groups"
                :key="item.group_id ?? item.id"
                class="profile-group-switch-btn pointer"
                :class="{ active: Number(item.group_id ?? item.id) === groupId }"
                @click="selectedGroup = item"
            >
                {{ item.group_name || item.name }}
            </AppButton>
        </div>
        <AppModalHeader
            :title="groupName"
            :subtitle="
                groupTeacher
                    ? `${members.length} учеников · преподаватель ${groupTeacher}`
                    : `${members.length} учеников`
            "
            :show-close="false"
            :sticky="false"
            header-class="p-0 mb-3 bg-transparent"
        />

        <AppSearchBar
            id="profile-group-student-search"
            v-model="searchQuery"
            placeholder="Поиск ученика..."
            aria-label="Поиск учеников"
            class="profile-group-search"
        >
            <template #actions>
                <span class="profile-group-count">{{ members.length }}</span>
            </template>
        </AppSearchBar>

        <AppLoading v-if="isLoading" text="Загрузка..." class="profile-group-empty" />
        <AppEmptyState
            v-else-if="members.length === 0"
            :title="searchQuery ? 'Ученики не найдены' : 'В этой группе пока нет учеников'"
            class="profile-group-empty"
        />
        <div v-else class="profile-group-list f fdc g12 scrollbar">
            <article
                v-for="student in members"
                :key="student.id"
                class="profile-group-student f faic g12"
            >
                <span class="profile-group-avatar f faic fjcc">{{ studentInitials(student) }}</span>
                <span class="profile-group-student-main f fdc g4 min-w-0">
                    <strong class="text-truncate">{{ studentName(student) }}</strong>
                    <small class="text-truncate">{{
                        student.email || 'Эл. почта не указана'
                    }}</small>
                </span>
                <AppButton
                    variant="primary"
                    class="profile-group-profile-btn f faic fjcc"
                    @click="openStudentProfile(student)"
                >
                    Открыть профиль
                </AppButton>
            </article>
        </div>
    </section>
</template>
