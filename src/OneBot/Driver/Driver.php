<?php

declare(strict_types=1);

namespace OneBot\Driver;

use OneBot\Driver\Interfaces\DriverInitPolicy;
use OneBot\Driver\Interfaces\WebSocketClientInterface;
use OneBot\Driver\Socket\HttpClientSocketBase;
use OneBot\Driver\Socket\SocketTrait;
use OneBot\Driver\Workerman\WorkermanDriver;

abstract class Driver
{
    use SocketTrait;

    public const SINGLE_PROCESS = 0;

    public const MULTI_PROCESS = 1;

    public const SUPPORTED_CLIENTS = [];

    /**
     * @var WebSocketClientInterface
     */
    public $ws_reverse_client;

    /**
     * @var string
     */
    private static $active_driver_class = WorkermanDriver::class;

    /**
     * @var array
     */
    private $params;

    /**
     * 创建新的驱动实例
     */
    public function __construct(array $params = [])
    {
        $this->params = $params;
        self::$active_driver_class = static::class;
    }

    /**
     * 获取当前活动的 Driver 类
     */
    public static function getActiveDriverClass(): string
    {
        return self::$active_driver_class;
    }

    /**
     * 获取驱动初始化策略
     */
    public function getDriverInitPolicy(): int
    {
        return $this->getParam('driver_init_policy', DriverInitPolicy::MULTI_PROCESS_INIT_IN_FIRST_WORKER);
    }

    /**
     * 初始化通讯
     *
     * @param array $comm 启用的通讯方式
     */
    public function initDriverProtocols(array $comm)
    {
        $ws_index = [];
        $http_index = [];
        $has_http_webhook = [];
        $has_ws_reverse = [];
        foreach ($comm as $v) {
            switch ($v['type']) {
                case 'websocket':
                case 'ws':
                    $ws_index[] = $v;
                    break;
                case 'http':
                    $http_index[] = $v;
                    break;
                case 'http_webhook':
                case 'webhook':
                    $has_http_webhook[] = $v;
                    break;
                case 'ws_reverse':
                case 'websocket_reverse':
                    $has_ws_reverse[] = $v;
                    break;
                default:
                    // 未知的通信类型直接跳过，并打警告日志
                    ob_logger()->warning('未知的通信类型: ' . $v['type'] . '，已跳过该配置');
                    break;
            }
        }
        [$http, $webhook, $ws, $ws_reverse] = $this->initInternalDriverClasses($http_index, $has_http_webhook, $ws_index, $has_ws_reverse);
        if ($ws) {
            ob_logger()->debug('已开启正向 WebSocket');
        }
        if ($http) {
            ob_logger()->debug('已开启 HTTP');
        }
        if ($webhook) {
            ob_logger()->debug('已开启 HTTP Webhook');
        }
        if ($ws_reverse) {
            ob_logger()->debug('已开启反向 WebSocket');
        }
    }

    /**
     * 获取 Driver 自身传入的配置项（所有）
     */
    public function getParams(): array
    {
        return $this->params;
    }

    /**
     * 获取 Driver 自身传入的配置项
     *
     * @param  int|string $key
     * @param  mixed      $default
     * @return mixed
     */
    public function getParam($key, $default)
    {
        return $this->params[$key] ?? $default;
    }

    public function setParams(array $params): void
    {
        $this->params = $params;
    }

    public function getSupportedClients(): array
    {
        return static::SUPPORTED_CLIENTS;
    }

    /**
     * 当前驱动是否支持 TaskWorker。
     *
     * 默认不支持，具体驱动（如 SwooleDriver）可按配置覆盖。
     */
    public function supportsTaskWorker(): bool
    {
        return false;
    }

    /**
     * 获取 TaskWorker 进程数量。
     */
    public function getTaskWorkerNum(): int
    {
        return 0;
    }

    /**
     * 向 TaskWorker 投递一个异步任务。
     *
     * @param  mixed     $data 任务数据（必须可被驱动序列化）
     * @return false|int 成功返回任务 ID（Swoole 的 task_id 可能为 0），失败返回 false
     */
    public function task($data)
    {
        throw new \RuntimeException('The current driver does not support task workers');
    }

    /**
     * 向 TaskWorker 投递任务并同步等待结果。
     *
     * @param  mixed $data    任务数据（必须可被驱动序列化）
     * @param  float $timeout 超时时间（秒）
     * @return mixed 任务返回值；失败返回 false
     */
    public function taskwait($data, float $timeout = 0.5)
    {
        throw new \RuntimeException('The current driver does not support task workers');
    }

    /**
     * 在 TaskWorker 中回传任务结果。
     *
     * @param mixed $data 任务返回值
     */
    public function finish($data = null): void
    {
        throw new \RuntimeException('The current driver does not support task workers');
    }

    /**
     * 当前进程是否为 TaskWorker 进程。
     */
    public function isTaskWorker(): bool
    {
        return false;
    }

    /**
     * 运行驱动
     */
    abstract public function run(): void;

    /**
     * 获取驱动名称
     */
    abstract public function getName(): string;

    /**
     * 获取 Driver 相关的底层事件循环接口
     */
    abstract public function getEventLoop(): DriverEventLoopBase;

    /**
     * 初始化驱动的 WS Reverse Client 连接
     *
     * @param array $headers 请求头
     */
    abstract public function initWSReverseClients(array $headers = []);

    /**
     * 根据驱动类型创建一个自动化的 HTTP 请求 Socket 对象
     *
     * @param array $config 配置
     */
    abstract public function createHttpClientSocket(array $config): HttpClientSocketBase;

    /**
     * 通过解析的配置，让 Driver 初始化不同的通信方式
     *
     * 当传入的任一参数不为 null 时，表明此通信方式启用。
     */
    abstract protected function initInternalDriverClasses(?array $http, ?array $http_webhook, ?array $ws, ?array $ws_reverse): array;
}
