<script setup>
import { computed, ref, useAttrs, useSlots } from 'vue'

const attrs = useAttrs()
const slots = useSlots()
const rootRef = ref(null)

defineExpose({
    focus: () => rootRef.value?.focus?.(),
    blur: () => rootRef.value?.blur?.(),
    // Позиционирование всплывающих слоёв по кнопке (меню действий и т.п.).
    getBoundingClientRect: () => rootRef.value?.getBoundingClientRect?.()
})

const props = defineProps({
    variant: {
        type: String,
        default: 'unstyled' // custom controls keep their feature-specific geometry
    },
    size: {
        type: String,
        default: 'md' // sm, md, lg
    },
    type: {
        type: String,
        default: 'button'
    },
    loading: {
        type: Boolean,
        default: false
    },
    disabled: {
        type: Boolean,
        default: false
    },
    to: {
        type: [String, Object],
        default: null
    },
    href: {
        type: String,
        default: null
    },
    icon: {
        type: String,
        default: null
    },
    iconSize: {
        type: [String, Number],
        default: 24
    },
    iconPosition: {
        type: String,
        default: 'left' // left | right
    },
    block: {
        type: Boolean,
        default: false
    },
    iconOnly: {
        type: Boolean,
        default: false
    }
})

const isComponent = computed(() => {
    if (props.to) return 'router-link'
    if (props.href) return 'a'
    return 'button'
})

const componentProps = computed(() => {
    if (props.to) return { to: props.to }
    if (props.href) return { href: props.href }
    return { type: props.type, disabled: props.disabled || props.loading }
})

const preventDisabledLink = event => {
    if ((props.to || props.href) && (props.disabled || props.loading)) {
        event.preventDefault()
        event.stopImmediatePropagation()
    }
}

const computedAriaLabel = computed(() => {
    if (attrs['aria-label']) return attrs['aria-label']
    if (attrs.title && props.icon && !slots.default) return attrs.title
    return undefined
})
</script>

<template>
    <component
        :is="isComponent"
        ref="rootRef"
        v-bind="componentProps"
        :tabindex="(to || href) && (disabled || loading) ? -1 : attrs.tabindex"
        :aria-disabled="disabled || loading ? 'true' : undefined"
        :aria-label="computedAriaLabel"
        @click.capture="preventDisabledLink"
        v-vibrate
        class="btn"
        :class="[
            `btn--${variant}`,
            `btn--${size}`,
            {
                'is-loading': loading,
                'is-disabled': disabled || loading,
                'btn--block': block,
                'btn--icon-only': iconOnly,
                pointer: !disabled && !loading
            }
        ]"
    >
        <AppSpinner v-if="loading" class="btn__spinner" aria-hidden="true" />
        <template v-else>
            <slot name="icon-left">
                <AppIcon
                    v-if="icon && iconPosition === 'left'"
                    :name="icon"
                    :size="iconSize"
                    class="btn__icon btn__icon--left"
                    aria-hidden="true"
                />
            </slot>

            <slot v-if="$slots.default" />

            <slot name="icon-right">
                <AppIcon
                    v-if="icon && iconPosition === 'right'"
                    :name="icon"
                    :size="iconSize"
                    class="btn__icon btn__icon--right"
                    aria-hidden="true"
                />
            </slot>
        </template>
    </component>
</template>

<style scoped>
.btn {
    min-width: 0;
    letter-spacing: 0;
    cursor: pointer;
    user-select: none;
}

.btn:not(.btn--unstyled) {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: var(--control-gap);
    padding-inline: var(--control-padding-inline);
    border-radius: var(--ui-radius);
    box-shadow: none;
    color: var(--button-text, var(--text-on-accent));
    font-weight: 500;
    font-family: var(--kiberone-font-family);
    line-height: 1;
    text-align: center;
    text-transform: uppercase;
    white-space: nowrap;
    min-height: var(--control-height-medium);
    transition:
        background-color var(--motion-duration-standard) var(--motion-ease-standard),
        color var(--motion-duration-standard) var(--motion-ease-standard),
        box-shadow var(--motion-duration-standard) var(--motion-ease-standard),
        opacity var(--motion-duration-standard) var(--motion-ease-standard);
}

.btn.btn--icon-only:not(.btn--unstyled) {
    --icon-button-default-size: var(--control-height-medium);
    --icon-button-final-size: var(--icon-button-size, var(--icon-button-default-size));
    width: var(--icon-button-final-size);
    height: var(--icon-button-final-size);
    min-height: var(--icon-button-final-size);
    flex: 0 0 var(--icon-button-final-size);
    padding: 0;
    aspect-ratio: 1 / 1;
    border-radius: 100%;
}

.btn.btn--icon-only.btn--sm:not(.btn--unstyled) {
    --icon-button-default-size: var(--control-height-small);
}

.btn.btn--icon-only.btn--lg:not(.btn--unstyled) {
    --icon-button-default-size: var(--control-height-large);
}

.btn--sm:not(.btn--unstyled) {
    min-height: var(--control-height-small);
    font-size: var(--font-size-10);
}

.btn--md:not(.btn--unstyled) {
    min-height: var(--control-height-medium);
    font-size: var(--font-size-12);
}

.btn--lg:not(.btn--unstyled) {
    min-height: var(--control-height-large);
    font-size: var(--font-size-14);
}

.btn--block {
    width: 100%;
}

.btn--primary {
    background-color: var(--accent-color);
    --button-text: var(--text-on-interactive);
}

.btn--secondary {
    background-color: var(--surface-primary);
    --button-text: var(--interactive-color);
}

.btn--danger {
    background-color: var(--status-danger-fill);
}

.btn--success {
    background-color: var(--status-success);
    --button-text: var(--text-on-success);
}

.btn--ghost {
    background-color: var(--transparent);
    --button-text: var(--interactive-color);
}

.btn:not(.btn--unstyled).active,
.btn:not(.btn--unstyled).selected {
    background-color: var(--surface-selected);
    box-shadow: inset 0 0 0 1px var(--interactive-color);
    color: var(--interactive-color);
}

.btn.btn--secondary {
    box-shadow: inset 0 0 0 1px var(--border-control);
}

.btn.btn--outline {
    background-color: var(--surface-primary);
    --button-text: var(--interactive-color);
    box-shadow: inset 0 0 0 2px var(--interactive-color);
}

@media (hover: hover) and (pointer: fine) {
    .btn--secondary:not(:disabled, .is-disabled, .active, .selected):hover,
    .btn--outline:not(:disabled, .is-disabled, .active, .selected):hover {
        background-color: color-mix(in srgb, var(--text-primary) 7%, var(--surface-primary));
    }

    .btn--ghost:not(:disabled, .is-disabled, .active, .selected):hover {
        background-color: var(--control-hover-tint);
    }

    :where(.btn--unstyled:not(:disabled, .is-disabled, .active, .selected, .nav__link, .app-tabs__item, .app-select-trigger)):hover {
        background-image: linear-gradient(var(--control-hover-overlay), var(--control-hover-overlay));
    }

    .btn--primary:not(:disabled, .is-disabled, .active, .selected):hover {
        background-color: color-mix(in srgb, var(--accent-color) 91%, var(--text-on-interactive));
    }

    .btn--danger:not(:disabled, .is-disabled, .active, .selected):hover {
        background-color: color-mix(in srgb, var(--status-danger-fill) 91%, var(--text-on-accent));
    }

    .btn--success:not(:disabled, .is-disabled, .active, .selected):hover {
        background-color: color-mix(in srgb, var(--status-success) 91%, var(--text-on-success));
    }
}

.btn:focus-visible {
    outline: 2px solid var(--focus-ring-color);
    outline-offset: 2px;
}

.btn:disabled,
.btn.is-disabled,
.btn.is-loading {
    cursor: not-allowed;
    opacity: 0.55;
}

.btn__icon,
.btn__spinner {
    flex: 0 0 auto;
}
</style>
