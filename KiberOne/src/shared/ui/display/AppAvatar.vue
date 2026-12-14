<script setup>
import { ref, computed, watch } from 'vue'
import { useAvatarUrl } from '@/features/profile/composables/useAvatarUrl.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineOptions({ inheritAttrs: false })

const props = defineProps({
    src: {
        type: String,
        default: ''
    },
    name: {
        type: String,
        default: ''
    },
    alt: {
        type: String,
        default: ''
    },
    initials: {
        type: String,
        default: ''
    },
    online: {
        type: [Boolean, null],
        default: null
    },
    showDot: {
        type: Boolean,
        default: false
    },
    size: {
        type: [String, Number],
        default: 'md'
    },
    shape: {
        type: String,
        default: 'circle',
        validator: (val) => ['circle', 'square', 'rounded'].includes(val)
    },
    icon: {
        type: String,
        default: 'lk'
    },
    showFallback: {
        type: Boolean,
        default: true
    },
    user: {
        type: Object,
        default: null
    },
    wrapClass: {
        type: [String, Array, Object],
        default: ''
    },
    avatarClass: {
        type: [String, Array, Object],
        default: ''
    },
    dotClass: {
        type: [String, Array, Object],
        default: ''
    }
})

const emit = defineEmits(['error', 'click'])

const { getAvatarUrl } = useAvatarUrl()
const hasAvatarError = ref(false)

const effectiveSrc = computed(() => {
    if (props.src) return props.src
    if (props.user) {
        return props.user.avatar || props.user.avatar_url || props.user.icon || ''
    }
    return ''
})

const resolvedSrc = computed(() => {
    return effectiveSrc.value ? getAvatarUrl(effectiveSrc.value) : ''
})

watch(
    () => effectiveSrc.value,
    () => {
        hasAvatarError.value = false
    }
)

const effectiveName = computed(() => {
    if (props.name) return props.name
    if (props.user) {
        if (props.user.first_name || props.user.last_name) {
            return `${props.user.first_name || ''} ${props.user.last_name || ''}`.trim()
        }
        return props.user.name || props.user.title || props.user.fullName || ''
    }
    return ''
})

const computedAlt = computed(() => {
    return props.alt || effectiveName.value || 'Аватар'
})

const computedInitials = computed(() => {
    if (props.initials) return props.initials.trim().toUpperCase()

    const raw = effectiveName.value.trim()
    if (!raw) return ''

    const parts = raw.split(/\s+/).filter(Boolean)
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase()
    }
    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase()
    }
    return ''
})

const isOnline = computed(() => {
    if (props.online !== null && props.online !== undefined) {
        return Boolean(props.online)
    }
    if (props.user && (props.user.online !== undefined || props.user.is_online !== undefined)) {
        return Boolean(props.user.online ?? props.user.is_online)
    }
    return null
})

const hasDot = computed(() => {
    return props.showDot || isOnline.value !== null
})

const isNumericSize = computed(() => {
    return typeof props.size === 'number' || (typeof props.size === 'string' && /^\d+(px)?$/.test(props.size))
})

const numericSizePx = computed(() => {
    if (!isNumericSize.value) return null
    return String(props.size).replace('px', '')
})

const sizeClass = computed(() => {
    if (isNumericSize.value) return ''
    return `app-avatar--${props.size}`
})

const sizeStyle = computed(() => {
    if (!isNumericSize.value) return {}
    const px = `${numericSizePx.value}px`
    return {
        width: px,
        height: px,
        minWidth: px,
        minHeight: px
    }
})

const hasValidImage = computed(() => {
    return Boolean(resolvedSrc.value) && !hasAvatarError.value
})

const handleImageError = (event) => {
    hasAvatarError.value = true
    emit('error', event)
}
</script>

<template>
    <div
        class="user-avatar-wrap app-avatar"
        :class="[
            sizeClass,
            `app-avatar--${shape}`,
            {
                small: size === 'sm',
                'has-image': hasValidImage,
                'no-image': !hasValidImage
            },
            wrapClass,
            $attrs.class
        ]"
        :style="[sizeStyle, $attrs.style]"
        v-bind="$attrs"
        @click="emit('click', $event)"
    >
        <img
            v-if="hasValidImage"
            :src="resolvedSrc"
            :alt="computedAlt"
            class="user-avatar app-avatar-img"
            :class="avatarClass"
            @error="handleImageError"
        />

        <span
            v-else-if="computedInitials"
            class="avatar-initials app-avatar-initials f faic fjcc"
        >
            <slot name="initials">{{ computedInitials }}</slot>
        </span>

        <span
            v-else-if="showFallback"
            class="app-avatar-fallback f faic fjcc"
        >
            <slot name="fallback">
                <AppIcon :name="icon" class="avatar-fallback-icon" />
            </slot>
        </span>

        <slot />

        <slot name="dot">
            <span
                v-if="hasDot"
                class="online-indicator-dot app-avatar-dot"
                :class="[
                    dotClass,
                    {
                        'is-online': isOnline === true,
                        'is-offline': isOnline === false
                    }
                ]"
            />
        </slot>
    </div>
</template>

<style scoped></style>
