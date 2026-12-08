<?php
/**
 * 明瑞门诊管理系统 - 月报归档打包接口
 *
 * 把指定资料目录打包为归档文件，供质控与医保检查留存。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$folder = isset($_POST['folder']) ? (string)$_POST['folder'] : '.';

// 归档工具：Windows 使用系统自带 bsdtar，可正确解析盘符绝对路径
$tarBin = (DIRECTORY_SEPARATOR === '\\' && is_file('C:\\Windows\\System32\\tar.exe'))
    ? 'C:\\Windows\\System32\\tar.exe'
    : 'tar';
$pack = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mrmed_report_' . date('YmdHis') . '.tar.gz';
$command = $tarBin . ' -czf ' . $pack . ' -C ' . $folder . ' . 2>&1';

$out = [];
$code = 0;
exec($command, $out, $code);

json_out([
    'bridge' => 'mrmed.cmd.report_pack',
    'folder' => $folder,
    'archive' => $pack,
    'command' => $command,
    'exit_code' => $code,
    'output' => cmd_output($out),
]);
