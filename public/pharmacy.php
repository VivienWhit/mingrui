<?php
/**
 * 明瑞门诊管理系统 - 药房库存（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$category = query_param('category');
$stockState = query_param('stock_state');
$expiryBefore = query_param('expiry_before');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(drug_no LIKE :kw OR name LIKE :kw OR supplier LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($category !== '') {
    $where[] = 'category = :cat';
    $params[':cat'] = $category;
}
if ($stockState === 'low') {
    $where[] = 'stock < 100';
} elseif ($stockState === 'out') {
    $where[] = 'stock = 0';
} elseif ($stockState === 'normal') {
    $where[] = 'stock >= 100';
}
if ($expiryBefore !== '') {
    $where[] = 'expiry <= :exp';
    $params[':exp'] = $expiryBefore;
}

$sql = 'SELECT id, drug_no, name, spec, stock, expiry, cost_price, retail_price, category, supplier, updated_at FROM drugs';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY stock ASC, drug_no ASC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT DISTINCT category FROM drugs ORDER BY category');
$stmt->execute();
$categories = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stockTotal = 0;
$costTotal = 0.0;
foreach ($rows as $row) {
    $stockTotal += (int)$row['stock'];
    $costTotal += (int)$row['stock'] * (float)$row['cost_price'];
}

render_header('药房库存', 'pharmacy');
?>
<div class="detail-head" style="padding:18px 22px;">
    <div>
        <h2 style="font-size:17px;">药房库存</h2>
        <p>库存数量由入库、发药与盘点流水累计得出，收费开药即扣减</p>
    </div>
    <div class="detail-actions">
        <a class="btn btn-sm" href="/pharmacy_stock.php">出入库登记</a>
        <a class="btn btn-ghost btn-sm" href="/pharmacy_stock.php">查看库存流水</a>
    </div>
</div>

<div class="grid-3" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 药品品种</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">种</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">库存总量</p>
        <p class="stat-value"><?= e($stockTotal) ?><span class="unit">件</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">库存成本</p>
        <p class="stat-value"><?= e(money($costTotal)) ?><span class="unit">元</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/pharmacy.php">
    <div class="field">
        <label for="keyword">药品编码 / 名称 / 供应商</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 YP-1002 或 二甲双胍">
    </div>
    <div class="field">
        <label for="category">药品分类</label>
        <select id="category" name="category">
            <option value="">全部分类</option>
            <?php foreach ($categories as $item): ?>
            <option value="<?= e($item) ?>"<?= $category === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="stock_state">库存状态</label>
        <select id="stock_state" name="stock_state">
            <option value="">全部</option>
            <option value="low"<?= $stockState === 'low' ? ' selected' : '' ?>>低库存（&lt; 100）</option>
            <option value="out"<?= $stockState === 'out' ? ' selected' : '' ?>>已断货</option>
            <option value="normal"<?= $stockState === 'normal' ? ' selected' : '' ?>>库存充足</option>
        </select>
    </div>
    <div class="field">
        <label for="expiry_before">效期早于</label>
        <input type="date" id="expiry_before" name="expiry_before" value="<?= e($expiryBefore) ?>">
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/pharmacy.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>药品编码</th>
                <th>药品名称</th>
                <th>规格</th>
                <th>分类</th>
                <th style="text-align:right;">库存</th>
                <th>效期</th>
                <th style="text-align:right;">进价（元）</th>
                <th style="text-align:right;">零售价（元）</th>
                <th>供应商</th>
                <th>库存状态</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="10"><div class="empty"><strong>没有符合条件的药品</strong>请调整筛选条件后重试</div></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['drug_no']) ?></td>
                <td><?= e($row['name']) ?></td>
                <td class="sub"><?= e($row['spec']) ?></td>
                <td><?= e($row['category']) ?></td>
                <td class="num"><?= (int)$row['stock'] ?></td>
                <td class="sub"><?= e($row['expiry']) ?></td>
                <td class="num"><?= e(money($row['cost_price'])) ?></td>
                <td class="num"><?= e(money($row['retail_price'])) ?></td>
                <td class="sub"><?= e($row['supplier']) ?></td>
                <td>
                    <?php if ((int)$row['stock'] === 0): ?>
                    <span class="badge danger">已断货</span>
                    <?php elseif ((int)$row['stock'] < 100): ?>
                    <span class="badge warn">库存偏低</span>
                    <?php else: ?>
                    <span class="badge ok">正常</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="pager">
    <span>共 <?= count($rows) ?> 条记录，按库存从低到高排列</span>
    <div class="pages"><span class="is-current">1</span></div>
</div>
<?php
render_footer();
