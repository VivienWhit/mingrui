<?php
/**
 * 明瑞门诊管理系统 - 检验报告详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id', '0');

$stmt = $pdo->prepare('SELECT * FROM lab_reports WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$report = $stmt->fetch();

if (!$report) {
    render_header('检验报告', 'reports');
    echo '<div class="card"><div class="empty"><strong>未找到该检验报告</strong>请返回列表重新查询。</div>';
    echo '<p style="margin-top:16px;"><a class="btn btn-ghost" href="/reports.php">返回报告列表</a></p></div>';
    render_footer();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $summary = post_param('result_summary');
    $status = post_param('status');

    if ($summary === '') {
        flash('保存失败：结果摘要不能为空。', 'danger');
    } else {
        $update = $pdo->prepare('UPDATE lab_reports SET result_summary = :s, status = :st WHERE id = :id');
        $update->execute([
            ':s' => $summary,
            ':st' => $status === '审核中' ? '审核中' : '已出具',
            ':id' => $id,
        ]);
        flash('检验报告已更新。');
        header('Location: /report_detail.php?id=' . $id);
        exit;
    }
}

$stmt = $pdo->prepare('SELECT id, medical_no, name, gender, age, phone, allergy FROM patients WHERE medical_no = :m LIMIT 1');
$stmt->execute([':m' => $report['medical_no']]);
$patient = $stmt->fetch();

$stmt = $pdo->prepare('SELECT id, visit_no, department, doctor, visit_time, diagnosis FROM visits WHERE medical_no = :m ORDER BY visit_time DESC LIMIT 3');
$stmt->execute([':m' => $report['medical_no']]);
$visits = $stmt->fetchAll();

$token = csrf_token();

render_header('检验报告', 'reports');
?>
<div class="detail-head">
    <div>
        <h2><?= e($report['item']) ?></h2>
        <p>报告号 <span class="mono"><?= e($report['report_no']) ?></span> · <?= e($report['patient_name']) ?>（<?= e($report['medical_no']) ?>）· 出具于 <?= e($report['issued_at']) ?></p>
    </div>
    <div class="detail-actions">
        <span class="badge <?= e(status_class((string)$report['status'])) ?>"><?= e($report['status']) ?></span>
        <a class="btn btn-ghost btn-sm" href="/reports.php">返回列表</a>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <h2 class="card-title">报告内容</h2>
        <dl class="kv">
            <dt>检验项目</dt>
            <dd><?= e($report['item']) ?></dd>
            <dt>报告医生</dt>
            <dd><?= e($report['doctor']) ?></dd>
            <dt>出具时间</dt>
            <dd><?= e($report['issued_at']) ?></dd>
            <dt>患者性别 / 年龄</dt>
            <dd><?= $patient ? e($patient['gender']) . ' · ' . e($patient['age']) . ' 岁' : '—' ?></dd>
            <dt>过敏史</dt>
            <dd><?= $patient ? e($patient['allergy']) : '—' ?></dd>
            <dt>结果摘要</dt>
            <dd><?= e($report['result_summary']) ?></dd>
        </dl>

        <h2 class="card-title" style="margin-top:22px;">报告审签</h2>
        <form method="post" action="/report_detail.php?id=<?= (int)$id ?>">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <div class="field">
                <label for="result_summary">结果摘要</label>
                <textarea id="result_summary" name="result_summary" required><?= e($report['result_summary']) ?></textarea>
            </div>
            <div class="field">
                <label for="status">报告状态</label>
                <select id="status" name="status">
                    <option value="已出具"<?= $report['status'] === '已出具' ? ' selected' : '' ?>>已出具</option>
                    <option value="审核中"<?= $report['status'] === '审核中' ? ' selected' : '' ?>>审核中</option>
                </select>
            </div>
            <button type="submit" class="btn">保存审签结果</button>
        </form>
    </div>

    <div class="card">
        <h2 class="card-title">相关就诊</h2>
        <div class="table-wrap" style="box-shadow:none;border:none;">
            <table class="data" style="min-width:0;">
                <thead>
                    <tr><th>就诊号</th><th>科室</th><th>医生</th><th>就诊时间</th></tr>
                </thead>
                <tbody>
                    <?php if (!$visits): ?>
                    <tr><td colspan="4"><div class="empty"><strong>暂无关联就诊</strong></div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($visits as $row): ?>
                    <tr>
                        <td class="mono"><a href="/visit_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['visit_no']) ?></a></td>
                        <td><?= e($row['department']) ?></td>
                        <td><?= e($row['doctor']) ?></td>
                        <td class="sub"><?= e($row['visit_time']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h2 class="card-title" style="margin-top:22px;">诊断对照</h2>
        <ul class="timeline">
            <?php foreach ($visits as $row): ?>
            <li>
                <strong><?= e($row['diagnosis']) ?></strong>
                <span><?= e($row['visit_time']) ?> · <?= e($row['doctor']) ?></span>
            </li>
            <?php endforeach; ?>
            <?php if (!$visits): ?>
            <li><strong>暂无诊断记录</strong><span>—</span></li>
            <?php endif; ?>
        </ul>

        <div class="notice-block" style="margin-top:16px;">
            检验结果仅供门诊医生临床参考，危急值需按门诊危急值报告制度电话通知接诊医生并登记。
        </div>
    </div>
</div>
<?php
render_footer();
