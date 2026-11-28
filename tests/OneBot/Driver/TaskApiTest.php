<?php

declare(strict_types=1);

namespace Tests\OneBot\Driver;

use OneBot\Driver\Workerman\WorkermanDriver;
use PHPUnit\Framework\TestCase;

/**
 * 驱动层 TaskWorker 能力默认值测试
 *
 * @internal
 */
class TaskApiTest extends TestCase
{
    public function testWorkermanDriverDoesNotSupportTaskWorker(): void
    {
        $driver = WorkermanDriver::getInstance();
        self::assertFalse($driver->supportsTaskWorker());
        self::assertSame(0, $driver->getTaskWorkerNum());
        self::assertFalse($driver->isTaskWorker());
    }

    public function testUnsupportedDriverThrowsOnDispatch(): void
    {
        $driver = WorkermanDriver::getInstance();
        $this->expectException(\RuntimeException::class);
        $driver->task(['noop']);
    }
}
