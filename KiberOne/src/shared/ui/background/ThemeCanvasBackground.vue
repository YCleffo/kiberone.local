<script setup>
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { VERTEX_SHADER, FRAGMENT_SHADER } from './themeCanvasShaders.js'
import { createBackgroundFrameLoop } from './backgroundFrameLoop.js'
import { useThemeStore } from '@/shared/stores/themeStore.js'
import { useUiPreferencesStore } from '@/shared/stores/interface/uiPreferencesStore.js'

const themeStore = useThemeStore()
const preferences = useUiPreferencesStore()
const themeName = computed(() => themeStore.displayedTheme || 'light')
const rootRef = ref(null)
const canvasRef = ref(null)

const clamp = (value, min, max) => Math.min(max, Math.max(min, value))

const parseCssColor = (value, fallback) => {
    if (!value || typeof value !== 'string') return fallback
    const normalized = value.trim()

    const rgbMatch = normalized.match(/rgba?\(([^)]+)\)/i)
    if (rgbMatch) {
        const channels = rgbMatch[1].split(',').map((channel) => Number.parseFloat(channel.trim()))
        if (channels.length >= 3 && channels.every((channel) => Number.isFinite(channel))) {
            return channels.slice(0, 3)
        }
    }

    const hexMatch = normalized.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i)
    if (hexMatch) {
        const hex = hexMatch[1]
        if (hex.length === 3) {
            return [
                Number.parseInt(hex[0] + hex[0], 16),
                Number.parseInt(hex[1] + hex[1], 16),
                Number.parseInt(hex[2] + hex[2], 16)
            ]
        }
        return [
            Number.parseInt(hex.slice(0, 2), 16),
            Number.parseInt(hex.slice(2, 4), 16),
            Number.parseInt(hex.slice(4, 6), 16)
        ]
    }

    return fallback
}

const rgbToUnit = (rgb) => new Float32Array([rgb[0] / 255, rgb[1] / 255, rgb[2] / 255])

const compileShader = (gl, type, source) => {
    const shader = gl.createShader(type)
    if (!shader) return null
    gl.shaderSource(shader, source)
    gl.compileShader(shader)
    if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
        gl.deleteShader(shader)
        return null
    }
    return shader
}

const createProgram = (gl, vertexSource, fragmentSource) => {
    const vertexShader = compileShader(gl, gl.VERTEX_SHADER, vertexSource)
    const fragmentShader = compileShader(gl, gl.FRAGMENT_SHADER, fragmentSource)
    if (!vertexShader || !fragmentShader) return null

    const program = gl.createProgram()
    if (!program) return null
    gl.attachShader(program, vertexShader)
    gl.attachShader(program, fragmentShader)
    gl.linkProgram(program)

    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
        gl.deleteProgram(program)
        gl.deleteShader(vertexShader)
        gl.deleteShader(fragmentShader)
        return null
    }

    gl.deleteShader(vertexShader)
    gl.deleteShader(fragmentShader)
    return program
}

let gl = null
let program = null
let positionBuffer = null
let resizePending = true
let pointerEvent = null
let dpr = 1
let renderScale = 1
let previousFrameTime = null
let waveTime = 0
let waveSettings = null
let slowFrameCount = 0
let canvasBounds = null
let mediaQuery = null
let resizeObserver = null
let themeObserver = null
let motionChangeHandler = null
let reducedMotion = false
let paletteBrightness = 0.36

const mouseTarget = { x: 0.5, y: 0.5 }
const mouseSmooth = { x: 0.5, y: 0.5 }
let mouseTargetInfluence = 0.0
let currentMouseInfluence = 0.0

const uniforms = {}

const setUniformVec3 = (location, value) => {
    if (location) gl.uniform3fv(location, value)
}

const setUniformVec2 = (location, x, y) => {
    if (location) gl.uniform2f(location, x, y)
}

const setUniformFloat = (location, value) => {
    if (location) gl.uniform1f(location, value)
}

const setUniformBool = (location, value) => {
    if (location) gl.uniform1i(location, value ? 1 : 0)
}

const refreshPaletteUniforms = () => {
    if (!gl || !program) return

    const root = getComputedStyle(document.documentElement)
    const mainColor =
        preferences.bgWaveColorType === 'custom'
            ? parseCssColor(preferences.bgWaveCustomColor, [34, 96, 255])
            : parseCssColor(
                  root.getPropertyValue('--theme-wave-color') ||
                      root.getPropertyValue('--main-color'),
                  [34, 96, 255]
              )

    const cycleColorString =
        typeof preferences.bgWaveColorCycle === 'string' &&
        preferences.bgWaveColorCycle.startsWith('#')
            ? preferences.bgWaveColorCycle
            : root.getPropertyValue('--white')
    const whiteColor = parseCssColor(cycleColorString, [255, 255, 255])

    setUniformVec3(uniforms.uColor1, rgbToUnit(whiteColor))
    setUniformVec3(uniforms.uColor2, rgbToUnit(mainColor))
    setUniformVec3(uniforms.uColor3, rgbToUnit(whiteColor))

    const brightnessMap = {
        light: 0.46,
        dark: 0.26,
        darkPurple: 0.36
    }
    paletteBrightness = brightnessMap[themeName.value] ?? 0.36
    setUniformFloat(uniforms.uBrightness, paletteBrightness)
}

// -------------------------------------------------------------
// AUDIO REACTIVITY & SHADER PULSE LOGIC
// -------------------------------------------------------------

let dataArray = null
let audioSample = new Array(128).fill(0)
let bassEnvelope = 0

// Microphone stream variables
let micStream = null
let micAudioContext = null
let micAnalyser = null
let micSource = null

const startMicCapture = async () => {
    if (
        typeof window === 'undefined' ||
        typeof navigator === 'undefined' ||
        !navigator.mediaDevices
    )
        return
    if (micStream) return

    try {
        micStream = await navigator.mediaDevices.getUserMedia({ audio: true })
        const AudioContextClass = window.AudioContext || window.webkitAudioContext
        micAudioContext = new AudioContextClass()
        micAnalyser = micAudioContext.createAnalyser()
        micAnalyser.fftSize = 256
        micSource = micAudioContext.createMediaStreamSource(micStream)
        micSource.connect(micAnalyser)
    } catch (err) {
        schoolConsole.error('Не удалось инициализировать захват микрофона', err)
        stopMicCapture()
    }
}

const stopMicCapture = () => {
    if (micSource) {
        micSource.disconnect()
        micSource = null
    }
    if (micStream) {
        micStream.getTracks().forEach((track) => track.stop())
        micStream = null
    }
    if (micAudioContext) {
        if (micAudioContext.state !== 'closed') {
            micAudioContext.close()
        }
        micAudioContext = null
    }
    micAnalyser = null
}

// Watch preferences.bgAudioReactive to automatically capture microphone audio
watch(
    () => preferences.bgAudioReactive,
    (enabled) => {
        if (enabled) {
            startMicCapture()
        } else {
            stopMicCapture()
        }
    },
    { immediate: true }
)

watch(
    [
        () => themeStore.displayedTheme,
        () => preferences.bgWaveColorType,
        () => preferences.bgWaveCustomColor,
        () => preferences.bgWaveColorCycle
    ],
    () => {
        refreshPaletteUniforms()
    }
)

const getFallbackPlayerFrequencies = () => {
    if (typeof window === 'undefined') return null
    const state = window.globalPlayerAudioState
    if (!state?.isPlaying || Number(state.volume || 0) <= 0 || !state.hasData) return null

    const time = Number(state.currentTime || performance.now() * 0.001)
    const volume = clamp(Number(state.volume || 1), 0, 1)
    const beat = (Math.sin(time * 4.0) + 1) * 0.5
    const pulse = (0.12 + Math.pow(beat, 2) * 0.24) * volume

    return Array.from({ length: 128 }, (_, index) => {
        const lowBias = 1 - Math.min(index / 48, 1) * 0.72
        const shimmer = (Math.sin(time * (1.2 + index * 0.01) + index * 0.21) + 1) * 0.035
        return clamp(pulse * lowBias + shimmer * volume, 0, 1)
    })
}

const getFrequencies = () => {
    if (preferences.bgAudioReactive && micAnalyser) {
        if (micAudioContext && micAudioContext.state === 'suspended') {
            micAudioContext.resume()
        }
        if (!dataArray || dataArray.length !== micAnalyser.frequencyBinCount) {
            dataArray = new Uint8Array(micAnalyser.frequencyBinCount)
        }
        micAnalyser.getByteFrequencyData(dataArray)
        const count = micAnalyser.frequencyBinCount
        const result = []
        for (let i = 0; i < count; i++) {
            result.push(dataArray[i] / 255.0)
        }
        return result
    }

    if (typeof window !== 'undefined' && window.globalPlayerAnalyser) {
        const analyser = window.globalPlayerAnalyser
        if (!dataArray || dataArray.length !== analyser.frequencyBinCount) {
            dataArray = new Uint8Array(analyser.frequencyBinCount)
        }
        analyser.getByteFrequencyData(dataArray)
        const count = analyser.frequencyBinCount
        const result = []
        let hasSignal = false
        for (let i = 0; i < count; i++) {
            const value = dataArray[i] / 255.0
            if (value > 0.01) hasSignal = true
            result.push(value)
        }
        return hasSignal ? result : getFallbackPlayerFrequencies() || result
    }
    return getFallbackPlayerFrequencies() || new Array(128).fill(0)
}

const resizeCanvas = () => {
    const canvas = canvasRef.value
    const root = rootRef.value
    if (!root || !canvas) return

    const rect = root.getBoundingClientRect()
    canvasBounds = rect
    const width = Math.max(1, Math.floor(rect.width))
    const height = Math.max(1, Math.floor(rect.height))

    dpr = clamp(window.devicePixelRatio || 1, 1, 2) * renderScale
    const nextWidth = Math.max(1, Math.floor(width * dpr))
    const nextHeight = Math.max(1, Math.floor(height * dpr))

    if (canvas.width !== nextWidth || canvas.height !== nextHeight) {
        canvas.width = nextWidth
        canvas.height = nextHeight
        if (gl) gl.viewport(0, 0, nextWidth, nextHeight)
    }

    if (gl && uniforms.uResolution) {
        gl.uniform3f(uniforms.uResolution, nextWidth, nextHeight, nextWidth / nextHeight)
    }
}

const updatePointerPosition = (event) => {
    const rect = canvasBounds
    if (!rect || !rect.width || !rect.height) return
    const x = (event.clientX - rect.left) / rect.width
    const y = 1 - (event.clientY - rect.top) / rect.height
    mouseTarget.x = clamp(x, 0, 1)
    mouseTarget.y = clamp(y, 0, 1)
    mouseTargetInfluence = 1.0
}

const onPointerLeave = () => {
    pointerEvent = null
    mouseTarget.x = 0.5
    mouseTarget.y = 0.5
    mouseTargetInfluence = 0.0
}

const render = (timestamp, deltaSeconds) => {
    const freqs = reducedMotion ? [] : getFrequencies()

    const isMic = !reducedMotion && preferences.bgAudioReactive
    const responsSpeed = isMic ? 0.018 : 0.045
    for (let i = 0; i < 128; i++) {
        const val = freqs[i] || 0
        audioSample[i] = val * responsSpeed + audioSample[i] * (1.0 - responsSpeed)
    }

    let bassSum = 0
    const bassBins = 18
    for (let i = 0; i < bassBins; i++) {
        const weight = 1 - (i / bassBins) * 0.45
        bassSum += audioSample[i] * weight
    }
    const avgBass = bassSum / bassBins
    const sensitivity = preferences.bgSensitivity !== undefined ? preferences.bgSensitivity : 1.2
    const rawBassEffect = clamp(avgBass * sensitivity * (isMic ? 0.2 : 0.26), 0, 0.5)
    // Beat envelope: smooth swell on the hit, even slower smooth release.
    const attack = isMic ? 0.02 : 0.024
    const decay = isMic ? 0.008 : 0.009
    const envelopeSpeed = rawBassEffect > bassEnvelope ? attack : decay
    bassEnvelope += (rawBassEffect - bassEnvelope) * envelopeSpeed
    const bassEffect = reducedMotion ? 0 : bassEnvelope

    if (gl && program) {
        const time = reducedMotion ? 0 : timestamp * 0.001
        const target = {
            waveSpeed: clamp(Number(preferences.bgWaveSpeed ?? 0.22), 0.02, 1.2),
            waveWarp: clamp(Number(preferences.bgWaveWarp ?? 0.22), 0, 0.8),
            innerLines: clamp(Number(preferences.bgWaveInnerLines ?? 34), 8, 90),
            outerLines: clamp(Number(preferences.bgWaveOuterLines ?? 12), 4, 60),
            waveRotation:
                (clamp(Number(preferences.bgWaveRotation ?? -38), -90, 90) * Math.PI) / 180,
            edgeFade: clamp(Number(preferences.bgWaveEdgeFade ?? 0), -0.2, 0.8),
            brightness: clamp(Number(preferences.bgWaveBrightness ?? 1), 0.2, 2),
            refractionRadius: clamp(Number(preferences.bgRefractionRadius ?? 160), 40, 420),
            refractionStrength: clamp(Number(preferences.bgRefractionStrength ?? 0.55), 0, 1.4),
            refractionFalloff: clamp(Number(preferences.bgRefractionFalloff ?? 2.2), 1.1, 5),
            shakeStrength: preferences.bgVisBassShake
                ? clamp(preferences.bgVisBassIntensity / 100, 0, 1)
                : 0
        }

        if (!waveSettings || reducedMotion) {
            waveSettings = target
        } else {
            const blend = 1 - Math.exp(-deltaSeconds / 0.22)
            for (const key of Object.keys(target)) {
                const delta = (target[key] - waveSettings[key]) * blend
                const limit =
                    key === 'innerLines'
                        ? 30 * deltaSeconds
                        : key === 'outerLines'
                          ? 15 * deltaSeconds
                          : Infinity
                waveSettings[key] += clamp(delta, -limit, limit)
            }
        }

        const {
            waveSpeed,
            waveWarp,
            innerLines,
            outerLines,
            waveRotation,
            edgeFade,
            brightness,
            refractionRadius,
            refractionStrength,
            refractionFalloff,
            shakeStrength
        } = waveSettings
        const hasGlobalPlayerAudio = Boolean(
            window.globalPlayerAudioState?.isPlaying && window.globalPlayerAudioState?.hasData
        )
        const reactiveBass = isMic || hasGlobalPlayerAudio ? bassEffect * shakeStrength : 0
        waveTime += reducedMotion ? 0 : deltaSeconds * waveSpeed * (1 + reactiveBass * 0.03)

        setUniformFloat(uniforms.uTime, time)
        setUniformFloat(uniforms.uWaveTime, reducedMotion ? 0 : waveTime)
        setUniformFloat(uniforms.uInnerLines, innerLines)
        setUniformFloat(uniforms.uOuterLines, outerLines)
        setUniformFloat(uniforms.uWarpIntensity, waveWarp * (1 + reactiveBass * 0.02))
        setUniformFloat(uniforms.uRotation, waveRotation)
        setUniformFloat(uniforms.uEdgeFadeWidth, edgeFade)
        setUniformFloat(uniforms.uColorCycleSpeed, 0)
        setUniformFloat(uniforms.uBrightness, paletteBrightness * brightness)
        setUniformFloat(uniforms.uBassEffect, reactiveBass)
        setUniformFloat(uniforms.uBassPulse, reactiveBass)
        setUniformFloat(uniforms.uBeatWarp, reactiveBass * 0.5)
        setUniformFloat(uniforms.uDPR, dpr)
        setUniformFloat(uniforms.uRefractionRadius, refractionRadius)
        setUniformFloat(uniforms.uRefractionStrength, refractionStrength)
        setUniformFloat(uniforms.uRefractionFalloff, refractionFalloff)
        setUniformBool(
            uniforms.uEnableMouse,
            preferences.bgRefractionEnabled !== false && !reducedMotion
        )

        // Interpolate mouse coordinates for smooth lag
        const lerpFactor = clamp(Number(preferences.bgRefractionSmooth ?? 0.08), 0.02, 0.3)
        mouseSmooth.x += (mouseTarget.x - mouseSmooth.x) * lerpFactor
        mouseSmooth.y += (mouseTarget.y - mouseSmooth.y) * lerpFactor
        setUniformVec2(uniforms.uMouse, mouseSmooth.x, mouseSmooth.y)

        // Interpolate mouse influence for smooth fade in/out
        currentMouseInfluence += (mouseTargetInfluence - currentMouseInfluence) * lerpFactor
        const finalInfluence =
            reducedMotion || preferences.bgRefractionEnabled === false ? 0.0 : currentMouseInfluence
        setUniformFloat(uniforms.uMouseInfluence, finalInfluence)

        gl.clear(gl.COLOR_BUFFER_BIT)
        gl.drawArrays(gl.TRIANGLES, 0, 3)
    }
}

const frameLoop = createBackgroundFrameLoop(
    (timestamp) => {
        // Keep the decorative shader from competing with interface animations on slower GPUs.
        if (!reducedMotion && previousFrameTime !== null) {
            const frameDuration = timestamp - previousFrameTime
            slowFrameCount = frameDuration > 26 && frameDuration < 250 ? slowFrameCount + 1 : 0
            if (slowFrameCount >= 6 && renderScale > 0.4) {
                renderScale = Math.max(0.4, renderScale * 0.7)
                slowFrameCount = 0
                resizePending = true
            }
        }
        const deltaSeconds =
            previousFrameTime === null ? 0 : clamp((timestamp - previousFrameTime) / 1000, 0, 0.1)
        previousFrameTime = timestamp
        if (resizePending) {
            resizePending = false
            resizeCanvas()
        }
        if (pointerEvent && !reducedMotion) {
            updatePointerPosition(pointerEvent)
            pointerEvent = null
        }
        render(timestamp, deltaSeconds)
    },
    () => Boolean(gl && program) && !document.hidden,
    () => !reducedMotion
)

const requestResize = () => {
    resizePending = true
    frameLoop.request()
}
const onPointerMove = (event) => {
    if (reducedMotion || document.hidden) return
    pointerEvent = event
    frameLoop.request()
}
const syncVisibility = () => {
    frameLoop.stop()
    previousFrameTime = null
    slowFrameCount = 0
    if (document.hidden) {
        onPointerLeave()
        return
    }
    requestResize()
}
watch(
    () => [
        preferences.bgWaveSpeed,
        preferences.bgWaveWarp,
        preferences.bgWaveInnerLines,
        preferences.bgWaveOuterLines,
        preferences.bgWaveRotation,
        preferences.bgWaveEdgeFade,
        preferences.bgWaveBrightness,
        preferences.bgWaveColorType,
        preferences.bgWaveCustomColor,
        preferences.bgWaveColorCycle,
        themeStore.displayedTheme
    ],
    () => {
        if (reducedMotion) frameLoop.request()
    }
)

const setupProgram = () => {
    const canvas = canvasRef.value
    if (!canvas) return false

    gl = canvas.getContext('webgl', {
        alpha: true,
        antialias: false,
        premultipliedAlpha: true
    })
    if (!gl) return false

    program = createProgram(gl, VERTEX_SHADER, FRAGMENT_SHADER)
    if (!program) return false

    gl.useProgram(program)
    gl.clearColor(0, 0, 0, 0)

    const positionLocation = gl.getAttribLocation(program, 'position')
    positionBuffer = gl.createBuffer()
    gl.bindBuffer(gl.ARRAY_BUFFER, positionBuffer)
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW)
    gl.enableVertexAttribArray(positionLocation)
    gl.vertexAttribPointer(positionLocation, 2, gl.FLOAT, false, 0, 0)

    uniforms.uTime = gl.getUniformLocation(program, 'uTime')
    uniforms.uResolution = gl.getUniformLocation(program, 'uResolution')
    uniforms.uWaveTime = gl.getUniformLocation(program, 'uWaveTime')
    uniforms.uInnerLines = gl.getUniformLocation(program, 'uInnerLines')
    uniforms.uOuterLines = gl.getUniformLocation(program, 'uOuterLines')
    uniforms.uWarpIntensity = gl.getUniformLocation(program, 'uWarpIntensity')
    uniforms.uRotation = gl.getUniformLocation(program, 'uRotation')
    uniforms.uEdgeFadeWidth = gl.getUniformLocation(program, 'uEdgeFadeWidth')
    uniforms.uColorCycleSpeed = gl.getUniformLocation(program, 'uColorCycleSpeed')
    uniforms.uBrightness = gl.getUniformLocation(program, 'uBrightness')
    uniforms.uColor1 = gl.getUniformLocation(program, 'uColor1')
    uniforms.uColor2 = gl.getUniformLocation(program, 'uColor2')
    uniforms.uColor3 = gl.getUniformLocation(program, 'uColor3')
    uniforms.uMouse = gl.getUniformLocation(program, 'uMouse')
    uniforms.uMouseInfluence = gl.getUniformLocation(program, 'uMouseInfluence')
    uniforms.uRefractionRadius = gl.getUniformLocation(program, 'uRefractionRadius')
    uniforms.uRefractionStrength = gl.getUniformLocation(program, 'uRefractionStrength')
    uniforms.uRefractionFalloff = gl.getUniformLocation(program, 'uRefractionFalloff')
    uniforms.uEnableMouse = gl.getUniformLocation(program, 'uEnableMouse')
    uniforms.uBassEffect = gl.getUniformLocation(program, 'uBassEffect')
    uniforms.uBassPulse = gl.getUniformLocation(program, 'uBassPulse')
    uniforms.uBeatWarp = gl.getUniformLocation(program, 'uBeatWarp')
    uniforms.uDPR = gl.getUniformLocation(program, 'uDPR')

    setUniformFloat(uniforms.uWaveTime, 0)
    setUniformFloat(uniforms.uInnerLines, 40.0)
    setUniformFloat(uniforms.uOuterLines, 15.0)
    setUniformFloat(uniforms.uWarpIntensity, 0.3)
    setUniformFloat(uniforms.uRotation, (-38.0 * Math.PI) / 180.0)
    setUniformFloat(uniforms.uEdgeFadeWidth, 0.0)
    setUniformFloat(uniforms.uColorCycleSpeed, 0.0)
    setUniformFloat(uniforms.uMouseInfluence, 0.0)
    setUniformFloat(uniforms.uRefractionRadius, 160.0)
    setUniformFloat(uniforms.uRefractionStrength, 0.55)
    setUniformFloat(uniforms.uRefractionFalloff, 2.2)
    setUniformBool(uniforms.uEnableMouse, true)
    setUniformVec2(uniforms.uMouse, 0.5, 0.5)
    setUniformFloat(uniforms.uBassEffect, 0.0)
    setUniformFloat(uniforms.uBassPulse, 0.0)
    setUniformFloat(uniforms.uBeatWarp, 0.0)
    setUniformFloat(uniforms.uDPR, dpr)

    return true
}

onMounted(() => {
    if (!setupProgram()) return

    mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)')
    motionChangeHandler = () => {
        reducedMotion = mediaQuery.matches
        syncVisibility()
    }
    motionChangeHandler()
    if (typeof mediaQuery.addEventListener === 'function') {
        mediaQuery.addEventListener('change', motionChangeHandler)
    } else if (typeof mediaQuery.addListener === 'function') {
        mediaQuery.addListener(motionChangeHandler)
    }

    refreshPaletteUniforms()
    resizeCanvas()

    document.addEventListener('visibilitychange', syncVisibility)
    window.addEventListener('resize', requestResize)
    window.addEventListener('mousemove', onPointerMove)
    window.addEventListener('mouseleave', onPointerLeave)

    if (rootRef.value && typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(requestResize)
        resizeObserver.observe(rootRef.value)
    }

    themeObserver = new MutationObserver(() => {
        refreshPaletteUniforms()
        if (reducedMotion) frameLoop.request()
    })
    themeObserver.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-theme', 'class', 'style']
    })

    frameLoop.request()
})

onBeforeUnmount(() => {
    stopMicCapture()
    frameLoop.stop()
    document.removeEventListener('visibilitychange', syncVisibility)

    window.removeEventListener('resize', requestResize)
    window.removeEventListener('mousemove', onPointerMove)
    window.removeEventListener('mouseleave', onPointerLeave)

    if (mediaQuery && motionChangeHandler) {
        if (typeof mediaQuery.removeEventListener === 'function') {
            mediaQuery.removeEventListener('change', motionChangeHandler)
        } else if (typeof mediaQuery.removeListener === 'function') {
            mediaQuery.removeListener(motionChangeHandler)
        }
    }

    if (resizeObserver) resizeObserver.disconnect()
    if (themeObserver) themeObserver.disconnect()

    if (gl && positionBuffer) gl.deleteBuffer(positionBuffer)
    if (gl && program) gl.deleteProgram(program)

    const loseContext = gl?.getExtension('WEBGL_lose_context')
    loseContext?.loseContext()

    gl = null
    program = null
    positionBuffer = null
})
</script>

<template>
    <div ref="rootRef" class="theme-canvas-background" aria-hidden="true">
        <canvas ref="canvasRef" class="theme-canvas-background__canvas" />

        <div class="theme-canvas-background__fade theme-canvas-background__fade--top" />
        <div class="theme-canvas-background__fade theme-canvas-background__fade--bottom" />
    </div>
</template>
<style scoped>
.theme-canvas-background {
    position: fixed;
    inset: 0;
    z-index: -10;
    pointer-events: none;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
    overflow: hidden;
    opacity: 1;
    transition: opacity var(--motion-duration-ambient) var(--motion-ease-in-out);
}

.theme-canvas-background.theme-background-hidden {
    opacity: 0;
}

.theme-canvas-background__canvas {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    display: block;
}

.theme-canvas-background__fade {
    position: absolute;
    left: 0;
    right: 0;
    height: 120px;
    pointer-events: none;
    z-index: 2;
}

.theme-canvas-background__fade--top {
    top: 0;
    background: linear-gradient(to bottom, var(--surface-primary), var(--transparent));
    opacity: 0.32;
}

.theme-canvas-background__fade--bottom {
    bottom: 0;
    background: linear-gradient(to top, var(--surface-primary), var(--transparent));
    opacity: 0.32;
}
</style>
