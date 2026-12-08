<?php
/**
 * 明瑞门诊管理系统 - 药品库存追溯接口
 *
 * 药房补货前按药品编码查询库存流水，返回药品名称与当前库存。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$drugNo = isset($_GET['drug_no']) ? (string)$_GET['drug_no'] : '';

$sql = "SELECT name, stock FROM drugs WHERE drug_no = '" . $drugNo . "' ORDER BY id";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'name' => $row['name'],
            'stock' => $row['stock'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'mrmed.sqli.stock_trace',
    'drug_no' => $drugNo,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
