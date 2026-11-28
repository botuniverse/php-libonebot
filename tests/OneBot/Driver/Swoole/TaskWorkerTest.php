<?php

declare(strict_types=1);

namespace Tests\OneBot\Driver\Swoole;

use OneBot\Driver\Swoole\SwooleDriver;
use PHPUnit\Framework\TestCase;

/**
 * SwooleDriver TaskWorker 能力测试（不启动真实 Server）。
 *
 * @internal
 * @requires extension swoole
 */
class TaskWorkerTest extends TestCase
{
    public function testTaskWorkerConfigIsReadFromServerSet(): void
    {
        $driver = SwooleDriver::getInstance();

        $property = new \ReflectionProperty($driver, 'server_set');
        $property->setValue($driver, [
            'worker_num' => 1,
            'task_worker_num' => 2,
        ]);

        self::assertSame(2, $driver->getTaskWorkerNum());
        self::assertTrue($driver->supportsTaskWorker());
        self::assertFalse($driver->isTaskWorker());
    }

    public function testDispatchReturnsFalseWithoutServer(): void
    {
        $driver = SwooleDriver::getInstance();
        self::assertFalse($driver->task(['demo']));
        self::assertFalse($driver->taskwait(['demo']));
        $driver->finish(null);
    }
}
