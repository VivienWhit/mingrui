<?php
/**
 * 明瑞门诊管理系统 - 药房出入库
 *
 * 采购入库、领用出库与盘点调整均写一条库存流水并同步药品库存；
 * 收费开单产生的发药流水也在此页可查，药房与收费两处库存口径一致。
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$errors = [];
$today = business_day($pdo);
$operators = ['王芳', '周敏'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $drugNo = post_param('drug_no');
    $qty = (int)post_param('qty', '0');
    $reason = post_param('reason');
    $operator = post_param('operator');
    $note = post_param('note');

    if (!in_array($operator, $operators, true)) {
        $errors[] = '请选择经办人。';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $result = post_stock_move($pdo, $drugNo, $qty, $reason, $operator, $note === '' ? '窗口登记' : $note);
            if (!$result['ok']) {
                throw new RuntimeException($result['message']);
            }
            $pdo->commit();
            flash($result['message']);
            header('Location: /pharmacy_stock.php?drug_no=' . urlencode($drugNo));
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = '登记失败：' . $ex->getMessage();
        }
    }
}

$drugNo = query_param('drug_no');
$current = $drugNo !== '' ? drug_by_no($pdo, $drugNo) : null;

$stmt = $pdo->prepare('SELECT drug_no, name, spec, stock, expiry, category, supplier FROM drugs ORDER BY stock ASC, drug_no ASC');
$stmt->execute();
$drugs = $stmt->fetchAll();

$where = '';
$params = [];
if ($drugNo !== '') {
    $where = ' WHERE drug_no = :no';
    $params[':no'] = $drugNo;
}
$stmt = $pdo->prepare(
    'SELECT move_no, drug_no, drug_name, change_qty, balance, reason, operator, moved_at, note
     FROM stock_moves' . $where . ' ORDER BY moved_at DESC, id DESC LIMIT 60'
);
$stmt->execute($params);
$moves = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(change_qty), 0) FROM stock_moves WHERE move_no LIKE 'CK%' AND substr(moved_at, 1, 10) = :d AND reason = '门诊发药'"
);
$stmt->execute([':d' => $today]);
$todayOut = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(change_qty), 0) FROM stock_moves WHERE move_no LIKE 'RK%' AND substr(moved_at, 1, 10) = :d");
$stmt->execute([':d' => $today]);
$todayIn = (int)$stmt->fetchColumn();

$token = csrf_token();

render_header('药房出入库', 'pharmacy');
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
        <p class="stat-label">今日入库</p>
        <p class="stat-value"><?= e($todayIn) ?><span class="unit">件</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">今日发药</p>
        <p class="stat-value"><?= e($todayOut) ?><span class="unit">件</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">当前药品</p>
        <p class="stat-value"><?= e(count($drugs)) ?><span class="unit">种</span></p>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <h2 class="card-title">登记出入库 <small>一次只登记一个品种</small></h2>
        <form method="post" action="/pharmacy_stock.php" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">

            <div class="field">
                <label for="drug_no">药品</label>
                <select id="drug_no" name="drug_no" required>
                    <?php foreach ($drugs as $row): ?>
                    <option value="<?= e($row['drug_no']) ?>"<?= $current !== null && $current['drug_no'] === $row['drug_no'] ? ' selected' : '' ?>>
                        <?= e($row['drug_no']) ?> · <?= e($row['name']) ?> <?= e($row['spec']) ?> · 现存 <?= (int)$row['stock'] ?> 件
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid-3" style="gap:12px;">
                <div class="field">
                    <label for="reason">类型</label>
                    <select id="reason" name="reason">
                        <option value="采购入库">采购入库</option>
                        <option value="领用出库">领用出库</option>
                        <option value="盘盈">盘盈</option>
                        <option value="盘亏">盘亏</option>
                    </select>
                </div>
                <div class="field">
                    <label for="qty">数量</label>
                    <input type="number" id="qty" name="qty" min="1" max="5000" value="50" required>
                </div>
                <div class="field">
                    <label for="operator">经办人</label>
                    <select id="operator" name="operator">
                        <?php foreach ($operators as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="field">
                <label for="note">备注</label>
                <input type="text" id="note" name="note" placeholder="如 供应商送货验收 / 月度盘点 / 科室申领">
            </div>

            <button type="submit" class="btn">登记流水</button>
            <a class="btn btn-ghost" href="/pharmacy.php">进入库存列表</a>
        </form>

        <?php if ($current !== null): ?>
        <div class="notice-block" style="margin-top:16px;">
            当前查看：<?= e($current['drug_no']) ?> · <?= e($current['name']) ?> <?= e($current['spec']) ?>，
            现存 <?= (int)$current['stock'] ?> 件，效期 <?= e($current['expiry']) ?>，供应商 <?= e($current['supplier']) ?>。
        </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 class="card-title">库存流水 <small><?= $drugNo !== '' ? e($drugNo) : '最近 60 条' ?></small></h2>
        <div class="table-wrap" style="box-shadow:none;border:none;">
            <table class="data" style="min-width:0;">
                <thead>
                    <tr><th>流水号</th><th>药品</th><th style="text-align:right;">变动</th><th style="text-align:right;">结存</th><th>类型</th><th>时间</th></tr>
                </thead>
                <tbody>
                    <?php if (!$moves): ?>
                    <tr><td colspan="6"><div class="empty"><strong>暂无库存流水</strong>登记后在此显示</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($moves as $row): ?>
                    <tr>
                        <td class="mono"><?= e($row['move_no']) ?></td>
                        <td><?= e($row['drug_name']) ?></td>
                        <td class="num"><?= (int)$row['change_qty'] > 0 ? '+' : '' ?><?= e((int)$row['change_qty']) ?></td>
                        <td class="num"><?= e((int)$row['balance']) ?></td>
                        <td><span class="badge <?= e((int)$row['change_qty'] > 0 ? 'ok' : 'info') ?>"><?= e($row['reason']) ?></span></td>
                        <td class="sub"><?= e($row['moved_at']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($drugNo !== ''): ?>
        <p style="margin:12px 0 0;"><a class="btn btn-ghost btn-sm" href="/pharmacy_stock.php">查看全部流水</a></p>
        <?php endif; ?>
    </div>
</div>
<?php
render_footer();
