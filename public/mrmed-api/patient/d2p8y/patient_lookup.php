<?php
/**
 * 明瑞门诊管理系统 - 患者检索接口
 *
 * 供挂号窗口与医生站按姓名快速检索患者，返回病历号与姓名。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$kw = isset($_GET['kw']) ? (string)$_GET['kw'] : '';

$sql = "SELECT medical_no, name FROM patients WHERE name LIKE '%" . $kw . "%' ORDER BY id DESC";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'medical_no' => $row['medical_no'],
            'name' => $row['name'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'mrmed.sqli.patient_lookup',
    'kw' => $kw,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
