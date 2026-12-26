<script setup>
import AppSectionHeader from '@/shared/ui/display/AppSectionHeader.vue'
import { computed } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const documentKey = computed(() => route.meta.legalDocument || 'privacy')
const operatorName = 'Новикова Алёна Михайловна'
const operatorEmail = 'journal-kiber-one@journal-kiber-one.ru'

const documents = [
    {
        key: 'privacy',
        route: '/privacy-policy',
        label: 'Политика конфиденциальности',
        icon: 'security',
        summary:
            'Как система собирает, хранит и защищает персональные данные пользователей и на каких основаниях их обрабатывает.',
        sections: [
            {
                icon: 'security',
                title: 'Общие положения',
                text: `Оператор — ${operatorName}. Политика описывает обработку данных в системе и адрес связи по вопросам обработки — ${operatorEmail}.`
            },
            {
                icon: 'files',
                title: 'Какие данные обрабатываются',
                text: 'Контактные и учебные данные, а также технические сведения для защиты аккаунта; пароли хранятся только в виде хешей, биометрия не используется.'
            },
            {
                icon: 'task',
                title: 'Цели и основания обработки',
                text: 'Данные нужны для аккаунта, учебного процесса, связи и уведомлений; основания — согласие субъекта, соглашение и требования закона.'
            },
            {
                icon: 'chat',
                title: 'Переписка и звонки',
                text: 'Система хранит сообщения и вложения для показа истории чата. Для связи участников звонка сервер обрабатывает данные о вызове и технические данные соединения. Звук и видео передаются через WebRTC. В настройках можно отдельно отключить личные сообщения, входящие звонки и показ статуса в сети.'
            },
            {
                icon: 'clock',
                title: 'Порядок, сроки и защита',
                text: 'Обработка автоматизированная и смешанная, доступ — по ролям; хранение не дольше целей, после их прекращения данные удаляются или обезличиваются.'
            },
            {
                icon: 'send',
                title: 'Передача данных',
                text: 'Провайдерам — только в необходимом объёме на законных основаниях; государственным органам — в случаях, предусмотренных законом.'
            },
            {
                icon: 'user-check',
                title: 'Права пользователя',
                text: 'Можно запросить сведения об обработке, уточнить, заблокировать или удалить данные, отозвать согласие и обжаловать действия оператора.'
            }
        ]
    },
    {
        key: 'agreement',
        route: '/user-agreement',
        label: 'Пользовательское соглашение',
        icon: 'files',
        summary:
            'Условия работы с системой: аккаунт и доступ, правила поведения, ответственность сторон и порядок обращений.',
        sections: [
            {
                icon: 'files',
                title: 'Предмет соглашения',
                text: 'Система даёт инструменты учебного процесса, сообщений, звонков, файлов и уведомлений; использование означает согласие с условиями.'
            },
            {
                icon: 'lk',
                title: 'Аккаунт и доступ',
                text: 'Пользователь бережёт пароль и сообщает о компрометации; за несовершеннолетних в предусмотренных законом случаях действует представитель.'
            },
            {
                icon: 'check-circle',
                title: 'Правила использования',
                text: 'Запрещены обход доступа, выдача себя за другое лицо, вредоносные и незаконные материалы; права на загруженное остаются у пользователя.'
            },
            {
                icon: 'chat',
                title: 'Общение в чатах и звонках',
                text: 'Уважайте границы собеседника. Перед записью разговора или передачей переписки другим людям получите согласие участников.'
            },
            {
                icon: 'clock-off',
                title: 'Ограничение доступа',
                text: 'Доступ может быть временно ограничен для техработ, защиты пользователей или при нарушении условий, без необоснованных ограничений.'
            },
            {
                icon: 'mail-placeholder',
                title: 'Ответственность и обращения',
                text: `Стороны отвечают в пределах законодательства РФ; споры стремятся урегулировать перепиской, претензии направляются на ${operatorEmail}.`
            }
        ]
    },
    {
        key: 'consent',
        route: '/personal-data-consent',
        label: 'Согласие на обработку данных',
        icon: 'task',
        summary:
            'Отдельное согласие субъекта данных или законного представителя на обработку персональных данных в целях системы.',
        sections: [
            {
                icon: 'files',
                title: 'Что охватывает согласие',
                text: 'Свободное и конкретное согласие на обработку данных из Политики конфиденциальности: сбор, хранение, уточнение, использование и уничтожение.'
            },
            {
                icon: 'task',
                title: 'Цели обработки',
                text: 'Создание и защита аккаунта, организация обучения, связь участников, учёт посещаемости и результатов, уведомления и требования закона.'
            },
            {
                icon: 'clock',
                title: 'Срок и отзыв',
                text: `Согласие действует до целей или отзыва; отзыв направляется на ${operatorEmail} и не влияет на законность обработки до его получения.`
            },
            {
                icon: 'check-circle',
                title: 'Отдельное подтверждение',
                text: 'Публикация текста не заменяет отдельное подтверждение пользователя там, где закон требует согласия.'
            }
        ]
    },
    {
        key: 'cookies',
        route: '/cookie-policy',
        label: 'Политика cookies',
        icon: 'settings',
        summary: 'Какие cookie и хранилище браузера использует система и как управлять ими.',
        sections: [
            {
                icon: 'list',
                title: 'Что используется',
                text: 'Технические cookie и локальное хранилище: авторизация, защита сессии, тема, меню и другие выбранные настройки.'
            },
            {
                icon: 'security',
                title: 'Обязательные данные',
                text: 'Без обязательных cookie вход и защищённые функции не работают; для рекламного профилирования они не используются.'
            },
            {
                icon: 'settings',
                title: 'Управление',
                text: `Cookie можно удалить или запретить в браузере, но это способно завершить сессию; вопросы принимаются на ${operatorEmail}.`
            }
        ]
    },
    {
        key: 'notifications',
        route: '/notifications-consent',
        label: 'Электронные уведомления',
        icon: 'notification',
        summary: 'Какие сообщения отправляет система и как отказаться от необязательных рассылок.',
        sections: [
            {
                icon: 'notification',
                title: 'Обязательные сообщения',
                text: 'Сообщения о входе, безопасности, восстановлении доступа и заданиях — часть работы системы при наличии законного основания.'
            },
            {
                icon: 'bell',
                title: 'Необязательные рассылки',
                text: `Информационные и рекламные сообщения — только после отдельного согласия; отказаться можно в настройках или на ${operatorEmail}.`
            },
            {
                icon: 'check-circle',
                title: 'Фиксация согласия',
                text: 'Публикация документа не считается согласием: факт согласия система фиксирует отдельно.'
            }
        ]
    }
]

const activeDocument = computed(
    () => documents.find((item) => item.key === documentKey.value) ?? documents[0]
)
</script>

<template>
    <div class="legal-page f fdc g12">
        <AppSectionHeader
            class="legal-page__header"
            stacked
            size="lg"
            title-tag="h1"
            title="Юридическая информация"
            subtitle="Документы изложены сжато: по каждому — суть и ключевые правила. Вопросы по обработке данных — на электронную почту оператора."
        >
            <template #actions>
                <nav
                    class="legal-page__nav f g6 scrollbar scrollbar--hidden"
                    aria-label="Юридические документы"
                >
                    <RouterLink
                        v-for="item in documents"
                        :key="item.key"
                        :to="item.route"
                        class="u__s"
                        :class="{ active: documentKey === item.key }"
                    >
                        {{ item.label }}
                    </RouterLink>
                </nav>
            </template>
        </AppSectionHeader>

        <div class="legal-page__content f fdc g24 scrollbar">
            <p class="legal-page__revision">Редакция от 9 сентября 2026 года</p>

            <article class="legal-document f fdc g12">
                <header class="legal-document__head f faic g12">
                    <span class="legal-document__badge f faic fjcc" aria-hidden="true">
                        <AppIcon :name="activeDocument.icon" :size="20" />
                    </span>
                    <div class="legal-document__titles f fdc g6 min-w-0">
                        <h2 class="legal-document__title">{{ activeDocument.label }}</h2>
                        <p class="legal-document__summary">{{ activeDocument.summary }}</p>
                    </div>
                </header>

                <section
                    v-for="section in activeDocument.sections"
                    :key="section.title"
                    class="legal-document__item f faic g12"
                >
                    <span class="legal-document__badge legal-document__badge--small f faic fjcc" aria-hidden="true">
                        <AppIcon :name="section.icon" :size="20" />
                    </span>
                    <div class="legal-document__body f fdc g6 min-w-0">
                        <h3 class="legal-document__section-title">{{ section.title }}</h3>
                        <p class="legal-document__section-text">{{ section.text }}</p>
                    </div>
                </section>
            </article>

            <footer class="legal-page__footer f fdc g12">
                <p>Оператор: {{ operatorName }}</p>
                <a :href="`mailto:${operatorEmail}`">{{ operatorEmail }}</a>
            </footer>
        </div>
    </div>
</template>
<style scoped>
.legal-page {
    width: 100%;
    height: 100%;
    min-height: 0;
    overflow: hidden;
    color: var(--interactive-color);
    background: var(--surface-primary);
}

.legal-page__header {
    width: 100%;
    flex-shrink: 0;
    padding-bottom: var(--padding-12);
    box-shadow: inset 0 -1px 0 var(--main-color-mutted-2);
}

.legal-page__footer {
    color: var(--blue__white-mutted-7);
}

.legal-page__footer a {
    color: var(--interactive-color);
}

.legal-page__nav {
    flex-wrap: wrap;
    width: 100%;
    padding: var(--padding-4);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.legal-page__content {
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    padding: 0 var(--padding-6) calc(var(--safe-area-inset-bottom) + var(--padding-88)) 0;
    overscroll-behavior: contain;
}

.legal-page__revision {
    width: fit-content;
    margin: 0;
    padding: var(--padding-4) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-12);
    font-weight: 600;
    letter-spacing: 0.02em;
}

.legal-page__nav a {
    padding: var(--padding-8) var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--transparent);
    color: var(--blue__white-mutted-7);
    font-size: var(--font-size-13);
    font-weight: 600;
    line-height: 1.25;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background-color var(--motion-duration-quick) var(--motion-ease-standard),
        color var(--motion-duration-quick) var(--motion-ease-standard),
        box-shadow var(--motion-duration-quick) var(--motion-ease-standard);
}

.legal-page__nav a:hover {
    background: var(--surface-hover);
    color: var(--interactive-color);
}

.legal-page__nav a.active {
    background: var(--main-color);
    color: var(--text-on-accent);
    box-shadow: 0 4px 12px var(--black-solid-mutted-15);
}

.legal-document {
    max-width: 960px;
}

.legal-document__head {
    padding-bottom: var(--padding-12);
    box-shadow: inset 0 -1px 0 var(--main-color-mutted-2);
}

/* Иконки выровнены: единый размер AppIcon, вертикальный центр через flex-контейнер. */
.legal-document__badge {
    flex: 0 0 auto;
    width: 40px;
    height: 40px;
    border-radius: 100%;
    background: var(--surface-subtle);
    color: var(--interactive-color);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.legal-document__badge--small {
    width: 32px;
    height: 32px;
}

.legal-document__title {
    margin: 0;
    color: var(--text-primary);
    font-size: var(--font-size-18);
    line-height: 1.3;
}

.legal-document__summary {
    margin: 0;
    color: var(--text-secondary);
    font-size: var(--font-size-14);
    line-height: 1.6;
}

.legal-document__item {
    padding: var(--padding-12);
    border-radius: var(--ui-radius);
    background: var(--surface-subtle);
    box-shadow: inset 0 0 0 1px var(--main-color-mutted-2);
}

.legal-document__section-title {
    margin: 0;
    color: var(--text-primary);
    font-size: var(--font-size-14);
    font-weight: 600;
    line-height: 1.3;
}

.legal-document__section-text {
    margin: 0;
    color: var(--text-secondary);
    font-size: var(--font-size-13);
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.legal-page__footer {
    padding-top: var(--padding-6);
    font-size: var(--font-size-13);
}

@container page (max-width: 768px) {
    .legal-page {
        height: auto;
        flex: 1 1 auto;
        min-height: 0;
        display: flex;
        flex-direction: column;
    }

    .legal-page__nav {
        flex-wrap: nowrap;
        overflow-x: auto;
        max-width: 100%;
        -webkit-overflow-scrolling: touch;
    }

    .legal-page__nav a {
        flex: 0 0 auto;
        white-space: nowrap;
    }

    .legal-page__content {
        padding: 0 var(--padding-2) calc(var(--safe-area-inset-bottom) + var(--padding-84)) 0;
    }
}
</style>