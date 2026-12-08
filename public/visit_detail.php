<?php
/**
 * 明瑞门诊管理系统 - 就诊详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id', '0');

$stmt = $pdo->prepare('SELECT * FROM visits WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$visit = $stmt->fetch();

if (!$visit) {
    render_header('就诊详情', 'visits');
    echo '<div class="card"><div class="empty"><strong>未找到该就诊记录</strong>记录可能已归档，请返回列表重新查询。</div>';
    echo '<p style="margin-top:16px;"><a class="btn btn-ghost" href="/visits.php">返回就诊列表</a></p></div>';
    render_footer();
    exit;
}

// 就诊过程补记（医生填写）
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $diagnosis = post_param('diagnosis');
    $complaint = post_param('chief_complaint');
    $status = post_param('status');

    $allowedStatus = ['待就诊', '已完成', '已退号'];
    if (!in_array($status, $allowedStatus, true)) {
        $status = (string)$visit['status'];
    }

    if ($diagnosis === '' || $complaint === '') {
        flash('诊断与主诉不能为空。', 'danger');
    } else {
        $update = $pdo->prepare(
            'UPDATE visits SET diagnosis = :d, chief_complaint = :c, status = :s WHERE id = :id'
        );
        $update->execute([
            ':d' => $diagnosis,
            ':c' => $complaint,
            ':s' => $status,
            ':id' => $id,
        ]);
        flash('就诊记录已更新。');
        header('Location: /visit_detail.php?id=' . $id);
        exit;
    }
}

$stmt = $pdo->prepare('SELECT charge_no, item, amount, pay_method, charged_at, cashier FROM charges WHERE visit_no = :v ORDER BY charged_at');
$stmt->execute([':v' => $visit['visit_no']]);
$charges = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, medical_no, name, gender, age, phone, insurance_type, allergy, created_at FROM patients WHERE medical_no = :m LIMIT 1');
$stmt->execute([':m' => $visit['medical_no']]);
$patient = $stmt->fetch();

$stmt = $pdo->prepare("SELECT report_no, item, result_summary, issued_at FROM lab_reports WHERE medical_no = :m ORDER BY issued_at DESC LIMIT 3");
$stmt->execute([':m' => $visit['medical_no']]);
$reports = $stmt->fetchAll();

$chargeTotal = 0.0;
foreach ($charges as $row) {
    $chargeTotal += (float)$row['amount'];
}

$token = csrf_token();

render_header('就诊详情', 'visits');
?>
<div class="detail-head">
    <div>
        <h2><?= e($visit['patient_name']) ?> · <?= e($visit['department']) ?></h2>
        <p>就诊号 <span class="mono"><?= e($visit['visit_no']) ?></span> · 病历号 <span class="mono"><?= e($visit['medical_no']) ?></span> · <?= e($visit['visit_time']) ?></p>
    </div>
    <div class="detail-actions">
        <span class="badge <?= e(status_class((string)$visit['status'])) ?>"><?= e($visit['status']) ?></span>
        <a class="btn btn-ghost btn-sm" href="/visits.php">返回列表</a>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <h2 class="card-title">就诊信息</h2>
        <dl class="kv">
            <dt>接诊医生</dt>
            <dd><?= e($visit['doctor']) ?></dd>
            <dt>科室</dt>
            <dd><?= e($visit['department']) ?></dd>
            <dt>就诊时间</dt>
            <dd><?= e(cn_date(day_of($visit['visit_time']))) ?> <?= e(substr((string)$visit['visit_time'], 11, 5)) ?></dd>
            <dt>患者性别 / 年龄</dt>
            <dd><?= $patient ? e($patient['gender']) . ' · ' . e($patient['age']) . ' 岁' : '—' ?></dd>
            <dt>联系电话</dt>
            <dd><?= $patient ? e($patient['phone']) : '—' ?></dd>
            <dt>医保类型</dt>
            <dd><?= $patient ? e($patient['insurance_type']) : '—' ?></dd>
            <dt>过敏史</dt>
            <dd><?= $patient ? e($patient['allergy']) : '—' ?></dd>
            <dt>主诉</dt>
            <dd><?= e($visit['chief_complaint']) ?></dd>
            <dt>初步诊断</dt>
            <dd><?= e($visit['diagnosis']) ?></dd>
        </dl>
    </div>

    <div class="card">
        <h2 class="card-title">本次收费明细 <small>合计 <?= e(money($chargeTotal)) ?> 元</small></h2>
        <div class="table-wrap" style="box-shadow:none;border:none;">
            <table class="data" style="min-width:0;">
                <thead>
                    <tr><th>收费单号</th><th>项目</th><th style="text-align:right;">金额</th><th>方式</th></tr>
                </thead>
                <tbody>
                    <?php if (!$charges): ?>
                    <tr><td colspan="4"><div class="empty"><strong>暂无收费记录</strong>本次就诊尚未产生费用</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($charges as $row): ?>
                    <tr>
                        <td class="mono"><?= e($row['charge_no']) ?></td>
                        <td><?= e($row['item']) ?></td>
                        <td class="num"><?= e(money($row['amount'])) ?></td>
                        <td><span class="badge <?= e(status_class((string)$row['pay_method'])) ?>"><?= e($row['pay_method']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h2 class="card-title" style="margin-top:22px;">关联检验报告</h2>
        <ul class="timeline">
            <?php if (!$reports): ?>
            <li><strong>暂无检验报告</strong><span>本次就诊未开具检验项目</span></li>
            <?php endif; ?>
            <?php foreach ($reports as $row): ?>
            <li>
                <strong><?= e($row['item']) ?></strong>
                <span><?= e($row['issued_at']) ?> · <?= e($row['report_no']) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<div class="card">
    <h2 class="card-title">补记就诊结果 <small>保存后计入当日业务统计</small></h2>
    <form method="post" action="/visit_detail.php?id=<?= (int)$id ?>">
        <input type="hidden" name="_csrf" value="<?= e($token) ?>">
        <div class="grid-3">
            <div class="field">
                <label for="status">就诊状态</label>
                <select id="status" name="status">
                    <?php foreach (['待就诊', '已完成', '已退号'] as $item): ?>
                    <option value="<?= e($item) ?>"<?= $visit['status'] === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="grid-column: span 2;">
                <label for="chief_complaint">主诉</label>
                <input type="text" id="chief_complaint" name="chief_complaint" value="<?= e($visit['chief_complaint']) ?>" required>
            </div>
        </div>
        <div class="field">
            <label for="diagnosis">诊断结论</label>
            <textarea id="diagnosis" name="diagnosis" required><?= e($visit['diagnosis']) ?></textarea>
        </div>
        <button type="submit" class="btn">保存就诊记录</button>
    </form>
</div>
<?php
render_footer();
