import { describe, it, expect } from 'vitest'

// Логика проверки допустимого разрешения экрана из App.vue
function checkIsScreenTooSmall(width, height) {
    const w = width
    const h = height
    // Экстремально узкий экран (< 300px)
    if (w > 0 && w < 300) return true
    // Экстремально малая высота при узком экране (исключая мобильный альбомный режим)
    if (h > 0 && h < 200 && w < 480) return true
    return false
}

describe('Screen resolution support guard', () => {
    it('supports standard mobile smartphone portrait widths (>= 320px)', () => {
        expect(checkIsScreenTooSmall(320, 568)).toBe(false) // iPhone SE 1st gen
        expect(checkIsScreenTooSmall(360, 800)).toBe(false) // Popular Android
        expect(checkIsScreenTooSmall(375, 667)).toBe(false) // iPhone SE 2nd/3rd gen
        expect(checkIsScreenTooSmall(390, 844)).toBe(false) // iPhone 13/14
        expect(checkIsScreenTooSmall(412, 915)).toBe(false) // Samsung Galaxy
        expect(checkIsScreenTooSmall(428, 926)).toBe(false) // iPhone Pro Max
    })

    it('supports mobile phones in landscape orientation (height < 455px, width >= 480px)', () => {
        // Раньше ошибочное правило max-height: 455px блокировало ландшафтный режим
        expect(checkIsScreenTooSmall(667, 375)).toBe(false)
        expect(checkIsScreenTooSmall(844, 390)).toBe(false)
        expect(checkIsScreenTooSmall(915, 412)).toBe(false)
    })

    it('supports smartphones when virtual keyboard is active (viewport height drops)', () => {
        expect(checkIsScreenTooSmall(375, 280)).toBe(false)
        expect(checkIsScreenTooSmall(390, 310)).toBe(false)
    })

    it('supports tablets and desktop monitors', () => {
        expect(checkIsScreenTooSmall(768, 1024)).toBe(false) // iPad
        expect(checkIsScreenTooSmall(1024, 768)).toBe(false)
        expect(checkIsScreenTooSmall(1440, 900)).toBe(false)
        expect(checkIsScreenTooSmall(1920, 1080)).toBe(false)
    })

    it('blocks genuinely unsupported micro-screens (< 300px width)', () => {
        expect(checkIsScreenTooSmall(280, 653)).toBe(true)
        expect(checkIsScreenTooSmall(240, 320)).toBe(true)
        expect(checkIsScreenTooSmall(180, 200)).toBe(true)
    })

    it('blocks micro-heights (< 200px) on narrow screens', () => {
        expect(checkIsScreenTooSmall(360, 150)).toBe(true)
    })
})
