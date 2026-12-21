<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;
use backend\components\queue\ActionQueue;
use Exception;

final class ActionQueueTest extends TestCase
{
    private ActionQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->queue = new ActionQueue();
    }

    public function testQueueStartsEmpty(): void
    {
        $this->assertTrue($this->queue->isEmpty());
        $this->assertSame(0, $this->queue->count());
        $this->assertNull($this->queue->pop());
        $this->assertNull($this->queue->runNext());
    }

    public function testFifoOrder(): void
    {
        $log = [];
        $this->queue->push(function () use (&$log): int {
            $log[] = 'task 1';
            return 1;
        });
        $this->queue->push(function () use (&$log): int {
            $log[] = 'task 2';
            return 2;
        });
        $this->queue->push(function () use (&$log): int {
            $log[] = 'task 3';
            return 3;
        });

        $this->assertSame(3, $this->queue->count());
        $this->assertFalse($this->queue->isEmpty());

        $results = $this->queue->runAll();

        $this->assertSame(['task 1', 'task 2', 'task 3'], $log);
        $this->assertCount(3, $results);
        $this->assertTrue($results[0]['success']);
        $this->assertSame(1, $results[0]['result']);
        $this->assertTrue($this->queue->isEmpty());
    }

    public function testPriorityOrdering(): void
    {
        $order = [];
        $this->queue->push(function () use (&$order): void {
            $order[] = 'low';
        }, null, 0);

        $this->queue->push(function () use (&$order): void {
            $order[] = 'high';
        }, null, 10);

        $this->queue->push(function () use (&$order): void {
            $order[] = 'medium';
        }, null, 5);

        $this->queue->runAll();

        $this->assertSame(['high', 'medium', 'low'], $order);
    }

    public function testDeduplicationByKey(): void
    {
        $executed = [];
        $id1 = $this->queue->push(function () use (&$executed): void {
            $executed[] = 'first';
        }, 'unique-key');

        $id2 = $this->queue->push(function () use (&$executed): void {
            $executed[] = 'duplicate';
        }, 'unique-key');

        $this->assertSame($id1, $id2);
        $this->assertSame(1, $this->queue->count());
        $this->assertTrue($this->queue->hasKey('unique-key'));

        $this->queue->runAll();
        $this->assertSame(['first'], $executed);
    }

    public function testReplaceIfExists(): void
    {
        $executed = [];
        $this->queue->push(function () use (&$executed): void {
            $executed[] = 'first';
        }, 'replace-key');

        $this->queue->push(function () use (&$executed): void {
            $executed[] = 'replaced';
        }, 'replace-key', 0, true);

        $this->assertSame(1, $this->queue->count());
        $this->queue->runAll();
        $this->assertSame(['replaced'], $executed);
    }

    public function testRemoveAndClear(): void
    {
        $id = $this->queue->push(fn(): string => 'job 1', 'job-key');
        $this->queue->push(fn(): string => 'job 2');

        $this->assertTrue($this->queue->remove('job-key'));
        $this->assertSame(1, $this->queue->count());

        $this->queue->clear();
        $this->assertSame(0, $this->queue->count());
        $this->assertTrue($this->queue->isEmpty());
    }

    public function testRunAllCatchesExceptions(): void
    {
        $this->queue->push(function (): string {
            return 'success 1';
        });
        $this->queue->push(function (): never {
            throw new Exception('Something went wrong');
        });
        $this->queue->push(function (): string {
            return 'success 2';
        });

        $results = $this->queue->runAll(false);

        $this->assertCount(3, $results);
        $this->assertTrue($results[0]['success']);
        $this->assertSame('success 1', $results[0]['result']);

        $this->assertFalse($results[1]['success']);
        $this->assertInstanceOf(Exception::class, $results[1]['error']);
        $this->assertSame('Something went wrong', $results[1]['error']->getMessage());

        $this->assertTrue($results[2]['success']);
        $this->assertSame('success 2', $results[2]['result']);
    }

    public function testRunAllStopsOnErrorWhenRequested(): void
    {
        $this->queue->push(function (): string {
            return 'step 1';
        });
        $this->queue->push(function (): never {
            throw new Exception('Fatal error in step 2');
        });
        $this->queue->push(function (): string {
            return 'step 3';
        });

        $results = $this->queue->runAll(true);

        $this->assertCount(2, $results);
        $this->assertTrue($results[0]['success']);
        $this->assertFalse($results[1]['success']);
        $this->assertSame(1, $this->queue->count(), 'Third item should remain in queue');
    }
}
