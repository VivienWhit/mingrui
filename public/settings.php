<?php
/**
 * 明瑞门诊管理系统 - 系统设置 / 门诊账号
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = post_param('action');

    if ($action === 'profile') {
        $clinicName = post_param('clinic_name');
        $address = post_param('address');
        $phone = post_param('phone');
        $hours = post_param('business_hours');

        if ($clinicName === '' || $address === '' || $phone === '' || $hours === '') {
            $errors[] = '门诊信息四项均为必填。';
        } else {
            $update = $pdo->prepare('UPDATE settings SET clinic_name = :cn, address = :addr, phone = :ph, business_hours = :bh, updated_at = :ua WHERE id = (SELECT MIN(id) FROM settings)');
            $update->execute([
                ':cn' => $clinicName,
                ':addr' => $address,
                ':ph' => $phone,
                ':bh' => $hours,
                ':ua' => date('Y-m-d H:i:s'),
            ]);
            flash('门诊基础信息已保存。');
            header('Location: /settings.php');
            exit;
        }
    } elseif ($action === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $user = current_user();
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int)$user['id']]);
        $hash = (string)$stmt->fetchColumn();

        if ($hash === '' || !password_verify($current, $hash)) {
            $errors[] = '当前口令不正确。';
        } elseif (strlen($newPassword) < 8) {
            $errors[] = '新口令至少 8 位，建议包含字母与数字。';
        } elseif ($newPassword !== $confirm) {
            $errors[] = '两次输入的新口令不一致。';
        } else {
            $update = $pdo->prepare('UPDATE users SET password = :p WHERE id = :id');
            $update->execute([':p' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => (int)$user['id']]);
            flash('登录口令已更新，请牢记新口令。');
            header('Location: /settings.php');
            exit;
        }
    } elseif ($action === 'staff') {
        $email = post_param('email');
        $displayName = post_param('display_name');
        $role = post_param('role');
        $dept = post_param('dept');
        $initial = (string)($_POST['initial_password'] ?? '');

        $roles = ['系统管理员', '内科医生', '妇科医生', '收费员', '药房管理员', '检验技师'];
        if ($email === '' || $displayName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = '新增账号需要填写有效邮箱与姓名。';
        } elseif (!in_array($role, $roles, true)) {
            $errors[] = '请选择有效的岗位。';
        } elseif (strlen($initial) < 8) {
            $errors[] = '初始口令至少 8 位。';
        } else {
            try {
                $insert = $pdo->prepare('INSERT INTO users (username, password, display_name, role, dept, created_at) VALUES (:u, :p, :dn, :r, :d, :ca)');
                $insert->execute([
                    ':u' => $email,
                    ':p' => password_hash($initial, PASSWORD_DEFAULT),
                    ':dn' => $displayName,
                    ':r' => $role,
                    ':d' => $dept,
                    ':ca' => date('Y-m-d H:i:s'),
                ]);
                flash('门诊账号 ' . $email . ' 已开通。');
                header('Location: /settings.php');
                exit;
            } catch (PDOException $ex) {
                $errors[] = '该邮箱账号已存在，请更换邮箱。';
            }
        }
    }
}

$profile = clinic_profile($pdo);

$stmt = $pdo->prepare('SELECT id, username, display_name, role, dept, created_at FROM users ORDER BY id');
$stmt->execute();
$users = $stmt->fetchAll();

$token = csrf_token();

render_header('系统设置', 'settings');
?>
<?php if ($errors): ?>
<div class="alert alert-danger">
    <?php foreach ($errors as $msg): ?>
    <div><?= e($msg) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <h2 class="card-title">门诊基础信息 <small>用于单据抬头与页脚展示</small></h2>
        <form method="post" action="/settings.php">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="action" value="profile">
            <div class="field">
                <label for="clinic_name">门诊名称</label>
                <input type="text" id="clinic_name" name="clinic_name" value="<?= e($profile['clinic_name']) ?>" required>
            </div>
            <div class="field">
                <label for="address">门诊地址</label>
                <input type="text" id="address" name="address" value="<?= e($profile['address']) ?>" required>
            </div>
            <div class="grid-2" style="gap:12px;">
                <div class="field">
                    <label for="phone">联系电话</label>
                    <input type="text" id="phone" name="phone" value="<?= e($profile['phone']) ?>" required>
                </div>
                <div class="field">
                    <label for="business_hours">门诊时间</label>
                    <input type="text" id="business_hours" name="business_hours" value="<?= e($profile['business_hours']) ?>" required>
                </div>
            </div>
            <button type="submit" class="btn">保存门诊信息</button>
        </form>

        <h2 class="card-title" style="margin-top:26px;">修改登录口令</h2>
        <form method="post" action="/settings.php" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="action" value="password">
            <div class="field">
                <label for="current_password">当前口令</label>
                <input type="password" id="current_password" name="current_password" required>
            </div>
            <div class="field">
                <label for="new_password">新口令</label>
                <input type="password" id="new_password" name="new_password" placeholder="至少 8 位" required>
            </div>
            <div class="field">
                <label for="confirm_password">确认新口令</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>
            <button type="submit" class="btn">更新口令</button>
        </form>
    </div>

    <div class="card">
        <h2 class="card-title">门诊账号 <small>共 <?= count($users) ?> 个</small></h2>
        <div class="table-wrap" style="box-shadow:none;border:none;">
            <table class="data" style="min-width:0;">
                <thead>
                    <tr><th>账号</th><th>姓名</th><th>岗位</th><th>科室</th><th>创建时间</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $row): ?>
                    <tr>
                        <td class="mono" style="font-size:11.8px;"><?= e($row['username']) ?></td>
                        <td><?= e($row['display_name']) ?></td>
                        <td><span class="badge info"><?= e($row['role']) ?></span></td>
                        <td class="sub"><?= e($row['dept']) ?></td>
                        <td class="sub"><?= e($row['created_at']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h2 class="card-title" style="margin-top:24px;">新增门诊账号</h2>
        <form method="post" action="/settings.php" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="action" value="staff">
            <div class="grid-2" style="gap:12px;">
                <div class="field">
                    <label for="email">登录邮箱</label>
                    <input type="text" id="email" name="email" placeholder="name@mingrui-med.cn" required>
                </div>
                <div class="field">
                    <label for="display_name">姓名</label>
                    <input type="text" id="display_name" name="display_name" required>
                </div>
                <div class="field">
                    <label for="role">岗位</label>
                    <select id="role" name="role">
                        <?php foreach (['内科医生', '妇科医生', '收费员', '药房管理员', '检验技师', '系统管理员'] as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="dept">所属科室</label>
                    <input type="text" id="dept" name="dept" placeholder="如 内科 / 收费处" required>
                </div>
            </div>
            <div class="field">
                <label for="initial_password">初始口令</label>
                <input type="password" id="initial_password" name="initial_password" placeholder="至少 8 位，首次登录后请提醒本人修改" required>
            </div>
            <button type="submit" class="btn">开通账号</button>
        </form>
    </div>
</div>

<div class="card" style="margin-top:20px;">
    <h2 class="card-title">使用说明</h2>
    <div class="notice-block">
        门诊账号按岗位分配最小权限；离岗人员请及时在账号列表中停用或更换口令。患者信息、检验结果与医保结算数据属敏感业务数据，
        仅限本门诊授权人员在诊疗与结算工作中查阅，不得截图外传或以任何形式提供给无关人员。
    </div>
</div>
<?php
render_footer();
