<template>
    <section class="emoji-mart emoji-mart-static">
        <div class="emoji-mart-bar emoji-mart-bar-anchors" v-if="showCategories">
            <anchors
                :data="data"
                :i18n="mergedI18n"
                :categories="view.allCategories"
                :active-category="view.activeCategory"
                @click="onAnchorClick"
            />
            <skins-component v-if="showSkinTones" :skin="activeSkin" @change="onSkinChange" />
        </div>

        <slot
            name="searchTemplate"
            :data="data"
            :i18n="i18n"
            :auto-focus="autoFocus"
            :on-search="onSearch"
        >
            <SearchComponent
                v-if="showSearch"
                ref="search"
                :data="data"
                :i18n="mergedI18n"
                :auto-focus="autoFocus"
                :on-search="onSearch"
                @search="onSearch"
                @enter="onEnter"
                @select="onTextSelect"
            />
        </slot>

        <div role="tabpanel" class="emoji-mart-scroll" ref="scroll" @scroll="onScroll">
            <div
                id="emoji-mart-list"
                ref="scrollContent"
                :class="{
                    'emoji-mart-no-results': !hasResults
                }"
            >
                <slot name="customCategory" />

                <category
                    v-for="(category, idx) in view.filteredCategories"
                    v-show="infiniteScroll || category == view.activeCategory || isSearching"
                    :ref="'categories_' + idx"
                    :key="category.id"
                    :data="data"
                    :i18n="mergedI18n"
                    :id="category.id"
                    :name="category.name"
                    :emojis="category.emojis"
                    :emoji-props="emojiProps"
                />
            </div>
        </div>
    </section>
</template>

<script>
import schoolConsole from '@/shared/lib/schoolConsole.js'
import { deepMerge } from '../utils'
import { PickerProps } from '../utils/shared-props'
import { PickerView } from '../utils/picker'
import Anchors from './anchorsComponent.vue'
import Category from './categoryComponent.vue'
import SearchComponent from './searchComponent.vue'
import SkinsComponent from './skinsComponent.vue'

const I18N = {
    search: 'Поиск',
    notfound: 'Ничего не найдено',
    categories: {
        search: 'Результаты поиска',
        recent: 'Часто используемые',
        smileys: 'Смайлы и эмоции',
        people: 'Люди и тело',
        nature: 'Животные и природа',
        foods: 'Еда и напитки',
        activity: 'Активности',
        places: 'Путешествия и места',
        objects: 'Объекты',
        symbols: 'Символы',
        flags: 'Флаги',
        custom: 'Пользовательские'
    }
}

export default {
    props: {
        ...PickerProps,
        data: {
            type: Object,
            required: true
        },
        emojis: {
            type: Array
        }
    },
    emits: ['select', 'skin-change'],
    data() {
        let initialSkin = 1
        if (typeof window !== 'undefined' && window.localStorage) {
            try {
                const saved = localStorage.getItem('kiberone_emoji_skin')
                if (saved) {
                    const parsed = Number(saved)
                    if (parsed >= 1 && parsed <= 6) {
                        initialSkin = parsed
                    }
                }
            } catch {
                // Ignore storage errors
            }
        }
        return {
            view: new PickerView(this),
            activeSkin: this.skin != null ? this.skin : initialSkin
        }
    },
    watch: {
        skin(newSkin) {
            if (newSkin && newSkin !== this.activeSkin) {
                this.activeSkin = newSkin
            }
        }
    },
    computed: {
        emojiProps() {
            return {
                native: this.native,
                set: this.set,
                skin: this.activeSkin,
                emojiTooltip: this.emojiTooltip,
                emojiSize: this.emojiSize,
                selectedEmoji: this.view.previewEmoji,
                selectedEmojiCategory: this.view.previewEmojiCategory,
                onEnter: this.onEmojiEnter.bind(this),
                onLeave: this.onEmojiLeave.bind(this),
                onClick: this.onEmojiClick.bind(this)
            }
        },
        hasResults() {
            return this.view.filteredCategories.some(
                (category) => category.emojis && category.emojis.length > 0
            )
        },
        filteredCategories() {
            return this.view.filteredCategories
        },
        mergedI18n() {
            return deepMerge(I18N, this.i18n || {})
        },
        idleEmoji() {
            try {
                return this.data.emoji(this.emoji)
            } catch (e) {
                schoolConsole.error(
                    'Недоступен preview emoji',
                    'Default preview emoji `' +
                        this.emoji +
                        '` недоступен, проверьте свойство Picker `emoji`',
                    e
                )
                return this.data.firstEmoji()
            }
        },
        isSearching() {
            return this.view.searchEmojis != null
        }
    },
    methods: {
        onSkinChange(skin) {
            this.activeSkin = skin
            if (typeof window !== 'undefined' && window.localStorage) {
                try {
                    localStorage.setItem('kiberone_emoji_skin', String(skin))
                } catch {
                    // Ignore storage errors
                }
            }
            this.$emit('skin-change', skin)
        },
        onScroll() {
            if (this.infiniteScroll && !this.waitingForPaint) {
                this.waitingForPaint = true
                window.requestAnimationFrame(this.onScrollPaint.bind(this))
            }
        },
        onScrollPaint() {
            this.waitingForPaint = false
            this.view.onScroll()
        },
        onAnchorClick(category) {
            if (this.isSearching) {
                this.$refs.search?.clear()
                this.view.onSearch('')
                this.$nextTick(() => this.view.onAnchorClick(category))
                return
            }
            this.view.onAnchorClick(category)
        },
        onSearch(value) {
            this.view.onSearch(value)
        },
        onEmojiEnter(emoji) {
            this.view.onEmojiEnter(emoji)
        },
        onEmojiLeave(emoji) {
            this.view.onEmojiLeave(emoji)
        },
        onEnter() {
            if (!this.view.previewEmoji) {
                return
            }
            this.$emit('select', this.view.previewEmoji.getSkin(this.activeSkin))
            // frequently.add(this.view.previewEmoji)
        },
        onEmojiClick(emoji) {
            this.$emit('select', emoji)
            // frequently.add(emoji)
        },
        onTextSelect($event) {
            $event.stopPropagation()
        },
        getCategoryComponent(index) {
            let component = this.$refs['categories_' + index]
            if (component && '0' in component) {
                return component['0']
            }
            return component
        }
    },
    components: {
        Anchors,
        Category,
        SearchComponent,
        SkinsComponent
    }
}
</script>

<style scoped>
.emoji-mart-bar-anchors {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--gap-4);
    padding: 0 var(--padding-6);
    min-width: 0;
}

.emoji-mart-bar-anchors :deep(.emoji-mart-anchors) {
    flex: 1 1 0;
    min-width: 0;
}
</style>
