<?php

declare(strict_types=1);

namespace OneBot\Driver\Swoole;

use Swoole\Coroutine;
use Swoole\Server\Task;

/**
 * 保存当前 TaskWorker 协程正在执行的任务对象。
 *
 * 开启 `task_enable_coroutine` 后，Swoole 只允许通过 `$task->finish()` 回传结果，
 * `Server::finish()` 会直接触发 E_ERROR。监听器可能通过 {@see SwooleDriver::finish()}
 * 主动回传，因此需要把当前 Task 对象按协程隔离保存。
 */
class TaskContext
{
    /** @var array<int, Task> 按协程 ID 保存的 Task 对象 */
    private static array $tasks = [];

    /** @var array<int, bool> 按协程 ID 保存的“已回传”标记 */
    private static array $finished = [];

    /** @var bool 非协程模式（默认四参数）下的“已回传”标记 */
    private static bool $legacy_finished = false;

    /**
     * 开始一个任务。
     *
     * @param null|Task $task 协程模式下的 Swoole Task 对象；默认四参数模式传 null
     */
    public static function begin(?Task $task): void
    {
        $cid = self::cid();
        if ($cid >= 0) {
            self::$finished[$cid] = false;
            if ($task !== null) {
                self::$tasks[$cid] = $task;
            }
            return;
        }
        self::$legacy_finished = false;
    }

    /**
     * 获取当前协程的 Task 对象（仅协程模式）。
     */
    public static function getTask(): ?Task
    {
        $cid = self::cid();
        return $cid >= 0 ? (self::$tasks[$cid] ?? null) : null;
    }

    /**
     * 标记当前任务已经回传结果。
     */
    public static function markFinished(): void
    {
        $cid = self::cid();
        if ($cid >= 0) {
            self::$finished[$cid] = true;
            return;
        }
        self::$legacy_finished = true;
    }

    /**
     * 当前任务是否已经回传结果。
     */
    public static function isFinished(): bool
    {
        $cid = self::cid();
        if ($cid >= 0) {
            return self::$finished[$cid] ?? false;
        }
        return self::$legacy_finished;
    }

    /**
     * 清理当前协程的上下文。
     */
    public static function clear(): void
    {
        $cid = self::cid();
        if ($cid >= 0) {
            unset(self::$tasks[$cid], self::$finished[$cid]);
        }
    }

    /**
     * 当前协程 ID；非协程环境返回 -1。
     */
    private static function cid(): int
    {
        if (!class_exists(Coroutine::class)) {
            return -1;
        }
        $cid = Coroutine::getCid();
        return is_int($cid) ? $cid : -1;
    }
}
