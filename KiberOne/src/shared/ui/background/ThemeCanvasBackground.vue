<script setup>
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useThemeStore } from '@/app/stores/themeStore.js'
import { useModalStore } from '@/app/stores/interface/modalStore.js'

const themeStore = useThemeStore()
const modalStore = useModalStore()
const themeName = computed(() => themeStore.currentTheme || 'light')
const rootRef = ref(null)
const canvasRef = ref(null)

const VERTEX_SHADER = `
attribute vec2 position;
void main() {
    gl_Position = vec4(position, 0.0, 1.0);
}
`

const FRAGMENT_SHADER = `
precision highp float;

uniform float uTime;
uniform vec3 uResolution;
uniform float uSpeed;
uniform float uInnerLines;
uniform float uOuterLines;
uniform float uWarpIntensity;
uniform float uRotation;
uniform float uEdgeFadeWidth;
uniform float uColorCycleSpeed;
uniform float uBrightness;
uniform vec3 uColor1;
uniform vec3 uColor2;
uniform vec3 uColor3;
uniform vec2 uMouse;
uniform float uMouseInfluence;
uniform float uRefractionRadius;
uniform float uRefractionStrength;
uniform float uRefractionFalloff;
uniform bool uEnableMouse;
uniform float uBassEffect;
uniform float uBassPulse;
uniform float uBeatWarp;
uniform float uDPR;

#define HALF_PI 1.5707963
#define TWO_PI 6.2831853

float hashF(float n) {
  return fract(sin(n * 127.1) * 43758.5453123);
}

float smoothNoise(float x) {
    float i = floor(x);
    float f = fract(x);
    float u = f * f * (3.0 - 2.0 * f);
    return mix(hashF(i), hashF(i + 1.0), u);
}

float displaceA(float coord, float t) {
    float result = sin(coord * 2.123) * 0.2;
    result += sin(coord * 3.234 + t * 4.345) * 0.1;
    result += sin(coord * 0.589 + t * 0.934) * 0.5;
    return result;
}

float displaceB(float coord, float t) {
    float result = sin(coord * 1.345) * 0.3;
    result += sin(coord * 2.734 + t * 3.345) * 0.2;
    result += sin(coord * 0.189 + t * 0.934) * 0.3;
    return result;
}

vec2 rotate2D(vec2 p, float angle) {
    float c = cos(angle);
    float s = sin(angle);
    return vec2(p.x * c - p.y * s, p.x * s + p.y * c);
}

vec2 patternField(vec2 coords, float halfT, float fullT) {
    float warpAx = coords.x + displaceA(coords.y, halfT) * uWarpIntensity;
    float warpAy = coords.y - displaceA(coords.x * cos(fullT) * 1.235, halfT) * uWarpIntensity;
    float warpBx = coords.x + displaceB(coords.y, halfT) * uWarpIntensity;
    float warpBy = coords.y - displaceB(coords.x * sin(fullT) * 1.235, halfT) * uWarpIntensity;

    vec2 fieldA = vec2(warpAx, warpAy);
    vec2 fieldB = vec2(warpBx, warpBy);
    return mix(fieldA, fieldB, mix(fieldA, fieldB, 0.5));
}

vec2 patternTangent(vec2 coords, float halfT, float fullT) {
    float eps = 0.006;
    float x1 = patternField(coords + vec2(eps, 0.0), halfT, fullT).y;
    float x0 = patternField(coords - vec2(eps, 0.0), halfT, fullT).y;
    float y1 = patternField(coords + vec2(0.0, eps), halfT, fullT).y;
    float y0 = patternField(coords - vec2(0.0, eps), halfT, fullT).y;
    vec2 normal = vec2(x1 - x0, y1 - y0);
    float normalLen = length(normal);
    if (normalLen < 0.00001) {
        normal = vec2(0.0, 1.0);
    } else {
        normal /= normalLen;
    }
    return normalize(vec2(-normal.y, normal.x));
}

vec2 bendAlongPattern(vec2 coords, vec2 pixelCoords, vec2 pixelMouse, float halfT, float fullT, float influence) {
    float safeDpr = max(uDPR, 0.001);
    vec2 deltaCss = (pixelCoords - pixelMouse) / safeDpr;
    float dist = length(deltaCss);

    float radius = max(uRefractionRadius, 1.0);
    float maxDist = radius * max(uRefractionFalloff, 1.0);

    if (influence <= 0.001 || dist >= maxDist) {
        return coords;
    }

    float fade = 1.0 - smoothstep(radius * 0.18, maxDist, dist);
    vec2 deltaCoords = rotate2D((pixelCoords - pixelMouse) / uResolution.xy * 2.0, uRotation);
    vec2 tangent = patternTangent(coords, halfT, fullT);
    vec2 normal = vec2(-tangent.y, tangent.x);
    float flowPos = dot(deltaCoords, tangent);
    float lanePos = dot(deltaCoords, normal);

    float r2 = dist * dist;
    float R2 = radius * radius;
    float warp = R2 / (r2 + R2 * 0.28);

    float strength = warp * influence * fade * uRefractionStrength;
    float softened = 1.0 - exp(-strength / 0.72);

    float laneWarp = 0.58 * softened;
    float flowWarp = 0.16 * softened;
    float tangentSlide = -lanePos * 0.24 * softened;

    float lanePosWarped = lanePos * (1.0 - laneWarp);
    float flowPosWarped = flowPos * (1.0 + flowWarp) + tangentSlide;

    vec2 warpedDelta = tangent * flowPosWarped + normal * lanePosWarped;
    return coords + (warpedDelta - deltaCoords);
}

void main() {
    vec2 pixelCoords = gl_FragCoord.xy;
    vec2 pixelMouse = uMouse * uResolution.xy;

    vec2 coords = pixelCoords / uResolution.xy;
    coords = coords * 2.0 - 1.0;

    // Smooth beat breathing: gentle scale swell under bass. Keep this smooth: visible shaking is too harsh.
    coords *= 1.0 + uBassPulse * 0.005;
    if (uBassEffect > 0.0) {
        coords *= 1.0 + uBassEffect * 0.003;
    }

    coords = rotate2D(coords, uRotation);

    float halfT = uTime * uSpeed * 0.5;
    float fullT = uTime * uSpeed;

    if (uEnableMouse && uMouseInfluence > 0.0) {
        coords = bendAlongPattern(coords, pixelCoords, pixelMouse, halfT, fullT, uMouseInfluence);
    }

    // Beat-synced lens warp: the same refraction family as the mouse effect,
    // but the "lens" drifts on its own and swells with the bass, so the waves
    // float on the beat without harsh jitter.
    if (uBeatWarp > 0.001) {
        float beatT = uTime * 0.3;
        vec2 beatOrbit = vec2(cos(beatT), sin(beatT * 0.77)) * 0.22;
        vec2 pixelBeatMouse = (vec2(0.5) + beatOrbit * 0.5) * uResolution.xy;
        coords = bendAlongPattern(coords, pixelCoords, pixelBeatMouse, halfT, fullT, uBeatWarp);
    }

    vec2 blended = patternField(coords, halfT, fullT);

    float fadeTop = smoothstep(uEdgeFadeWidth, uEdgeFadeWidth + 0.4, blended.y);
    float fadeBottom = smoothstep(-uEdgeFadeWidth, -(uEdgeFadeWidth + 0.4), blended.y);
    float vMask = 1.0 - max(fadeTop, fadeBottom);

    float tileCount = mix(uOuterLines, uInnerLines, vMask);
    float scaledY = blended.y * tileCount;
    float centerMask = 1.0 - smoothstep(0.16, 1.05, length(blended * vec2(0.72, 1.12)));
    float bassDrive = clamp(uBassPulse * 0.8, 0.0, 1.0) * centerMask;
    float nY = smoothNoise(abs(scaledY));

    float ridge = pow(
        step(abs(nY - blended.x) * 2.0, HALF_PI) * cos(2.0 * (nY - blended.x)),
        5.0
    );

    float lines = 0.0;
    for (float i = 1.0; i < 3.0; i += 1.0) {
        lines += pow(max(fract(scaledY), fract(-scaledY)), i * 2.0);
    }

    float pattern = vMask * lines;

    float cycleT = fullT * uColorCycleSpeed;
    float lum = (pattern + lines * ridge) * (cos(blended.y + cycleT * 0.5) * 0.5 + 1.0);
    // Smooth beat breathing: gentle center glow swell instead of geometry shake.
    lum *= 1.0 + bassDrive * 0.22;

    vec3 baseColor = (uColor1 + uColor2 + uColor3) / 3.0;
    vec3 col = lum * baseColor * uBrightness;
    float alpha = clamp(length(col), 0.0, 1.0);

    gl_FragColor = vec4(col * alpha, alpha);
}
`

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
let rafId = 0
let dpr = 1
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
        modalStore.bgWaveColorType === 'custom'
            ? parseCssColor(modalStore.bgWaveCustomColor, [34, 96, 255])
            : parseCssColor(root.getPropertyValue('--main-color'), [34, 96, 255])

    const cycleColorString =
        typeof modalStore.bgWaveColorCycle === 'string' &&
        modalStore.bgWaveColorCycle.startsWith('#')
            ? modalStore.bgWaveColorCycle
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

// Watch modalStore.bgAudioReactive to automatically capture microphone audio
watch(
    () => modalStore.bgAudioReactive,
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
        () => themeStore.currentTheme,
        () => modalStore.bgWaveColorType,
        () => modalStore.bgWaveCustomColor,
        () => modalStore.bgWaveColorCycle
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
    if (modalStore.bgAudioReactive && micAnalyser) {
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
    const width = Math.max(1, Math.floor(rect.width))
    const height = Math.max(1, Math.floor(rect.height))

    dpr = clamp(window.devicePixelRatio || 1, 1, 2)
    const nextWidth = Math.floor(width * dpr)
    const nextHeight = Math.floor(height * dpr)

    if (canvas.width !== nextWidth || canvas.height !== nextHeight) {
        canvas.width = nextWidth
        canvas.height = nextHeight
        if (gl) gl.viewport(0, 0, nextWidth, nextHeight)
    }

    if (gl && uniforms.uResolution) {
        gl.uniform3f(uniforms.uResolution, nextWidth, nextHeight, nextWidth / nextHeight)
    }
}

const onPointerMove = (event) => {
    const canvas = canvasRef.value
    if (!canvas) return
    const rect = canvas.getBoundingClientRect()
    const x = (event.clientX - rect.left) / rect.width
    const y = 1 - (event.clientY - rect.top) / rect.height
    mouseTarget.x = clamp(x, 0, 1)
    mouseTarget.y = clamp(y, 0, 1)
    mouseTargetInfluence = 1.0
}

const onPointerLeave = () => {
    mouseTarget.x = 0.5
    mouseTarget.y = 0.5
    mouseTargetInfluence = 0.0
}

const render = (timestamp) => {
    rafId = window.requestAnimationFrame(render)

    const freqs = getFrequencies()

    const isMic = modalStore.bgAudioReactive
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
    const sensitivity = modalStore.bgSensitivity !== undefined ? modalStore.bgSensitivity : 1.2
    const rawBassEffect = clamp(avgBass * sensitivity * (isMic ? 0.2 : 0.26), 0, 0.5)
    // Beat envelope: smooth swell on the hit, even slower smooth release.
    const attack = isMic ? 0.02 : 0.024
    const decay = isMic ? 0.008 : 0.009
    const envelopeSpeed = rawBassEffect > bassEnvelope ? attack : decay
    bassEnvelope += (rawBassEffect - bassEnvelope) * envelopeSpeed
    const bassEffect = bassEnvelope

    if (gl && program) {
        const time = timestamp * 0.001
        let speedFactor = 1.0
        let warpFactor = 1.0
        let bassShakeVal = 0.0

        const hasGlobalPlayerAudio =
            !isMic &&
            Boolean(
                window.globalPlayerAudioState?.isPlaying && window.globalPlayerAudioState?.hasData
            )
        let beatWarpVal = 0.0
        if (isMic || hasGlobalPlayerAudio) {
            speedFactor = 1.0 + bassEffect * 0.03
            warpFactor = 1.0 + bassEffect * 0.02
            beatWarpVal = reducedMotion ? 0.0 : bassEffect * 0.5
            if (modalStore.bgVisBassShake) {
                const intensity =
                    modalStore.bgVisBassIntensity !== undefined ? modalStore.bgVisBassIntensity : 10
                bassShakeVal = bassEffect * (intensity / 10.0) * 0.04
            }
        }

        const waveSpeed = clamp(Number(modalStore.bgWaveSpeed ?? 0.22), 0.02, 1.2)
        const waveWarp = clamp(Number(modalStore.bgWaveWarp ?? 0.22), 0.0, 0.8)
        const innerLines = clamp(Number(modalStore.bgWaveInnerLines ?? 34), 8, 90)
        const outerLines = clamp(Number(modalStore.bgWaveOuterLines ?? 12), 4, 60)
        const waveRotation =
            (clamp(Number(modalStore.bgWaveRotation ?? -38), -90, 90) * Math.PI) / 180
        const edgeFade = clamp(Number(modalStore.bgWaveEdgeFade ?? 0), -0.2, 0.8)
        const colorCycle = 0.0
        const brightness = clamp(Number(modalStore.bgWaveBrightness ?? 1), 0.2, 2.0)
        const refractionRadius = clamp(Number(modalStore.bgRefractionRadius ?? 160), 40, 420)
        const refractionStrength = clamp(Number(modalStore.bgRefractionStrength ?? 0.55), 0, 1.4)
        const refractionFalloff = clamp(Number(modalStore.bgRefractionFalloff ?? 2.2), 1.1, 5)

        setUniformFloat(uniforms.uTime, time)
        setUniformFloat(uniforms.uSpeed, waveSpeed * speedFactor)
        setUniformFloat(uniforms.uInnerLines, innerLines)
        setUniformFloat(uniforms.uOuterLines, outerLines)
        setUniformFloat(uniforms.uWarpIntensity, waveWarp * warpFactor)
        setUniformFloat(uniforms.uRotation, waveRotation)
        setUniformFloat(uniforms.uEdgeFadeWidth, edgeFade)
        setUniformFloat(uniforms.uColorCycleSpeed, colorCycle)
        setUniformFloat(uniforms.uBrightness, paletteBrightness * brightness)
        setUniformFloat(uniforms.uBassEffect, bassShakeVal)
        setUniformFloat(
            uniforms.uBassPulse,
            modalStore.bgAudioReactive || hasGlobalPlayerAudio ? bassEffect : 0.0
        )
        setUniformFloat(uniforms.uBeatWarp, beatWarpVal)
        setUniformFloat(uniforms.uDPR, dpr)
        setUniformFloat(uniforms.uRefractionRadius, refractionRadius)
        setUniformFloat(uniforms.uRefractionStrength, refractionStrength)
        setUniformFloat(uniforms.uRefractionFalloff, refractionFalloff)
        setUniformBool(
            uniforms.uEnableMouse,
            modalStore.bgRefractionEnabled !== false && !reducedMotion
        )

        // Interpolate mouse coordinates for smooth lag
        const lerpFactor = clamp(Number(modalStore.bgRefractionSmooth ?? 0.08), 0.02, 0.3)
        mouseSmooth.x += (mouseTarget.x - mouseSmooth.x) * lerpFactor
        mouseSmooth.y += (mouseTarget.y - mouseSmooth.y) * lerpFactor
        setUniformVec2(uniforms.uMouse, mouseSmooth.x, mouseSmooth.y)

        // Interpolate mouse influence for smooth fade in/out
        currentMouseInfluence += (mouseTargetInfluence - currentMouseInfluence) * lerpFactor
        const finalInfluence =
            reducedMotion || modalStore.bgRefractionEnabled === false ? 0.0 : currentMouseInfluence
        setUniformFloat(uniforms.uMouseInfluence, finalInfluence)

        gl.clear(gl.COLOR_BUFFER_BIT)
        gl.drawArrays(gl.TRIANGLES, 0, 3)
    }
}

const setupProgram = () => {
    const canvas = canvasRef.value
    if (!canvas) return false

    gl = canvas.getContext('webgl', {
        alpha: true,
        antialias: true,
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
    uniforms.uSpeed = gl.getUniformLocation(program, 'uSpeed')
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

    setUniformFloat(uniforms.uSpeed, 0.35)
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
    }
    motionChangeHandler()
    if (typeof mediaQuery.addEventListener === 'function') {
        mediaQuery.addEventListener('change', motionChangeHandler)
    } else if (typeof mediaQuery.addListener === 'function') {
        mediaQuery.addListener(motionChangeHandler)
    }

    refreshPaletteUniforms()
    resizeCanvas()

    window.addEventListener('resize', resizeCanvas)
    window.addEventListener('mousemove', onPointerMove)
    window.addEventListener('mouseleave', onPointerLeave)

    if (rootRef.value && typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(resizeCanvas)
        resizeObserver.observe(rootRef.value)
    }

    themeObserver = new MutationObserver(() => {
        refreshPaletteUniforms()
    })
    themeObserver.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-theme', 'class', 'style']
    })

    rafId = window.requestAnimationFrame(render)
})

onBeforeUnmount(() => {
    stopMicCapture()
    if (rafId) window.cancelAnimationFrame(rafId)

    window.removeEventListener('resize', resizeCanvas)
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
    background: linear-gradient(to bottom, var(--main-color), var(--transparent));
    opacity: 0.32;
}

.theme-canvas-background__fade--bottom {
    bottom: 0;
    background: linear-gradient(to top, var(--main-color), var(--transparent));
    opacity: 0.32;
}
</style>
