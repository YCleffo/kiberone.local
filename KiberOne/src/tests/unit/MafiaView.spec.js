import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import api from '@/shared/lib/http/axios.js'
import apiConfig from '@/apiConfig'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import MafiaView from '@/features/mafia/MafiaView.vue'
import { createRouteMock } from '@/tests/helpers'

vi.mock('@/shared/lib/http/axios.js', () => ({
    default: { get: vi.fn(), post: vi.fn() }
}))

let mockAccount = null
vi.mock('@/app/stores/authStore.js', () => ({
    useAuthStore: () => ({ account: mockAccount })
}))

let mockRoute = createRouteMock()
const mockRouter = { replace: vi.fn() }
vi.mock('vue-router', () => ({
    useRoute: () => mockRoute,
    useRouter: () => mockRouter
}))

vi.mock('@/shared/stores/interface/toastStore.js', () => ({
    useToastStore: () => ({ addToast: vi.fn() })
}))

const confirmMock = vi.hoisted(() => vi.fn())
vi.mock('@/shared/lib/composables/useConfirm.js', () => ({
    useConfirm: () => confirmMock,
    confirmAction: confirmMock
}))

const stateResponse = (data) => ({
    status: 200,
    headers: {},
    data: { success: true, data }
})

const mountView = () =>
    mount(MafiaView, {
        global: {
            stubs: { MafiaLobby: true, MafiaRound: true, MafiaHostSetup: true }
        }
    })

const findButton = (wrapper, label) =>
    wrapper.findAllComponents(AppButton).find((button) => button.text().includes(label))

const flushPromises = async () => {
    for (let index = 0; index < 20; index += 1) {
        await Promise.resolve()
    }
}

describe('MafiaView take_host button', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        mockAccount = { id: 5, actor_type: 'staff', role: 'Администратор' }
        mockRoute = createRouteMock()
        confirmMock.mockResolvedValue(true)
        api.get.mockResolvedValue(
            stateResponse({
                group: { id: 3, name: '5А' },
                game: {
                    game_key: 'k1',
                    step: 2,
                    phase: 'day_vote',
                    is_host: false,
                    can_cancel: false,
                    players: []
                },
                can_create: true
            })
        )
    })

    afterEach(() => {
        vi.clearAllMocks()
    })

    it('shows the take_host button for a staff admin during an active game', async () => {
        const wrapper = mountView()
        await flushPromises()

        const button = findButton(wrapper, 'Забрать игру себе')
        expect(button).toBeTruthy()

        api.post.mockResolvedValue(
            stateResponse({
                group: { id: 3, name: '5А' },
                game: {
                    game_key: 'k1',
                    step: 2,
                    phase: 'day_vote',
                    is_host: true,
                    can_cancel: true,
                    players: []
                },
                can_create: true
            })
        )
        await button.trigger('click')
        await flushPromises()

        expect(confirmMock).toHaveBeenCalled()
        expect(api.post).toHaveBeenCalledWith(
            apiConfig.mafiaAction,
            { group_id: 3, game_key: 'k1', step: 2, action: 'take_host' },
            { suppressErrorModal: true }
        )
        wrapper.unmount()
    })

    it('hides the take_host button from a tutor', async () => {
        mockAccount = { id: 6, actor_type: 'staff', role: 'Тьютор' }
        const wrapper = mountView()
        await flushPromises()

        expect(findButton(wrapper, 'Забрать игру себе')).toBeUndefined()
        wrapper.unmount()
    })
})