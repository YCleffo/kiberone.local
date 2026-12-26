import { PARENTS_PAGE_SIZE } from '@/shared/lib/pagination.js'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/shared/lib/http/axios.js'
import {
    getApiErrorMessage,
    isSuccessfulResponse,
    unwrapApiData
} from '@/shared/lib/http/apiHelpers.js'
import apiConfig from '@/apiConfig'

const extractList = (response, keys = []) => {
    const body = response?.data
    if (body && typeof body === 'object') {
        for (const key of keys) {
            if (Array.isArray(body[key])) return body[key]
            if (Array.isArray(body?.data?.[key])) return body.data[key]
        }
    }
    const data = unwrapApiData(response, [])
    if (Array.isArray(data)) return data
    if (data && typeof data === 'object') {
        for (const key of keys) {
            if (Array.isArray(data[key])) return data[key]
        }
        if (Array.isArray(data.items)) return data.items
        if (Array.isArray(data.data)) return data.data
    }
    return []
}

const normalizeResult = (response, fallbackMessage) => {
    const body = response?.data
    const data = unwrapApiData(response, body ?? {})
    const success = isSuccessfulResponse(response) && body?.success !== false
    const message =
        (body && typeof body === 'object' && body.error && typeof body.error === 'object'
            ? body.error.message
            : '') ||
        (body && typeof body === 'object' && typeof body.message === 'string' ? body.message : '') ||
        (data && typeof data === 'object' && typeof data.message === 'string'
            ? data.message
            : '') ||
        fallbackMessage
    const tempPassword =
        (data && typeof data === 'object' && data.tempPassword) ||
        (body && typeof body === 'object' && body.tempPassword) ||
        ''

    return {
        success,
        message,
        data,
        ...(tempPassword ? { tempPassword } : {})
    }
}

const normalizeErrorResult = (error, fallbackMessage) => {
    const responseData = error?.response?.data
    return {
        success: false,
        message: getApiErrorMessage(error, fallbackMessage),
        data: responseData || null
    }
}

export const useParentsStore = defineStore('parentsStore', () => {
    const parents = ref([])
    const parentInvites = ref([])
    const isLoading = ref(false)
    let loadingCount = 0

    const withLoading = async (loader) => {
        loadingCount += 1
        isLoading.value = true
        try {
            return await loader()
        } finally {
            loadingCount = Math.max(0, loadingCount - 1)
            if (loadingCount === 0) isLoading.value = false
        }
    }

    const loadParents = async (params = { limit: PARENTS_PAGE_SIZE }) =>
        withLoading(async () => {
            try {
                const response = await api.get(apiConfig.parents, { params, suppressErrorModal: true })
                const list = extractList(response, ['parents', 'items'])
                parents.value = list
                return {
                    success: isSuccessfulResponse(response),
                    message: '',
                    data: list
                }
            } catch (error) {
                return normalizeErrorResult(error, 'Не удалось загрузить родителей.')
            }
        })

    const loadParentInvites = async (params = { limit: PARENTS_PAGE_SIZE }) =>
        withLoading(async () => {
            try {
                const response = await api.get(apiConfig.parentInvites, { params, suppressErrorModal: true })
                const list = extractList(response, ['invites', 'items'])
                parentInvites.value = list
                return {
                    success: isSuccessfulResponse(response),
                    message: '',
                    data: list
                }
            } catch (error) {
                return normalizeErrorResult(error, 'Не удалось загрузить приглашения.')
            }
        })

    const upsertParentLocal = (parent) => {
        if (!parent || !parent.id) return
        const index = parents.value.findIndex((item) => Number(item.id) === Number(parent.id))
        if (index === -1) {
            parents.value = [parent, ...parents.value]
        } else {
            const next = [...parents.value]
            next[index] = { ...next[index], ...parent }
            parents.value = next
        }
    }

    const createParent = async (payload) => {
        try {
            const response = await api.post(apiConfig.parents, payload)
            const result = normalizeResult(response, 'Не удалось создать родителя.')
            if (result.success) {
                const parent = result.data?.parent || result.data
                if (parent?.id) upsertParentLocal(parent)
            }
            return result
        } catch (error) {
            return normalizeErrorResult(error, 'Не удалось создать родителя.')
        }
    }

    const updateParent = async (id, payload) => {
        try {
            const response = payload instanceof FormData
                ? await api.post(apiConfig.parentUpdate(id), payload)
                : await api.patch(apiConfig.parent(id), payload)
            const result = normalizeResult(response, 'Не удалось обновить родителя.')
            if (result.success) {
                const parent = result.data?.parent
                if (parent?.id) upsertParentLocal(parent)
            }
            return result
        } catch (error) {
            return normalizeErrorResult(error, 'Не удалось обновить родителя.')
        }
    }

    const deleteParent = async (id) => {
        try {
            const response = await api.delete(apiConfig.parent(id))
            const result = normalizeResult(response, 'Не удалось удалить родителя.')
            if (result.success) {
                parents.value = parents.value.filter((item) => Number(item.id) !== Number(id))
            }
            return result
        } catch (error) {
            return normalizeErrorResult(error, 'Не удалось удалить родителя.')
        }
    }

    const updateParentStatus = async (id, status) => {
        try {
            const response = await api.post(apiConfig.parentStatus(id), { status })
            const result = normalizeResult(response, 'Не удалось обновить статус родителя.')
            if (result.success) {
                const parent = result.data?.parent
                if (parent?.id) {
                    upsertParentLocal(parent)
                } else {
                    const index = parents.value.findIndex((item) => Number(item.id) === Number(id))
                    if (index !== -1) {
                        const next = [...parents.value]
                        next[index] = { ...next[index], status }
                        parents.value = next
                    }
                }
            }
            return result
        } catch (error) {
            return normalizeErrorResult(error, 'Не удалось обновить статус родителя.')
        }
    }

    const linkParentStudent = async (parentId, studentId, relation = null) => {
        try {
            const payload = { student_id: Number(studentId) }
            if (relation) payload.relation = relation
            const response = await api.post(apiConfig.parentStudents(parentId), payload)
            const result = normalizeResult(response, 'Не удалось привязать ученика.')
            if (result.success) {
                const index = parents.value.findIndex(
                    (item) => Number(item.id) === Number(parentId)
                )
                if (index !== -1) {
                    const next = [...parents.value]
                    const current = next[index]
                    const children = Array.isArray(result.data?.children)
                        ? result.data.children
                        : Array.isArray(current.children)
                          ? current.children
                          : []
                    next[index] = {
                        ...current,
                        children,
                        children_count: children.length
                    }
                    parents.value = next
                }
            }
            return result
        } catch (error) {
            return normalizeErrorResult(error, 'Не удалось привязать ученика.')
        }
    }

    const unlinkParentStudent = async (parentId, studentId) => {
        try {
            const response = await api.delete(apiConfig.parentStudent(parentId, studentId))
            const result = normalizeResult(response, 'Не удалось отвязать ученика.')
            if (result.success) {
                const index = parents.value.findIndex(
                    (item) => Number(item.id) === Number(parentId)
                )
                if (index !== -1) {
                    const next = [...parents.value]
                    const current = next[index]
                    const children = (Array.isArray(current.children) ? current.children : []).filter(
                        (child) => Number(child.student_id ?? child.id) !== Number(studentId)
                    )
                    next[index] = {
                        ...current,
                        children,
                        children_count: children.length
                    }
                    parents.value = next
                }
            }
            return result
        } catch (error) {
            return normalizeErrorResult(error, 'Не удалось отвязать ученика.')
        }
    }

    const revokeParentInvite = async (id) => {
        try {
            const response = await api.post(apiConfig.revokeParentInvite(id), {})
            const result = normalizeResult(response, 'Не удалось отозвать приглашение.')
            if (result.success) {
                const invite = result.data?.invite
                const index = parentInvites.value.findIndex(
                    (item) => Number(item.id) === Number(id)
                )
                if (index !== -1) {
                    const next = [...parentInvites.value]
                    next[index] = {
                        ...next[index],
                        ...(invite || {}),
                        status: invite?.status || 'revoked'
                    }
                    parentInvites.value = next
                }
            }
            return result
        } catch (error) {
            return normalizeErrorResult(error, 'Не удалось отозвать приглашение.')
        }
    }

    const deleteParentInvite = async (id) => {
        try {
            const response = await api.delete(apiConfig.parentInvite(id))
            const result = normalizeResult(response, 'Не удалось удалить приглашение.')
            if (result.success) {
                parentInvites.value = parentInvites.value.filter(
                    (item) => Number(item.id) !== Number(id)
                )
            }
            return result
        } catch (error) {
            return normalizeErrorResult(error, 'Не удалось удалить приглашение.')
        }
    }

    const resetLocalState = () => {
        parents.value = []
        parentInvites.value = []
        isLoading.value = false
        loadingCount = 0
    }

    return {
        parents,
        parentInvites,
        isLoading,
        loadParents,
        loadParentInvites,
        createParent,
        updateParent,
        deleteParent,
        updateParentStatus,
        linkParentStudent,
        unlinkParentStudent,
        revokeParentInvite,
        deleteParentInvite,
        resetLocalState
    }
})
