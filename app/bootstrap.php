<?php
/**
 * 明瑞门诊管理系统 - 应用引导
 *
 * 职责：会话初始化、常量定义、数据库与鉴权模块加载、通用辅助函数。
 */

declare(strict_types=1);

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

define('APP_ROOT', dirname(__DIR__));
define('DOC_ROOT', APP_ROOT . '/public');
define('DB_PATH', APP_ROOT . '/data/mrmed.db');
define('APP_NAME', '明瑞门诊管理系统');
define('APP_COMPANY', '四川明瑞医疗门诊管理有限公司');
define('APP_TEL', '028-8612 3400');

require_once APP_ROOT . '/app/db.php';
require_once APP_ROOT . '/app/roster.php';
require_once APP_ROOT . '/app/auth.php';
require_once APP_ROOT . '/app/billing.php';

$pdo = db();

/**
 * 输出 JSON 并结束请求。
 */
function json_out(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/**
 * HTML 输出转义。
 *
 * @param mixed $value
 */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * 金额格式化：千分位 + 两位小数。
 *
 * @param mixed $amount
 */
function money($amount): string
{
    return number_format((float)$amount, 2, '.', ',');
}

/**
 * 日期格式化：2026-09-18 => 2026年09月18日
 */
function cn_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return (string)$date;
    }
    return date('Y年m月d日', $ts);
}

/**
 * 截取日期时间中的日期部分。
 */
function day_of(?string $datetime): string
{
    $datetime = (string)$datetime;
    if ($datetime === '') {
        return '';
    }
    return substr($datetime, 0, 10);
}

/**
 * 读取 GET 参数并转为去空白字符串。
 */
function query_param(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }
    return trim((string)$value);
}

/**
 * 读取 POST 参数并转为去空白字符串。
 */
function post_param(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }
    return trim((string)$value);
}

/**
 * 把任意文本转换为合法 UTF-8。
 *
 * Windows 控制台默认使用 GBK 代码页，exec 结果直接交给 json_encode 会失败。
 */
function utf8_text(string $text): string
{
    if ($text === '') {
        return '';
    }
    if (mb_check_encoding($text, 'UTF-8')) {
        return $text;
    }
    $converted = @mb_convert_encoding($text, 'UTF-8', 'GBK');
    if (is_string($converted) && $converted !== '') {
        return $converted;
    }
    return $text;
}

/**
 * 汇总命令输出：逐行转码后以换行拼接。
 */
function cmd_output(array $lines): string
{
    $clean = [];
    foreach ($lines as $line) {
        $clean[] = utf8_text((string)$line);
    }
    return implode("\n", $clean);
}

/**
 * 当前运营日：取服务器本地日期，与页头时钟、单据时间轴保持同一口径。
 *
 * 保留 PDO 形参以兼容既有调用点；运营日不再由业务数据反推，避免统计日与真实日历日错位。
 */
function business_day(PDO $pdo): string
{
    return date('Y-m-d');
}

/**
 * 生成当日流水号：前缀 + 日期 + 定长序号。
 *
 * @param string $table  表名（内部白名单校验）
 * @param string $column 单号列（内部白名单校验）
 * @param string $prefix 单号前缀，如 GH / SF
 * @param string $day    业务日期 Y-m-d
 * @param int    $width  序号位数
 */
function next_serial(PDO $pdo, string $table, string $column, string $prefix, string $day, int $width): string
{
    $allowed = [
        'visits' => ['visit_no'],
        'charges' => ['charge_no'],
        'lab_reports' => ['report_no'],
        'insurance' => ['settle_no'],
        'stock_moves' => ['move_no'],
    ];

    if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) {
        throw new InvalidArgumentException('非法单号表');
    }

    $stem = $prefix . str_replace('-', '', $day);
    $stmt = $pdo->prepare(
        'SELECT MAX(CAST(substr(' . $column . ', :start, :len) AS INTEGER)) FROM ' . $table . ' WHERE ' . $column . ' LIKE :like'
    );
    $stmt->execute([
        // 单号形如 GH20261208-001：前缀+日期之后是连字符，序号从下一位开始
        ':start' => strlen($stem) + 2,
        ':len' => $width,
        ':like' => $stem . '%',
    ]);
    $next = (int)$stmt->fetchColumn() + 1;

    return $stem . '-' . str_pad((string)$next, $width, '0', STR_PAD_LEFT);
}

/**
 * 病历号：BL + 四位序号（全部门诊共用一套流水）。
 */
function next_medical_no(PDO $pdo): string
{
    $stmt = $pdo->prepare("SELECT MAX(CAST(substr(medical_no, 3) AS INTEGER)) FROM patients WHERE medical_no LIKE 'BL%'");
    $stmt->execute();

    return 'BL' . str_pad((string)((int)$stmt->fetchColumn() + 1), 4, '0', STR_PAD_LEFT);
}

/**
 * 读取门诊基础设置。
 */
function clinic_profile(PDO $pdo): array
{
    $stmt = $pdo->prepare('SELECT clinic_name, address, phone, business_hours, updated_at FROM settings ORDER BY id LIMIT 1');
    $stmt->execute();
    $row = $stmt->fetch();
    if (!$row) {
        return [
            'clinic_name' => '明瑞门诊部',
            'address' => '成都市青羊区清江中路 18 号',
            'phone' => APP_TEL,
            'business_hours' => '08:00–20:00',
            'updated_at' => '',
        ];
    }
    return $row;
}
