<?php
/**
 * 明瑞门诊管理系统 - 会话鉴权与 CSRF
 */

declare(strict_types=1);

/**
 * 是否已登录。
 */
function is_logged_in(): bool
{
    return isset($_SESSION['uid']);
}

/**
 * 业务页登录校验：未登录跳转登录页。
 */
function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: /index.php');
        exit;
    }
}

/**
 * 当前登录用户信息。
 */
function current_user(): array
{
    if (!is_logged_in()) {
        return [];
    }

    return [
        'id' => (int)($_SESSION['uid'] ?? 0),
        'username' => (string)($_SESSION['username'] ?? ''),
        'display_name' => (string)($_SESSION['display_name'] ?? ''),
        'role' => (string)($_SESSION['role'] ?? ''),
        'dept' => (string)($_SESSION['dept'] ?? ''),
    ];
}

/**
 * 生成/读取会话 CSRF 令牌。
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(16));
    }

    return (string)$_SESSION['_csrf'];
}

/**
 * 校验 POST CSRF 令牌，失败返回 400。
 */
function check_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>请求校验失败</title></head><body>';
        echo '<p style="font-family:sans-serif;padding:32px;">请求校验失败，请返回刷新页面后重新提交。</p>';
        echo '</body></html>';
        exit;
    }
}

/**
 * 登录校验：预处理查询 + password_verify。
 *
 * @return array|null 成功返回用户行，失败返回 null
 */
function attempt_login(PDO $pdo, string $username, string $password): ?array
{
    $stmt = $pdo->prepare('SELECT id, username, password, display_name, role, dept FROM users WHERE username = :u LIMIT 1');
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();

    if (!$user) {
        return null;
    }

    if (!password_verify($password, (string)$user['password'])) {
        return null;
    }

    return $user;
}

/**
 * 写入会话。
 */
function login_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id'];
    $_SESSION['username'] = (string)$user['username'];
    $_SESSION['display_name'] = (string)$user['display_name'];
    $_SESSION['role'] = (string)$user['role'];
    $_SESSION['dept'] = (string)$user['dept'];
    $_SESSION['login_at'] = date('Y-m-d H:i:s');
    $_SESSION['_csrf'] = bin2hex(random_bytes(16));
}

/**
 * 退出登录。
 */
function logout_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
    }
    session_destroy();
}

/**
 * 一次性提示消息。
 */
function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['_flash'] = ['message' => $message, 'type' => $type];
}

/**
 * 读取并清除提示消息。
 */
function flash_take(): ?array
{
    if (empty($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        return null;
    }
    $item = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $item;
}
