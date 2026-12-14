import { defineStore } from 'pinia'
import { computed } from 'vue'
import { useChatConnectivityStore } from './modules/connectivityStore.js'
import { useChatMessagesStore } from './modules/messagesStore.js'
import { useChatParticipantsStore } from './modules/participantsStore.js'
import { useChatMediaStore } from './modules/mediaStore.js'
import { useChatVoiceMessagesStore } from './modules/voiceMessagesStore.js'

export const useChatStore = defineStore('chatStore', () => {
    const connectivityStore = useChatConnectivityStore()
    const messagesStore = useChatMessagesStore()
    const participantsStore = useChatParticipantsStore()
    const mediaStore = useChatMediaStore()
    const voiceMessagesStore = useChatVoiceMessagesStore()

    // connectivityStore writable computed values
    const chatAuthUserId = computed({
        get: () => connectivityStore.chatAuthUserId,
        set: (val) => {
            connectivityStore.chatAuthUserId = val
        }
    })
    const isConnected = computed({
        get: () => connectivityStore.isConnected,
        set: (val) => {
            connectivityStore.isConnected = val
        }
    })
    const isConnecting = computed({
        get: () => connectivityStore.isConnecting,
        set: (val) => {
            connectivityStore.isConnecting = val
        }
    })
    const isRealtimeInitialized = computed(() => connectivityStore.isRealtimeInitialized)
    const nextRetrySeconds = computed({
        get: () => connectivityStore.nextRetrySeconds,
        set: (val) => {
            connectivityStore.nextRetrySeconds = val
        }
    })

    // messagesStore writable computed values
    const currentChat = computed({
        get: () => messagesStore.currentChat,
        set: (val) => {
            messagesStore.currentChat = val
        }
    })
    const messages = computed({
        get: () => messagesStore.messages,
        set: (val) => {
            messagesStore.messages = val
        }
    })
    const IsGroupAdd = computed({
        get: () => messagesStore.IsGroupAdd,
        set: (val) => {
            messagesStore.IsGroupAdd = val
        }
    })
    const messagesLoaded = computed({
        get: () => messagesStore.messagesLoaded,
        set: (val) => {
            messagesStore.messagesLoaded = val
        }
    })
    const replyToMessage = computed({
        get: () => messagesStore.replyToMessage,
        set: (val) => {
            messagesStore.replyToMessage = val
        }
    })
    const editingMessage = computed({
        get: () => messagesStore.editingMessage,
        set: (val) => {
            messagesStore.editingMessage = val
        }
    })
    const forwardMessage = computed({
        get: () => messagesStore.forwardMessage,
        set: (val) => {
            messagesStore.forwardMessage = val
        }
    })
    const chats = computed({
        get: () => messagesStore.chats,
        set: (val) => {
            messagesStore.chats = val
        }
    })
    const isLoadingMessages = computed({
        get: () => messagesStore.isLoadingMessages,
        set: (val) => {
            messagesStore.isLoadingMessages = val
        }
    })
    const isGroupChat = computed({
        get: () => messagesStore.isGroupChat,
        set: (val) => {
            messagesStore.isGroupChat = val
        }
    })
    const isReplying = computed({
        get: () => messagesStore.isReplying,
        set: (val) => {
            messagesStore.isReplying = val
        }
    })
    const lastMessages = computed({
        get: () => messagesStore.lastMessages,
        set: (val) => {
            messagesStore.lastMessages = val
        }
    })
    const hasMoreMessages = computed({
        get: () => messagesStore.hasMoreMessages,
        set: (val) => {
            messagesStore.hasMoreMessages = val
        }
    })
    const hasMoreNewMessages = computed({
        get: () => messagesStore.hasMoreNewMessages,
        set: (val) => {
            messagesStore.hasMoreNewMessages = val
        }
    })
    const naturalMediaMeta = computed({
        get: () => messagesStore.naturalMediaMeta,
        set: (val) => {
            messagesStore.naturalMediaMeta = val
        }
    })
    const attachmentSelectionState = computed({
        get: () => messagesStore.attachmentSelectionState,
        set: (val) => {
            messagesStore.attachmentSelectionState = val
        }
    })

    // participantsStore writable computed values
    const students = computed({
        get: () => participantsStore.students,
        set: (val) => {
            participantsStore.students = val
        }
    })
    const isLoadingUsers = computed({
        get: () => participantsStore.isLoadingUsers,
        set: (val) => {
            participantsStore.isLoadingUsers = val
        }
    })
    const companionId = computed({
        get: () => participantsStore.companionId,
        set: (val) => {
            participantsStore.companionId = val
        }
    })
    const usersLastVisit = computed({
        get: () => participantsStore.usersLastVisit,
        set: (val) => {
            participantsStore.usersLastVisit = val
        }
    })

    // read-only/facade computed values
    const currentUser = computed(() => connectivityStore.currentUser)
    const unreadChatsCount = computed(() => messagesStore.unreadChatsCount)
    const getSelectedMessages = computed(() => messagesStore.getSelectedMessages)
    const isSelected = computed(() => messagesStore.getSelectedMessages)

    // resetStore facade
    const resetStore = () => {
        connectivityStore.resetStore()
        messagesStore.resetChatSession()

        messagesStore.chats = []
        messagesStore.IsGroupAdd = 0
        messagesStore.isGroupChat = false
        messagesStore.isReplying = false
        messagesStore.lastMessages = {}
        participantsStore.usersLastVisit = {}
        participantsStore.students = []
        participantsStore.isLoadingUsers = false
    }

    return {
        // State & Computed
        chats,
        currentChat,
        messages,
        companionId,
        isLoadingMessages,
        isSelected,
        messagesLoaded,
        replyToMessage,
        editingMessage,
        forwardMessage,
        IsGroupAdd,
        isGroupChat,
        isReplying,
        lastMessages,
        hasMoreMessages,
        hasMoreNewMessages,
        naturalMediaMeta,
        attachmentSelectionState,
        usersLastVisit,
        unreadChatsCount,
        isConnected,
        isConnecting,
        isRealtimeInitialized,
        nextRetrySeconds,
        students,
        isLoadingUsers,
        chatAuthUserId,
        currentUser,
        getSelectedMessages,

        // connectivityStore actions
        setUserOnlineStatus: connectivityStore.setUserOnlineStatus,
        startPresenceTracking: connectivityStore.startPresenceTracking,
        stopPresenceTracking: connectivityStore.stopPresenceTracking,
        initSocket: connectivityStore.initSocket,
        initializeRealtime: connectivityStore.initializeRealtime,
        reconnect: connectivityStore.reconnect,
        activateRealtime: connectivityStore.activateRealtime,
        deactivateRealtime: connectivityStore.deactivateRealtime,
        disconnectRealtime: connectivityStore.deactivateRealtime,

        // messagesStore actions
        retrySendMessage: messagesStore.retrySendMessage,
        removeFailedMessage: messagesStore.removeFailedMessage,
        fetchChats: messagesStore.fetchChats,
        pollCurrentChat: messagesStore.pollCurrentChat,
        setCurrentChat: messagesStore.setCurrentChat,
        sendMessageToApiAndEmit: messagesStore.sendMessageToApiAndEmit,
        loadMessages: messagesStore.loadMessages,
        loadMessageContext: messagesStore.loadMessageContext,
        deleteMessages: messagesStore.deleteMessages,
        addChat: messagesStore.addChat,
        addChatFormIsGroup: messagesStore.addChatFormIsGroup,
        promoteDraftChatIfNeeded: messagesStore.promoteDraftChatIfNeeded,
        clearChatHistory: messagesStore.clearChatHistory,
        deleteChat: messagesStore.deleteChat,
        markAsRead: messagesStore.markAsRead,
        markMessagesAsRead: messagesStore.markMessagesAsRead,
        setMessageRead: messagesStore.setMessageRead,
        assignUsersToChat: messagesStore.assignUsersToChat,
        setReplyToMessage: messagesStore.setReplyToMessage,
        clearReplyToMessage: messagesStore.clearReplyToMessage,
        setEditingMessage: messagesStore.setEditingMessage,
        clearEditingMessage: messagesStore.clearEditingMessage,
        setForwardMessage: messagesStore.setForwardMessage,
        clearForwardMessage: messagesStore.clearForwardMessage,
        forwardMessageToChat: messagesStore.forwardMessageToChat,
        buildMessageReference: messagesStore.buildMessageReference,
        resetChat: messagesStore.resetChat,
        toggleSelection: messagesStore.toggleSelection,
        resetSelection: messagesStore.resetSelection,
        setDynamicRangeSelection: messagesStore.setDynamicRangeSelection,
        loadLastMessage: messagesStore.loadLastMessage,

        // participantsStore actions
        loadStudents: participantsStore.loadStudents,

        // mediaStore actions
        searchChatMedia: mediaStore.searchChatMedia,

        // voiceMessagesStore
        isRecordingVoice: voiceMessagesStore.isRecordingVoice,
        recordingSeconds: voiceMessagesStore.recordingSeconds,
        isSubmittingVoice: voiceMessagesStore.isSubmittingVoice,
        startVoiceRecording: voiceMessagesStore.startRecording,
        stopVoiceRecording: voiceMessagesStore.stopRecording,
        cancelVoiceRecording: voiceMessagesStore.cancelRecording,
        cleanupVoiceRecording: voiceMessagesStore.cleanup,

        // facade reset
        resetStore
    }
})
