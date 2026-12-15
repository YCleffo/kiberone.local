<template>
    <div class="emoji-mart-search">
        <input
            id="emoji-mart-search"
            name="emoji_mart_search"
            type="search"
            :placeholder="i18n.search"
            role="textbox"
            autocomplete="off"
            aria-autocomplete="list"
            aria-owns="emoji-mart-list"
            aria-label="Поиск эмодзи"
            aria-describedby="emoji-mart-search-description"
            @keydown.enter="() => $emit('enter')"
            v-model="value"
        />
    </div>
</template>

<script>
export default {
    props: {
        data: {
            type: Object,
            required: true
        },
        i18n: {
            type: Object,
            required: true
        },
        autoFocus: {
            type: Boolean,
            default: false
        },
        onSearch: {
            type: Function,
            required: true
        },
        onEnter: {
            type: Function,
            required: false
        }
    },
    emits: ['search', 'enter'],
    data() {
        return {
            value: ''
        }
    },
    computed: {
        emojiIndex() {
            return this.data
        }
    },
    watch: {
        value() {
            this.$emit('search', this.value)
        }
    },
    methods: {
        clear() {
            this.value = ''
        }
    },
    mounted() {
        let $input = this.$el.querySelector('input')

        if (this.autoFocus) {
            $input.focus()
        }
    }
}
</script>
