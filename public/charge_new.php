<?php
/**
 * 明瑞门诊管理系统 - 收费开单
 *
 * 收费窗口按就诊号开单：诊查、检查、治疗与药品共用一张价目表；
 * 药品开单即时扣减药房库存并写发药流水，医保统筹明细自动汇入结算单。
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$errors = [];
$today = business_day($pdo);
$cashiers = clinic_cashiers();
$payOptions = pay_methods();

$visitNo = post_param('visit_no') !== '' ? post_param('visit_no') : query_param('visit_no');
$visit = $visitNo !== '' ? find_visit($pdo, $visitNo) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if ($visit === null) {
        $errors[] = '请先选择需要开单的就诊记录。';
    } elseif ($visit['status'] !== '已完成') {
        $errors[] = '该就诊当前为「' . $visit['status'] . '」，完成接诊后才能开收费单。';
    } else {
        $qty = (int)post_param('qty', '1');
        $payMethod = post_param('pay_method');
        $cashier = post_param('cashier');
        $itemCode = post_param('item');

        if (!in_array($cashier, $cashiers, true)) {
            $errors[] = '请选择收费员。';
        }

        $items = post_param('items');
        $list = $items !== '' ? preg_split('/\R/u', $items) : [];
        $queued = [];
        foreach ($list as $line) {
            $line = trim((string)$line);
            if ($line !== '') {
                $queued[] = $line;
            }
        }

        if ($itemCode !== '') {
            $queued[] = $itemCode;
        }

        if (!$queued) {
            $errors[] = '请选择收费项目，或填写需要开单的项目。';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $charged = [];
                foreach ($queued as $item) {
                    $result = post_charge($pdo, $visit, $item, $qty, $payMethod, $cashier);
                    if (!$result['ok']) {
                        throw new RuntimeException($result['message']);
                    }
                    $charged[] = $result['charge_no'] . ' · ' . $item . ' ¥' . money($result['amount']);
                }

                sync_settlement($pdo, $visit['visit_no']);
                $pdo->commit();

                flash('已为 ' . $visit['patient_name'] . ' 开具 ' . count($charged) . ' 笔收费：' . implode('；', $charged));
                if (post_param('auto_settle') === '1') {
                    header('Location: /insurance.php?keyword=' . urlencode((string)$visit['visit_no']));
                } else {
                    header('Location: /visit_detail.php?id=' . (int)$visit['id']);
                }
                exit;
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = '开单失败：' . $ex->getMessage();
            }
        }
    }
}

$stmt = $pdo->prepare(
    "SELECT id, visit_no, patient_name, medical_no, department, doctor, visit_time, status
     FROM visits WHERE status = '已完成' ORDER BY visit_time DESC, id DESC LIMIT 40"
);
$stmt->execute();
$openVisits = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT id, visit_no, medical_no, patient_name, department, doctor, visit_time, status, chief_complaint, diagnosis
     FROM visits WHERE substr(visit_time, 1, 10) = :d ORDER BY visit_time DESC, id DESC LIMIT 30'
);
$stmt->execute([':d' => $today]);
$todayVisits = $stmt->fetchAll();

$visitCharges = [];
$visitTotal = 0.0;
if ($visit !== null) {
    $stmt = $pdo->prepare('SELECT charge_no, item, amount, pay_method, charged_at, cashier FROM charges WHERE visit_no = :v ORDER BY charged_at, id');
    $stmt->execute([':v' => $visit['visit_no']]);
    $visitCharges = $stmt->fetchAll();
    foreach ($visitCharges as $row) {
        $visitTotal += (float)$row['amount'];
    }
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM charges WHERE substr(charged_at, 1, 10) = :d');
$stmt->execute([':d' => $today]);
$todayCount = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM charges WHERE substr(charged_at, 1, 10) = :d');
$stmt->execute([':d' => $today]);
$todayIncome = (float)$stmt->fetchColumn();

$serviceItems = $visit !== null ? dept_service_items((string)$visit['department']) : [];

$token = csrf_token();

render_header('收费开单', 'charges');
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
        <p class="stat-label">今日开单</p>
        <p class="stat-value"><?= e($todayCount) ?><span class="unit">笔</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">今日收费</p>
        <p class="stat-value"><?= e(money($todayIncome)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">当前就诊已开</p>
        <p class="stat-value"><?= e(count($visitCharges)) ?><span class="unit">笔</span></p>
        <p class="stat-hint">合计 <?= e(money($visitTotal)) ?> 元</p>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <h2 class="card-title">开收费单 <small>按当日就诊号开单，药品即时扣库存</small></h2>

        <form method="get" action="/charge_new.php" class="toolbar" style="box-shadow:none;padding:0;border:none;background:transparent;margin-bottom:14px;">
            <div class="field" style="flex:1 1 100%;">
                <label for="pick">选择已完成接诊的就诊记录</label>
                <select id="pick" name="visit_no" onchange="this.form.submit()">
                    <option value="">— 请选择就诊号 —</option>
                    <?php if ($visit !== null && !in_array($visit['visit_no'], array_column($openVisits, 'visit_no'), true)): ?>
                    <option value="<?= e($visit['visit_no']) ?>" selected><?= e($visit['visit_no']) ?> · <?= e($visit['patient_name']) ?> · <?= e($visit['status']) ?></option>
                    <?php endif; ?>
                    <?php foreach ($openVisits as $row): ?>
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
            先在就诊管理完成接诊，或从上方列表选择一条已完成就诊
        </div>
        <?php else: ?>
        <div class="detail-head" style="margin-bottom:16px;padding:16px 18px;">
            <div>
                <h2 style="font-size:16px;"><?= e($visit['patient_name']) ?> · <?= e($visit['department']) ?></h2>
                <p>就诊号 <span class="mono"><?= e($visit['visit_no']) ?></span> · <?= e($visit['doctor']) ?> · <?= e($visit['visit_time']) ?> ·
                    <span class="badge <?= e(status_class((string)$visit['status'])) ?>"><?= e($visit['status']) ?></span></p>
            </div>
        </div>

        <?php if ($visit['status'] !== '已完成'): ?>
        <div class="alert alert-danger">该就诊仍为「<?= e($visit['status']) ?>」，请先在就诊详情页完成接诊并回写诊断，再开收费单。</div>
        <?php else: ?>
        <form method="post" action="/charge_new.php?visit_no=<?= e(urlencode((string)$visit['visit_no'])) ?>" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="visit_no" value="<?= e($visit['visit_no']) ?>">

            <div class="field">
                <label for="item">本科室诊疗项目</label>
                <select id="item" name="item">
                    <option value="">— 不选，按下方清单开单 —</option>
                    <?php foreach ($serviceItems as $name => $price): ?>
                    <option value="<?= e($name) ?>"><?= e($name) ?> · ¥<?= e(money($price)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="items">其他项目（一行一项，可填药品全名）</label>
                <textarea id="items" name="items" placeholder="如：<?= e(array_key_first($serviceItems)) ?>"></textarea>
            </div>

            <div class="grid-3" style="gap:12px;">
                <div class="field">
                    <label for="qty">数量</label>
                    <input type="number" id="qty" name="qty" min="1" max="50" value="1" required>
                </div>
                <div class="field">
                    <label for="pay_method">支付方式</label>
                    <select id="pay_method" name="pay_method">
                        <?php foreach ($payOptions as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="cashier">收费员</label>
                    <select id="cashier" name="cashier">
                        <?php foreach ($cashiers as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <label style="display:flex;align-items:center;gap:8px;font-size:12.8px;color:var(--ink-soft);margin-bottom:14px;">
                <input type="checkbox" name="auto_settle" value="1" style="width:auto;">
                开单后跳到医保结算列表核对待审核单据
            </label>

            <button type="submit" class="btn">确认开单</button>
            <a class="btn btn-ghost" href="/visit_detail.php?id=<?= (int)$visit['id'] ?>">查看就诊详情</a>
        </form>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2 class="card-title">本次就诊收费明细 <small><?= $visit !== null ? e($visit['visit_no']) : '未选择' ?></small></h2>
        <div class="table-wrap" style="box-shadow:none;border:none;">
            <table class="data" style="min-width:0;">
                <thead>
                    <tr><th>收费单号</th><th>项目</th><th style="text-align:right;">金额</th><th>方式</th></tr>
                </thead>
                <tbody>
                    <?php if (!$visitCharges): ?>
                    <tr><td colspan="4"><div class="empty"><strong>暂无收费明细</strong>选择左侧项目后开单</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($visitCharges as $row): ?>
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
        <?php if ($visitCharges): ?>
        <p style="margin:14px 0 0;font-size:12.8px;color:var(--ink-soft);">合计 <?= e(money($visitTotal)) ?> 元，已按支付方式计入当日收费。</p>
        <?php endif; ?>

        <h2 class="card-title" style="margin-top:22px;">今日就诊队列 <small><?= e(cn_date($today)) ?></small></h2>
        <ul class="timeline">
            <?php if (!$todayVisits): ?>
            <li><strong>今日暂无就诊</strong><span>可先在挂号登记生成就诊号</span></li>
            <?php endif; ?>
            <?php foreach ($todayVisits as $row): ?>
            <li>
                <strong><a href="/charge_new.php?visit_no=<?= e(urlencode((string)$row['visit_no'])) ?>"><?= e($row['patient_name']) ?> · <?= e($row['department']) ?></a>
                    <span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></strong>
                <span><?= e($row['visit_no']) ?> · <?= e(substr((string)$row['visit_time'], 11, 5)) ?> · <?= e($row['doctor']) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php
render_footer();
