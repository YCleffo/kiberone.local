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
        .filter(
            (student) =>
                Number(student.current_membership?.group_id ?? student.group_id) === groupId.value
        )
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
                variant="secondary"
                size="sm"
                class="profile-group-switch-btn f-sh"
                :class="{ selected: Number(item.group_id ?? item.id) === groupId }"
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
                    size="sm"
                    class="profile-group-profile-btn"
                    @click="openStudentProfile(student)"
                >
                    Открыть профиль
                </AppButton>
            </article>
        </div>
    </section>
</template>

<style scoped>
.profile-group-members {
    width: 100%;
    min-height: 0;
    color: var(--blue__white);
}

.profile-group-switcher {
    max-width: 100%;
    overflow-x: auto;
    padding-bottom: var(--padding-6);
}

.profile-group-switch-btn {
    flex: 0 0 auto;
}

.profile-group-search {
    width: 100%;
    min-height: var(--control-height-medium);
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.profile-group-search :deep(input) {
    min-width: 0;
    flex: 1;
    background: var(--transparent);
    color: var(--blue__white);
}

.profile-group-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 34px;
    min-height: 30px;
    padding: 0 var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color);
    color: var(--white);
    font-size: var(--font-size-11);
}

.profile-group-list {
    max-height: min(520px, 58dvh);
    overflow: auto;
}

.profile-group-student {
    min-width: 0;
    min-height: 68px;
    padding: var(--padding-12);
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.profile-group-avatar {
    width: var(--control-height-small);
    height: var(--control-height-small);
    flex: 0 0 var(--control-height-small);
    border-radius: var(--border-radius-100);
    background: var(--main-color-mutted-1);
    color: var(--blue__white);
    font-size: var(--font-size-11);
    font-weight: 700;
}

.profile-group-student-main {
    flex: 1;
}

.profile-group-student-main strong {
    color: var(--blue__white);
    font-size: var(--font-size-13);
    font-weight: 700;
}

.profile-group-student-main small {
    color: var(--blue__white-mutted-7);
}

.profile-group-profile-btn {
    flex: 0 0 auto;
}

.profile-group-empty {
    min-height: 120px;
    border-radius: var(--border-radius-20);
    background: var(--main-color-mutted-1);
    color: var(--blue__white-mutted-7);
}

@media (max-width: 540px) {
    .profile-group-student {
        align-items: stretch;
        flex-direction: column;
    }

    .profile-group-profile-btn {
        width: 100%;
    }
}
</style>
