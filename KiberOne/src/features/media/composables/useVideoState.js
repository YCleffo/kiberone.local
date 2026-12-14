import { reactive, unref } from 'vue'
import { clampNumber } from '@/shared/lib/math/number.js'

/**
 * Common composable to manage HTMLVideoElement state and interactions.
 */
export function useVideoState(videoRef, { onAudible = null, onPlaybackChange = null } = {}) {
    const state = reactive({
        started: false,
        isPlaying: false,
        muted: false,
        volume: 1,
        lastAudibleVolume: 1,
        duration: 0,
        currentTime: 0,
        fullscreen: false,
        speed: 1,

        // Advanced state for UI interactions (holding sliders, etc)
        holdingInput: false,
        resumeAfterInputHold: false,
        resumeFromInputHold: false
    })

    function getMedia() {
        return unref(videoRef)
    }

    function setPlaybackState(patch = {}) {
        Object.entries(patch).forEach(([key, value]) => {
            if (Object.prototype.hasOwnProperty.call(state, key)) {
                state[key] = value
            }
        })

        if (state.volume > 0.001 && !state.muted) {
            state.lastAudibleVolume = state.volume
        }
    }

    function syncFromNode() {
        const node = getMedia()
        if (!(node instanceof HTMLVideoElement)) {
            setPlaybackState({
                isPlaying: false,
                duration: 0,
                currentTime: 0,
                muted: false,
                volume: 1,
                fullscreen: false,
                speed: 1
            })
            return
        }
        const fullscreenNode = typeof document !== 'undefined' ? document.fullscreenElement : null
        const cardNode = node.closest('.viewer-card') || node
        setPlaybackState({
            duration: Math.max(0, Number(node.duration || 0)),
            currentTime: Math.max(0, Number(node.currentTime || 0)),
            muted: Boolean(node.muted),
            volume: clampNumber(Number(node.volume || 0), 0, 1),
            speed: Number(node.playbackRate || 1),
            isPlaying: !node.paused && !node.ended,
            fullscreen: Boolean(
                fullscreenNode &&
                (fullscreenNode === node ||
                    node.contains(fullscreenNode) ||
                    fullscreenNode === cardNode)
            )
        })
    }

    function handleMetaLoaded() {
        syncFromNode()
        const node = getMedia()
        if (!(node instanceof HTMLVideoElement)) return
        if (state.started) return
        if (!node.autoplay) return
        applySettings()
        node.play().catch(() => {})
    }

    function handleTimeUpdate() {
        const node = getMedia()
        if (node instanceof HTMLVideoElement) {
            setPlaybackState({ currentTime: Math.max(0, Number(node.currentTime || 0)) })
        }
    }

    function handlePlay() {
        if (state.holdingInput) {
            pause()
            return
        }
        if (state.resumeFromInputHold) {
            state.resumeFromInputHold = false
            setPlaybackState({ isPlaying: true, started: true })
            return
        }

        setPlaybackState({ started: true })
        syncFromNode()
        setPlaybackState({ isPlaying: true })
        if (!state.muted && state.volume > 0.001) {
            onAudible?.({ muted: state.muted, volume: state.volume })
        }
        onPlaybackChange?.(true)
    }

    function handlePause() {
        setPlaybackState({ isPlaying: false })
        syncFromNode()
        onPlaybackChange?.(false)
    }

    function handleEnded() {
        const node = getMedia()
        setPlaybackState({
            isPlaying: false,
            started: false,
            currentTime:
                node instanceof HTMLVideoElement
                    ? Math.max(0, Number(node.duration || 0))
                    : state.currentTime
        })
        onPlaybackChange?.(false)
    }

    function pause() {
        const node = getMedia()
        if (node instanceof HTMLVideoElement && !node.paused) {
            node.pause()
        }
        setPlaybackState({ isPlaying: false })
    }

    async function togglePlayback() {
        const node = getMedia()
        if (!(node instanceof HTMLVideoElement)) return
        state.started = true
        if (state.isPlaying) {
            node.pause()
            return
        }
        if (node.paused || node.ended || !state.isPlaying) {
            applySettings() // Ensure settings are applied before play
            await node.play().catch(() => {})
        }
    }

    function seek(seconds) {
        const node = getMedia()
        const raw = Math.max(0, Number(seconds || 0))
        const maxDuration = Math.max(0, Number(node?.duration || state.duration || 0))
        const next = maxDuration > 0 ? Math.min(raw, maxDuration) : raw

        setPlaybackState({ currentTime: next, ...(next > 0 ? { started: true } : {}) })

        if (node instanceof HTMLVideoElement) {
            try {
                node.currentTime = next
            } catch {
                // Ignore
            }
        }
    }

    function applySettings() {
        const node = getMedia()
        if (!(node instanceof HTMLVideoElement)) return
        node.volume = state.volume
        node.muted = state.muted
        node.playbackRate = state.speed
    }

    function setVolume(value) {
        const next = clampNumber(Number(value || 0), 0, 1)
        if (next > 0.001) {
            setPlaybackState({ volume: next, lastAudibleVolume: next, muted: false })
        } else {
            setPlaybackState({ volume: next, muted: true })
        }
        applySettings()

        if (state.isPlaying && !state.muted && state.volume > 0.001) {
            onAudible?.({ muted: state.muted, volume: state.volume })
        }
    }

    function toggleMute() {
        if (state.muted) {
            setPlaybackState({ muted: false })
            if (state.volume <= 0.001) {
                setPlaybackState({ volume: Math.max(0.05, state.lastAudibleVolume || 0.5) })
            }
        } else {
            setPlaybackState({
                ...(state.volume > 0.001 ? { lastAudibleVolume: state.volume } : {}),
                muted: true
            })
        }
        applySettings()

        if (state.isPlaying && !state.muted && state.volume > 0.001) {
            onAudible?.({ muted: state.muted, volume: state.volume })
        }
    }

    function setSpeed(value) {
        const next = Math.max(0.1, Number(value || 1))
        setPlaybackState({ speed: next })
        applySettings()
    }

    async function toggleFullscreen(containerRef = null) {
        const node = getMedia()
        const target = unref(containerRef) || node
        if (!(target instanceof HTMLElement)) return

        if (document.fullscreenElement) {
            await document.exitFullscreen?.().catch(() => {})
        } else {
            await target.requestFullscreen?.().catch(() => {})
        }
        syncFromNode()
    }

    function beginInputHold() {
        if (state.holdingInput) return
        const node = getMedia()
        setPlaybackState({
            holdingInput: true,
            resumeAfterInputHold: Boolean(node && !node.paused)
        })
        pause()
    }

    function endInputHold() {
        if (!state.holdingInput) return
        const shouldResume = state.resumeAfterInputHold
        setPlaybackState({
            holdingInput: false,
            resumeAfterInputHold: false
        })
        if (!shouldResume) return

        const node = getMedia()
        if (node instanceof HTMLVideoElement) {
            applySettings()
            setPlaybackState({ resumeFromInputHold: true })
            node.play().catch(() => {
                setPlaybackState({ resumeFromInputHold: false })
            })
        }
    }

    function resetPlaybackState(duration = 0) {
        setPlaybackState({
            isPlaying: false,
            currentTime: 0,
            duration,
            started: false,
            holdingInput: false,
            resumeAfterInputHold: false,
            resumeFromInputHold: false
        })
        syncFromNode()
    }

    return {
        state,
        syncFromNode,
        handleMetaLoaded,
        handleTimeUpdate,
        handlePlay,
        handlePause,
        handleEnded,
        togglePlayback,
        seek,
        setVolume,
        toggleMute,
        setSpeed,
        toggleFullscreen,
        applySettings,
        beginInputHold,
        endInputHold,
        resetPlaybackState,
        setPlaybackState,
        pause
    }
}
