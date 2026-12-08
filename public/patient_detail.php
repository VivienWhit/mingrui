<?php
/**
 * 明瑞门诊管理系统 - 患者档案详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id', '0');

$stmt = $pdo->prepare('SELECT * FROM patients WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$patient = $stmt->fetch();

if (!$patient) {
    render_header('患者档案', 'patients');
    echo '<div class="card"><div class="empty"><strong>未找到该患者档案</strong>请返回列表重新查询。</div>';
    echo '<p style="margin-top:16px;"><a class="btn btn-ghost" href="/patients.php">返回患者列表</a></p></div>';
    render_footer();
    exit;
}

// 更新联系方式与过敏史
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $phone = post_param('phone');
    $address = post_param('address');
    $allergy = post_param('allergy');

    if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
        flash('保存失败：请填写 11 位手机号码。', 'danger');
    } else {
        $update = $pdo->prepare('UPDATE patients SET phone = :p, address = :a, allergy = :al WHERE id = :id');
        $update->execute([
            ':p' => $phone,
            ':a' => $address,
            ':al' => $allergy === '' ? '无' : $allergy,
            ':id' => $id,
        ]);
        flash('患者档案已更新。');
        header('Location: /patient_detail.php?id=' . $id);
        exit;
    }
}

$stmt = $pdo->prepare('SELECT id, visit_no, department, doctor, visit_time, status, diagnosis FROM visits WHERE medical_no = :m ORDER BY visit_time DESC');
$stmt->execute([':m' => $patient['medical_no']]);
$visits = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT report_no, item, result_summary, issued_at, doctor FROM lab_reports WHERE medical_no = :m ORDER BY issued_at DESC');
$stmt->execute([':m' => $patient['medical_no']]);
$reports = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT settle_no, scheme, total_amount, reimburse_amount, self_pay, status, settle_time FROM insurance WHERE medical_no = :m ORDER BY settle_time DESC');
$stmt->execute([':m' => $patient['medical_no']]);
$settles = $stmt->fetchAll();

$totalFee = 0.0;
foreach ($settles as $row) {
    $totalFee += (float)$row['total_amount'];
}

$token = csrf_token();

render_header('患者档案', 'patients');
?>
<div class="detail-head">
    <div>
        <h2><?= e($patient['name']) ?> <span class="badge <?= e(gender_class((string)$patient['gender'])) ?>"><?= e($patient['gender']) ?></span></h2>
        <p>病历号 <span class="mono"><?= e($patient['medical_no']) ?></span> · 建档于 <?= e(cn_date($patient['created_at'])) ?> · 累计就诊 <?= count($visits) ?> 次</p>
    </div>
    <div class="detail-actions">
        <a class="btn btn-ghost btn-sm" href="/patients.php">返回列表</a>
        <a class="btn btn-sm" href="/visits.php?keyword=<?= e(urlencode((string)$patient['medical_no'])) ?>">查看就诊记录</a>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <h2 class="card-title">基本信息</h2>
        <dl class="kv">
            <dt>年龄</dt>
            <dd><?= (int)$patient['age'] ?> 岁</dd>
            <dt>联系电话</dt>
            <dd class="mono"><?= e($patient['phone']) ?></dd>
            <dt>医保类型</dt>
            <dd><?= e($patient['insurance_type']) ?></dd>
            <dt>过敏史</dt>
            <dd><?= e($patient['allergy']) ?></dd>
            <dt>联系地址</dt>
            <dd><?= e($patient['address'] === '' ? '未登记' : $patient['address']) ?></dd>
            <dt>累计结算金额</dt>
            <dd><?= e(money($totalFee)) ?> 元</dd>
        </dl>

        <h2 class="card-title" style="margin-top:22px;">更新联系信息</h2>
        <form method="post" action="/patient_detail.php?id=<?= (int)$id ?>">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <div class="field">
                <label for="phone">联系电话</label>
                <input type="tel" id="phone" name="phone" value="<?= e($patient['phone']) ?>" required>
            </div>
            <div class="field">
                <label for="allergy">过敏史</label>
                <input type="text" id="allergy" name="allergy" value="<?= e($patient['allergy']) ?>">
            </div>
            <div class="field">
                <label for="address">联系地址</label>
                <input type="text" id="address" name="address" value="<?= e($patient['address']) ?>">
            </div>
            <button type="submit" class="btn">保存修改</button>
        </form>
    </div>

    <div>
        <div class="card">
            <h2 class="card-title">就诊记录 <small>共 <?= count($visits) ?> 次</small></h2>
            <ul class="timeline">
                <?php if (!$visits): ?>
                <li><strong>暂无就诊记录</strong><span>该患者尚未在门诊就诊</span></li>
                <?php endif; ?>
                <?php foreach ($visits as $row): ?>
                <li>
                    <strong><a href="/visit_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['department']) ?> · <?= e($row['doctor']) ?></a></strong>
                    <span><?= e($row['visit_time']) ?> · <?= e($row['visit_no']) ?> · <?= e($row['diagnosis']) ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="card">
            <h2 class="card-title">检验与结算</h2>
            <?php foreach ($reports as $row): ?>
            <div style="padding:10px 0;border-bottom:1px dashed var(--line);">
                <div style="font-size:12.8px;"><?= e($row['item']) ?> <span class="sub">· <?= e($row['issued_at']) ?></span></div>
                <div class="sub"><?= e($row['result_summary']) ?></div>
            </div>
            <?php endforeach; ?>
            <?php if (!$reports): ?>
            <div class="sub" style="padding:8px 0;">暂无检验报告。</div>
            <?php endif; ?>

            <div class="table-wrap" style="box-shadow:none;border:none;margin-top:12px;">
                <table class="data" style="min-width:0;">
                    <thead>
                        <tr><th>结算单号</th><th>险种</th><th style="text-align:right;">报销</th><th>状态</th></tr>
                    </thead>
                    <tbody>
                        <?php if (!$settles): ?>
                        <tr><td colspan="4"><div class="empty" style="padding:22px;"><strong>暂无结算记录</strong></div></td></tr>
                        <?php endif; ?>
                        <?php foreach ($settles as $row): ?>
                        <tr>
                            <td class="mono"><?= e($row['settle_no']) ?></td>
                            <td class="sub"><?= e($row['scheme']) ?></td>
                            <td class="num"><?= e(money($row['reimburse_amount'])) ?></td>
                            <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php
render_footer();
