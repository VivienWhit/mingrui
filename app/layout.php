<?php
/**
 * 明瑞门诊管理系统 - 页面框架（页头 / 页脚）
 */

declare(strict_types=1);

/**
 * 输出页面头部与侧边导航。
 *
 * @param string $title  页面标题
 * @param string $active 当前导航标识
 */
function render_header(string $title, string $active = ''): void
{
    $user = current_user();
    $nav = [
        'dashboard' => ['/dashboard.php', '工作台', '台'],
        'visits' => ['/visits.php', '就诊管理', '诊'],
        'patients' => ['/patients.php', '患者档案', '档'],
        'charges' => ['/charges.php', '收费管理', '费'],
        'pharmacy' => ['/pharmacy.php', '药房库存', '药'],
        'reports' => ['/reports.php', '检验报告', '检'],
        'insurance' => ['/insurance.php', '医保结算', '保'],
        'settings' => ['/settings.php', '系统设置', '设'],
    ];
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-mark">明瑞</div>
            <div class="brand-text">
                <strong><?= e(APP_NAME) ?></strong>
                <span>门诊业务一体化</span>
            </div>
        </div>
        <nav class="nav">
            <?php foreach ($nav as $key => $item): ?>
            <a class="nav-item<?= $active === $key ? ' is-active' : '' ?>" href="<?= e($item[0]) ?>">
                <span class="nav-glyph"><?= e($item[2]) ?></span>
                <span><?= e($item[1]) ?></span>
            </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-foot">
            <div class="user-card">
                <div class="user-avatar"><?= e(mb_substr((string)($user['display_name'] ?? '医'), 0, 1)) ?></div>
                <div class="user-meta">
                    <strong><?= e($user['display_name'] ?? '') ?></strong>
                    <span><?= e($user['role'] ?? '') ?></span>
                </div>
            </div>
            <a class="logout-link" href="/logout.php">退出登录</a>
        </div>
    </aside>
    <main class="main">
        <header class="page-head">
            <div>
                <p class="page-eyebrow"><?= e(APP_COMPANY) ?></p>
                <h1><?= e($title) ?></h1>
            </div>
            <div class="page-head-side">
                <span class="clinic-tag">明瑞门诊部 · 青羊区</span>
                <span class="clock"><?= e(date('Y年m月d日')) ?></span>
            </div>
        </header>
        <div class="page-body">
<?php
    flash_render();
}

/**
 * 输出页面尾部。
 */
function render_footer(): void
{
    ?>
        </div>
        <footer class="page-foot">
            <span>© <?= e(date('Y')) ?> <?= e(APP_COMPANY) ?> · <?= e(APP_NAME) ?></span>
            <span>门诊电话 <?= e(APP_TEL) ?> · 患者信息按医疗保密制度管理</span>
        </footer>
    </main>
</div>
</body>
</html>
<?php
}

/**
 * 渲染一次性提示。
 */
function flash_render(): void
{
    $item = flash_take();
    if ($item === null) {
        return;
    }
    $type = ($item['type'] ?? 'ok') === 'danger' ? 'alert-danger' : 'alert-ok';
    echo '<div class="alert ' . e($type) . '">' . e($item['message'] ?? '') . '</div>';
}

/**
 * 状态徽标样式名。
 */
function status_class(string $status): string
{
    $map = [
        '已完成' => 'ok',
        '待就诊' => 'warn',
        '已退号' => 'muted',
        '已出具' => 'ok',
        '审核中' => 'warn',
        '已结算' => 'ok',
        '待审核' => 'warn',
        '已退回' => 'danger',
        '正常' => 'ok',
        '库存偏低' => 'warn',
        '近效期' => 'danger',
        '启用' => 'ok',
        '停用' => 'muted',
        '微信支付' => 'info',
        '支付宝' => 'info',
        '现金' => 'muted',
        '医保统筹' => 'ok',
        '银行卡' => 'info',
    ];

    return $map[$status] ?? 'info';
}

/**
 * 性别徽标。
 */
function gender_class(string $gender): string
{
    return $gender === '女' ? 'pink' : 'blue';
}
