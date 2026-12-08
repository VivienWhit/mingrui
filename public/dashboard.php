<?php
/**
 * 明瑞门诊管理系统 - 工作台
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$today = business_day($pdo);

$stmt = $pdo->prepare('SELECT COUNT(*) FROM visits WHERE substr(visit_time, 1, 10) = ?');
$stmt->execute([$today]);
$todayVisits = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM visits WHERE substr(visit_time, 1, 10) = ? AND status = ?');
$stmt->execute([$today, '待就诊']);
$waiting = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM charges WHERE substr(charged_at, 1, 10) = ?');
$stmt->execute([$today]);
$todayIncome = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM insurance WHERE status = '待审核'");
$stmt->execute();
$pendingClaims = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM drugs WHERE stock < 100');
$stmt->execute();
$lowStock = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM drugs WHERE expiry <= date(?, '+180 day')");
$stmt->execute([$today]);
$nearExpiry = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT id, visit_no, patient_name, medical_no, department, doctor, visit_time, status FROM visits ORDER BY visit_time DESC LIMIT 8');
$stmt->execute();
$recentVisits = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT report_no, patient_name, item, issued_at, status FROM lab_reports ORDER BY issued_at DESC LIMIT 6');
$stmt->execute();
$recentReports = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT drug_no, name, spec, stock, expiry FROM drugs WHERE stock < 100 OR expiry <= date(?, '+180 day') ORDER BY stock ASC LIMIT 7");
$stmt->execute([$today]);
$stockAlerts = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT department, COUNT(*) AS total FROM visits GROUP BY department ORDER BY total DESC');
$stmt->execute();
$deptStats = $stmt->fetchAll();
$deptMax = 0;
foreach ($deptStats as $row) {
    $deptMax = max($deptMax, (int)$row['total']);
}

$profile = clinic_profile($pdo);

render_header('工作台', 'dashboard');
?>
<div class="detail-head" style="padding:18px 22px;">
    <div>
        <h2 style="font-size:17px;">今日门诊</h2>
        <p><?= e(cn_date($today)) ?> · 下列统计按当前门诊日（08:00–20:00）实时汇总</p>
    </div>
    <div class="detail-actions">
        <a class="btn btn-sm" href="/register.php">挂号登记</a>
        <a class="btn btn-ghost btn-sm" href="/charge_new.php">收费开单</a>
        <a class="btn btn-ghost btn-sm" href="/report_new.php">报告登记</a>
    </div>
</div>

<div class="notice-block" style="margin-bottom:20px;">
    <strong><?= e($profile['clinic_name']) ?></strong> · <?= e($profile['address']) ?> · 门诊时间 <?= e($profile['business_hours']) ?>
    <br>今日数据每开一次单即更新；历史日数据可在就诊、收费与报告列表按日期区间回查。
</div>

<section class="stat-grid">
    <div class="stat">
        <p class="stat-label">今日就诊</p>
        <p class="stat-value"><?= e($todayVisits) ?><span class="unit">人次</span></p>
        <p class="stat-hint">其中待就诊 <?= e($waiting) ?> 人次</p>
    </div>
    <div class="stat">
        <p class="stat-label">今日收费</p>
        <p class="stat-value"><?= e(money($todayIncome)) ?><span class="unit">元</span></p>
        <p class="stat-hint">含诊查、检查、治疗与药品</p>
    </div>
    <div class="stat">
        <p class="stat-label">待审核医保</p>
        <p class="stat-value"><?= e($pendingClaims) ?><span class="unit">笔</span></p>
        <p class="stat-hint">需在当日完成上传与核对</p>
    </div>
    <div class="stat">
        <p class="stat-label">库存与效期提醒</p>
        <p class="stat-value"><?= e($lowStock) ?><span class="unit">种低库存</span></p>
        <p class="stat-hint">近 180 天到期 <?= e($nearExpiry) ?> 种</p>
    </div>
</section>

<div class="split" style="margin-bottom:20px;">
    <div class="card">
        <h2 class="card-title">最近就诊记录 <small>按就诊时间倒序</small></h2>
        <div class="table-wrap" style="box-shadow:none;border:none;">
            <table class="data">
                <thead>
                    <tr>
                        <th>就诊号</th>
                        <th>患者</th>
                        <th>科室</th>
                        <th>医生</th>
                        <th>就诊时间</th>
                        <th>状态</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentVisits as $row): ?>
                    <tr>
                        <td class="mono"><a href="/visit_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['visit_no']) ?></a></td>
                        <td><?= e($row['patient_name']) ?><span class="sub"> · <?= e($row['medical_no']) ?></span></td>
                        <td><?= e($row['department']) ?></td>
                        <td><?= e($row['doctor']) ?></td>
                        <td class="sub"><?= e($row['visit_time']) ?></td>
                        <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p style="margin:14px 0 0;"><a href="/visits.php">进入就诊管理 →</a></p>
    </div>

    <div class="card">
        <h2 class="card-title">科室接诊分布 <small>累计</small></h2>
        <?php foreach ($deptStats as $row): ?>
        <?php $pct = $deptMax > 0 ? (int)round((int)$row['total'] / $deptMax * 100) : 0; ?>
        <div style="margin-bottom:14px;">
            <div style="display:flex;justify-content:space-between;font-size:12.6px;color:#5a6c64;margin-bottom:5px;">
                <span><?= e($row['department']) ?></span>
                <span><?= e($row['total']) ?> 人次</span>
            </div>
            <div style="height:8px;border-radius:999px;background:#e7f2ec;overflow:hidden;">
                <div style="height:100%;width:<?= $pct ?>%;background:linear-gradient(90deg,#1c8767,#106b52);border-radius:999px;"></div>
            </div>
        </div>
        <?php endforeach; ?>

        <h2 class="card-title" style="margin-top:22px;">最近检验报告</h2>
        <ul class="timeline">
            <?php foreach ($recentReports as $row): ?>
            <li>
                <strong><?= e($row['patient_name']) ?> · <?= e($row['item']) ?></strong>
                <span><?= e($row['issued_at']) ?> · <?= e($row['report_no']) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<div class="card">
    <h2 class="card-title">药品关注清单 <small>低库存或近效期，建议本周补货</small></h2>
    <div class="table-wrap" style="box-shadow:none;border:none;">
        <table class="data">
            <thead>
                <tr>
                    <th>药品编码</th>
                    <th>名称</th>
                    <th>规格</th>
                    <th style="text-align:right;">库存</th>
                    <th>效期</th>
                    <th>提示</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$stockAlerts): ?>
                <tr><td colspan="6"><div class="empty"><strong>暂无关注药品</strong>当前库存与效期均在正常范围</div></td></tr>
                <?php endif; ?>
                <?php foreach ($stockAlerts as $row): ?>
                <tr>
                    <td class="mono"><?= e($row['drug_no']) ?></td>
                    <td><?= e($row['name']) ?></td>
                    <td class="sub"><?= e($row['spec']) ?></td>
                    <td class="num"><?= e($row['stock']) ?></td>
                    <td class="sub"><?= e($row['expiry']) ?></td>
                    <td>
                        <?php if ((int)$row['stock'] < 100): ?>
                        <span class="badge warn">库存偏低</span>
                        <?php else: ?>
                        <span class="badge danger">近效期</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p style="margin:14px 0 0;"><a href="/pharmacy.php">进入药房库存 →</a></p>
</div>
<?php
render_footer();
