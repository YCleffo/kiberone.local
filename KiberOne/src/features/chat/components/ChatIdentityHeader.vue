<script setup>
import AppAvatar from '@/shared/ui/display/AppAvatar.vue'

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
            isInteractive ? 'pointer u__s' : ''
        ]"
        @click="isInteractive ? emit('click') : null"
    >
        <AppAvatar
            :src="avatarSrc"
            :alt="avatarAlt"
            :initials="direction === 'column' ? initials : ''"
            :size="avatarSize"
            :online="showPresence ? isOnline : null"
            :show-fallback="direction !== 'column'"
            :wrap-class="
                direction === 'column' ? 'chat-profile-avatar' : 'chat-header-avatar-container'
            "
            :dot-class="
                direction === 'column' ? 'chat-profile-online-dot' : 'chat-header-online-dot'
            "
        />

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