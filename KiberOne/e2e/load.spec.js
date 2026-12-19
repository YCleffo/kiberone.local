import { test, expect, request as createRequest } from '@playwright/test'
import { performance } from 'node:perf_hooks'

const routes = {
    staff: ['/staff/groups', '/staff/users/staff-list', '/staff/homeworks', '/staff/notifications'],
    student: ['/students/me/progress', '/students/me/typing-results', '/students/me/homeworks', '/notifications'],
    parent: ['/parents/me/children', '/notifications']
}

async function loginApi(baseURL, actor) {
    const context = await createRequest.newContext({ baseURL })
    const response = await context.post('/api/v1/auth/login', {
        data: {
            account_type: actor,
            email: process.env[`E2E_${actor.toUpperCase()}_EMAIL`],
            password: process.env[`E2E_${actor.toUpperCase()}_PASSWORD`]
        }
    })
    expect(response.ok()).toBe(true)
    const body = await response.json()
    expect(body.success).toBe(true)
    return context
}

test('concurrent authenticated API reads preserve role access and response contracts', async ({ baseURL }) => {
    test.setTimeout(180000)
    const clients = []
    try {
        for (const actor of Object.keys(routes)) {
            clients.push({ actor, context: await loginApi(baseURL, actor) })
        }

        for (const concurrency of [5, 15, 30]) {
            const samples = []
            const requestCount = concurrency * 4
            const started = performance.now()
            const results = await Promise.all(Array.from({ length: concurrency }, async (_, worker) => {
                for (let index = worker; index < requestCount; index += concurrency) {
                    const { actor, context } = clients[index % clients.length]
                    const actorRoutes = routes[actor]
                    const route = actorRoutes[Math.floor(index / clients.length) % actorRoutes.length]
                    const before = performance.now()
                    const response = await context.get(`/api/v1${route}`)
                    if (!response.ok() || !response.headers()['content-type']?.includes('json')) {
                        throw new Error(`${actor} ${route} returned ${response.status()} without a successful JSON response`)
                    }
                    const body = await response.json()
                    samples.push(performance.now() - before)
                    if (!response.ok() || body.success !== true) {
                        throw new Error(`${actor} ${route} returned ${response.status()}`)
                    }
                    await response.dispose()
                }
            }))
            expect(results).toHaveLength(concurrency)
            samples.sort((left, right) => left - right)
            const p95 = samples[Math.ceil(samples.length * 0.95) - 1]
            const elapsed = (performance.now() - started) / 1000
            console.log(`[load] ${concurrency} concurrent, ${samples.length} requests, p95=${Math.round(p95)}ms, ${(samples.length / elapsed).toFixed(1)} req/s`)
            expect(samples).toHaveLength(requestCount)
            expect(p95).toBeLessThan(15000)
        }

        for (const { actor, context } of clients.filter(({ actor }) => actor !== 'staff')) {
            const forbidden = await context.get('/api/v1/staff/users/staff-list')
            expect(forbidden.status(), actor).toBe(403)
        }

        const student = clients.find(({ actor }) => actor === 'student').context
        const writeStarted = performance.now()
        const records = await Promise.all(Array.from({ length: 20 }, async (_, index) => {
            const response = await student.post('/api/v1/students/me/typing-results', {
                data: { wpm: 30 + index, accuracy: 98, chars: 150 + index, mode: 'time', language: 'ru' }
            })
            expect(response.ok()).toBe(true)
            const body = await response.json()
            expect(body.success).toBe(true)
            return body.data.record.id
        }))
        expect(new Set(records).size).toBe(records.length)
        const history = await student.get('/api/v1/students/me/typing-results?limit=60')
        expect(history.ok()).toBe(true)
        const stored = new Set((await history.json()).data.records.map((record) => record.id))
        expect(records.every((id) => stored.has(id))).toBe(true)
        console.log(`[load] 20 concurrent writes, all persisted, ${Math.round(performance.now() - writeStarted)}ms`)
    } finally {
        await Promise.all(clients.map(async ({ context }) => {
            try {
                await context.post('/api/v1/auth/logout')
            } finally {
                await context.dispose()
            }
        }))
    }
})
