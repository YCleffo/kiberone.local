import { describe, it, expect } from 'vitest'
import {
    DEFAULT_SPEED_OPTIONS,
    DEFAULT_QUALITY_OPTIONS,
    sharedVideoTransportProps,
    sharedVideoViewerProps
} from '@/features/media/components/video/videoControlsProps'

describe('videoControlsProps', () => {
    it('provides standard speed options list', () => {
        expect(Array.isArray(DEFAULT_SPEED_OPTIONS)).toBe(true)
        expect(DEFAULT_SPEED_OPTIONS.length).toBe(6)
        expect(DEFAULT_SPEED_OPTIONS[0]).toEqual({ value: 0.5, label: '0.5x' })
        expect(DEFAULT_SPEED_OPTIONS[2]).toEqual({ value: 1, label: '1x' })
    })

    it('provides standard quality options list', () => {
        expect(Array.isArray(DEFAULT_QUALITY_OPTIONS)).toBe(true)
        expect(DEFAULT_QUALITY_OPTIONS.length).toBe(8)
        expect(DEFAULT_QUALITY_OPTIONS[0]).toEqual({ value: 'auto', label: 'АВТО' })
    })

    it('defines sharedVideoTransportProps with required functions', () => {
        expect(sharedVideoTransportProps.onTogglePlayback.required).toBe(true)
        expect(sharedVideoTransportProps.onToggleMute.required).toBe(true)
        expect(sharedVideoTransportProps.onSetVolume.required).toBe(true)
        expect(sharedVideoTransportProps.onSetSpeed.required).toBe(true)
        expect(sharedVideoTransportProps.isPlaying.default).toBe(false)
        expect(sharedVideoTransportProps.volume.default).toBe(1)
    })

    it('sharedVideoViewerProps extends sharedVideoTransportProps with timeline props', () => {
        expect(sharedVideoViewerProps.onSeek.required).toBe(true)
        expect(sharedVideoViewerProps.durationSec.default).toBe(0)
        expect(sharedVideoViewerProps.isPlaying.default).toBe(false)
        expect(sharedVideoViewerProps.onTogglePlayback.required).toBe(true)
    })
})
