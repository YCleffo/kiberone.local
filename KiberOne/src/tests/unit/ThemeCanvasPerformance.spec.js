import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'
import ThemeCanvasBackground from '@/shared/ui/background/ThemeCanvasBackground.vue'

afterEach(() => {
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
})

describe('theme canvas frame lifecycle', () => {
    it('draws once in reduced motion, pauses when hidden and coalesces resize/pointer bursts', () => {
        setActivePinia(createPinia())
        let hidden = false
        let motionHandler
        const media = {
            matches: true,
            addEventListener: vi.fn((name, callback) => {
                motionHandler = callback
            }),
            removeEventListener: vi.fn()
        }
        vi.stubGlobal(
            'matchMedia',
            vi.fn(() => media)
        )
        vi.spyOn(document, 'hidden', 'get').mockImplementation(() => hidden)
        vi.stubGlobal(
            'ResizeObserver',
            class {
                observe() {}
                disconnect() {}
            }
        )
        const gl = {
            createShader: vi.fn(() => ({})),
            shaderSource: vi.fn(),
            compileShader: vi.fn(),
            getShaderParameter: vi.fn(() => true),
            getShaderInfoLog: vi.fn(),
            deleteShader: vi.fn(),
            createProgram: vi.fn(() => ({})),
            attachShader: vi.fn(),
            linkProgram: vi.fn(),
            getProgramParameter: vi.fn(() => true),
            getProgramInfoLog: vi.fn(),
            deleteProgram: vi.fn(),
            useProgram: vi.fn(),
            clearColor: vi.fn(),
            getAttribLocation: vi.fn(() => 0),
            createBuffer: vi.fn(() => ({})),
            bindBuffer: vi.fn(),
            bufferData: vi.fn(),
            enableVertexAttribArray: vi.fn(),
            vertexAttribPointer: vi.fn(),
            getUniformLocation: vi.fn((_, name) => name),
            uniform3fv: vi.fn(),
            uniform4fv: vi.fn(),
            uniform2f: vi.fn(),
            uniform1f: vi.fn(),
            uniform1i: vi.fn(),
            uniform3f: vi.fn(),
            viewport: vi.fn(),
            clear: vi.fn(),
            drawArrays: vi.fn(),
            deleteBuffer: vi.fn(),
            getExtension: vi.fn(() => null)
        }
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(gl)
        vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
            width: 1200,
            height: 800,
            left: 0,
            top: 0,
            right: 1200,
            bottom: 800
        })
        let id = 0
        let time = 0
        const callbacks = new Map()
        vi.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => {
            callbacks.set(++id, callback)
            return id
        })
        vi.spyOn(window, 'cancelAnimationFrame').mockImplementation((frame) =>
            callbacks.delete(frame)
        )
        const runFrame = (duration = 16) => {
            const [frame, callback] = callbacks.entries().next().value
            callbacks.delete(frame)
            callback((time += duration))
        }
        const wrapper = mount(ThemeCanvasBackground)
        try {
            expect(callbacks.size).toBe(1)
            runFrame()
            expect(gl.drawArrays).toHaveBeenCalledTimes(1)
            expect(callbacks.size).toBe(0)
            for (let i = 0; i < 10; i++) window.dispatchEvent(new Event('resize'))
            expect(callbacks.size).toBe(1)
            runFrame()
            expect(gl.drawArrays).toHaveBeenCalledTimes(2)
            expect(callbacks.size).toBe(0)

            media.matches = false
            motionHandler()
            expect(callbacks.size).toBe(1)
            for (let i = 0; i < 10; i++) {
                window.dispatchEvent(new MouseEvent('mousemove', { clientX: i, clientY: i }))
            }
            expect(callbacks.size).toBe(1)
            runFrame()
            expect(callbacks.size).toBe(1)
            const canvas = wrapper.find('canvas').element
            const initialWidth = canvas.width
            const preferences = useUiPreferencesStore()
            const uniform = (name) => gl.uniform1f.mock.calls.filter(([location]) => location === name).at(-1)[1]
            for (let i = 0; i < 80; i++) runFrame()
            const oldTime = uniform('uWaveTime')
            const oldDensity = uniform('uInnerLines')
            const oldBrightness = uniform('uBrightness')
            preferences.bgWaveSpeed = 1.2
            preferences.bgWaveInnerLines = 90
            preferences.bgWaveBrightness = 2
            runFrame()
            expect(uniform('uWaveTime') - oldTime).toBeGreaterThan(0)
            expect(uniform('uWaveTime') - oldTime).toBeLessThan(0.02)
            expect(uniform('uInnerLines')).toBeGreaterThan(oldDensity)
            expect(uniform('uInnerLines')).toBeLessThan(oldDensity + 1)
            expect(uniform('uBrightness')).toBeGreaterThan(oldBrightness)
            expect(uniform('uBrightness')).toBeLessThan(oldBrightness * 2)
            expect(canvas.width).toBe(initialWidth)
            expect(gl.createProgram).toHaveBeenCalledOnce()
            expect(preferences.bgVisBassIntensity).toBe(10)
            vi.stubGlobal('globalPlayerAudioState', {
                isPlaying: true, hasData: true, volume: 1, currentTime: 1
            })
            for (let i = 0; i < 180; i++) runFrame()
            const weakShake = uniform('uBassEffect')
            expect(weakShake).toBeGreaterThan(0)
            preferences.bgVisBassIntensity = 100
            for (let i = 0; i < 180; i++) runFrame()
            expect(uniform('uBassEffect')).toBeGreaterThan(weakShake * 5)
            preferences.bgVisBassShake = false
            for (let i = 0; i < 180; i++) runFrame()
            expect(uniform('uBassEffect')).toBeLessThan(0.00001)


            for (let i = 0; i < 8; i++) runFrame(50)
            expect(canvas.width).toBeLessThan(initialWidth)
            expect(callbacks.size).toBe(1)
            hidden = true
            document.dispatchEvent(new Event('visibilitychange'))
            expect(callbacks.size).toBe(0)
            window.dispatchEvent(new Event('resize'))
            expect(callbacks.size).toBe(0)
            hidden = false
            document.dispatchEvent(new Event('visibilitychange'))
            expect(callbacks.size).toBe(1)
        } finally {
            wrapper.unmount()
        }
        expect(callbacks.size).toBe(0)
        expect(gl.deleteProgram).toHaveBeenCalledOnce()
    })
})
