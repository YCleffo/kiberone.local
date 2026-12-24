<script setup>
import AppSectionHeader from '@/shared/ui/display/AppSectionHeader.vue'
import { computed } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const documentKey = computed(() => route.meta.legalDocument || 'privacy')
const operatorName = 'Новикова Алёна Михайловна'
const operatorEmail = 'journal-kiber-one@journal-kiber-one.ru'
const website = 'https://journal-kiber-one.ru'

const documents = [
    { key: 'privacy', route: '/privacy-policy', label: 'Политика конфиденциальности' },
    { key: 'agreement', route: '/user-agreement', label: 'Пользовательское соглашение' },
    { key: 'consent', route: '/personal-data-consent', label: 'Согласие на обработку данных' },
    { key: 'cookies', route: '/cookie-policy', label: 'Политика cookies' },
    { key: 'notifications', route: '/notifications-consent', label: 'Электронные уведомления' }
]
</script>

<template>
    <div class="legal-page f fdc g12">
        <AppSectionHeader class="legal-page__header" stacked>
            <template #heading><p>Редакция от 9 сентября 2026 года</p></template>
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
            <article v-if="documentKey === 'privacy'" class="legal-document f fdc g24">
                <section>
                    <h2>1. Общие положения</h2>
                    <p>
                        Настоящая политика определяет порядок обработки и защиты персональных данных
                        в информационной системе «Дневник KiberOne» на сайте {{ website }}.
                    </p>
                    <p>
                        Оператор: {{ operatorName }}. По вопросам обработки данных и реализации прав
                        субъекта можно обратиться по адресу {{ operatorEmail }}.
                    </p>
                    <p>
                        Политика применяется к ученикам, их законным представителям, сотрудникам и
                        иным пользователям системы.
                    </p>
                </section>
                <section>
                    <h2>2. Какие данные обрабатываются</h2>
                    <p>
                        Оператор может обрабатывать фамилию, имя, дату рождения, адрес электронной
                        почты, роль, учебную группу, сведения о посещаемости, заданиях и результатах
                        обучения, аватар, сообщения и вложения, записи о действиях, а также
                        сведения, которые пользователь самостоятельно сообщает в системе.
                    </p>
                    <p>
                        Для защиты аккаунта обрабатываются IP-адрес, сведения о браузере,
                        операционной системе и устройстве, время входа, идентификаторы и состояние
                        сессий, технические журналы и примерное местоположение, определяемое по IP.
                        Пароли хранятся только в виде стойких криптографических хешей.
                    </p>
                    <p>
                        Фотография профиля не используется для биометрической идентификации.
                        Специальные категории данных не запрашиваются, если иное прямо не требуется
                        законом или отдельным сценарием с надлежащим основанием.
                    </p>
                </section>
                <section>
                    <h2>3. Цели и основания обработки</h2>
                    <p>
                        Данные нужны для регистрации и ведения аккаунта, организации учебного
                        процесса, связи между участниками, проверки заданий, учета посещаемости,
                        работы чатов, отправки сервисных уведомлений, восстановления доступа,
                        предотвращения нарушений и исполнения требований закона.
                    </p>
                    <p>
                        Основаниями являются согласие субъекта или законного представителя,
                        исполнение соглашения с пользователем, осуществление прав и законных
                        интересов оператора при соблюдении прав пользователя, а также обязанности,
                        установленные законодательством Российской Федерации.
                    </p>
                </section>
                <section>
                    <h2>4. Порядок, сроки и защита</h2>
                    <p>
                        Обработка выполняется автоматизированным и смешанным способом: сбор, запись,
                        систематизация, хранение, уточнение, использование, предоставление
                        уполномоченным получателям, блокирование и уничтожение. Доступ
                        предоставляется только в пределах роли и учебной необходимости.
                    </p>
                    <p>
                        Данные хранятся не дольше, чем этого требуют заявленные цели, договорные
                        отношения и обязательные сроки хранения. После прекращения оснований данные
                        удаляются или обезличиваются, если закон не требует иного.
                    </p>
                    <p>
                        Оператор применяет разграничение доступа, серверную проверку полномочий,
                        защищенные сессии, журналирование значимых действий, резервное копирование и
                        иные необходимые организационные и технические меры.
                    </p>
                </section>
                <section>
                    <h2>5. Передача данных</h2>
                    <p>
                        Данные могут передаваться хостинг-провайдерам, почтовым, файловым и
                        коммуникационным сервисам только в объеме, необходимом для работы системы,
                        на основании договора или иного законного основания. Передача
                        государственным органам производится в случаях, предусмотренных законом.
                    </p>
                    <p>
                        При привлечении обработчиков оператор требует соблюдения конфиденциальности
                        и безопасности. Трансграничная передача допускается только после выполнения
                        требований законодательства Российской Федерации.
                    </p>
                </section>
                <section>
                    <h2>6. Права пользователя</h2>
                    <p>
                        Пользователь вправе получить сведения об обработке, потребовать уточнения,
                        блокирования или уничтожения неточных либо незаконно обрабатываемых данных,
                        отозвать согласие и обжаловать действия оператора в Роскомнадзоре или суде.
                    </p>
                    <p>
                        Обращение направляется на {{ operatorEmail }}. Для защиты данных оператор
                        вправе запросить сведения, позволяющие подтвердить личность и полномочия
                        заявителя.
                    </p>
                </section>
            </article>

            <article v-else-if="documentKey === 'agreement'" class="legal-document f fdc g24">
                <section>
                    <h2>1. Предмет соглашения</h2>
                    <p>
                        Система «Дневник KiberOne» предоставляет авторизованным пользователям
                        инструменты учета учебного процесса, домашних заданий, посещаемости,
                        сообщений, файлов, уведомлений и связи. Использование системы означает
                        согласие с настоящими условиями.
                    </p>
                </section>
                <section>
                    <h2>2. Аккаунт и доступ</h2>
                    <p>
                        Пользователь обязан сообщать достоверные данные, сохранять пароль в тайне,
                        не передавать аккаунт другим лицам и незамедлительно уведомлять оператора о
                        подозрении на несанкционированный доступ. Действия из подтвержденной сессии
                        считаются действиями владельца аккаунта до сообщения о компрометации.
                    </p>
                    <p>
                        Для несовершеннолетнего пользователя необходимые действия и согласия
                        совершает его законный представитель в предусмотренных законом случаях.
                    </p>
                </section>
                <section>
                    <h2>3. Правила использования</h2>
                    <p>
                        Запрещены попытки обхода разграничения доступа, выдача себя за другое лицо,
                        вмешательство в работу системы, загрузка вредоносных файлов, распространение
                        незаконных материалов, угроз, травли, спама и данных третьих лиц без
                        основания.
                    </p>
                    <p>
                        Пользователь сохраняет права на загруженные материалы и предоставляет
                        оператору ограниченное право обрабатывать их исключительно для работы
                        выбранных функций системы.
                    </p>
                </section>
                <section>
                    <h2>4. Ограничение и прекращение доступа</h2>
                    <p>
                        Доступ может быть временно ограничен для технических работ, защиты
                        пользователей, расследования инцидента или при нарушении условий. Решение не
                        должно необоснованно ограничивать права пользователя.
                    </p>
                </section>
                <section>
                    <h2>5. Ответственность и обращения</h2>
                    <p>
                        Стороны отвечают в пределах законодательства Российской Федерации. Оператор
                        не отвечает за сбои связи и действия независимых третьих лиц, но принимает
                        разумные меры для восстановления работы и защиты данных.
                    </p>
                    <p>
                        Вопросы и претензии принимаются по адресу {{ operatorEmail }}. До обращения
                        в суд стороны стремятся урегулировать спор путем письменной переписки.
                    </p>
                </section>
            </article>

            <article v-else-if="documentKey === 'consent'" class="legal-document f fdc g24">
                <section>
                    <h2>Согласие на обработку персональных данных</h2>
                    <p>
                        Предоставляя отдельное подтверждение в интерфейсе, субъект персональных
                        данных или его законный представитель свободно, своей волей и в своем
                        интересе дает оператору {{ operatorName }} согласие на обработку данных,
                        перечисленных в Политике конфиденциальности.
                    </p>
                    <p>
                        Согласие охватывает сбор, запись, систематизацию, накопление, хранение,
                        уточнение, извлечение, использование, предоставление уполномоченным
                        обработчикам, блокирование, удаление и уничтожение данных автоматизированным
                        и смешанным способом.
                    </p>
                    <p>
                        Цели: создание и защита аккаунта, организация обучения, взаимодействие
                        участников, учет посещаемости и результатов, работа сообщений и файлов,
                        сервисные уведомления и исполнение требований закона.
                    </p>
                    <p>
                        Согласие действует до достижения целей или его отзыва, если продолжение
                        обработки не требуется законом или договором. Отзыв направляется на
                        {{ operatorEmail }}. Отзыв не влияет на законность обработки, выполненной до
                        его получения.
                    </p>
                    <p>
                        Публикация этого текста сама по себе не заменяет отдельное подтверждение
                        пользователя там, где закон требует согласия.
                    </p>
                </section>
            </article>

            <article v-else-if="documentKey === 'cookies'" class="legal-document f fdc g24">
                <section>
                    <h2>1. Что используется</h2>
                    <p>
                        Система использует технические cookie и локальное хранилище браузера для
                        авторизации, защиты сессии, сохранения темы, состояния меню и других
                        выбранных пользователем настроек.
                    </p>
                </section>
                <section>
                    <h2>2. Обязательные данные браузера</h2>
                    <p>
                        Без обязательных cookie вход и защищенные функции работать не могут. Они не
                        предназначены для рекламного профилирования. Необязательные настройки можно
                        удалить средствами браузера, после чего их потребуется выбрать заново.
                    </p>
                </section>
                <section>
                    <h2>3. Управление</h2>
                    <p>
                        Пользователь может удалить или запретить cookie в настройках браузера.
                        Ограничение обязательных cookie может привести к завершению сессии или
                        недоступности части функций. Вопросы принимаются по адресу
                        {{ operatorEmail }}.
                    </p>
                </section>
            </article>

            <article v-else class="legal-document f fdc g24">
                <section>
                    <h2>Согласие на электронные уведомления</h2>
                    <p>
                        Сервисные сообщения о входе, безопасности, восстановлении доступа, заданиях
                        и изменениях аккаунта являются частью работы системы и направляются при
                        наличии договорного или иного законного основания.
                    </p>
                    <p>
                        Информационные и рекламные сообщения, не необходимые для оказания сервиса,
                        направляются только после отдельного предварительного согласия. Пользователь
                        вправе отказаться от них в настройках либо по адресу {{ operatorEmail }}.
                        Отказ от рекламы не отключает обязательные сообщения безопасности.
                    </p>
                    <p>
                        Публикация этого документа не считается получением согласия: факт согласия
                        должен отдельно фиксироваться системой.
                    </p>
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

.legal-page__header p {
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

.legal-document section {
    padding-bottom: var(--padding-24);
    box-shadow: inset 0 -1px 0 var(--main-color-mutted-2);
}

.legal-document h2 {
    margin-bottom: var(--padding-12);
    color: var(--text-primary);
    font-size: var(--font-size-18);
    line-height: 1.3;
}

.legal-document p {
    margin: 0 0 var(--padding-12);
    font-size: var(--font-size-14);
    line-height: 1.7;
    color: var(--text-secondary);
    overflow-wrap: anywhere;
}

.legal-page__footer {
    padding-top: var(--padding-6);
    font-size: var(--font-size-13);
}

@media (max-width: 768px) {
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
