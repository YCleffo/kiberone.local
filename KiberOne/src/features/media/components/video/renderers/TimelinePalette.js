import { readCssColor, readCssColorList, withAlpha } from '@/shared/ui/controls/lib/canvasSlider.js'

/**
 * Resolves theme-aware colors from CSS variables for timeline rendering.
 */
export function resolveTimelinePalette(rootElement) {
    const style =
        rootElement instanceof HTMLElement && typeof getComputedStyle === 'function'
            ? getComputedStyle(rootElement)
            : null

    // Video/Classic colors
    const played = readCssColorList(
        style,
        ['--video-range-played-color', '--slider-bar-played', '--accent-color'],
        'currentColor'
    )
    const unplayed = readCssColorList(
        style,
        ['--video-range-unplayed-color', '--slider-bar-unplayed'],
        withAlpha(readCssColor(style, '--text-secondary', ''), 0.34, played)
    )
    const thumb = readCssColorList(
        style,
        [
            '--video-range-thumb-color',
            '--video-range-played-color',
            '--slider-bar-played',
            '--accent-color'
        ],
        played
    )
    const textPrimary = readCssColorList(style, ['--text-primary', '--text-main'], played)

    // Waveform colors
    const themeMain = readCssColorList(style, ['--main-color', '--primary-color'], '')
    const themeAccent = readCssColorList(style, ['--accent-color', '--danger-color'], '')
    const themeTextMain = readCssColorList(style, ['--text-main', '--text-primary'], '')

    return {
        played,
        unplayed,
        thumb,
        thumbBorder: readCssColorList(
            style,
            ['--video-range-thumb-border-color', '--main-color'],
            thumb
        ),
        trail: readCssColorList(
            style,
            ['--video-range-trace-color', '--text-primary', '--text-main'],
            withAlpha(textPrimary, 0.78, played)
        ),
        playback: readCssColorList(
            style,
            [
                '--video-range-playback-color',
                '--video-range-trace-color',
                '--video-range-unplayed-color'
            ],
            withAlpha(textPrimary, 0.82, played)
        ),
        playbackMarker: readCssColorList(
            style,
            [
                '--video-range-playback-marker-color',
                '--video-range-playback-color',
                '--video-range-thumb-border-color'
            ],
            withAlpha(textPrimary, 0.92, played)
        ),
        buffered: readCssColorList(
            style,
            [
                '--video-range-buffered-color',
                '--video-range-playback-color',
                '--video-range-unplayed-color'
            ],
            withAlpha(textPrimary, 0.56, played)
        ),
        chapterMarker: readCssColorList(
            style,
            [
                '--video-range-chapter-marker-color',
                '--video-range-playback-marker-color',
                '--video-range-hover-line-color'
            ],
            withAlpha(textPrimary, 0.82, played)
        ),
        hover: readCssColorList(
            style,
            [
                '--video-range-hover-line-color',
                '--slider-bar-glow',
                '--waveform-hover-line',
                '--text-secondary'
            ],
            thumb
        ),
        previewBg: readCssColorList(
            style,
            ['--video-range-preview-bg', '--waveform-bg-start', '--main-color'],
            thumb
        ),

        bgStart: readCssColorList(
            style,
            ['--waveform-bg-start', '--video-range-preview-bg', '--color-static-wave-bg-0'],
            themeMain || 'currentColor'
        ),
        bgEnd: readCssColorList(
            style,
            ['--waveform-bg-end', '--color-static-wave-bg-1'],
            themeMain || 'currentColor'
        ),
        centerLine: readCssColorList(
            style,
            ['--waveform-center-line'],
            withAlpha(themeAccent, 0.32, 'currentColor')
        ),
        progressFill: readCssColorList(
            style,
            ['--waveform-progress-fill'],
            withAlpha(themeAccent, 0.18, 'transparent')
        ),
        barPlayed: readCssColorList(
            style,
            ['--waveform-bar-played', '--slider-bar-played'],
            withAlpha(themeAccent, 0.96, 'currentColor')
        ),
        barUnplayed: readCssColorList(
            style,
            ['--waveform-bar-unplayed', '--slider-bar-unplayed'],
            withAlpha(themeMain, 0.56, 'currentColor')
        ),
        barGlow: readCssColorList(
            style,
            ['--waveform-bar-glow', '--slider-bar-glow'],
            withAlpha(themeTextMain || themeAccent, 0.92, 'currentColor')
        ),
        playhead: readCssColorList(
            style,
            ['--waveform-playhead', '--text-primary'],
            'currentColor'
        ),
        hoverLine: readCssColorList(
            style,
            ['--waveform-hover-line', '--video-range-hover-line-color'],
            withAlpha(themeTextMain || themeAccent, 0.46, 'currentColor')
        )
    }
}
