<script setup>
import AvatarImage from '@/features/profile/components/AvatarImage.vue'

defineProps({
    avatarSrc: { type: String, default: '' },
    avatarAlt: { type: String, default: 'Аватар' },
    avatarSize: { type: Number, default: 34 },
    isOnline: { type: Boolean, default: false },
    showPresence: { type: Boolean, default: true },
    name: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    initials: { type: String, default: '' },
    direction: { type: String, default: 'row' }, // 'row' for header, 'column' for profile hero
    isInteractive: { type: Boolean, default: false }
})

const emit = defineEmits(['click'])
</script>

<template>
    <component
        :is="isInteractive ? 'button' : 'div'"
        type="button"
        :class="[
            'chat-identity-header f',
            direction === 'column' ? 'fdc faic fjcc g12' : 'faic g6',
            isInteractive ? 'pointer' : ''
        ]"
        @click="isInteractive ? emit('click') : null"
    >
        <div
            :class="[
                'chat-identity-avatar-container f faic fjcc relative',
                direction === 'column' ? 'chat-profile-avatar' : 'chat-header-avatar-container'
            ]"
        >
            <AvatarImage
                :src="avatarSrc"
                :alt="avatarAlt"
                :size="avatarSize"
                :img-class="
                    direction === 'column' ? 'chat-profile-avatar-img' : 'chat-header-avatar-img'
                "
                :show-fallback="direction !== 'column'"
            />
            <span v-if="direction === 'column' && !avatarSrc" class="chat-profile-initials">{{
                initials
            }}</span>
            <span
                v-if="showPresence && direction === 'column'"
                :class="['chat-profile-online-dot', { active: isOnline }]"
            />
            <span
                v-else-if="showPresence"
                class="chat-header-online-dot"
                :style="{ background: isOnline ? 'var(--green)' : 'var(--gray)' }"
            />
        </div>

        <div
            :class="[
                'chat-identity-text f fdc',
                direction === 'column' ? 'faic g6 chat-profile-title' : ''
            ]"
        >
            <component :is="direction === 'column' ? 'h1' : 'b'">{{ name }}</component>
            <p>
                <slot name="subtitle">{{ subtitle }}</slot>
            </p>
        </div>
    </component>
</template>
