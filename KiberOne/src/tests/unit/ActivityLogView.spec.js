import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { setupTestPinia } from '@/tests/helpers'

vi.mock('@/shared/lib/http/axios.js', async () => {
    const { createAxiosMock } = await vi.importActual('@/tests/helpers')
    return { default: createAxiosMock() }
})

import api from '@/shared/lib/http/axios.js'
import ActivityLogView from '@/features/staff/views/ActivityLogView.vue'

describe('ActivityLogView.vue', () => {
    beforeEach(() => {
        setupTestPinia()
        vi.clearAllMocks()
    })

    it('renders empty state when no logs exist', async () => {
        api.get.mockResolvedValueOnce({
            status: 200,
            headers: {},
            data: {
                data: {
                    items: [],
                    total: 0,
                    page: 1,
                    pageSize: 20
                }
            }
        })

        const wrapper = mount(ActivityLogView)
        await flushPromises()

        expect(wrapper.find('#activity-log-search').exists()).toBe(false)
        expect(wrapper.find('.activity-filter-select').exists()).toBe(false)
        expect(wrapper.text()).toContain('Нет записей')
    })

    it('renders event rows with actor, summary, and action badge', async () => {
        const mockEvents = [
            {
                id: 101,
                request_id: 'req-abc-123',
                occurred_at: '2026-09-12 12:00:00',
                formatted_time: '12.09.2026 12:00:00',
                channel: 'api',
                actor: {
                    name: 'Иван Тьютор',
                    role: 'Тьютор',
                    initials: 'ИТ',
                    avatar: null
                },
                subject_type: 'group',
                subject_id: '5',
                action: 'attendance.save',
                category: 'attendance',
                action_label: 'Посещаемость',
                summary: 'Посещаемость: «Группа 5» на 2026-09-12 (4 присут., 1 отсут.)',
                result: 'success',
                changes: null,
                metadata: { present: 4, absent: 1 }
            }
        ]

        api.get.mockResolvedValueOnce({
            status: 200,
            headers: {},
            data: {
                data: {
                    items: mockEvents,
                    total: 1,
                    page: 1,
                    pageSize: 20
                }
            }
        })

        const wrapper = mount(ActivityLogView)
        await flushPromises()

        expect(wrapper.text()).toContain('Иван Тьютор')
        expect(wrapper.text()).toContain(
            'Посещаемость: «Группа 5» на 2026-09-12 (4 присут., 1 отсут.)'
        )
        expect(wrapper.text()).toContain('attendance.save')
        expect(wrapper.text()).toContain('Успешно')
    })

    it('expands row details on click to show technical and metadata details', async () => {
        const mockEvents = [
            {
                id: 202,
                request_id: 'req-xyz-789',
                occurred_at: '2026-09-12 12:30:00',
                formatted_time: '12.09.2026 12:30:00',
                channel: 'admin_web',
                actor: { name: 'Админ Системы', role: 'Суперадмин' },
                subject_type: 'task',
                subject_id: '15',
                action: 'task.update',
                category: 'task',
                action_label: 'Изменение задачи',
                summary: 'Обновлена задача: Проверить ДЗ',
                result: 'success',
                changes: {
                    title: { before: 'ДЗ', after: 'Проверить ДЗ' }
                },
                metadata: { updated_by: 1 }
            }
        ]

        api.get.mockResolvedValueOnce({
            status: 200,
            headers: {},
            data: {
                data: {
                    items: mockEvents,
                    total: 1,
                    page: 1,
                    pageSize: 20
                }
            }
        })

        const wrapper = mount(ActivityLogView)
        await flushPromises()

        const detailsButton = wrapper.find('button[aria-label="Показать детали"]')
        expect(detailsButton.exists()).toBe(true)
        expect(detailsButton.classes()).toContain('btn--icon-only')
        expect(detailsButton.attributes('aria-expanded')).toBe('false')
        expect(detailsButton.find('.icon-eye').exists()).toBe(true)

        // Click row to expand
        const rowMain = wrapper.find('.activity-data-table .app-data-table__row.is-clickable')
        expect(rowMain.exists()).toBe(true)
        await rowMain.trigger('click')

        expect(wrapper.find('.activity-row-details').exists()).toBe(true)
        expect(wrapper.text()).toContain('req-xyz-789')
        expect(wrapper.text()).toContain('Изменения (было → стало)')
        expect(wrapper.text()).toContain('Проверить ДЗ')

        const hideButton = wrapper.find('button[aria-label="Скрыть детали"]')
        expect(hideButton.exists()).toBe(true)
        expect(hideButton.classes()).toContain('btn--icon-only')
        expect(hideButton.attributes('aria-expanded')).toBe('true')
        expect(hideButton.find('.icon-arrow-down').exists()).toBe(true)

        await hideButton.trigger('click')
        expect(wrapper.find('.activity-row-details').exists()).toBe(false)
        expect(wrapper.find('button[aria-label="Показать детали"]').exists()).toBe(true)
    })
})
