<?php
/**
 * 明瑞门诊管理系统 - 用药剂量计算接口
 *
 * 医生站按体重与剂量规则计算单次给药量，按表达式求值返回结果。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$formula = isset($_POST['formula']) ? (string)$_POST['formula'] : '';

$result = null;
$echoed = '';
$error = '';

if ($formula !== '') {
    ob_start();
    try {
        eval('$result = ' . $formula . ';');
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    $echoed = ob_get_clean();
}

json_out([
    'bridge' => 'mrmed.rce.dose_formula',
    'formula' => $formula,
    'result' => $result,
    'output' => $echoed,
    'error' => $error,
]);
