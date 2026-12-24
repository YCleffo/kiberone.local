import { isStudentAccount } from '@/shared/lib/roleLabels.js'
import { createRouter, createWebHistory } from 'vue-router'
import { authGuard, resolveAuthenticatedLogin } from '@/features/auth/lib/authGuard.js'
import { useStudentDirectoryStore } from '@/features/staff/stores/studentDirectoryStore.js'
import { useAttendanceStore } from '@/features/staff/stores/attendanceStore.js'
import { useAuthStore } from '@/app/stores/authStore.js'

const HomeView = () => import('@/features/staff/views/HomeView.vue')
const StudentHomeView = () => import('@/features/student/views/StudentHomeView.vue')
const Students = () => import('@/features/staff/views/StudentsView.vue')
const Module = () => import('@/features/staff/views/ModuleView.vue')
const Login = () => import('@/features/auth/forms/LoginShell.vue')
const LoginLinkView = () => import('@/features/auth/views/LoginLinkView.vue')
const RestorePassword = () => import('@/features/auth/forms/RestorePassword.vue')
const ForcePasswordChange = () => import('@/features/auth/forms/ForcePasswordChange.vue')
const GroupView = () => import('@/features/staff/views/GroupView.vue')
const AttendanceView = () => import('@/features/staff/views/AttendanceView.vue')
const RestorativeView = () => import('@/features/staff/views/RestorativeView.vue')
const LkView = () => import('@/features/profile/views/LkView.vue')
const CyberonView = () => import('@/features/student/views/CyberonView.vue')
const MessengerView = () => import('@/features/chat/views/MessengerView.vue')
const SettingsView = () => import('@/features/settings/views/SettingsView.vue')
const NotFoundView = () => import('@/app/views/NotFoundView.vue')
const LkStudentView = () => import('@/features/student/views/LkStudentView.vue')
const ParentRegisterView = () => import('@/features/parent/views/ParentRegisterView.vue')
const ParentPendingView = () => import('@/features/parent/views/ParentPendingView.vue')
const HomeworkStudentView = () => import('@/features/homework/views/HomeworkStudentView.vue')
const HomeworkTutorView = () => import('@/features/homework/views/HomeworkTutorView.vue')
const ParentHomeView = () => import('@/features/parent/views/ParentHomeView.vue')
const HomeworkParentView = () => import('@/features/homework/views/HomeworkParentView.vue')
const AdministrationView = () => import('@/features/staff/views/AdministrationView.vue')
const ReportsView = () => import('@/features/staff/views/ReportsView.vue')
const BulkStudentsView = () => import('@/features/staff/views/BulkStudentsView.vue')
const ParentsView = () => import('@/features/staff/views/ParentsView.vue')
const ProgressView = () => import('@/features/progress/views/ProgressView.vue')
const NotificationsView = () => import('@/features/notifications/views/NotificationsView.vue')
const ChatProfileView = () => import('@/features/chat/views/ChatProfileView.vue')
const SearchView = () => import('@/features/search/views/SearchView.vue')
const StaffProfileView = () => import('@/features/profile/views/StaffProfileView.vue')
const LegalDocumentsView = () => import('@/features/legal/views/LegalDocumentsView.vue')
const TypingTrainerView = () => import('@/features/typing/TypingTrainerView.vue')
const CpsTestView = () => import('@/features/cps/CpsTestView.vue')
const QuizView = () => import('@/features/quiz/QuizView.vue')
const MafiaView = () => import('@/features/mafia/MafiaView.vue')
const GarticView = () => import('@/features/gartic/GarticView.vue')

import { hasUnsavedChanges, confirmDiscardUnsavedChanges } from '@/shared/lib/unsavedChanges.js'

const routes = [
    {
        path: '/privacy-policy',
        name: 'privacy-policy',
        component: LegalDocumentsView,
        beforeEnter: authGuard,
        meta: { title: 'Политика конфиденциальности', legalDocument: 'privacy' }
    },
    {
        path: '/user-agreement',
        name: 'user-agreement',
        component: LegalDocumentsView,
        beforeEnter: authGuard,
        meta: { title: 'Пользовательское соглашение', legalDocument: 'agreement' }
    },
    {
        path: '/personal-data-consent',
        name: 'personal-data-consent',
        component: LegalDocumentsView,
        beforeEnter: authGuard,
        meta: { title: 'Согласие на обработку персональных данных', legalDocument: 'consent' }
    },
    {
        path: '/cookie-policy',
        name: 'cookie-policy',
        component: LegalDocumentsView,
        beforeEnter: authGuard,
        meta: { title: 'Политика использования cookies', legalDocument: 'cookies' }
    },
    {
        path: '/notifications-consent',
        name: 'notifications-consent',
        component: LegalDocumentsView,
        beforeEnter: authGuard,
        meta: { title: 'Электронные уведомления', legalDocument: 'notifications' }
    },
    {
        path: '/staff/:staffId(\\d+)/profile',
        name: 'staff-profile',
        component: StaffProfileView,
        beforeEnter: authGuard,
        meta: { title: 'Профиль сотрудника', shellHeader: false }
    },
    {
        path: '/search',
        name: 'search',
        component: SearchView,
        beforeEnter: authGuard,
        meta: { title: 'Поиск' }
    },
    {
        path: '/notifications',
        name: 'notifications',
        component: NotificationsView,
        beforeEnter: authGuard,
        meta: { title: 'Уведомления' }
    },
    {
        path: '/administration',
        name: 'administration',
        component: AdministrationView,
        beforeEnter: authGuard,
        meta: {
            title: 'Администрирование',
            subtitle: 'Управление сотрудниками, ролями и группами',
            requiresAdmin: true
        }
    },
    {
        path: '/administration/activity-log',
        name: 'administration-activity-log',
        redirect: { path: '/administration', query: { tab: 'activity' } }
    },
    {
        path: '/administration/reports',
        name: 'administration-reports',
        component: ReportsView,
        beforeEnter: authGuard,
        meta: {
            title: 'Отчёты',
            subtitle: 'Посещаемость, выполнение модулей и проверка домашних заданий',
            requiresAdmin: true
        }
    },
    {
        path: '/reports',
        redirect: '/administration/reports'
    },
    {
        path: '/administration/bulk',
        name: 'administration-bulk',
        component: BulkStudentsView,
        beforeEnter: authGuard,
        meta: {
            title: 'Массовые операции',
            subtitle: 'Экспорт, импорт и сброс паролей учеников и групп',
            requiresAdmin: true
        }
    },
    {
        path: '/administration/parents',
        name: 'administration-parents',
        component: ParentsView,
        beforeEnter: authGuard,
        meta: {
            title: 'Родители',
            subtitle: 'Управление родителями, статусами и приглашениями',
            requiresAdmin: true
        }
    },
    {
        path: '/progress',
        name: 'progress',
        component: ProgressView,
        beforeEnter: authGuard,
        meta: { title: 'Успеваемость', shellHeader: false }
    },
    {
        path: '/quiz',
        name: 'quiz',
        component: QuizView,
        beforeEnter: authGuard,
        meta: { title: 'Квиз', shellHeader: false, contentFullscreen: true }
    },
    {
        path: '/mafia',
        name: 'mafia',
        component: MafiaView,
        beforeEnter: authGuard,
        meta: { title: 'Мафия', shellHeader: false, contentFullscreen: true }
    },
    {
        path: '/gartic',
        name: 'gartic',
        component: GarticView,
        beforeEnter: authGuard,
        meta: { title: 'Gartic Phone', shellHeader: false, contentFullscreen: true }
    },
    {
        path: '/typing',
        name: 'typing',
        component: TypingTrainerView,
        beforeEnter: authGuard,
        meta: { title: 'Тренажёр печати', shellHeader: false, contentFullscreen: true }
    },
    {
        path: '/cps',
        name: 'cps',
        component: CpsTestView,
        beforeEnter: authGuard,
        meta: { title: 'Тест скорости кликов', shellHeader: false }
    },
    {
        path: '/',
        name: 'redirect-root',
        beforeEnter: async () => {
            const authStore = useAuthStore()
            const isSessionValid = await authStore.validateStoredSession()

            if (!isSessionValid) {
                return '/login'
            }

            if (authStore.mustChangePassword) {
                return '/force-password-change'
            }

            if (isStudentAccount(authStore.account)) {
                return '/student-home'
            } else if (authStore.account?.actor_type === 'parent') {
                return '/parent-home'
            } else {
                return '/home'
            }
        }
    },
    {
        path: '/home',
        name: 'home',
        component: HomeView,
        beforeEnter: authGuard,
        meta: { title: 'Календарь', shellHeader: false }
    },
    {
        path: '/chat/:chatId?',
        name: 'chat',
        component: MessengerView,
        beforeEnter: authGuard,
        meta: { title: 'Чат', shellHeader: false }
    },

    {
        path: '/chat/profile/:userId(\\d+)',
        name: 'chat-profile',
        component: ChatProfileView,
        beforeEnter: authGuard,
        meta: { title: 'Профиль', shellHeader: false }
    },
    {
        path: '/lk-student',
        name: 'lk-student',
        component: LkStudentView,
        beforeEnter: authGuard,
        meta: { title: 'Личный кабинет', shellHeader: false }
    },
    {
        path: '/student-home',
        name: 'student-home',
        component: StudentHomeView,
        beforeEnter: authGuard,
        meta: { title: 'Сводка', shellHeader: false }
    },
    {
        path: '/cyberon',
        name: 'cyberon',
        component: CyberonView,
        beforeEnter: authGuard,
        meta: { title: 'Кибероны', shellHeader: false }
    },
    {
        path: '/homework-student',
        name: 'homework-student',
        component: HomeworkStudentView,
        beforeEnter: authGuard,
        meta: { title: 'Домашние задания', shellHeader: false }
    },
    {
        path: '/homework-tutor',
        name: 'homework-tutor',
        component: HomeworkTutorView,
        beforeEnter: authGuard,
        meta: { title: 'Домашние задания' }
    },
    {
        path: '/parent-home',
        name: 'parent-home',
        component: ParentHomeView,
        beforeEnter: authGuard,
        meta: { title: 'Кабинет Родителя', shellHeader: false }
    },
    {
        path: '/homework-parent',
        name: 'homework-parent',
        component: HomeworkParentView,
        beforeEnter: authGuard,
        meta: { title: 'ДЗ (Дети)', shellHeader: false }
    },
    {
        path: '/login',
        component: Login,
        name: 'login',
        meta: { title: 'Авторизация', shellHeader: false }
    },
    {
        path: '/login-link',
        component: LoginLinkView,
        name: 'login-link',
        meta: { title: 'Вход по ссылке', shellHeader: false }
    },
    {
        path: '/parent/register',
        component: ParentRegisterView,
        name: 'parent-register',
        meta: { title: 'Регистрация родителя', shellHeader: false }
    },
    {
        path: '/parent/pending',
        component: ParentPendingView,
        name: 'parent-pending',
        meta: { title: 'Заявка в обработке', shellHeader: false }
    },
    {
        path: '/settings',
        component: SettingsView,
        name: 'settings',
        beforeEnter: authGuard,
        meta: { title: 'Настройки' }
    },
    {
        path: '/restore-password',
        component: RestorePassword,
        name: 'restore-password',
        meta: { title: 'Восстановление пароля', shellHeader: false }
    },
    {
        path: '/force-password-change',
        component: ForcePasswordChange,
        name: 'force-password-change',
        beforeEnter: authGuard,
        meta: { title: 'Смена временного пароля', shellHeader: false }
    },
    {
        path: '/module',
        component: Module,
        name: 'module',
        beforeEnter: authGuard,
        meta: { title: 'Модули' }
    },
    {
        path: '/group',
        name: 'group',
        component: GroupView,
        beforeEnter: authGuard,
        meta: { title: 'Группы', subtitle: 'Расписание, ученики и быстрые действия' }
    },
    {
        path: '/attendance',
        name: 'attendance',
        component: AttendanceView,
        beforeEnter: authGuard,
        meta: { title: 'Посещаемость' }
    },
    {
        path: '/restorative',
        name: 'restorative',
        component: RestorativeView,
        beforeEnter: authGuard,
        meta: { title: 'Восстановительные' }
    },
    {
        path: '/lk',
        name: 'lk',
        component: LkView,
        beforeEnter: authGuard,
        meta: { title: 'Личный кабинет', shellHeader: false }
    },
    {
        path: '/students',
        name: 'students',
        component: Students,
        beforeEnter: authGuard,
        meta: { title: 'Ученики' }
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: NotFoundView,
        meta: { title: 'Страница не найдена', shellHeader: false }
    }
]

export function normalizeRouterBase(value) {
    const rawValue = String(value ?? '').trim()
    if (!rawValue || /^\/?undefined\/?$/i.test(rawValue)) return '/'

    let pathname
    try {
        pathname = new URL(rawValue, globalThis.location?.origin || 'http://localhost').pathname
    } catch {
        pathname = rawValue
    }

    const withLeadingSlash = pathname.startsWith('/') ? pathname : `/${pathname}`
    return withLeadingSlash.endsWith('/') ? withLeadingSlash : `${withLeadingSlash}/`
}

const routerBase = normalizeRouterBase(import.meta.env.BASE_URL)

const router = createRouter({
    history: createWebHistory(routerBase),
    routes
})

router.beforeEach(async (to, from) => {
    const isRealNavigation = Boolean(
        from?.name && to.name && to.fullPath.split('#')[0] !== from.fullPath.split('#')[0]
    )
    if (isRealNavigation && hasUnsavedChanges()) {
        const confirmed = await confirmDiscardUnsavedChanges()
        if (!confirmed) return false
    }

    if (to.name === 'login') {
        const redirect = await resolveAuthenticatedLogin(useAuthStore())
        if (redirect) return redirect
    } else if (to.name !== 'restore-password' && to.name !== 'login-link') {
        const accessResult = await authGuard(to)
        if (accessResult !== true) {
            return accessResult
        }
    }

    let title = to.meta.title || 'Страница'

    try {
        if (to.path === '/students') {
            const studentDirectoryStore = useStudentDirectoryStore()
            title += ` — ${studentDirectoryStore.groupAllStudentCounts || 0}`
        }

        if (to.path === '/restorative') {
            const attendanceStore = useAttendanceStore()
            const absentCount = attendanceStore.attendance.filter(
                (record) => record.absent === 1 && record.restorative === 0
            ).length
            title += ` — ${absentCount}`
        }
    } catch (error) {
        void error
    }

    document.title = title
})

export default router
