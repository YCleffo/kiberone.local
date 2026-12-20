<script setup>
import { useGlobalChatAudioPlayer } from '../composables/useGlobalChatAudioPlayer.js'
import ChatAudioEqualizerPanel from './ChatAudioEqualizerPanel.vue'
import AudioPlayerShell from './AudioPlayerShell.vue'
import AudioPlaybackOptions from './AudioPlaybackOptions.vue'
import AudioTimeline from './AudioTimeline.vue'
import AudioTransportControls from './AudioTransportControls.vue'
import AppButton from '@/shared/ui/actions/AppButton.vue'
import AppSlider from '@/shared/ui/forms/fields/AppSlider.vue'

import { formatMediaTime } from '@/shared/media/mediaHelpers.js'
const {
    playerStore, isCollapsed, isInChat, effectiveTeleportTarget, audioRef, isSeeking, trackMeta,
    hasPrevTrack, hasNextTrack, playPrevTrack, playNextTrack, toggleRepeatMode, toggleMute,
    setSpeed, currentAudioSrc, progressPercent, syncGlobalAudioState, togglePlayPause,
    onLoadedMetadata, onTimeUpdate, onSeek, onPlay, onPause, onEnded, onError
} = useGlobalChatAudioPlayer()
</script>

<template>
    <teleport :to="effectiveTeleportTarget">
        <transition name="k-fade">
            <div
                v-if="playerStore.isVisible && playerStore.currentTrack"
                class="chat-global-player f fdc scrollbar"
                :class="{
                    'is-in-chat': isInChat,
                    'is-collapsed': isCollapsed && !isInChat,
                    'is-floating': !isInChat
                }"
            >
                <div
                    v-if="isCollapsed && !isInChat"
                    class="chat-global-player-collapsed-content f faic fjcsb w-100"
                >
                    <AppButton
                        variant="primary"
                        size="sm"
                        icon-only
                        :icon="playerStore.isPlaying ? 'pause' : 'play'"
                        icon-size="14"
                        title="Воспроизведение / Пауза"
                        @click="togglePlayPause"
                    />

                    <div class="audio-meta min-w-0 flex-1">
                        <p
                            class="audio-title text-ellipsis m-0"
                            :title="`${trackMeta.artist} — ${trackMeta.title}`"
                        >
                            {{ trackMeta.artist }} — {{ trackMeta.title }}
                        </p>
                    </div>

                    <div class="f faic g6">
                        <AppButton
                            variant="ghost"
                            size="sm"
                            icon-only
                            icon="audio-expand"
                            icon-size="16"
                            title="Развернуть"
                            @click="isCollapsed = false"
                        />
                        <AppButton
                            variant="ghost"
                            size="sm"
                            icon-only
                            icon="close-cross"
                            icon-size="14"
                            title="Закрыть"
                            @click="playerStore.close()"
                        />
                    </div>

                    <div class="collapsed-progress-bar" :style="{ width: `${progressPercent}%` }" />
                </div>

                <div
                    v-else
                    class="w-100 f fdc"
                    :class="
                        isInChat
                            ? 'chat-global-player-expanded-content'
                            : 'chat-global-player-floating-expanded-content g6'
                    "
                >
                    <AudioPlayerShell
                        :class="isInChat ? 'chat-global-player-head' : 'chat-global-player-row-top'"
                        global
                        :show-time="isInChat"
                        :title="`${trackMeta.artist} — ${trackMeta.title}`"
                        :current-time="playerStore.currentTime"
                        :duration="playerStore.duration"
                    >
                        <template #leading>
                            <AudioTransportControls
                                :is-playing="playerStore.isPlaying"
                                :has-previous="hasPrevTrack"
                                :has-next="hasNextTrack"
                                @previous="playPrevTrack"
                                @toggle="togglePlayPause"
                                @next="playNextTrack"
                            />
                        </template>
                        <template #trailing>
                            <div v-if="isInChat" class="audio-extra-controls f faic g6">
                                <AudioPlaybackOptions
                                    :repeat-mode="playerStore.repeatMode"
                                    :playback-rate="playerStore.playbackRate"
                                    :show-equalizer="playerStore.showEqualizer"
                                    compact-label
                                    @toggle-repeat="toggleRepeatMode"
                                    @set-speed="setSpeed"
                                    @toggle-equalizer="
                                        playerStore.showEqualizer = !playerStore.showEqualizer
                                    "
                                />
                                <div class="audio-volume-control f faic g6">
                                    <AppButton
                                        variant="ghost"
                                        size="sm"
                                        icon-only
                                        :icon="
                                            playerStore.volume > 0
                                                ? 'audio-volume-high'
                                                : 'audio-volume-mute'
                                        "
                                        icon-size="14"
                                        title="Громкость"
                                        @click="toggleMute"
                                    />
                                    <AppSlider
                                        id="global-audio-volume-inline"
                                        name="global_audio_volume_inline"
                                        :model-value="playerStore.volume"
                                        min="0"
                                        max="1"
                                        step="0.05"
                                        class="volume-range"
                                        aria-label="Громкость"
                                        @input="playerStore.setVolume($event.target.value)"
                                    />
                                </div>
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    icon="close-cross"
                                    icon-size="14"
                                    title="Закрыть"
                                    @click="playerStore.close()"
                                />
                            </div>
                            <div v-else class="f faic g6">
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    icon="audio-collapse"
                                    icon-size="16"
                                    title="Свернуть"
                                    @click="isCollapsed = true"
                                />
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    icon="close-cross"
                                    icon-size="14"
                                    title="Закрыть"
                                    @click="playerStore.close()"
                                />
                            </div>
                        </template>
                        <template #progress>
                            <AudioTimeline
                                :id="
                                    isInChat
                                        ? 'global-audio-timeline-inline'
                                        : 'global-audio-timeline-floating'
                                "
                                :current-time="playerStore.currentTime"
                                :duration="playerStore.duration"
                                @seek="onSeek"
                                @interaction-start="isSeeking = true"
                                @interaction-end="isSeeking = false"
                            />
                        </template>
                    </AudioPlayerShell>

                    <div v-if="!isInChat" class="chat-global-player-row-bottom f faic fjcsb g6">
                        <AudioPlaybackOptions
                            :repeat-mode="playerStore.repeatMode"
                            :playback-rate="playerStore.playbackRate"
                            :show-equalizer="playerStore.showEqualizer"
                            @toggle-repeat="toggleRepeatMode"
                            @set-speed="setSpeed"
                            @toggle-equalizer="
                                playerStore.showEqualizer = !playerStore.showEqualizer
                            "
                        />
                        <div class="f faic g6">
                            <div class="audio-volume-control f faic g6">
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    :icon="
                                        playerStore.volume > 0
                                            ? 'audio-volume-high'
                                            : 'audio-volume-mute'
                                    "
                                    icon-size="14"
                                    title="Громкость"
                                    @click="toggleMute"
                                />
                                <AppSlider
                                    id="global-audio-volume-floating"
                                    name="global_audio_volume_floating"
                                    :model-value="playerStore.volume"
                                    min="0"
                                    max="1"
                                    step="0.05"
                                    class="volume-range"
                                    aria-label="Громкость"
                                    @input="playerStore.setVolume($event.target.value)"
                                />
                            </div>
                            <div class="audio-time">
                                {{ formatMediaTime(playerStore.currentTime) }} /
                                {{ formatMediaTime(playerStore.duration) }}
                            </div>
                        </div>
                    </div>

                    <transition name="k-fade">
                        <div
                            v-if="playerStore.showEqualizer"
                            class="chat-global-player-eq-popover scrollbar scrollbar--hidden"
                        >
                            <ChatAudioEqualizerPanel />
                        </div>
                    </transition>
                </div>

                <audio
                    ref="audioRef"
                    :src="currentAudioSrc"
                    crossorigin="anonymous"
                    preload="metadata"
                    :loop="playerStore.repeatMode === 'one'"
                    @loadedmetadata="onLoadedMetadata"
                    @timeupdate="onTimeUpdate"
                    @play="onPlay"
                    @pause="onPause"
                    @ended="onEnded"
                    @error="onError"
                    @progress="syncGlobalAudioState"
                    @playing="syncGlobalAudioState"
                    @waiting="syncGlobalAudioState"
                    @stalled="syncGlobalAudioState"
                    @canplay="syncGlobalAudioState"
                    @canplaythrough="syncGlobalAudioState"
                    @loadeddata="syncGlobalAudioState"
                />
            </div>
        </transition>
    </teleport>
</template>
