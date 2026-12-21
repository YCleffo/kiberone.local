<script setup>
import { useAdministrationDirectory } from '../composables/useAdministrationDirectory.js'
import '@/features/staff/styles/staff-layout.css'

import AppAvatar from '@/shared/ui/display/AppAvatar.vue'
import AppBadge from '@/shared/ui/display/AppBadge.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'

import AppDataTable from '@/shared/ui/display/AppDataTable.vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import AppSearchBar from '@/shared/ui/navigation/controls/AppSearchBar.vue'
import AppTabs from '@/shared/ui/navigation/controls/AppTabs.vue'
import StaffGroupsBadges from '@/features/staff/components/StaffGroupsBadges.vue'

import ActivityLogView from '@/features/staff/views/ActivityLogView.vue'

import { getRoleLabel, roleMapToDb } from '@/shared/lib/roleLabels.js'

const {
    modalStore, isFloatingActionsReady, floatingActionsTarget, getAvatarUrl, activeAdminTab,
    staffColumns, staffTableColumns, isLoading, searchQuery, activeRoleFilter, staffSortKey,
    staffSortDirection, adminSectionTabs, onAdminTabChange, getUserFullName, getInitials,
    hasAvatar, markAvatarFailed, getUserGroups, isStaffOnline, formatStaffLastVisit,
    roleFilterTabs, staffStats, filteredStaff, sortedFilteredStaff, onStaffHeaderClick,
    canManageStaff, canDeleteStaff, canCreateStaff, openStaffProfile, openEditModal,
    openCreateStaffModal, confirmDeleteStaff, openStaffActionsMenu, openStaffRowMenu,
    confirmResetPassword, resetFilters
} = useAdministrationDirectory()
</script>

<template>
    <div
        class="admin-page f fdc g12"
        :class="[
            { width__auto: modalStore.isMenuOpenRight },
            { width__auto: modalStore.isMenuOpenLeft },
            { height__on__time: modalStore.resolvedHeadersControls },
            { full__screen: modalStore.isFullScreen }
        ]"
    >
        <header class="admin-top f faic fjcsb g12 fw-w">
            <div class="admin-top__left f faic g12 fw-w min-w-0">
                <AppTabs
                    :model-value="activeAdminTab"
                    :items="adminSectionTabs"
                    variant="pills"
                    aria-label="Раздел администрирования"
                    @update:model-value="onAdminTabChange"
                />
            </div>
        </header>

        <template v-if="activeAdminTab === 'staff'">
            <section class="admin-toolbar f faic g12 fw w-100">
                <div class="admin-search min-w-0">
                    <AppSearchBar
                        id="administration-users-search"
                        v-model="searchQuery"
                        aria-label="Поиск сотрудников администрации"
                        placeholder="Поиск по имени, почте, роли или группе..."
                    />
                </div>
                <AppTabs
                    v-model="activeRoleFilter"
                    :items="roleFilterTabs"
                    variant="pills"
                    size="sm"
                    class="admin-role-tabs scrollbar--hidden"
                    aria-label="Фильтр сотрудников по роли"
                />
            </section>

            <div
                v-if="activeAdminTab === 'staff'"
                class="admin-stats-line f faic g12 fw-w"
                aria-label="Сводка по администрации"
            >
                <span
                    v-for="stat in staffStats"
                    :key="stat.label"
                    class="admin-stats-line__item"
                >
                    {{ stat.label }}: <strong>{{ stat.value }}</strong>
                </span>
            </div>

            <div class="admin-table-wrap">
                <AppDataTable
                    class="admin-table"
                    :columns="staffColumns"
                    :rows="sortedFilteredStaff"
                    :columns-template="staffTableColumns"
                    row-key="id"
                    :loading="isLoading"
                    loading-text="Загрузка сотрудников..."
                    :empty="!isLoading && filteredStaff.length === 0"
                    empty-title="Сотрудники не найдены"
                    empty-description="Попробуйте изменить параметры поиска или сбросить фильтры"
                    @header-click="onStaffHeaderClick"
                    clickable-rows
                    @row-click="openStaffRowMenu"
                    @row-contextmenu="openStaffActionsMenu"
                >
                    <template #header="{ column }">
                        <span>{{ column.label }}</span>
                        <span
                            v-if="column.sortable && staffSortKey === column.key"
                            class="app-data-table__sort-mark"
                        >
                            {{ staffSortDirection === 'asc' ? '▲' : '▼' }}
                        </span>
                    </template>
                    <template #cell-staff="{ row }">
                        <AppAvatar
                            :src="hasAvatar('staff', row) ? getAvatarUrl(row.avatar) : ''"
                            :name="getUserFullName(row)"
                            :initials="getInitials(row)"
                            @error="markAvatarFailed('staff', row)"
                        />
                        <div class="admin-staff-main f fdc">
                            <AppButton
                                type="button"
                                class="admin-profile-link"
                                @click="openStaffProfile(row)"
                            >
                                {{ getUserFullName(row) }}
                            </AppButton>
                            <span class="admin-staff-id">ID: {{ row.id }}</span>
                        </div>
                    </template>
                    <template #cell-email="{ row }">
                        <span class="admin-email text-truncate">{{
                            row.email || 'Эл. почта не указана'
                        }}</span>
                    </template>
                    <template #cell-role="{ row }">
                        <AppBadge
                            :variant="
                                row.isSuperAdmin
                                    ? 'primary'
                                    : roleMapToDb(row.role) === 'admin'
                                      ? 'danger'
                                      : roleMapToDb(row.role) === 'tutor'
                                        ? 'primary'
                                        : 'default'
                            "
                        >
                            {{ row.isSuperAdmin ? 'Суперадмин' : getRoleLabel(row.role) }}
                        </AppBadge>
                    </template>
                    <template #cell-groups="{ row }">
                        <StaffGroupsBadges :groups="getUserGroups(row)" />
                    </template>
                    <template #cell-last_visit="{ row }">
                        <AppBadge v-if="isStaffOnline(row)" variant="success" dot>В сети</AppBadge>
                        <span v-else class="admin-muted">{{ formatStaffLastVisit(row) }}</span>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="admin-actions f faic fjcc">
                            <AppButton
                                v-if="canManageStaff(row)"
                                type="button"
                                variant="secondary"
                                icon-only
                                class="row-actions-btn"
                                title="Действия"
                                aria-label="Действия"
                                hint-u="Действия"
                                @click.stop="openStaffActionsMenu(row, $event)"
                                @contextmenu.stop.prevent="openStaffActionsMenu(row, $event)"
                            >
                                <AppIcon name="dots-horizontal" size="20" />
                            </AppButton>
                            <span
                                v-else
                                class="admin-muted"
                                title="Защищённый сотрудник"
                            >
                                —
                            </span>
                        </div>
                    </template>
                    <template v-if="searchQuery || activeRoleFilter !== 'all'" #empty>
                        <strong>Сотрудники не найдены</strong>
                        <span>Попробуйте изменить параметры поиска</span>
                        <AppButton variant="primary" class="h-44 px-24" @click="resetFilters">
                            Сбросить фильтры
                        </AppButton>
                    </template>
                </AppDataTable>
            </div>

            <div class="admin-mobile-list scrollbar f fdc g12">
                <article
                    v-for="user in sortedFilteredStaff"
                    :key="'mob-' + user.id"
                    class="admin-mobile-card f fdc g12"
                >
                    <div class="f faic fjcsb g12">
                        <div class="f faic g12 min-w-0">
                            <AppAvatar
                                size="sm"
                                :src="hasAvatar('staff', user) ? getAvatarUrl(user.avatar) : ''"
                                :name="getUserFullName(user)"
                                :initials="getInitials(user)"
                                @error="markAvatarFailed('staff', user)"
                            />
                            <div class="f fdc min-w-0">
                                <AppButton
                                    type="button"
                                    class="admin-profile-link"
                                    @click="openStaffProfile(user)"
                                >
                                    {{ getUserFullName(user) }}
                                </AppButton>
                                <span class="admin-muted text-truncate">{{
                                    user.email || 'Эл. почта не указана'
                                }}</span>
                            </div>
                        </div>
                        <AppBadge
                            :variant="
                                user.isSuperAdmin
                                    ? 'primary'
                                    : roleMapToDb(user.role) === 'admin'
                                      ? 'danger'
                                      : roleMapToDb(user.role) === 'tutor'
                                        ? 'primary'
                                        : 'default'
                            "
                        >
                            {{ user.isSuperAdmin ? 'Суперадмин' : getRoleLabel(user.role) }}
                        </AppBadge>
                    </div>
                    <div class="f fdc g6">
                        <span class="admin-label">Группы</span>
                        <div class="f fw g6">
                            <template v-if="getUserGroups(user).length > 0">
                                <AppBadge v-for="group in getUserGroups(user)" :key="group.id">
                                    {{ group.name }}
                                </AppBadge>
                            </template>
                            <span v-else class="admin-muted">Групп нет</span>
                        </div>
                    </div>
                    <div class="f faic fjcsb g6">
                        <span class="admin-label">Последний визит</span>
                        <AppBadge v-if="isStaffOnline(user)" variant="success" dot>В сети</AppBadge>
                        <span v-else class="admin-muted">{{ formatStaffLastVisit(user) }}</span>
                    </div>
                    <div class="f faic g8 fw admin-mobile-actions">
                        <template v-if="canManageStaff(user)">
                            <AppButton
                                type="button"
                                variant="primary"
                                icon-only
                                class="admin-mobile-icon-btn"
                                title="Редактировать"
                                aria-label="Редактировать"
                                hint-u="Редактировать"
                                @click="openEditModal(user)"
                            >
                                <AppIcon name="edit" size="18" color="var(--white)" />
                            </AppButton>
                            <AppButton
                                type="button"
                                variant="secondary"
                                icon-only
                                class="admin-mobile-icon-btn"
                                title="Выдать временный пароль"
                                aria-label="Выдать временный пароль"
                                hint-u="Выдать временный пароль"
                                @click="confirmResetPassword(user)"
                            >
                                <AppIcon
                                    name="reset-icon"
                                    size="18"
                                    color="var(--interactive-color)"
                                />
                            </AppButton>
                            <AppButton
                                v-if="canDeleteStaff(user)"
                                type="button"
                                variant="danger"
                                icon-only
                                class="admin-mobile-icon-btn"
                                title="Удалить"
                                aria-label="Удалить"
                                hint-u="Удалить"
                                @click="confirmDeleteStaff(user)"
                            >
                                <AppIcon name="trash" size="18" color="var(--white)" />
                            </AppButton>
                        </template>
                        <span v-else class="admin-muted w-100">Защищён</span>
                    </div>
                </article>
            </div>
        </template>

        <div v-else-if="activeAdminTab === 'activity'" class="admin-activity scrollbar">
            <ActivityLogView />
        </div>

        <Teleport v-if="isFloatingActionsReady" :to="floatingActionsTarget">
            <AppButton
                to="/administration/reports"
                class="floating-action-btn f faic fjcc pointer"
                title="Отчёты"
                aria-label="Отчёты"
                hint-u="Отчёты"
            >
                <AppIcon name="module" size="24" color="var(--white)" />
            </AppButton>
            <AppButton
                to="/administration/bulk"
                class="floating-action-btn f faic fjcc pointer"
                title="Массовые операции"
                aria-label="Массовые операции"
                hint-u="Массовые операции"
            >
                <AppIcon name="students" size="24" color="var(--white)" />
            </AppButton>
            <AppButton
                v-if="canCreateStaff && activeAdminTab === 'staff'"
                class="floating-action-btn floating-action-btn--success f faic fjcc pointer"
                title="Добавить сотрудника"
                aria-label="Добавить сотрудника"
                hint-u="Добавить сотрудника"
                @click="openCreateStaffModal"
            >
                <AppIcon name="user-add" size="24" color="var(--white)" />
            </AppButton>
        </Teleport>
    </div>
</template>

<style scoped src="./AdministrationView-scoped.css"></style>
