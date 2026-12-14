const EmojiProps = {
    native: {
        type: Boolean,
        default: false
    },
    tooltip: {
        type: Boolean,
        default: false
    },
    fallback: {
        type: Function
    },
    set: {
        type: String,
        default: 'apple'
    },
    emoji: {
        type: [String, Object],
        required: true
    },
    size: {
        type: Number,
        default: null
    }
}

const PickerProps = {
    perLine: {
        type: Number,
        default: 9
    },
    maxSearchResults: {
        type: Number,
        default: 75
    },
    emojiSize: {
        type: Number,
        default: 24
    },
    title: {
        type: String,
        default: 'Emoji Mart™'
    },
    emoji: {
        type: String,
        default: 'department_store'
    },
    set: {
        type: String,
        default: 'apple'
    },
    native: {
        type: Boolean,
        default: false
    },
    emojiTooltip: {
        type: Boolean,
        default: false
    },
    autoFocus: {
        type: Boolean,
        default: false
    },
    i18n: {
        type: Object,
        default() {
            return {}
        }
    },
    showPreview: {
        type: Boolean,
        default: true
    },
    showSearch: {
        type: Boolean,
        default: true
    },
    showCategories: {
        type: Boolean,
        default: true
    },
    infiniteScroll: {
        type: Boolean,
        default: true
    },
    pickerStyles: {
        type: Object,
        default() {
            return {}
        }
    },
    skin: {
        type: Number,
        default: null
    },
    showSkinTones: {
        type: Boolean,
        default: true
    }
}

export { EmojiProps, PickerProps }
