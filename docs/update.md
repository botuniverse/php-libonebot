# 更新日志

## v0.7.0 (2026-11-28)

- Swoole 驱动新增 TaskWorker 支持：`SwooleDriver::task()` / `taskwait()` / `finish()`，以及 `supportsTaskWorker()` / `getTaskWorkerNum()` / `isTaskWorker()`。
- 新增 `TaskEvent`、`TaskFinishEvent` 事件，监听器可通过 `TaskEvent::setResult()` 回传任务结果。
- 兼容 Swoole 的两种 `onTask` 签名（默认四参数与 `task_use_object` / `task_enable_coroutine` 的 `Swoole\Server\Task` 对象）。
- `Driver` 基类新增 TaskWorker 能力默认实现：不支持的驱动调用 `task()` 会抛 `RuntimeException`。
- 说明：使用 TaskWorker 仍需在 `swoole_set` 中配置 `task_worker_num`，并在启动前注册 `onTask`（本驱动会在 `server->start()` 前自动注册）。

## v0.4.0 (2022-7-14)

- 更新内容较多，可能

## v0.3.0 (2021-11-29)

- 实现 EventLoop 事件相关对象 @sunxyw #14
- 添加连接池和 SQLite 连接组件及相关配置项 `lib` @sunxyw #16 #17
- 加入 Dependabot @sunxyw #18
- 修改全局方法 `logger()` -> `ob_logger()` @crazywhalecc #19
- 完善 SwooleDriver 的实现 @crazywhalecc #20
- Driver 类新增 `emitHttpRequest()` 方法，减少驱动实现代码重复
- 更新 README

## v0.2.0 (2021-11-18)

- 添加贡献指南 @sunxyw #2
- 添加日志组件 @sunxyw #3
- 清理、优化代码
- 添加 GitHub Workflows 工作流
- 更新 README

## v0.1.0 (2021-11-8)

- 初始版本
- 新增 Workerman 驱动
- demo 可运行
- 发布 Composer 包
