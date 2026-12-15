<template>
    <div
        class="search-result-item"
        :class="[`search-result-item--${variant}`, { 'is-selected': isSelected }]"
        role="button"
        tabindex="0"
        @click="emit('select', item)"
        @keydown.enter.prevent="emit('select', item)"
    >
        <AppAvatar
            v-if="shouldShowAvatar"
            :src="item.avatar"
            :alt="item.title || 'Avatar'"
            :online="item.is_online"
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
            </span>
        </div>

        <div class="search-result-quick-actions f faic g6">
            <AppButton
                v-if="hasChatAction"
                class="quick-action-btn pointer f faic fjcc"
                title="Написать в чат"
                aria-label="Написать в чат"
                @click.stop="handleQuickAction('chat')"
            >
                <AppIcon name="chat" size="18" />
            </AppButton>
            <AppButton
                v-if="item.phone"
                class="quick-action-btn pointer f faic fjcc"
                title="Позвонить"
                aria-label="Позвонить"
                @click.stop="handleQuickAction('call')"
            >
                <AppIcon name="call-audio" size="18" />
            </AppButton>
        </div>

        <AppBadge v-if="variant === 'spotlight'" class="search-result-type-badge">
            {{ item.roleLabel || typeLabel }}
        </AppBadge>
        <AppIcon v-else name="back-arrow" size="20" class="icon-border-line search-result-arrow" />
    </div>
</template>

<script setup>
import { computed } from 'vue'
import AppIcon from '@/shared/ui/system/AppIcon.vue'
import { getSearchResultIcon, getSearchResultLabel } from '@/app/search/searchResultMeta.js'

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
    },
    showAvatarAlways: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['select', 'quick-action'])

const iconName = computed(() => getSearchResultIcon(props.item?.type))
const typeLabel = computed(() =>
    getSearchResultLabel(props.item?.type, { full: props.variant === 'view' })
)

const hasChatAction = computed(() => {
    return ['student', 'parent', 'admin'].includes(props.item?.type)
})

const shouldShowAvatar = computed(() => {
    if (props.variant === 'spotlight' || props.showAvatarAlways) {
        return true
    }
    return ['student', 'parent', 'admin'].includes(props.item?.type)
})

const handleQuickAction = (action) => {
    emit('quick-action', { item: props.item, action })
}
</script>
<style scoped>
.search-result-item {
    display: flex;
    align-items: center;
    gap: var(--gap-12);
    cursor: pointer;
    transition: background-color var(--motion-duration-standard) var(--motion-ease-standard);
}

.search-result-item--view {
    padding: var(--padding-12);
    box-shadow: inset 0 -1px 0 var(--border__line);
}

.search-result-item--spotlight {
    padding: var(--padding-12) var(--padding-12);
    border-radius: 12px;
}

.search-result-item:hover,
.search-result-item.is-selected {
    background-color: var(--main-color-mutted-1);
}

.search-result-title {
    font-size: 16px;
    font-weight: 500;
    color: var(--blue__white);
}

.search-result-subtitle {
    font-size: 13px;
    color: var(--text__gray);
}

.search-result-quick-actions {
    opacity: 0;
    visibility: hidden;
    transition:
        opacity var(--motion-duration-standard) var(--motion-ease-standard),
        visibility var(--motion-duration-standard) var(--motion-ease-standard);
}

.search-result-item:hover .search-result-quick-actions {
    opacity: 1;
    visibility: visible;
}

.quick-action-btn {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: var(--bg-body);
    color: var(--interactive-color);
    transition:
        background var(--motion-duration-standard),
        color var(--motion-duration-standard);
}

.quick-action-btn:hover {
    background: var(--main-color);
    color: var(--white);
}

.search-result-avatar-box {
    width: 40px;
    height: 40px;
    min-width: 40px;
    border-radius: 50%;
    overflow: hidden;
    background: var(--bg-body);
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
}

.search-result-item--spotlight .search-result-avatar-box {
    width: 44px;
    height: 44px;
    min-width: 44px;
    background-color: var(--main-color-mutted-1);
}

.search-result-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.search-result-online-indicator {
    position: absolute;
    bottom: 0;
    right: 0;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background-color: var(--interactive-color);
    box-shadow: inset 0 0 0 2px var(--bg-body);
}

.search-result-role-label {
    font-size: 12px;
    color: var(--text__gray);
    font-weight: normal;
    margin-left: 8px;
}

.search-result-arrow {
    transform: rotate(180deg);
}

.search-result-type-badge {
    font-size: 12px;
    background-color: var(--interactive-color);
    color: var(--white);
    padding: var(--padding-6) var(--padding-12);
    border-radius: 12px;
    white-space: nowrap;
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
