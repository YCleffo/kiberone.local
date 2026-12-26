<script setup>
import AppButton from '@/shared/ui/actions/AppButton.vue'

defineProps({
    open: Boolean,
    mobile: Boolean,
    label: { type: String, required: true }
})
</script>

<template>
    <AppButton
        :class="mobile ? 'mobile-menu-toggle' : 'nav__right__box'"
        :aria-expanded="open"
        :aria-label="label"
        :title="label"
        aria-controls="app-navigation"
    >
        <slot />
        <span class="menu-toggle-icon" aria-hidden="true">
            <span />
            <span />
            <span />
        </span>
    </AppButton>
</template>

<style scoped>
.menu-toggle-icon {
    position: relative;
    flex: 0 0 24px;
    width: 24px;
    height: 24px;
}

.menu-toggle-icon span {
    position: absolute;
    top: calc(50% - 1px);
    left: calc(50% - 10px);
    width: 20px;
    height: 2px;
    border-radius: var(--ui-pill-radius);
    background-color: currentColor;
    transition:
        transform var(--app-transition-speed) var(--motion-ease-balanced),
        opacity var(--motion-duration-quick) var(--motion-ease-standard);
}

.menu-toggle-icon span:first-child {
    transform: translateY(-6px);
}

.menu-toggle-icon span:last-child {
    transform: translateY(6px);
}

[aria-expanded='true'] .menu-toggle-icon span:first-child {
    transform: rotate(45deg);
}

[aria-expanded='true'] .menu-toggle-icon span:nth-child(2) {
    opacity: 0;
    transform: scaleX(0);
}

[aria-expanded='true'] .menu-toggle-icon span:last-child {
    transform: rotate(-45deg);
}

.nav__right__box {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: var(--gap-12);
    padding-inline: var(--padding-16) var(--padding-12);
    text-align: left;
}

.nav__right__box .menu-toggle-icon {
    flex-basis: var(--control-height-medium);
    margin-left: auto;
}

.mobile-menu-toggle {
    position: fixed;
    bottom: var(--mobile-action-bottom);
    left: var(--mobile-action-inset);
    width: var(--control-height-medium);
    height: var(--control-height-medium);
    display: grid;
    place-items: center;
    padding: 0;
    border-radius: var(--ui-radius);
    background-color: var(--main-color);
    color: var(--text-on-accent);
    box-shadow: var(--shadow-elevation-medium);
    z-index: var(--z-mobile-menu-toggle);
    transition: box-shadow var(--motion-duration-standard) var(--motion-ease-standard);
}

.mobile-menu-toggle[aria-expanded='true'] {
    box-shadow: none;
}

.btn:focus-visible {
    outline: 2px solid var(--focus-ring-color);
    outline-offset: -3px;
}
</style>
