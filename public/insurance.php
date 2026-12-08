<?php
/**
 * 明瑞门诊管理系统 - 医保结算（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$scheme = query_param('scheme');
$status = query_param('status');
$dateFrom = query_param('date_from');
$dateTo = query_param('date_to');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(settle_no LIKE :kw OR medical_no LIKE :kw OR patient_name LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($scheme !== '') {
    $where[] = 'scheme = :scheme';
    $params[':scheme'] = $scheme;
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($dateFrom !== '') {
    $where[] = 'substr(settle_time, 1, 10) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'substr(settle_time, 1, 10) <= :dt';
    $params[':dt'] = $dateTo;
}

$sql = 'SELECT id, settle_no, patient_name, medical_no, scheme, total_amount, reimburse_amount, self_pay, status, settle_time FROM insurance';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY settle_time DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT DISTINCT scheme FROM insurance ORDER BY scheme');
$stmt->execute();
$schemes = $stmt->fetchAll(PDO::FETCH_COLUMN);

$total = 0.0;
$reimburse = 0.0;
$selfPay = 0.0;
foreach ($rows as $row) {
    $total += (float)$row['total_amount'];
    $reimburse += (float)$row['reimburse_amount'];
    $selfPay += (float)$row['self_pay'];
}
$ratio = $total > 0 ? $reimburse / $total * 100 : 0.0;

// 结算状态变更（收费窗口操作）
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $settleId = (int)post_param('settle_id', '0');
    $newStatus = post_param('new_status');

    $allowed = ['待审核', '已结算', '已退回'];
    if (!in_array($newStatus, $allowed, true) || $settleId <= 0) {
        flash('操作失败：参数不完整。', 'danger');
    } else {
        $check = $pdo->prepare('SELECT settle_no FROM insurance WHERE id = :id LIMIT 1');
        $check->execute([':id' => $settleId]);
        $settleNo = $check->fetchColumn();

        if ($settleNo === false) {
            flash('操作失败：未找到该结算单。', 'danger');
        } else {
            $update = $pdo->prepare('UPDATE insurance SET status = :st WHERE id = :id');
            $update->execute([':st' => $newStatus, ':id' => $settleId]);
            flash('结算单 ' . $settleNo . ' 已标记为' . $newStatus . '。');
            header('Location: /insurance.php');
            exit;
        }
    }
}

$token = csrf_token();

render_header('医保结算', 'insurance');
?>
<div class="stat-grid" style="grid-template-columns:repeat(4,minmax(0,1fr));">
    <div class="stat">
        <p class="stat-label">结算笔数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">笔</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">医疗费用合计</p>
        <p class="stat-value"><?= e(money($total)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">医保报销</p>
        <p class="stat-value"><?= e(money($reimburse)) ?><span class="unit">元</span></p>
        <p class="stat-hint">报销比例 <?= e(number_format($ratio, 1)) ?>%</p>
    </div>
    <div class="stat">
        <p class="stat-label">个人自付</p>
        <p class="stat-value"><?= e(money($selfPay)) ?><span class="unit">元</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/insurance.php">
    <div class="field">
        <label for="keyword">结算单号 / 病历号 / 患者</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 YB20260912">
    </div>
    <div class="field">
        <label for="scheme">参保险种</label>
        <select id="scheme" name="scheme">
            <option value="">全部险种</option>
            <?php foreach ($schemes as $item): ?>
            <option value="<?= e($item) ?>"<?= $scheme === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">结算状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach (['待审核', '已结算', '已退回'] as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="date_from">结算起始</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
    </div>
    <div class="field">
        <label for="date_to">结算截止</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/insurance.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>结算单号</th>
                <th>患者</th>
                <th>病历号</th>
                <th>参保险种</th>
                <th style="text-align:right;">费用总额</th>
                <th style="text-align:right;">报销金额</th>
                <th style="text-align:right;">自付金额</th>
                <th>状态</th>
                <th>结算时间</th>
                <th style="text-align:center;">处理</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="10"><div class="empty"><strong>没有符合条件的结算记录</strong>请调整筛选条件后重试</div></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['settle_no']) ?></td>
                <td><?= e($row['patient_name']) ?></td>
                <td class="mono sub"><?= e($row['medical_no']) ?></td>
                <td class="sub"><?= e($row['scheme']) ?></td>
                <td class="num"><?= e(money($row['total_amount'])) ?></td>
                <td class="num"><?= e(money($row['reimburse_amount'])) ?></td>
                <td class="num"><?= e(money($row['self_pay'])) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td class="sub"><?= e($row['settle_time']) ?></td>
                <td style="text-align:center;">
                    <?php if ($row['status'] === '待审核'): ?>
                    <form method="post" action="/insurance.php" style="display:inline;">
                        <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                        <input type="hidden" name="settle_id" value="<?= (int)$row['id'] ?>">
                        <input type="hidden" name="new_status" value="已结算">
                        <button type="submit" class="btn btn-sm">确认结算</button>
                    </form>
                    <?php else: ?>
                    <span class="sub">已归档</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="pager">
    <span>共 <?= count($rows) ?> 条记录，最多显示 200 条</span>
    <div class="pages"><span class="is-current">1</span></div>
</div>
<?php
render_footer();
