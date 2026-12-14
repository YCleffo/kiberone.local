export const DEFAULT_SPEED_OPTIONS = Object.freeze(
    [0.5, 0.75, 1, 1.25, 1.5, 2].map((value) => ({
        value,
        label: `${value
            .toFixed(2)
            .replace(/\.00$/, '')
            .replace(/(\.\d)0$/, '$1')}x`
    }))
)

export const DEFAULT_QUALITY_OPTIONS = Object.freeze([
    { value: 'auto', label: 'АВТО' },
    { value: 'full', label: 'Макс.' },
    { value: '1080', label: '1080p' },
    { value: '960', label: '960p' },
    { value: '720', label: '720p' },
    { value: '540', label: '540p' },
    { value: '480', label: '480p' },
    { value: '360', label: '360p' }
])

export const sharedVideoTransportProps = {
    isPlaying: { type: Boolean, default: false },
    muted: { type: Boolean, default: false },
    volume: { type: Number, default: 1 },
    speed: { type: Number, default: 1 },
    onTogglePlayback: { type: Function, required: true },
    onToggleMute: { type: Function, required: true },
    onSetVolume: { type: Function, required: true },
    onSetSpeed: { type: Function, required: true },
    showSpeed: { type: Boolean, default: true },
    speedOptions: { type: Array, default: () => [] },
    speedHint: { type: String, default: '' },
    showQuality: { type: Boolean, default: false },
    quality: { type: [String, Number], default: 'auto' },
    qualityOptions: { type: Array, default: () => [] },
    qualityHint: { type: String, default: '' },
    onSetQuality: { type: Function, default: null },
    playLabel: { type: String, default: '' },
    muteLabel: { type: String, default: '' },
    volumeLabel: { type: String, default: '' },
    speedLabel: { type: String, default: '' },
    qualityLabel: { type: String, default: '' },
    volumeSliderName: { type: String, default: 'video-volume' },
    volumeSliderClass: { type: String, default: 'generated-volume-inline' },
    volumeBarCount: { type: Number, default: 44 },
    testIdPrefix: { type: String, default: '' },
    onSpeedOpen: { type: Function, default: null },
    onSpeedClose: { type: Function, default: null },
    onSpeedFocusIn: { type: Function, default: null },
    onSpeedFocusOut: { type: Function, default: null },
    onQualityOpen: { type: Function, default: null },
    onQualityClose: { type: Function, default: null },
    onQualityFocusIn: { type: Function, default: null },
    onQualityFocusOut: { type: Function, default: null }
}

export const sharedVideoViewerProps = {
    ...sharedVideoTransportProps,
    currentSec: { type: Number, default: 0 },
    bufferedSec: { type: Number, default: 0 },
    durationSec: { type: Number, default: 0 },
    timelineModelValue: { type: Number, default: 0 },
    onSeek: { type: Function, required: true },
    sourceUrl: { type: String, default: '' },
    previewSourceUrl: { type: String, default: '' },
    mediaKey: { type: String, default: '' },
    timelineLabels: { type: Array, default: () => [] },
    timelinePlaybackRate: { type: Number, default: 0 },
    timelineStep: { type: Number, default: 0.01 },
    onInteractionStart: { type: Function, default: null },
    onInteractionEnd: { type: Function, default: null },
    timelineAriaLabel: { type: String, default: 'Позиция видео' },
    controlsRowClass: {
        type: String,
        default: 'viewer-video-controls-row viewer-video-controls-row--iconic'
    },
    timelineClass: { type: String, default: 'viewer-video-timeline' },
    timeClass: { type: String, default: 'viewer-video-time' },
    timelineSeekbarClass: { type: String, default: '' },
    controlsRowRefFn: { type: Function, default: null },
    timelineFirst: { type: Boolean, default: false },
    formatDuration: { type: Function, default: null }
}
