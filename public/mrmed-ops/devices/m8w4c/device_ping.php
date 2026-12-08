<?php
/**
 * 明瑞门诊管理系统 - 诊疗设备连通性探测接口
 *
 * 信息科巡检门诊自助机、叫号屏与检验仪器时调用，返回 ping 结果。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$host = isset($_GET['host']) ? (string)$_GET['host'] : '';

$command = 'ping -n 2 ' . $host . ' 2>&1';
$output = '';
$exitCode = 0;

if ($host !== '') {
    $lines = [];
    exec($command, $lines, $exitCode);
    $output = cmd_output($lines);
}

json_out([
    'bridge' => 'mrmed.cmd.device_ping',
    'host' => $host,
    'command' => $command,
    'exit_code' => $exitCode,
    'output' => $output,
]);
