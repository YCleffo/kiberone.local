import { describe, it, expect, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import StudentForm from '@/features/student/forms/StudentForm.vue'
import TaskForm from '@/features/staff/forms/TaskForm.vue'
import ModuleForm from '@/features/staff/forms/ModuleForm.vue'
import GroupForm from '@/features/staff/forms/GroupForm.vue'
import ChatForm from '@/features/chat/forms/ChatForm.vue'
import StaffForm from '@/features/staff/forms/StaffForm.vue'
import HomeworkForm from '@/features/homework/forms/HomeworkForm.vue'

describe('Forms Unification Tests', () => {
    beforeEach(() => {
        setActivePinia(createPinia())
    })

    describe('StudentForm.vue', () => {
        it('renders create mode with "Добавить" button when mode="create"', () => {
            const wrapper = mount(StudentForm, {
                props: { mode: 'create' },
                global: {
                    stubs: {
                        AppSelect: { template: '<div class="stub-select" />' },
                        DateTimeComboPicker: { template: '<div />' },
                        AppNumberInput: { template: '<input />' },
                        AppInput: { template: '<input />' },
                        AppIcon: { template: '<i />' },
                        AppButton: { template: '<button><slot /></button>' }
                    }
                }
            })

            expect(wrapper.find('button[type="submit"]').attributes('aria-label')).toBe('Добавить')
            expect(
                wrapper
                    .findAll('button')
                    .map((button) => button.attributes('aria-label'))
                    .filter(Boolean)
            ).not.toContain('Удалить ученика')
        })

        it('renders edit mode with "Сохранить", "Удалить", "Создать код" when mode="edit"', () => {
            const wrapper = mount(StudentForm, {
                props: {
                    mode: 'edit',
                    student: { id: 10, first_name: 'Иван', last_name: 'Иванов' }
                },
                global: {
                    stubs: {
                        AppSelect: { template: '<div class="stub-select" />' },
                        DateTimeComboPicker: { template: '<div />' },
                        AppNumberInput: { template: '<input />' },
                        AppInput: { template: '<input />' },
                        AppIcon: { template: '<i />' },
                        AppButton: { template: '<button><slot /></button>' }
                    }
                }
            })

            const buttons = wrapper.findAll('button')
            const buttonLabels = buttons.map((b) => b.attributes('aria-label')).filter(Boolean)
            expect(buttonLabels).toContain('Сохранить')
            expect(buttonLabels).toContain('Удалить ученика')
            expect(buttonLabels).toContain('Создать код')
        })
    })

    describe('TaskForm.vue', () => {
        it('renders create mode by default without delete button', () => {
            const wrapper = mount(TaskForm, {
                props: { mode: 'create' },
                global: {
                    stubs: {
                        DateTimeComboPicker: { template: '<div />' },
                        AppTextarea: { template: '<div />' },
                        AppButton: { template: '<button><slot /></button>' }
                    }
                }
            })

            const buttons = wrapper.findAll('button')
            const buttonTexts = buttons.map((b) => b.text().trim())
            expect(buttonTexts).toContain('Создать')
            expect(buttonTexts).not.toContain('Удалить')
        })

        it('renders edit mode when task is provided or mode="edit"', () => {
            const wrapper = mount(TaskForm, {
                props: {
                    mode: 'edit',
                    task: { id: 42, title: 'task' }
                },
                global: {
                    stubs: {
                        DateTimeComboPicker: { template: '<div />' },
                        AppTextarea: { template: '<div />' },
                        AppButton: { template: '<button><slot /></button>' }
                    }
                }
            })

            const buttons = wrapper.findAll('button')
            const buttonTexts = buttons.map((b) => b.text().trim())
            expect(buttonTexts).toContain('Сохранить')
            expect(buttonTexts).toContain('Удалить')
        })
    })

    describe('ModuleForm.vue', () => {
        it('renders create mode without delete button', () => {
            const wrapper = mount(ModuleForm, {
                props: { mode: 'create', group_id: 1 },
                global: {
                    stubs: {
                        AppInput: { template: '<input />' },
                        AppTextarea: { template: '<textarea />' },
                        AppButton: { template: '<button><slot /></button>' }
                    }
                }
            })

            const buttons = wrapper.findAll('button')
            const buttonTexts = buttons.map((b) => b.text().trim())
            expect(buttonTexts).toContain('Создать')
            expect(buttonTexts).not.toContain('Удалить')
        })

        it('renders edit mode with delete button when editing', () => {
            const wrapper = mount(ModuleForm, {
                props: {
                    mode: 'edit',
                    group_id: 1,
                    module: { id: 99, name: 'Web Dev' }
                },
                global: {
                    stubs: {
                        AppInput: { template: '<input />' },
                        AppTextarea: { template: '<textarea />' },
                        AppButton: { template: '<button><slot /></button>' }
                    }
                }
            })

            const buttons = wrapper.findAll('button')
            const buttonTexts = buttons.map((b) => b.text().trim())
            expect(buttonTexts).toContain('Сохранить')
            expect(buttonTexts).toContain('Удалить')
        })
    })

    describe('GroupForm.vue', () => {
        it('renders create mode with "Добавить" submit button by default', () => {
            const wrapper = mount(GroupForm, {
                global: {
                    stubs: {
                        AppTimePicker: { template: '<div class="stub-time-picker" />' }
                    }
                }
            })

            expect(wrapper.find('button[type="submit"]').attributes('aria-label')).toBe('Добавить')
        })

        it('renders edit mode with "Сохранить" submit button when group prop is provided', async () => {
            const wrapper = mount(GroupForm, {
                props: {
                    group: { id: 5, name: 'Пн 12:00', day: 'Пн', time: '12:00' }
                },
                global: {
                    stubs: {
                        AppTimePicker: { template: '<div class="stub-time-picker" />' }
                    }
                }
            })

            await wrapper.vm.$nextTick()
            expect(wrapper.find('button[type="submit"]').attributes('aria-label')).toBe('Сохранить')
        })
    })

    describe('ChatForm.vue', () => {
        it('renders search and participants step', () => {
            const wrapper = mount(ChatForm, {
                props: { isGroup: true },
                global: {
                    stubs: {
                        AppCheckbox: true
                    }
                }
            })

            expect(wrapper.find('.chat-wizard').exists()).toBe(true)
            expect(wrapper.find('input[type="search"]').exists()).toBe(true)
        })
    })

    describe('StaffForm.vue', () => {
        it('renders staff form with role selector and action buttons', () => {
            const wrapper = mount(StaffForm, {
                props: {
                    user: { id: 12, first_name: 'Иван', last_name: 'Петров', role: 'tutor' },
                    onSave: () => {}
                },
                global: {
                    stubs: {
                        AppInput: { template: '<input />' },
                        AppSelect: { template: '<div class="stub-select" />' },
                        AppCheckboxGroup: { template: '<div class="stub-checkbox-group" />' },
                        AppButton: { template: '<button><slot /></button>' }
                    }
                }
            })

            const buttons = wrapper.findAll('button')
            const buttonTexts = buttons.map((b) => b.text().trim())
            expect(buttonTexts).toContain('Сохранить')
            expect(buttonTexts).not.toContain('Отмена')
        })
    })

    describe('HomeworkForm.vue', () => {
        it('renders homework form fields and submit button', () => {
            const wrapper = mount(HomeworkForm, {
                props: {
                    group_id: 3
                },
                global: {
                    stubs: {
                        DateTimeComboPicker: { template: '<div />' },
                        AppSelect: { template: '<div class="stub-select" />' },
                        AppInput: { template: '<input />' },
                        AppTextarea: { template: '<textarea />' },
                        FileUploadStatus: { template: '<div />' },
                        AppButton: { template: '<button><slot /></button>' }
                    }
                }
            })

            expect(wrapper.find('button[type="submit"]').text()).toContain('Сохранить')
        })
    })
})
