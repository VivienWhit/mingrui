<?php
/**
 * 明瑞门诊管理系统 - 检验报告登记
 *
 * 检验科按就诊号登记报告：项目取自收费明细中的检验类项目，结果摘要与状态由报告医生填写。
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$errors = [];
$today = business_day($pdo);
$labDoctors = clinic_lab_doctors();

$visitNo = post_param('visit_no') !== '' ? post_param('visit_no') : query_param('visit_no');
$visit = $visitNo !== '' ? find_visit($pdo, $visitNo) : null;

/** 该次就诊已收但尚未出报告的检验项目。 */
$pendingItems = [];
if ($visit !== null) {
    $stmt = $pdo->prepare('SELECT item, charged_at FROM charges WHERE visit_no = :v ORDER BY charged_at, id');
    $stmt->execute([':v' => $visit['visit_no']]);

    $stmt2 = $pdo->prepare('SELECT item FROM lab_reports WHERE medical_no = :m AND substr(issued_at, 1, 10) = :d');
    $stmt2->execute([':m' => $visit['medical_no'], ':d' => day_of((string)$visit['visit_time'])]);
    $done = $stmt2->fetchAll(PDO::FETCH_COLUMN);

    foreach ($stmt->fetchAll() as $charge) {
        $labItem = lab_item_for_charge((string)$charge['item']);
        if ($labItem === null || in_array($labItem, $done, true)) {
            continue;
        }
        $pendingItems[$labItem] = $charge['charged_at'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $item = post_param('item');
    $summary = post_param('result_summary');
    $doctor = post_param('doctor');
    $status = post_param('status') === '审核中' ? '审核中' : '已出具';

    if ($visit === null) {
        $errors[] = '请先选择需要登记报告的就诊记录。';
    } elseif ($visit['status'] !== '已完成') {
        $errors[] = '该就诊当前为「' . $visit['status'] . '」，请先完成接诊与收费，再登记报告。';
    } else {
        if ($item === '') {
            $errors[] = '请选择检验项目。';
        } elseif (!isset($pendingItems[$item])) {
            $errors[] = '该检验项目在本次就诊中没有对应收费记录，请先在收费开单页开单。';
        }

        if (mb_strlen($summary, 'UTF-8') < 6) {
            $errors[] = '结果摘要至少 6 个字，需写明数值或影像描述。';
        }

        if (!in_array($doctor, $labDoctors, true)) {
            $errors[] = '请选择报告医生。';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $now = date('Y-m-d H:i:s');
                $reportNo = next_serial($pdo, 'lab_reports', 'report_no', 'JY', $today, 2);
                $insert = $pdo->prepare(
                    'INSERT INTO lab_reports (report_no, medical_no, patient_name, item, result_summary, doctor, issued_at, status, created_at)
                     VALUES (:rn, :mn, :pn, :it, :rs, :dr, :ia, :st, :ca)'
                );
                $insert->execute([
                    ':rn' => $reportNo,
                    ':mn' => $visit['medical_no'],
                    ':pn' => $visit['patient_name'],
                    ':it' => $item,
                    ':rs' => $summary,
                    ':dr' => $doctor,
                    ':ia' => $now,
                    ':st' => $status,
                    ':ca' => $now,
                ]);
                $reportId = (int)$pdo->lastInsertId();
                $pdo->commit();

                flash('检验报告 ' . $reportNo . ' 已登记（' . $status . '）。');
                header('Location: /report_detail.php?id=' . $reportId);
                exit;
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = '登记失败：' . $ex->getMessage();
            }
        }
    }
}

$stmt = $pdo->prepare(
    'SELECT id, visit_no, medical_no, patient_name, department, doctor, visit_time, status
     FROM visits ORDER BY visit_time DESC, id DESC LIMIT 40'
);
$stmt->execute();
$recentVisits = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM lab_reports WHERE substr(issued_at, 1, 10) = :d');
$stmt->execute([':d' => $today]);
$todayReports = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM lab_reports WHERE status = '审核中'");
$stmt->execute();
$pendingAudit = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT report_no, patient_name, item, issued_at, status FROM lab_reports ORDER BY issued_at DESC, id DESC LIMIT 8'
);
$stmt->execute();
$recentReports = $stmt->fetchAll();

$sampleItems = $visit !== null ? array_keys($pendingItems) : lab_item_names();
$token = csrf_token();

render_header('报告登记', 'reports');
?>
<?php if ($errors): ?>
<div class="alert alert-danger">
    <?php foreach ($errors as $msg): ?>
    <div><?= e($msg) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid-3" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">今日出具</p>
        <p class="stat-value"><?= e($todayReports) ?><span class="unit">份</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">审核中</p>
        <p class="stat-value"><?= e($pendingAudit) ?><span class="unit">份</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">待登记项目</p>
        <p class="stat-value"><?= e(count($pendingItems)) ?><span class="unit">项</span></p>
        <p class="stat-hint">按收费明细自动比对</p>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <h2 class="card-title">登记检验报告 <small>先收费，再出报告</small></h2>

        <form method="get" action="/report_new.php" class="toolbar" style="box-shadow:none;padding:0;border:none;background:transparent;margin-bottom:14px;">
            <div class="field" style="flex:1 1 100%;">
                <label for="pick">选择就诊记录</label>
                <select id="pick" name="visit_no" onchange="this.form.submit()">
                    <option value="">— 请选择就诊号 —</option>
                    <?php foreach ($recentVisits as $row): ?>
                    <option value="<?= e($row['visit_no']) ?>"<?= $visit !== null && $visit['visit_no'] === $row['visit_no'] ? ' selected' : '' ?>>
                        <?= e($row['visit_no']) ?> · <?= e($row['patient_name']) ?> · <?= e($row['department']) ?> · <?= e($row['visit_time']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if ($visit === null): ?>
        <div class="empty">
            <strong>尚未选择就诊记录</strong>
            报告与患者病历号绑定，请先选择本次就诊
        </div>
        <?php else: ?>
        <?php if (!$pendingItems): ?>
        <div class="empty">
            <strong>本次就诊没有待出报告的检验项目</strong>
            检验报告一律以收费明细为准，请先在「收费开单」开具检验项目，再回本页登记结果
        </div>
        <p><a class="btn btn-ghost btn-sm" href="/charge_new.php?visit_no=<?= e(urlencode((string)$visit['visit_no'])) ?>">去开检验项目</a></p>
        <?php else: ?>
        <form method="post" action="/report_new.php?visit_no=<?= e(urlencode((string)$visit['visit_no'])) ?>" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="visit_no" value="<?= e($visit['visit_no']) ?>">

            <div class="field">
                <label for="item">检验项目（本次就诊已收费、待出报告）</label>
                <select id="item" name="item" required>
                    <?php foreach (array_keys($pendingItems) as $name): ?>
                    <option value="<?= e($name) ?>"><?= e($name) ?> · 收费于 <?= e(substr((string)$pendingItems[$name], 11, 5)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="result_summary">结果摘要</label>
                <textarea id="result_summary" name="result_summary" placeholder="写明数值、参考范围或影像描述，如：白细胞 6.4×10⁹/L，各项均在参考范围内" required></textarea>
            </div>

            <div class="grid-3" style="gap:12px;">
                <div class="field">
                    <label for="doctor">报告医生</label>
                    <select id="doctor" name="doctor">
                        <?php foreach ($labDoctors as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field" style="grid-column: span 2;">
                    <label for="status">报告状态</label>
                    <select id="status" name="status">
                        <option value="已出具">已出具（结果可直接查看）</option>
                        <option value="审核中">审核中（待上级技师复核）</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="btn">登记并出具报告</button>
            <a class="btn btn-ghost" href="/reports.php">返回报告列表</a>
        </form>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 class="card-title">最近出具 <small>按出具时间倒序</small></h2>
        <ul class="timeline">
            <?php if (!$recentReports): ?>
            <li><strong>暂无检验报告</strong><span>登记后在此显示</span></li>
            <?php endif; ?>
            <?php foreach ($recentReports as $row): ?>
            <li>
                <strong><?= e($row['patient_name']) ?> · <?= e($row['item']) ?>
                    <span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></strong>
                <span><?= e($row['issued_at']) ?> · <?= e($row['report_no']) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>

        <div class="notice-block" style="margin-top:16px;">
            危急值须按门诊危急值报告制度电话通知接诊医生并登记；报告「审核中」时患者端不显示结果摘要。
        </div>
    </div>
</div>
<?php
render_footer();
