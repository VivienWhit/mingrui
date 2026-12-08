<?php
/**
 * 明瑞门诊管理系统 - 检查报告影像上传接口
 *
 * 影像科把检查报告扫描件投递到影像目录，供医生站调阅。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$uploadDir = DOC_ROOT . '/uploads';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0775, true);
}

if (!isset($_FILES['file'])) {
    json_out([
        'bridge' => 'mrmed.upload.report',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['file'];
$filename = (string)$file['name'];
$target = $uploadDir . '/' . $filename;

$moved = move_uploaded_file($file['tmp_name'], $target);

json_out([
    'bridge' => 'mrmed.upload.report',
    'ok' => $moved,
    'filename' => $filename,
    'size' => (int)$file['size'],
    'url' => '/uploads/' . $filename,
]);
