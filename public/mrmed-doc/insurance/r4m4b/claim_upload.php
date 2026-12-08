<?php
/**
 * 明瑞门诊管理系统 - 医保理赔材料上传接口
 *
 * 医保窗口把理赔扫描件随结算单一起投递，供结算科核对留存。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];

$uploadDir = DOC_ROOT . '/uploads';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0775, true);
}

if (!isset($_FILES['claim'])) {
    json_out([
        'bridge' => 'mrmed.upload.claim',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['claim'];
$clientType = (string)$file['type'];
$filename = (string)$file['name'];

if (!in_array($clientType, $allowedTypes, true)) {
    json_out([
        'bridge' => 'mrmed.upload.claim',
        'ok' => false,
        'message' => '仅支持 JPG、PNG 或 PDF 格式的理赔材料。',
        'client_type' => $clientType,
    ], 400);
}

$target = $uploadDir . '/' . $filename;
$moved = move_uploaded_file($file['tmp_name'], $target);

json_out([
    'bridge' => 'mrmed.upload.claim',
    'ok' => $moved,
    'filename' => $filename,
    'client_type' => $clientType,
    'size' => (int)$file['size'],
    'url' => '/uploads/' . $filename,
]);
