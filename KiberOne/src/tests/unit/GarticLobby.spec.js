import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import GameCard from '@/features/games/public/GameCard.vue'
import GarticLobby from '@/features/gartic/GarticLobby.vue'

let mockAccount = null
vi.mock('@/app/stores/authStore.js', () => ({
    useAuthStore: () => ({ account: mockAccount })
}))

const mountLobby = () =>
    mount(GarticLobby, {
        props: { lobbies: [], recentGames: [], myGame: null, busy: false }
    })

const findCard = (wrapper, title) =>
    wrapper.findAllComponents(GameCard).find((card) => card.text().includes(title))

describe('GarticLobby карточки создания игры', () => {
    beforeEach(() => {
        vi.clearAllMocks()
    })

    afterEach(() => {
        vi.clearAllMocks()
    })

    it('показывает карточку групповой игры персоналу', () => {
        mockAccount = { id: 1, actor_type: 'staff' }
        const wrapper = mountLobby()

        expect(findCard(wrapper, 'Создать игру для группы')).toBeTruthy()
        expect(findCard(wrapper, 'Свободная игра')).toBeTruthy()
        wrapper.unmount()
    })

    it('скрывает карточку групповой игры от ученика', () => {
        mockAccount = { id: 2, actor_type: 'student' }
        const wrapper = mountLobby()

        expect(findCard(wrapper, 'Создать игру для группы')).toBeUndefined()
        expect(findCard(wrapper, 'Свободная игра')).toBeTruthy()
        wrapper.unmount()
    })

    it('позволяет ученику создать одиночную комнату без списка персонала', async () => {
        mockAccount = { id: 2, actor_type: 'student' }
        const wrapper = mountLobby()
        await findCard(wrapper, 'Свободная игра').trigger('click')
        expect(wrapper.findAllComponents(GameCard).map(card => card.props('title'))).toEqual(['Шедевр', 'Соло'])
        await findCard(wrapper, 'Соло').trigger('click')
        await wrapper.get('.game-actions button:last-child').trigger('click')
        expect(wrapper.emitted('act')).toEqual([['create', { mode: 'solo', players: [], is_open: false }]])
        wrapper.unmount()
    })
})
