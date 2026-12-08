<?php
/**
 * 明瑞门诊管理系统 - 收费管理（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$payMethod = query_param('pay_method');
$cashier = query_param('cashier');
$dateFrom = query_param('date_from');
$dateTo = query_param('date_to');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(charge_no LIKE :kw OR visit_no LIKE :kw OR patient_name LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($payMethod !== '') {
    $where[] = 'pay_method = :pm';
    $params[':pm'] = $payMethod;
}
if ($cashier !== '') {
    $where[] = 'cashier = :cashier';
    $params[':cashier'] = $cashier;
}
if ($dateFrom !== '') {
    $where[] = 'substr(charged_at, 1, 10) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'substr(charged_at, 1, 10) <= :dt';
    $params[':dt'] = $dateTo;
}

$sql = 'SELECT id, charge_no, visit_no, patient_name, item, amount, pay_method, charged_at, cashier FROM charges';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY charged_at DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT DISTINCT pay_method FROM charges ORDER BY pay_method');
$stmt->execute();
$methods = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = $pdo->prepare('SELECT DISTINCT cashier FROM charges ORDER BY cashier');
$stmt->execute();
$cashiers = $stmt->fetchAll(PDO::FETCH_COLUMN);

$sum = 0.0;
$methodTotals = [];
foreach ($rows as $row) {
    $sum += (float)$row['amount'];
    $method = (string)$row['pay_method'];
    if (!isset($methodTotals[$method])) {
        $methodTotals[$method] = 0.0;
    }
    $methodTotals[$method] += (float)$row['amount'];
}

render_header('收费管理', 'charges');
?>
<div class="detail-head" style="padding:18px 22px;">
    <div>
        <h2 style="font-size:17px;">收费窗口</h2>
        <p>按就诊号开单，诊查、检查、治疗与药品共用一张价目表；药品开单同步扣减药房库存</p>
    </div>
    <div class="detail-actions">
        <a class="btn btn-sm" href="/charge_new.php">新开收费单</a>
        <a class="btn btn-ghost btn-sm" href="/insurance.php">医保结算</a>
    </div>
</div>

<div class="grid-3" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 收费笔数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">笔</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">收费合计</p>
        <p class="stat-value"><?= e(money($sum)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">医保统筹</p>
        <p class="stat-value"><?= e(money($methodTotals['医保统筹'] ?? 0)) ?><span class="unit">元</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/charges.php">
    <div class="field">
        <label for="keyword">收费单号 / 就诊号 / 患者</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 SF20260912">
    </div>
    <div class="field">
        <label for="pay_method">支付方式</label>
        <select id="pay_method" name="pay_method">
            <option value="">全部方式</option>
            <?php foreach ($methods as $item): ?>
            <option value="<?= e($item) ?>"<?= $payMethod === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="cashier">收费员</label>
        <select id="cashier" name="cashier">
            <option value="">全部收费员</option>
            <?php foreach ($cashiers as $item): ?>
            <option value="<?= e($item) ?>"<?= $cashier === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="date_from">起始日期</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
    </div>
    <div class="field">
        <label for="date_to">截止日期</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/charges.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>收费单号</th>
                <th>就诊号</th>
                <th>患者</th>
                <th>收费项目</th>
                <th style="text-align:right;">金额（元）</th>
                <th>支付方式</th>
                <th>收费时间</th>
                <th>收费员</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="8"><div class="empty"><strong>没有符合条件的收费记录</strong>请调整筛选条件后重试</div></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['charge_no']) ?></td>
                <td class="mono sub"><?= e($row['visit_no']) ?></td>
                <td><?= e($row['patient_name']) ?></td>
                <td><?= e($row['item']) ?></td>
                <td class="num"><?= e(money($row['amount'])) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['pay_method'])) ?>"><?= e($row['pay_method']) ?></span></td>
                <td class="sub"><?= e($row['charged_at']) ?></td>
                <td><?= e($row['cashier']) ?></td>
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
