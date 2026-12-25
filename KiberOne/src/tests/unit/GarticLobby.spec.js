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
})