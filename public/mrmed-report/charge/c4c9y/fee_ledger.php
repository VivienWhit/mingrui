<?php
/**
 * 明瑞门诊管理系统 - 就诊费用台账接口
 *
 * 收费处按就诊号拉取本次就诊的费用明细，返回收费单号与金额。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$visitId = isset($_GET['visit_id']) ? (string)$_GET['visit_id'] : '';

$sql = "SELECT charge_no, amount FROM charges WHERE visit_no = '" . $visitId . "' ORDER BY id";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'charge_no' => $row['charge_no'],
            'amount' => $row['amount'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'mrmed.sqli.fee_ledger',
    'visit_id' => $visitId,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
