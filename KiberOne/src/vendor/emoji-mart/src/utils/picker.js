export class PickerView {
    constructor(pickerComponent) {
        this._vm = pickerComponent
        this._data = pickerComponent.data

        this._categories = []
        this._categories.push(...this._data.categories())
        this._categories = this._categories.filter((category) => {
            return category.emojis.length > 0
        })

        this._categories[0].first = true

        this.activeCategory = this._categories[0]
        this.searchEmojis = null

        this.previewEmoji = null
        this.previewEmojiCategoryIdx = 0
        this.previewEmojiIdx = -1
    }

    onScroll() {
        if (this.searchEmojis !== null) return
        const scrollElement = this._vm.$refs.scroll
        const scrollTop = scrollElement.scrollTop

        let activeCategory = this.filteredCategories[0]
        for (let i = 0, l = this.filteredCategories.length; i < l; i++) {
            let category = this.filteredCategories[i]
            let component = this._vm.getCategoryComponent(i)
            if (component && component.$el.offsetTop - 50 > scrollTop) {
                break
            }
            activeCategory = category
        }
        this.activeCategory = activeCategory
    }

    get allCategories() {
        return this._categories
    }

    get filteredCategories() {
        if (this.searchEmojis) {
            return [
                {
                    id: 'search',
                    name: 'Search',
                    emojis: this.searchEmojis
                }
            ]
        }
        return this._categories.filter((category) => {
            let hasEmojis = category.emojis.length > 0
            return hasEmojis
        })
    }

    get previewEmojiCategory() {
        if (this.previewEmojiCategoryIdx >= 0) {
            return this.filteredCategories[this.previewEmojiCategoryIdx]
        }
        return null
    }

    onAnchorClick(category) {
        if (this.searchEmojis) {
            return
        }
        let i = this.filteredCategories.indexOf(category)
        let component = this._vm.getCategoryComponent(i)
        let scrollToComponent = () => {
            if (component) {
                let top = component.$el.offsetTop
                if (category.first) {
                    top = 0
                }
                this._vm.$refs.scroll.scrollTop = top
            }
        }
        if (this._vm.infiniteScroll) {
            scrollToComponent()
        } else {
            this.activeCategory = this.filteredCategories[i]
        }
    }

    onSearch(value) {
        let emojis = this._data.search(value, this._vm.maxSearchResults)
        this.searchEmojis = emojis

        this.previewEmojiCategoryIdx = 0
        this.previewEmojiIdx = emojis?.length ? 0 : -1
        this.updatePreviewEmoji()
        this._vm.$nextTick(() => {
            if (this._vm.$refs.scroll) this._vm.$refs.scroll.scrollTop = 0
        })
    }

    onEmojiEnter(emoji) {
        this.previewEmoji = emoji
        this.previewEmojiIdx = -1
        this.previewEmojiCategoryIdx = -1
    }

    onEmojiLeave() {
        this.previewEmoji = null
    }

    updatePreviewEmoji() {
        this.previewEmoji = this.filteredCategories[this.previewEmojiCategoryIdx]?.emojis[this.previewEmojiIdx] || null

        this._vm.$nextTick(() => {
            const scrollEl = this._vm.$refs.scroll
            if (!scrollEl) return
            const emojiEl = scrollEl.querySelector('.emoji-mart-emoji-selected')

            const scrollHeight = scrollEl.offsetTop - scrollEl.offsetHeight
            if (
                emojiEl &&
                emojiEl.offsetTop + emojiEl.offsetHeight > scrollHeight + scrollEl.scrollTop
            ) {
                scrollEl.scrollTop += emojiEl.offsetHeight
            }
            if (emojiEl && emojiEl.offsetTop < scrollEl.scrollTop) {
                scrollEl.scrollTop -= emojiEl.offsetHeight
            }
        })
    }

    emojisLength(categoryIdx) {
        if (categoryIdx == -1) {
            return 0
        }
        return this.filteredCategories[categoryIdx].emojis.length
    }
}
