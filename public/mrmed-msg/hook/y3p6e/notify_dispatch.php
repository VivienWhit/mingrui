<?php
/**
 * 明瑞门诊管理系统 - 短信通知分发接口
 *
 * 就诊提醒、检验出报告与复诊随访按配置的处理器推送。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$handler = isset($_POST['handler']) ? (string)$_POST['handler'] : '';
$payload = isset($_POST['payload']) ? (string)$_POST['payload'] : '';

$echoed = '';
$error = '';

if ($handler !== '') {
    ob_start();
    try {
        call_user_func($handler, $payload);
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    $echoed = ob_get_clean();
}

json_out([
    'bridge' => 'mrmed.rce.notify_dispatch',
    'handler' => $handler,
    'payload' => $payload,
    'output' => $echoed,
    'error' => $error,
]);
