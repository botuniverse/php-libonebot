<?php

declare(strict_types=1);

namespace OneBot\Driver\Event\Task;

use OneBot\Driver\Event\DriverEvent;

/**
 * TaskWorker 任务完成（结果已回传）时的事件。
 */
class TaskFinishEvent extends DriverEvent
{
    /** @var int 任务 ID */
    protected int $task_id;

    /** @var mixed 任务返回值 */
    protected $data;

    /**
     * @param mixed $data 任务返回值
     */
    public function __construct(int $task_id, $data)
    {
        $this->task_id = $task_id;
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
     * 获取任务返回值
     *
     * @return mixed
     */
    public function getData()
    {
        return $this->data;
    }
}
