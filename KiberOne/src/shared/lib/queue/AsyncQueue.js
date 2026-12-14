/**
 * Универсальная асинхронная FIFO-очередь с поддержкой параллелизма,
 * разрешения/отклонения индивидуальных промисов, отмены и ожидания опустошения.
 */
export class AsyncQueue {
    /**
     * @param {Object} [options]
     * @param {number} [options.concurrency=1] - Максимальное количество одновременно выполняемых задач
     */
    constructor({ concurrency = 1 } = {}) {
        this.concurrency = Math.max(1, concurrency)
        this._queue = []
        this._running = 0
        this._emptyListeners = []
    }

    /**
     * Количество задач, ожидающих запуска в очереди
     * @returns {number}
     */
    get size() {
        return this._queue.length
    }

    /**
     * Количество задач, выполняющихся в данный момент
     * @returns {number}
     */
    get pending() {
        return this._running
    }

    /**
     * Флаг занятости очереди (выполняется или есть ожидающие задачи)
     * @returns {boolean}
     */
    get isBusy() {
        return this._running > 0 || this._queue.length > 0
    }

    /**
     * Поставить асинхронную задачу в очередь
     * @template T
     * @param {() => Promise<T>|T} task - Функция задачи, возвращающая значение или промис
     * @returns {Promise<T>} Промис, разрешающийся результатом выполнения задачи
     */
    enqueue(task) {
        if (typeof task !== 'function') {
            return Promise.reject(new TypeError('Task must be a function'))
        }

        return new Promise((resolve, reject) => {
            this._queue.push({ task, resolve, reject })
            this._dequeue()
        })
    }

    /**
     * Очистить очередь и отклонить все ожидающие задачи
     * @param {Error|any} [reason] - Причина отклонения
     */
    clear(reason = new Error('Queue cleared')) {
        while (this._queue.length > 0) {
            const { reject } = this._queue.shift()
            reject(reason)
        }
        if (this._running === 0) {
            this._notifyEmpty()
        }
    }

    /**
     * Промис, разрешающийся когда все задачи в очереди завершены
     * @returns {Promise<void>}
     */
    onEmpty() {
        if (!this.isBusy) {
            return Promise.resolve()
        }
        return new Promise((resolve) => {
            this._emptyListeners.push(resolve)
        })
    }

    _dequeue() {
        if (this._running >= this.concurrency || this._queue.length === 0) {
            if (this._running === 0 && this._queue.length === 0) {
                this._notifyEmpty()
            }
            return
        }

        this._running++
        const { task, resolve, reject } = this._queue.shift()

        Promise.resolve()
            .then(() => task())
            .then(
                (result) => {
                    resolve(result)
                },
                (error) => {
                    reject(error)
                }
            )
            .finally(() => {
                this._running--
                this._dequeue()
            })
    }

    _notifyEmpty() {
        const listeners = this._emptyListeners
        this._emptyListeners = []
        for (const listener of listeners) {
            try {
                listener()
            } catch {
                // Ignore listener errors
            }
        }
    }
}
