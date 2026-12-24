<template>
    <div
        class="search-result-item f faic u__s"
        :class="[`search-result-item--${variant}`, { 'is-selected': isSelected }]"
        role="button"
        tabindex="0"
        :title="item.type === 'parent' && item.student_id ? 'Открыть карточку ученика' : undefined"
        @click="emit('select', item)"
        @keydown.enter.self.prevent.stop="emit('select', item)"
        @keydown.space.self.prevent.stop="emit('select', item)"
    >
        <AppAvatar
            v-if="shouldShowAvatar"
            :src="item.avatar"
            :alt="item.title || 'Avatar'"
            :online="item.is_online"
            :size="36"
            wrap-class="search-result-avatar-box f faic fjcc"
            avatar-class="search-result-avatar-img"
            dot-class="search-result-online-indicator"
        >
            <template #fallback>
                <AppIcon
                    :name="iconName"
                    :size="variant === 'spotlight' ? 24 : 20"
                    :class="variant === 'spotlight' ? 'icon-main-color' : 'text-gray'"
                />
            </template>
        </AppAvatar>

        <div class="search-result-content f fdc w-100">
            <span class="search-result-title">
                {{ item.title }}
                <span v-if="variant === 'view' && item.roleLabel" class="search-result-role-label">
                    ({{ item.roleLabel }})
                </span>
            </span>
            <span class="search-result-subtitle" :class="{ 'mt-4': variant === 'view' }">
                {{ item.subtitle }}
                <template v-if="item.type === 'parent' && item.student_id">
                    {{ item.subtitle ? ' · ' : '' }}Карточка ученика
                </template>
            </span>
        </div>

        <div v-if="item.chat_user_id" class="search-result-quick-actions f faic g6">
            <AppButton
                variant="ghost"
                size="sm"
                icon-only
                class="quick-action-btn"
                title="Написать в чат"
                aria-label="Написать в чат"
                @click.stop="emit('chat', item)"
                @keydown.enter.stop
            >
                <AppIcon name="chat" size="18" />
            </AppButton>
        </div>

        <AppBadge
            v-if="variant === 'spotlight'"
            variant="primary"
            size="lg"
            pill
            class="search-result-type-badge"
        >
            {{ item.roleLabel || typeLabel }}
        </AppBadge>
        <AppIcon
            v-else
            name="back-arrow"
            size="20"
            class="icon-border-line search-result-arrow rotate-180"
        />
    </div>
</template>

<script setup>
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { getSearchResultIcon, getSearchResultLabel } from '@/shared/lib/searchResultMeta.js'

const props = defineProps({
    item: {
        type: Object,
        required: true
    },
    variant: {
        type: String,
        default: 'view',
        validator: (val) => ['view', 'spotlight'].includes(val)
    },
    isSelected: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['select', 'chat'])

const iconName = computed(() => getSearchResultIcon(props.item?.type))
const typeLabel = computed(() => getSearchResultLabel(props.item?.type))

const shouldShowAvatar = computed(() => {
    if (props.variant === 'spotlight') {
        return true
    }
    return ['student', 'parent', 'admin'].includes(props.item?.type)
})

</script>
<style scoped>
.search-result-item {
    min-height: var(--control-height-medium);
    gap: var(--gap-8);
    padding: var(--padding-4) var(--padding-12);
    border-radius: 0;
    cursor: pointer;
    transition: background-color var(--motion-duration-standard) var(--motion-ease-standard);
}

.search-result-item:not(:last-child) {
    box-shadow: inset 0 -1px 0 var(--divider-color);
}

.search-result-item.is-selected {
    background-color: var(--surface-selected);
}

@media (hover: hover) and (pointer: fine) {
    .search-result-item:not(.is-selected):hover {
        background-color: var(--control-hover-tint);
    }
}

.search-result-item:focus-visible { outline: 2px solid var(--focus-ring-color); outline-offset: -2px; }
.search-result-content { min-width: 0; }
.search-result-title, .search-result-subtitle { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.search-result-title {
    font-size: var(--font-size-14);
    font-weight: 500;
    color: var(--interactive-color);
}

.search-result-subtitle {
    font-size: var(--font-size-12);
    color: var(--text__gray);
}

.search-result-quick-actions {
    opacity: 1;
    visibility: visible;
}

.search-result-avatar-box {
    border-radius: 100%;
    overflow: visible;
    background: var(--surface-primary);
    position: relative;
}

.search-result-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.search-result-type-badge, .search-result-quick-actions { flex-shrink: 0; }

.search-result-role-label {
    font-size: var(--font-size-12);
    color: var(--text__gray);
    font-weight: normal;
    margin-left: var(--padding-8);
}

.search-result-item .text-gray {
    color: var(--text__gray);
}

.search-result-item .icon-main-color {
    color: var(--interactive-color);
}

.search-result-item .icon-border-line {
    color: var(--border__line);
}
</style>
