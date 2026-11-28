<?php

/** @noinspection PhpPropertyOnlyWrittenInspection */

declare(strict_types=1);

namespace OneBot\Driver\Swoole;

use Choir\Http\Client\Exception\ClientException;
use Choir\Http\Client\SwooleClient;
use OneBot\Driver\Driver;
use OneBot\Driver\DriverEventLoopBase;
use OneBot\Driver\Event\DriverInitEvent;
use OneBot\Driver\Event\Process\UserProcessStartEvent;
use OneBot\Driver\Interfaces\DriverInitPolicy;
use OneBot\Driver\Process\ProcessManager;
use OneBot\Driver\Socket\HttpClientSocketBase;
use OneBot\Driver\Swoole\Socket\HttpClientSocket;
use OneBot\Driver\Swoole\Socket\HttpServerSocket;
use OneBot\Driver\Swoole\Socket\WSClientSocket;
use OneBot\Driver\Swoole\Socket\WSServerSocket;
use OneBot\Exception\ExceptionHandler;
use OneBot\Util\Singleton;
use Swoole\Atomic;
use Swoole\Event;
use Swoole\Http\Server as SwooleHttpServer;
use Swoole\Runtime;
use Swoole\Server;
use Swoole\Server\Port;
use Swoole\WebSocket\Server as SwooleWebSocketServer;

class SwooleDriver extends Driver
{
    use Singleton;

    public const SUPPORTED_CLIENTS = [
        SwooleClient::class,
    ];

    /** @var SwooleHttpServer|SwooleWebSocketServer 服务端实例 */
    protected $server;

    /** @var array Swoole Server 的配置项 */
    protected $server_set;

    /**
     * @throws \Exception
     */
    public function __construct(array $params = [])
    {
        if (static::$instance !== null) {
            throw new \Exception('不能重复初始化');
        }
        static::$instance = $this;
        parent::__construct($params);
    }

    public function getEventLoop(): DriverEventLoopBase
    {
        return EventLoop::getInstance();
    }

    public function initInternalDriverClasses(?array $http, ?array $http_webhook, ?array $ws, ?array $ws_reverse): array
    {
        if (!empty($ws)) {
            $ws_0 = array_shift($ws);
            $this->server = new SwooleWebSocketServer($ws_0['host'], $ws_0['port'], $this->getParam('swoole_server_mode', SWOOLE_PROCESS));
            $this->initServer();
            $this->initWebSocketServer($this->server, $ws_0);
            $this->ws_socket[] = new WSServerSocket($this->server, null, $ws_0);
            if (!empty($ws)) {
                foreach ($ws as $v) {
                    $this->addWSServerListener($v);
                }
            }
            if (!empty($http)) {
                foreach ($http as $v) {
                    $this->addHttpServerListener($v);
                }
            }
        } elseif (!empty($http)) {
            $http_0 = array_shift($http);
            $this->server = new SwooleHttpServer($http_0['host'], $http_0['port'], $this->getParam('swoole_server_mode', SWOOLE_PROCESS));
            $this->initServer();
            $this->initHttpServer($this->server, $http_0);
            $this->http_socket[] = new HttpServerSocket($this->server, $http_0);
            if (!empty($http)) {
                foreach ($http as $v) {
                    $this->addHttpServerListener($v);
                }
            }
        }
        /* @noinspection DuplicatedCode */
        foreach ($http_webhook as $v) {
            $this->http_client_socket[] = new HttpClientSocket($v);
        }
        foreach ($ws_reverse as $v) {
            $this->ws_client_socket[] = new WSClientSocket($v);
        }
        return [$this->http_socket !== [], $this->http_client_socket !== [], $this->ws_socket !== [], $this->ws_client_socket !== []];
    }

    public function createHttpClientSocket(array $config): HttpClientSocketBase
    {
        return new HttpClientSocket($config);
    }

    /**
     * 给我跑！人和代码有一个能跑就行！
     *
     * 函数分为两部分，对于 Swoole 驱动而言，如果通信方式有需要启动 Server 的（HTTP/WebSocket），则需要启动 Server 模式。
     *
     * 反之，直接使用 SINGLE_PROCESS 模式在协程中启动，然后初始化 HTTP Webhook 或 WS Reverse 的连接，然后接着初始化用户自定的协议。
     */
    public function run(): void
    {
        if ($this->server !== null) {
            switch ($this->getDriverInitPolicy()) {
                case DriverInitPolicy::MULTI_PROCESS_INIT_IN_MASTER:
                    $event = new DriverInitEvent($this);
                    ob_event_dispatcher()->dispatch($event);
                    break;
                case DriverInitPolicy::MULTI_PROCESS_INIT_IN_USER_PROCESS:
                    ob_event_provider()->addEventListener(UserProcessStartEvent::getName(), function () {
                        $event = new DriverInitEvent($this);
                        ob_event_dispatcher()->dispatch($event);
                        if ($this->getParam('init_in_user_process_block', true) === true) {
                            /* @phpstan-ignore-next-line */
                            while (true) {
                                sleep(100000);
                            }
                        }
                    }, 1);
                    break;
            }
            // 添加插入用户进程的启动仪式
            if (!empty(ob_event_provider()->getEventListeners(UserProcessStartEvent::getName()))) {
                $process = new UserProcess(function () use (&$process) {
                    ProcessManager::initProcess(ONEBOT_PROCESS_USER, 0);
                    ob_logger()->debug('新建UserProcess');
                    try {
                        $event = new UserProcessStartEvent($process);
                        ob_event_dispatcher()->dispatch($event);
                    } catch (\Throwable $e) {
                        ExceptionHandler::getInstance()->handle($e);
                    }
                }, false);
                $this->server->addProcess($process);
            }
            // 使用最终生效的 server_set 注册 Task 回调：setServerSet()/DriverInitEvent 可能在这里之前修改配置
            if ($this->getTaskWorkerNum() > 0) {
                $this->server->on('task', [TopEventListener::getInstance(), 'onTask']);
                $this->server->on('finish', [TopEventListener::getInstance(), 'onFinish']);
            }

            $this->server->set($this->server_set);

            // 开启协程 Hook（对应 config: global.swoole_options.coroutine_hook_flags）。
            // 不开启的话，请求协程里的阻塞 IO（PDO / Redis / stream_socket / usleep 等）
            // 会真的把整个 worker 进程占住：SSE 这类长连接每挂一个就吃掉一个 worker，
            // 12 个 worker 被占满后整台服务就只剩心跳。开了之后这些 IO 会自动让出协程。
            // 只在配置里显式给了 coroutine_hook_flags 时才开，避免改变既有部署的默认行为。
            $hook_flags = $this->getParam('coroutine_hook_flags', null);
            if ($hook_flags !== null && class_exists(Runtime::class)) {
                Runtime::enableCoroutine((int) $hook_flags);
            }

            // 插入一个退出的 exitcode 全局 atomic
            global $_swoole_exit;
            $_swoole_exit = new Atomic();
            $this->server->start();
        } else {
            go(function () {
                ob_event_dispatcher()->dispatchWithHandler(new DriverInitEvent($this, self::SINGLE_PROCESS));
            });
            Event::wait();
        }
    }

    public function getName(): string
    {
        return 'swoole';
    }

    /**
     * @throws ClientException
     */
    public function initWSReverseClients(array $headers = [])
    {
        foreach ($this->ws_client_socket as $v) {
            $v->setClient(WebSocketClient::createFromAddress($v->getUrl(), array_merge($headers, $v->getHeaders()), $this->getParam('swoole_ws_client_set', ['websocket_mask' => true])));
        }
    }

    /**
     * 重设 Server Set 参数列表
     *
     * @param mixed $server_set
     */
    public function setServerSet($server_set): void
    {
        $this->server_set = $server_set;
    }

    /**
     * 获取 Server Set 参数列表
     */
    public function getServerSet(): array
    {
        return $this->server_set;
    }

    /**
     * 返回 Swoole 的 Server 对象
     *
     * @return SwooleHttpServer|SwooleWebSocketServer
     */
    public function getSwooleServer()
    {
        return $this->server;
    }

    /**
     * 当前驱动是否启用了 TaskWorker。
     */
    public function supportsTaskWorker(): bool
    {
        return $this->getTaskWorkerNum() > 0;
    }

    /**
     * 获取 TaskWorker 进程数量。
     */
    public function getTaskWorkerNum(): int
    {
        return (int) ($this->server_set['task_worker_num'] ?? 0);
    }

    /**
     * 向 TaskWorker 投递一个异步任务。
     *
     * 只能在普通 Worker（HTTP/WebSocket 等）进程中使用；在 TaskWorker 内调用会返回 false。
     *
     * @param  mixed     $data 任务数据（必须可被 Swoole 序列化）
     * @return false|int 成功返回 task_id（可能为 0），失败返回 false
     */
    public function task($data)
    {
        if (!$this->supportsTaskWorker() || $this->server === null || $this->isTaskWorker()) {
            return false;
        }
        return $this->server->task($data);
    }

    /**
     * 向 TaskWorker 投递任务并同步等待结果。
     *
     * @param  mixed $data    任务数据（必须可被 Swoole 序列化）
     * @param  float $timeout 超时时间（秒）
     * @return mixed 任务返回值；失败返回 false
     */
    public function taskwait($data, float $timeout = 0.5)
    {
        if (!$this->supportsTaskWorker() || $this->server === null || $this->isTaskWorker()) {
            return false;
        }
        return $this->server->taskwait($data, $timeout);
    }

    /**
     * 在 TaskWorker 中回传任务结果。
     *
     * @param mixed $data 任务返回值
     */
    public function finish($data = null): void
    {
        if (!$this->isTaskWorker()) {
            return;
        }

        // task_enable_coroutine 下 Swoole 禁止 Server::finish()，必须使用当前 Task 对象
        $task = TaskContext::getTask();
        if ($task !== null) {
            $task->finish($data);
            TaskContext::markFinished();
            return;
        }

        // 协程模式下没有当前 Task（例如在任务处理器的子协程里调用），不能回退到 Server::finish()
        if (!empty($this->server_set['task_enable_coroutine'])) {
            return;
        }

        if ($this->server !== null) {
            $this->server->finish($data);
            TaskContext::markFinished();
        }
    }

    /**
     * 当前进程是否为 TaskWorker 进程。
     */
    public function isTaskWorker(): bool
    {
        return $this->server !== null && (bool) $this->server->taskworker;
    }

    /**
     * 初始化 Websocket 服务端，注册 WS 连接、收到消息和断开连接三种事件的顶层回调
     *
     * @param Port|Server $obj    Server 或 Port 对象
     * @param array       $config 类型标记
     */
    private function initWebSocketServer($obj, array $config): void
    {
        $obj->on('handshake', function (...$params) use ($config) {
            TopEventListener::getInstance()->onHandshake($config, ...$params);
        });
        $obj->on('message', function (...$params) use ($config) {
            TopEventListener::getInstance()->onMessage($config, ...$params);
        });
        $obj->on('close', function (...$params) use ($config) {
            TopEventListener::getInstance()->onClose($config, ...$params);
        });
    }

    /**
     * 初始化服务端，注册 Worker、Manager 进程的启动和停止事件的顶层回调，以及 Swoole Server 一些核心的配置项
     */
    private function initServer(): void
    {
        $this->server_set = $this->getParam('swoole_set', [
            'max_coroutine' => 300000, // 默认如果不手动设置 Swoole 的话，提供的协程数量尽量多一些，保证并发性能（反正协程不要钱）
            'max_wait_time' => 5,      // 安全 shutdown 时候，让 Swoole 等待 Worker 进程响应的最大时间
        ]);
        $this->server->on('workerstart', [TopEventListener::getInstance(), 'onWorkerStart']);
        $this->server->on('managerstart', [TopEventListener::getInstance(), 'onManagerStart']);
        $this->server->on('managerstop', [TopEventListener::getInstance(), 'onManagerStop']);
        $this->server->on('workerstop', [TopEventListener::getInstance(), 'onWorkerStop']);
        $this->server->on('workerexit', [TopEventListener::getInstance(), 'onWorkerExit']);
        // Worker 异常退出（崩溃）事件：Swoole 中唯一能拿到 exit_code 与 signal 的地方。
        // 不注册的话，「worker 起来就死、Manager 无限重启」这类问题会完全静默，
        // 现场只能看到 CPU 被打满，日志里一个字都没有。
        $this->server->on('workererror', [TopEventListener::getInstance(), 'onWorkerError']);
    }

    /**
     * 初始化使用http通信方式的注册事件，包含收到 HTTP 请求的事件顶层回调
     * @param Port|SwooleHttpServer $obj    Server 或 Port 对象
     * @param array                 $config Socket 类型标记
     */
    private function initHttpServer($obj, array $config): void
    {
        $obj->on('request', function (...$params) use ($config) {
            TopEventListener::getInstance()->onRequest($config, ...$params);
        });
    }

    private function addWSServerListener($v)
    {
        /** @var Port $port */
        $port = $this->server->addlistener($v['host'], $v['port'], SWOOLE_SOCK_TCP);
        $port->set([
            'open_websocket_protocol' => true,
            'open_http_protocol' => false,
        ]);
        $this->initWebSocketServer($port, $v);
        $this->ws_socket[] = new WSServerSocket($this->server, $port, $v);
    }

    private function addHttpServerListener($v)
    {
        $port = $this->server->addlistener($v['host'], $v['port'], SWOOLE_SOCK_TCP);
        $port->set([
            'open_websocket_protocol' => false,
            'open_http_protocol' => true,
        ]);
        $this->initHttpServer($port, $v);
        $this->http_socket[] = new HttpServerSocket($port, $v);
    }
}
