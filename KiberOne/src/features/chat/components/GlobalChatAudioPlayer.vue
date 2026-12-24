<script setup>
import { computed } from 'vue'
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
const trackTitle = computed(() =>
    playerStore.isVoiceTrack ? 'Голосовое сообщение' : `${trackMeta.value.artist} — ${trackMeta.value.title}`
)
</script>

<template>
    <teleport :to="effectiveTeleportTarget">
        <transition name="k-fade" :css="!isInChat">
            <div
                v-if="playerStore.isVisible && playerStore.currentTrack"
                class="chat-global-player f fdc"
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
                        icon-size="16"
                        hint-u="Воспроизведение / Пауза"
                        aria-label="Воспроизведение / Пауза"
                        @click="togglePlayPause"
                    />

                    <div class="audio-meta min-w-0 flex-1">
                        <p
                            class="audio-title text-ellipsis m-0"
                            :title="trackTitle"
                        >
                            {{ trackTitle }}
                        </p>
                    </div>

                    <div class="f faic g6">
                        <AppButton
                            variant="ghost"
                            size="sm"
                            icon-only
                            icon="audio-expand"
                            icon-size="14"
                            hint-u="Развернуть"
                            aria-label="Развернуть"
                            @click="isCollapsed = false"
                        />
                        <AppButton
                            variant="ghost"
                            size="sm"
                            icon-only
                            icon="close-cross"
                            icon-size="14"
                            hint-u="Закрыть"
                            aria-label="Закрыть"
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
                        :title="trackTitle"
                        :current-time="playerStore.currentTime"
                        :duration="playerStore.duration"
                    >
                        <template #leading>
                            <AudioTransportControls
                                :is-playing="playerStore.isPlaying"
                                :has-previous="hasPrevTrack"
                                :has-next="hasNextTrack"
                                :show-track-navigation="!playerStore.isVoiceTrack"
                                @previous="playPrevTrack"
                                @toggle="togglePlayPause"
                                @next="playNextTrack"
                            />
                        </template>
                        <template #trailing>
                            <div v-if="isInChat" class="audio-extra-controls f faic g6">
                                <AudioPlaybackOptions
                                    :repeat-mode="playerStore.repeatMode"
                                    :show-repeat="!playerStore.isVoiceTrack"
                                    :playback-rate="playerStore.playbackRate"
                                    :show-equalizer="playerStore.showEqualizer"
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
                                        hint-u="Громкость"
                                        aria-label="Громкость"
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
                                    hint-u="Закрыть"
                                    aria-label="Закрыть"
                                    @click="playerStore.close()"
                                />
                            </div>
                            <div v-else class="f faic g6">
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    icon="audio-collapse"
                                    icon-size="14"
                                    hint-u="Свернуть"
                                    aria-label="Свернуть"
                                    @click="isCollapsed = true"
                                />
                                <AppButton
                                    variant="ghost"
                                    size="sm"
                                    icon-only
                                    icon="close-cross"
                                    icon-size="14"
                                    hint-u="Закрыть"
                                    aria-label="Закрыть"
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
                            :show-repeat="!playerStore.isVoiceTrack"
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
                                    hint-u="Громкость"
                                    aria-label="Громкость"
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
                    :loop="!playerStore.isVoiceTrack && playerStore.repeatMode === 'one'"
                    @loadedmetadata="onLoadedMetadata"
                    @durationchange="onLoadedMetadata"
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
