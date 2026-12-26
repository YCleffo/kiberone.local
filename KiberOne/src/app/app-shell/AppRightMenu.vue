<script setup>
import { computed, ref, watch } from 'vue'
import AppMenuItem from '@/shared/ui/navigation/menus/AppMenuItem.vue'
import AppGameMenuLinks from './AppGameMenuLinks.vue'
import { primaryLinks, studentMenuLinks } from './studentNavigation.js'
import LegalLinks from '@/features/legal/components/LegalLinks.vue'

const props = defineProps({
    mobile: Boolean,
    isMenuOpenRight: Boolean,
    isCompactRightMenuVisible: Boolean,
    role: String,
    userName: String,
    absentCount: Number,
    isStaffAdmin: Boolean,
    groupAllStudentCounts: Number,
    backendUrl: String,
    parentStore: Object,
    notificationsStore: Object,
    failedChildAvatars: Set,
    getAvatarUrl: Function
})

const emit = defineEmits(['navigate', 'select-child', 'child-avatar-error', 'logout', 'close'])
const menu = ref(null)
const scroll = ref(null)
const isTutor = computed(() => props.role === 'tutor')
const isParent = computed(() => props.role === 'parent')
const isVisible = computed(() => props.isMenuOpenRight || props.isCompactRightMenuVisible)
const accountPath = computed(() => isTutor.value ? '/lk' : isParent.value ? '/parent-home' : '/lk-student')

const links = computed(() => {
    const items = [{ to: accountPath.value, text: 'Личный кабинет', icon: 'lk' }]
    if (props.mobile) {
        items.push(...primaryLinks(props.role, props.absentCount).filter(item => item.to !== accountPath.value))
    }
    if (isTutor.value) {
        if (props.mobile) items.push({ to: '/search', text: 'Поиск', icon: 'search' })
        items.push(
            { to: '/students', text: 'Ученики', count: props.groupAllStudentCounts, icon: 'students' },
            { to: '/group', text: 'Группы', icon: 'group' },
            { to: '/module', text: 'Модули', icon: 'module' },
            { to: '/homework-tutor', text: 'Домашние задания', icon: 'homework' },
            { to: '/chat', text: 'Чаты', icon: 'chat' }
        )
    } else if (isParent.value) {
        if (!props.mobile) items.push(...primaryLinks(props.role).slice(1))
    } else {
        items.push(...studentMenuLinks.filter(item => !['/settings', '/notifications'].includes(item.to)))
    }
    return items
})

const tools = computed(() => {
    const items = [
        { to: '/notifications', text: 'Уведомления', icon: 'notification', count: props.notificationsStore.unreadCount }
    ]
    if (!isParent.value) items.push({ to: '/settings', text: 'Настройки', icon: 'settings' })
    if (isTutor.value && props.isStaffAdmin) {
        items.push(
            { to: '/administration', text: 'Администрирование', icon: 'admin-panel' },
            { to: '/administration/reports', text: 'Отчёты', icon: 'list' },
            { to: '/administration/bulk', text: 'Массовые операции', icon: 'students' },
            { to: '/administration/parents', text: 'Родители', icon: 'parents' },
            { href: props.backendUrl, text: 'Админ-панель', icon: 'external' }
        )
    }
    return items
})

const label = item => item.count ? item.text + ' — ' + item.count : item.text

watch(() => props.isMenuOpenRight, (open) => {
    if (!open) return
    if (props.mobile) menu.value?.focus({ preventScroll: true })
    const active = scroll.value?.querySelector('.router-link-exact-active')
    if (!active) return
    const container = scroll.value.getBoundingClientRect()
    const item = active.getBoundingClientRect()
    if (item.top < container.top || item.bottom > container.bottom) {
        scroll.value.scrollTop += item.top - container.top - (container.height - item.height) / 2
    }
}, { flush: 'post' })
</script>

<template>
    <div
        v-if="mobile"
        class="menu-backdrop"
        :class="{ 'is-visible': isMenuOpenRight }"
        aria-hidden="true"
        @click="emit('close')"
    />
    <nav
        id="app-navigation"
        ref="menu"
        class="right__menu"
        :class="{ open: isMenuOpenRight, 'is-compact': isCompactRightMenuVisible, 'is-mobile': mobile }"
        :inert="!isVisible"
        aria-label="Навигация"
        tabindex="-1"
    >
        <div v-if="mobile" class="menu-user">
            <span class="menu-icon"><AppIcon name="lk" /></span>
            <strong>{{ userName }}</strong>
        </div>

        <div ref="scroll" class="right-menu-scroll scrollbar">
            <div v-for="(section, index) in [links, tools]" :key="index" class="menu-section">
                <AppMenuItem
                    v-for="item in section"
                    :key="item.to || item.href"
                    :to="item.to"
                    :href="item.href"
                    :icon="item.icon"
                    :label="label(item)"
                    :compact="isCompactRightMenuVisible"
                    @click="emit('navigate', $event)"
                />
            </div>

            <div v-if="isTutor" class="menu-section" aria-label="Игры">
                <AppGameMenuLinks :compact="isCompactRightMenuVisible" @navigate="emit('navigate', $event)" />
            </div>

            <div v-if="isParent && parentStore.children.length" class="menu-section" aria-label="Выбор ребёнка">
                <AppMenuItem
                    v-for="child in parentStore.children"
                    :key="child.id"
                    :label="child.first_name"
                    :aria-pressed="parentStore.selectedChild?.id === child.id"
                    :compact="isCompactRightMenuVisible"
                    @click="emit('select-child', child)"
                >
                    <template #icon>
                        <img
                            v-if="child.avatar && !failedChildAvatars.has(child.id)"
                            class="avatar-mini"
                            alt=""
                            :src="getAvatarUrl(child.avatar)"
                            @error="emit('child-avatar-error', child.id)"
                        />
                        <AppIcon v-else name="lk" />
                    </template>
                </AppMenuItem>
            </div>
            <div class="menu-section">
                <LegalLinks :compact="isCompactRightMenuVisible" @click="emit('navigate', $event)" />
            </div>
        </div>

        <div class="right-menu-footer">
            <AppMenuItem
                class="menu-logout"
                label="Выход"
                icon="logout"
                :compact="isCompactRightMenuVisible"
                @click="emit('logout')"
            />
        </div>
    </nav>
</template>

<style scoped src="./AppRightMenu-scoped.css"></style>
