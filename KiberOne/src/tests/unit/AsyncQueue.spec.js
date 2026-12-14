import { describe, it, expect } from 'vitest'
import { AsyncQueue } from '../../shared/lib/queue/AsyncQueue.js'

describe('AsyncQueue', () => {
    it('executes tasks in FIFO order with concurrency 1', async () => {
        const queue = new AsyncQueue({ concurrency: 1 })
        const executionOrder = []

        const task1 = queue.enqueue(async () => {
            await new Promise((r) => setTimeout(r, 20))
            executionOrder.push('task1')
            return 1
        })

        const task2 = queue.enqueue(async () => {
            await new Promise((r) => setTimeout(r, 5))
            executionOrder.push('task2')
            return 2
        })

        const [res1, res2] = await Promise.all([task1, task2])

        expect(res1).toBe(1)
        expect(res2).toBe(2)
        expect(executionOrder).toEqual(['task1', 'task2'])
    })

    it('respects concurrency limit', async () => {
        const queue = new AsyncQueue({ concurrency: 2 })
        let active = 0
        let maxActive = 0

        const makeTask = (delay) => async () => {
            active++
            maxActive = Math.max(maxActive, active)
            await new Promise((r) => setTimeout(r, delay))
            active--
            return delay
        }

        await Promise.all([
            queue.enqueue(makeTask(30)),
            queue.enqueue(makeTask(30)),
            queue.enqueue(makeTask(30)),
            queue.enqueue(makeTask(30))
        ])

        expect(maxActive).toBe(2)
    })

    it('handles task errors without stopping queue processing', async () => {
        const queue = new AsyncQueue({ concurrency: 1 })

        const task1 = queue.enqueue(() => {
            throw new Error('Task 1 failed')
        })

        const task2 = queue.enqueue(() => 'Task 2 success')

        await expect(task1).rejects.toThrow('Task 1 failed')
        const res2 = await task2
        expect(res2).toBe('Task 2 success')
    })

    it('clears pending tasks and notifies onEmpty', async () => {
        const queue = new AsyncQueue({ concurrency: 1 })

        // Task 1 runs
        const task1 = queue.enqueue(
            () => new Promise((r) => setTimeout(() => r('running'), 30))
        )

        // Task 2 and 3 are pending
        const task2 = queue.enqueue(() => 'pending 1')
        const task3 = queue.enqueue(() => 'pending 2')

        expect(queue.size).toBe(2)
        expect(queue.isBusy).toBe(true)

        queue.clear(new Error('Cancelled by user'))

        expect(queue.size).toBe(0)
        await expect(task2).rejects.toThrow('Cancelled by user')
        await expect(task3).rejects.toThrow('Cancelled by user')

        const res1 = await task1
        expect(res1).toBe('running')

        await queue.onEmpty()
        expect(queue.isBusy).toBe(false)
    })

    it('rejects invalid task parameter', async () => {
        const queue = new AsyncQueue()
        // @ts-expect-error test non-function
        await expect(queue.enqueue(null)).rejects.toThrow('Task must be a function')
    })
})
