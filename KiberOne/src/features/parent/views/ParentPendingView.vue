<script setup>
import { useParentStore } from '@/features/parent/stores/parentStore.js'
import AppIcon from '@/shared/ui/system/AppIcon.vue'

const parentStore = useParentStore()

const handleLogout = async () => {
    await parentStore.logout()
}
</script>

<template>
    <div class="parent-scope parent-pending-page f faic fjcc w-100">
        <div class="parent-pending-card f fdc faic g24 w-100">
            <div class="parent-pending-icon f faic fjcc">
                <AppIcon name="clock" color="var(--blue__white)" size="40" />
            </div>

            <h2>Заявка в обработке</h2>

            <p>
                Здравствуйте, {{ parentStore.parent?.first_name }}!<br /><br />
                Ваш аккаунт находится на проверке у администратора. Мы пришлём уведомление, как
                только заявка будет подтверждена и вы получите доступ к дневнику вашего ребёнка.
            </p>

            <AppButton variant="danger" class="w-100 h-55" @click="handleLogout"
                >Выйти из аккаунта</AppButton
            >
        </div>
    </div>
</template>

<style scoped>
.parent-scope {
    --parent-surface: var(--white__gray);
    --parent-surface-soft: var(--white-mutted-1);
    --parent-surface-muted: var(--white-mutted-2);
    --parent-text: var(--blue__white);
    --parent-text-muted: var(--white-mutted-3);
    --parent-accent: var(--main-color);
    --parent-danger: var(--red);
    --parent-on-accent: var(--white);
    color: var(--parent-text);
}

.parent-pending-page {
    min-height: 100dvh;
    padding: var(--padding-24);
    background: var(--bg, var(--surface-primary));
}

.parent-pending-card {
    background: var(--parent-surface);
    color: var(--parent-text);
    box-shadow: 0 12px 28px var(--black-mutted-1);
    max-width: 620px;
    padding: var(--padding-24);
    border-radius: var(--border-radius-30);
    text-align: center;
}

.parent-pending-card h2 {
    color: var(--parent-text);
}

.parent-pending-card p {
    margin: 0;
    color: var(--parent-text-muted);
    line-height: 1.45;
}

.parent-pending-icon {
    width: 88px;
    height: 88px;
    border-radius: var(--border-radius-100, 100px);
    background: var(--parent-surface-soft);
    color: var(--parent-text);
}

@media (max-width: 768px) {
    .parent-pending-page .parent-pending-card {
        padding: var(--padding-24);
        border-radius: var(--border-radius-20, 20px);
    }
}
</style>
