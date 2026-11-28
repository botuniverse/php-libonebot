<?php

declare(strict_types=1);

namespace Tests\OneBot\Driver\Event;

use OneBot\Driver\Event\Task\TaskEvent;
use OneBot\Driver\Event\Task\TaskFinishEvent;
use PHPUnit\Framework\TestCase;

/**
 * TaskWorker 事件对象测试
 *
 * @internal
 */
class TaskEventTest extends TestCase
{
    public function testTaskEventCarriesDataAndResult(): void
    {
        $event = new TaskEvent(7, 3, ['action' => 'report']);
        self::assertSame(7, $event->getTaskId());
        self::assertSame(3, $event->getWorkerId());
        self::assertSame(['action' => 'report'], $event->getData());
        self::assertFalse($event->hasResult());

        $event->setResult(['ok' => true]);
        self::assertTrue($event->hasResult());
        self::assertSame(['ok' => true], $event->getResult());
    }

    public function testTaskEventCanSetNullResult(): void
    {
        $event = new TaskEvent(1, 0, null);
        $event->setResult(null);
        self::assertTrue($event->hasResult());
        self::assertNull($event->getResult());
    }

    public function testTaskFinishEvent(): void
    {
        $event = new TaskFinishEvent(9, 'done');
        self::assertSame(9, $event->getTaskId());
        self::assertSame('done', $event->getData());
    }
}
