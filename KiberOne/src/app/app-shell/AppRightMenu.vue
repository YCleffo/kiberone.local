<script setup>
import AppGameMenuLinks from './AppGameMenuLinks.vue'
import { studentMenuLinks } from './studentNavigation.js'
import LegalLinks from '@/features/legal/components/LegalLinks.vue'

// В dev-сборке игры доступны всем ролям для тестирования.
const isDevBuild = import.meta.env.DEV

defineProps({
    isMenuOpenRight: Boolean,
    isCompactRightMenuVisible: Boolean,
    isOnLkPage: Boolean,
    isTutor: Boolean,
    isParent: Boolean,
    isStaffAdmin: Boolean,
    groupAllStudentCounts: Number,
    backendUrl: String,
    parentStore: Object,
    notificationsStore: Object,
    failedChildAvatars: Set,
    getAvatarUrl: Function
})

defineEmits(['navigate', 'select-child', 'child-avatar-error', 'logout'])
</script>

<template>
    <div
        :class="[
            'right__menu f fdc g6',
            { open: isMenuOpenRight },
            { 'is-compact': isCompactRightMenuVisible },
            { 'on-lk-page': isOnLkPage }
        ]"
    >
        <div class="right-menu-scroll f fdc g4 scrollbar--hidden">
            <div class="right-menu-links f fdc g4">
                <template v-if="isTutor">
                    <AppButton size="lg"
                        to="/lk"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Личный кабинет"
                        :hint-u="isCompactRightMenuVisible ? 'Личный кабинет' : undefined"
                    >
                        <span class="shell-menu-label">Личный кабинет</span>
                        <AppIcon name="lk" />
                    </AppButton>
                    <AppButton size="lg"
                        to="/students"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Ученики"
                        :hint-u="isCompactRightMenuVisible ? 'Ученики' : undefined"
                    >
                        <span class="shell-menu-label">Ученики — {{ groupAllStudentCounts }}</span>
                        <AppIcon name="students" />
                    </AppButton>
                    <AppButton size="lg"
                        to="/group"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Группы"
                        :hint-u="isCompactRightMenuVisible ? 'Группы' : undefined"
                    >
                        <span class="shell-menu-label">Группы</span>
                        <AppIcon name="group" />
                    </AppButton>
                    <AppButton size="lg"
                        to="/module"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Модули"
                        :hint-u="isCompactRightMenuVisible ? 'Модули' : undefined"
                    >
                        <span class="shell-menu-label">Модули</span>
                        <AppIcon name="module" />
                    </AppButton>
                    <AppButton size="lg"
                        to="/chat"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Чаты"
                        :hint-u="isCompactRightMenuVisible ? 'Чаты' : undefined"
                    >
                        <span class="shell-menu-label">Чаты</span>
                        <AppIcon name="chat" />
                    </AppButton>
                    <AppButton size="lg"
                        to="/homework-tutor"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Домашние задания"
                        :hint-u="isCompactRightMenuVisible ? 'Домашние задания' : undefined"
                    >
                        <span class="shell-menu-label">Домашние задания</span>
                        <AppIcon name="homework" />
                    </AppButton>
                    <AppGameMenuLinks :compact="isCompactRightMenuVisible" @navigate="$emit('navigate', $event)" />

                    <AppButton size="lg"
                        to="/settings"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Настройки"
                        :hint-u="isCompactRightMenuVisible ? 'Настройки' : undefined"
                    >
                        <span class="shell-menu-label">Настройки</span>
                        <AppIcon name="settings" />
                    </AppButton>
                    <AppButton size="lg"
                        v-if="isStaffAdmin"
                        to="/administration"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Администрирование"
                        :hint-u="isCompactRightMenuVisible ? 'Администрирование' : undefined"
                    >
                        <span class="shell-menu-label">Администрирование</span>
                        <AppIcon name="admin-panel" />
                    </AppButton>
                    <AppButton size="lg"
                        v-if="isStaffAdmin"
                        to="/administration/parents"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Родители"
                        :hint-u="isCompactRightMenuVisible ? 'Родители' : undefined"
                    >
                        <span class="shell-menu-label">Родители</span>
                        <AppIcon name="group" />
                    </AppButton>
                    <AppButton size="lg"
                        v-if="isStaffAdmin"
                        :href="backendUrl"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label="Админ панель"
                        :hint-u="isCompactRightMenuVisible ? 'Админ панель' : undefined"
                    >
                        <span class="shell-menu-label">Админ панель</span>
                        <AppIcon name="admin-panel" />
                    </AppButton>
                </template>
                <template v-else>
                    <AppButton size="lg"
                        :to="isParent ? '/parent-home' : '/lk-student'"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Личный кабинет"
                        :hint-u="isCompactRightMenuVisible ? 'Личный кабинет' : undefined"
                    >
                        <span class="shell-menu-label">Личный кабинет</span>
                        <AppIcon name="lk" />
                    </AppButton>
                    <AppButton size="lg"
                        v-if="isParent"
                        to="/progress"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Успеваемость"
                        :hint-u="isCompactRightMenuVisible ? 'Успеваемость' : undefined"
                    >
                        <span class="shell-menu-label">Успеваемость</span>
                        <AppIcon name="module" />
                    </AppButton>
                    <AppButton size="lg"
                        v-if="isParent"
                        to="/notifications"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Уведомления"
                        :hint-u="isCompactRightMenuVisible ? 'Уведомления' : undefined"
                    >
                        <span class="shell-menu-label">Уведомления</span>
                        <AppIcon name="notification" />
                    </AppButton>
                    <AppButton size="lg"
                        v-if="isParent"
                        to="/settings"
                        variant="outline"
                        @click="$emit('navigate', $event)"
                        class="w-100 f faic fjcsb g12"
                        aria-label="Настройки"
                        :hint-u="isCompactRightMenuVisible ? 'Настройки' : undefined"
                    >
                        <span class="shell-menu-label">Настройки</span>
                        <AppIcon name="settings" />
                    </AppButton>
                    <template v-if="!isParent">
                        <AppButton size="lg"
                            v-for="item in studentMenuLinks"
                            :key="item.to"
                            :to="item.to"
                            :aria-label="item.text"
                            :hint-u="isCompactRightMenuVisible ? item.text : undefined"
                            variant="outline"
                            @click="$emit('navigate', $event)"
                            class="w-100 f faic fjcsb g12"
                        >
                            <span class="shell-menu-label">
                                {{ item.text }}
                                <template v-if="item.to === '/notifications' && notificationsStore.unreadCount">
                                    — {{ notificationsStore.unreadCount }}
                                </template>
                            </span>
                            <AppIcon :name="item.icon" />
                        </AppButton>
                    </template>

                    <AppGameMenuLinks
                        v-if="isDevBuild"
                        :compact="isCompactRightMenuVisible"
                        @navigate="$emit('navigate', $event)"
                    />

                    <div
                        v-if="isParent && parentStore.children.length > 0"
                        class="f fdc g6 child-selector-right mt-3"
                    >
                        <span class="child-selector-title">Выбор ребенка:</span>
                        <AppButton
                            v-for="child in parentStore.children"
                            :key="child.id"
                            :aria-label="child.first_name"
                            :hint-u="isCompactRightMenuVisible ? child.first_name : undefined"
                            variant="outline"
                            @click="$emit('select-child', child)"
                            class="w-100 f faic fjcsb g12 child-selector-btn"
                            :class="{
                                'child-selector-btn--active':
                                    parentStore.selectedChild?.id === child.id
                            }"
                        >
                            <div class="f faic g6">
                                <template
                                    v-if="child.avatar && !failedChildAvatars.has(child.id)"
                                >
                                    <img
                                        :src="getAvatarUrl(child.avatar)"
                                        @error="$emit('child-avatar-error', child.id)"
                                        class="avatar-mini"
                                    />
                                </template>
                                <template v-else>
                                    <AppIcon
                                        name="lk"
                                        class="avatar-mini"
                                        size="100%"
                                        color="var(--interactive-color)"
                                        stroke-width="1.5"
                                    />
                                </template>
                                <span class="shell-menu-label">{{ child.first_name }}</span>
                            </div>
                            <span
                                v-if="parentStore.selectedChild?.id === child.id"
                                class="check-dot"
                            />
                        </AppButton>
                    </div>
                </template>
            </div>
        </div>

        <div class="right-menu-footer f fdc g4 w-100">
                <LegalLinks :compact="isCompactRightMenuVisible" @click="$emit('navigate', $event)" />
                <AppButton size="lg"
                    variant="primary"
                    @click="$emit('logout')"
                    class="w-100 f g12 faic fjcsb log__out log__out__area"
                    aria-label="Выход"
                    :hint-u="isCompactRightMenuVisible ? 'Выход' : undefined"
                >
                    <span class="shell-menu-label">Выход</span>
                    <AppIcon name="logout" />
                </AppButton>
        </div>
    </div>
</template>
<style scoped src="./AppRightMenu-scoped.css"></style>
