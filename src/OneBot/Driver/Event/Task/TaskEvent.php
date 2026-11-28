<?php

declare(strict_types=1);

namespace OneBot\Driver\Event\Task;

use OneBot\Driver\Event\DriverEvent;

/**
 * TaskWorker 收到任务时的事件。
 *
 * 监听器可以通过 {@see TaskEvent::setResult()} 设置任务返回值，驱动会将其回传给
 * `onFinish` 回调（Swoole 的 task 返回值语义）。
 */
class TaskEvent extends DriverEvent
{
    /** @var int 任务 ID */
    protected int $task_id;

    /** @var int 投递任务的 Worker ID */
    protected int $worker_id;

    /** @var mixed 任务携带的数据 */
    protected $data;

    /** @var mixed 任务执行结果 */
    protected $result;

    /** @var bool 是否已经设置过结果（区分“结果为 null”和“未设置结果”） */
    protected bool $has_result = false;

    /**
     * @param mixed $data 任务携带的数据
     */
    public function __construct(int $task_id, int $worker_id, $data)
    {
        $this->task_id = $task_id;
        $this->worker_id = $worker_id;
        $this->data = $data;
    }

    /**
     * 获取任务 ID
     */
    public function getTaskId(): int
    {
        return $this->task_id;
    }

    /**
     * 获取投递任务的 Worker ID
     */
    public function getWorkerId(): int
    {
        return $this->worker_id;
    }

    /**
     * 获取任务携带的数据
     *
     * @return mixed
     */
    public function getData()
    {
        return $this->data;
    }

    /**
     * 设置任务执行结果
     *
     * @param mixed $result 任务执行结果
     */
    public function setResult($result): void
    {
        $this->result = $result;
        $this->has_result = true;
    }

    /**
     * 获取任务执行结果
     *
     * @return mixed
     */
    public function getResult()
    {
        return $this->result;
    }

    /**
     * 是否已经设置过任务结果
     */
    public function hasResult(): bool
    {
        return $this->has_result;
    }
}
