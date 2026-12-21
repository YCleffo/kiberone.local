<?php

namespace backend\components\queue;

use yii\base\Component;
use Throwable;

/**
 * ActionQueue provides a synchronous/deferred in-memory execution queue for backend operations,
 * background tasks within a request lifecycle, transactional hooks, and batch job processing.
 *
 * Supports:
 * - FIFO ordering
 * - Priority-based ordering (higher priority executed first)
 * - Task deduplication by key
 * - Safe error handling with status summaries
 */
class ActionQueue extends Component implements \Countable
{
    /**
     * @var array<int, array{id: string, callable: callable, key: ?string, priority: int, createdAt: float}>
     */
    protected array $queue = [];

    /**
     * Push a new job into the queue.
     *
     * @param callable $callable The callback to execute when the job runs.
     * @param string|null $key Optional unique key. If a job with this key is already in queue, it is ignored or updated.
     * @param int $priority Higher number means higher priority. Default is 0.
     * @param bool $replaceIfExists If true and a job with $key exists, it replaces the previous job.
     * @return string Unique task ID.
     */
    public function push(callable $callable, ?string $key = null, int $priority = 0, bool $replaceIfExists = false): string
    {
        $id = uniqid('task_', true);

        if ($key !== null) {
            foreach ($this->queue as $index => $item) {
                if ($item['key'] === $key) {
                    if ($replaceIfExists) {
                        $this->queue[$index] = [
                            'id' => $id,
                            'callable' => $callable,
                            'key' => $key,
                            'priority' => $priority,
                            'createdAt' => microtime(true),
                        ];
                        $this->sortQueue();
                    }
                    return $item['id'];
                }
            }
        }

        $this->queue[] = [
            'id' => $id,
            'callable' => $callable,
            'key' => $key,
            'priority' => $priority,
            'createdAt' => microtime(true),
        ];

        $this->sortQueue();

        return $id;
    }

    /**
     * Returns true if queue is empty.
     */
    public function isEmpty(): bool
    {
        return empty($this->queue);
    }

    /**
     * Number of pending jobs.
     */
    public function count(): int
    {
        return count($this->queue);
    }

    /**
     * Check if a task with the given key is currently queued.
     */
    public function hasKey(string $key): bool
    {
        foreach ($this->queue as $item) {
            if ($item['key'] === $key) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove a task by its ID or key.
     */
    public function remove(string $idOrKey): bool
    {
        foreach ($this->queue as $index => $item) {
            if ($item['id'] === $idOrKey || $item['key'] === $idOrKey) {
                array_splice($this->queue, $index, 1);
                return true;
            }
        }
        return false;
    }

    /**
     * Clears all pending jobs.
     */
    public function clear(): void
    {
        $this->queue = [];
    }

    /**
     * Pops and returns the next job item without running it.
     *
     * @return array{id: string, callable: callable, key: ?string, priority: int, createdAt: float}|null
     */
    public function pop(): ?array
    {
        if (empty($this->queue)) {
            return null;
        }
        return array_shift($this->queue);
    }

    /**
     * Executes the next job in the queue.
     *
     * @return array{success: bool, id: ?string, result: mixed, error: ?Throwable}|null
     *         Null if queue was empty.
     */
    public function runNext(): ?array
    {
        $item = $this->pop();
        if ($item === null) {
            return null;
        }

        try {
            $result = call_user_func($item['callable']);
            return [
                'success' => true,
                'id' => $item['id'],
                'result' => $result,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'id' => $item['id'],
                'result' => null,
                'error' => $e,
            ];
        }
    }

    /**
     * Executes all jobs in the queue sequentially until empty.
     *
     * @param bool $stopOnError If true, execution halts upon first failure.
     * @return array<int, array{success: bool, id: string, result: mixed, error: ?Throwable}>
     */
    public function runAll(bool $stopOnError = false): array
    {
        $results = [];

        while (!$this->isEmpty()) {
            $outcome = $this->runNext();
            if ($outcome === null) {
                break;
            }

            $results[] = $outcome;

            if ($stopOnError && !$outcome['success']) {
                break;
            }
        }

        return $results;
    }

    /**
     * Sorts internal queue by priority descending, then createdAt ascending (stable FIFO).
     */
    protected function sortQueue(): void
    {
        usort($this->queue, function (array $a, array $b): int {
            if ($a['priority'] !== $b['priority']) {
                return $b['priority'] <=> $a['priority'];
            }
            return $a['createdAt'] <=> $b['createdAt'];
        });
    }
}
