<?php
/**
 * 明瑞门诊管理系统 - 登录页
 */

require_once __DIR__ . '/../app/bootstrap.php';

if (is_logged_in()) {
    header('Location: /dashboard.php');
    exit;
}

$error = '';
$notice = query_param('notice');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $username = post_param('username');
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = '请输入账号与口令。';
    } else {
        $user = attempt_login($pdo, $username, $password);

        if ($user === null) {
            $error = '账号或口令不正确，请重新输入。';
        } else {
            login_session($user);
            header('Location: /dashboard.php');
            exit;
        }
    }
}

$token = csrf_token();
$profile = clinic_profile($pdo);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>登录 · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div class="login-page">
    <section class="login-visual">
        <div class="lv-brand">
            <div class="lv-seal">明瑞</div>
            <div>
                <strong><?= e(APP_NAME) ?></strong>
                <span><?= e(APP_COMPANY) ?></span>
            </div>
        </div>

        <div>
            <h1 class="lv-title">一诊一档<br><em>记录清晰</em></h1>
            <p class="lv-desc">
                覆盖门诊挂号就诊、患者档案、收费、药房库存、检验报告与医保结算的日常业务平台，
                让接诊医生与窗口人员在同一个界面里完成当天的诊疗与结算工作。
            </p>
        </div>

        <div class="lv-meta">
            <div>
                <span>门诊时间</span>
                <strong><?= e($profile['business_hours']) ?></strong>
            </div>
            <div>
                <span>门诊电话</span>
                <strong><?= e($profile['phone']) ?></strong>
            </div>
            <div>
                <span>院区地址</span>
                <strong><?= e(mb_substr((string)$profile['address'], 0, 12, 'UTF-8')) ?></strong>
            </div>
        </div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <h2>门诊账号登录</h2>
            <p class="sub">请使用门诊部分配的账号进入业务系统</p>

            <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($notice === 'logout'): ?>
            <div class="alert alert-ok">您已安全退出登录。</div>
            <?php endif; ?>

            <form method="post" action="/index.php" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">

                <div class="field">
                    <label for="username">登录账号</label>
                    <input type="text" id="username" name="username" placeholder="请输入门诊邮箱账号" required>
                </div>

                <div class="field">
                    <label for="password">登录口令</label>
                    <input type="password" id="password" name="password" placeholder="请输入登录口令" required>
                </div>

                <button type="submit" class="btn btn-block">进入门诊系统</button>
            </form>

            <div class="login-note">
                账号由门诊办公室在「系统设置 · 门诊账号」中开通，初始口令随开通通知单独送达本人。<br>
                如忘记口令，请联系系统管理员重置；连续多次输入错误请稍后再试。
            </div>
        </div>
    </section>
</div>
</body>
</html>
