<script setup>
import './mobile-list.css'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

defineProps({
    compact: Boolean,
    title: {
        type: String,
        default: ''
    },
    isOpen: {
        type: Boolean,
        default: false
    },
    hasBrokenRecord: {
        type: Boolean,
        default: false
    },
    statusDot: {
        type: String, // 'present', 'absent', or null
        default: null
    }
})

const emit = defineEmits(['toggle'])
</script>

<template>
    <div class="mobile__group__dropdown w-100" :class="{ 'has-broken-record': hasBrokenRecord }">
        <div :class="['dropdown', isOpen ? 'dropdown__open' : 'dropdown__close']" class="w-100">
            <div
                @click="emit('toggle', $event)"
                class="dropdown__button w-100 f faic fjcsb pointer"
                :class="compact ? 'h-44 g6' : 'h-80'"
                role="button"
                tabindex="0"
                :aria-expanded="isOpen"
                @keydown.enter.self.prevent="emit('toggle', $event)"
                @keydown.space.self.prevent="emit('toggle', $event)"
            >
                <slot name="header">
                    <div class="f faic g12">
                        <span class="f-s-20 font-weight-600 dropdown-student-name text-left">
                            {{ title }}
                            <span
                                v-if="hasBrokenRecord"
                                class="student-record-broken-star"
                                title="Побит рекорд! ★"
                                >★</span
                            >
                        </span>
                    </div>
                </slot>
                <div class="f faic g6">
                    <div @click.stop class="f faic">
                        <slot name="header-actions" />
                    </div>
                    <div class="radio__check__status" v-if="statusDot">
                        <span :class="['attendance-status-dot', statusDot]" />
                    </div>
                    <AppIcon
                        name="arrow-down"
                        color="var(--interactive-color)"
                        class="chevron-icon"
                        :class="{ 'rotate-180': isOpen }"
                    />
                </div>
            </div>
            <div
                v-if="isOpen"
                class="dropdown__menu f fdc w-100 scrollbar"
                :class="compact ? 'g6' : 'p-24 g12 select__status'"
            >
                <slot />
            </div>
        </div>
    </div>
</template>
<style scoped>
.dropdown__button > .f:first-child {
    min-width: 0;
    flex: 1 1 auto;
    width: auto;
}

.dropdown__button .icon {
    transition: transform var(--transition-duration) var(--motion-ease-in-out);
}

.dropdown__button > .f:last-child {
    margin-left: auto;
    flex: 0 0 auto;
    width: auto;
    overflow: visible;
    justify-content: flex-end;
}

.dropdown-student-name {
    display: block;
    color: var(--interactive-color);
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.student-record-broken-star {
    color: var(--status-warning);
}

.dropdown__button :deep(svg) {
    transform: none;
}

.dropdown__open .dropdown__button > .f:last-child > :deep(svg:nth-last-child(1)) {
    transform: scaleY(-1);
}
</style>
