<?php
/**
 * 明瑞门诊管理系统 - 就诊管理（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$department = query_param('department');
$doctor = query_param('doctor');
$status = query_param('status');
$dateFrom = query_param('date_from');
$dateTo = query_param('date_to');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(visit_no LIKE :kw OR patient_name LIKE :kw OR medical_no LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($department !== '') {
    $where[] = 'department = :dept';
    $params[':dept'] = $department;
}
if ($doctor !== '') {
    $where[] = 'doctor = :doctor';
    $params[':doctor'] = $doctor;
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($dateFrom !== '') {
    $where[] = 'substr(visit_time, 1, 10) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'substr(visit_time, 1, 10) <= :dt';
    $params[':dt'] = $dateTo;
}

$sql = 'SELECT id, visit_no, medical_no, patient_name, department, doctor, visit_time, status, diagnosis FROM visits';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY visit_time DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT DISTINCT department FROM visits ORDER BY department');
$stmt->execute();
$departments = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = $pdo->prepare('SELECT DISTINCT doctor FROM visits ORDER BY doctor');
$stmt->execute();
$doctors = $stmt->fetchAll(PDO::FETCH_COLUMN);
$statusOptions = ['待就诊', '已完成', '已退号'];

$statusCount = ['待就诊' => 0, '已完成' => 0, '已退号' => 0];
foreach ($rows as $row) {
    $key = (string)$row['status'];
    if (isset($statusCount[$key])) {
        $statusCount[$key]++;
    }
}

render_header('就诊管理', 'visits');
?>
<div class="detail-head" style="padding:18px 22px;">
    <div>
        <h2 style="font-size:17px;">接诊与挂号</h2>
        <p>窗口挂号生成就诊号，医生完成诊断后在详情页回写结果，收费窗口再按项目开单</p>
    </div>
    <div class="detail-actions">
        <a class="btn btn-sm" href="/register.php">挂号登记</a>
        <a class="btn btn-ghost btn-sm" href="/charge_new.php">收费开单</a>
    </div>
</div>

<div class="grid-3" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 就诊人次</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">人次</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">待就诊</p>
        <p class="stat-value"><?= (int)$statusCount['待就诊'] ?><span class="unit">人次</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">已完成</p>
        <p class="stat-value"><?= (int)$statusCount['已完成'] ?><span class="unit">人次</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/visits.php">
    <div class="field">
        <label for="keyword">就诊号 / 姓名 / 病历号</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 GH20260912 或 张慧兰">
    </div>
    <div class="field">
        <label for="department">科室</label>
        <select id="department" name="department">
            <option value="">全部科室</option>
            <?php foreach ($departments as $item): ?>
            <option value="<?= e($item) ?>"<?= $department === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="doctor">接诊医生</label>
        <select id="doctor" name="doctor">
            <option value="">全部医生</option>
            <?php foreach ($doctors as $item): ?>
            <option value="<?= e($item) ?>"<?= $doctor === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">就诊状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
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
    <a class="btn btn-ghost" href="/visits.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>就诊号</th>
                <th>患者</th>
                <th>病历号</th>
                <th>科室</th>
                <th>接诊医生</th>
                <th>就诊时间</th>
                <th>初步诊断</th>
                <th>状态</th>
                <th style="text-align:center;">操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="9">
                    <div class="empty">
                        <strong>没有符合条件的就诊记录</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><a href="/visit_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['visit_no']) ?></a></td>
                <td><?= e($row['patient_name']) ?></td>
                <td class="mono sub"><?= e($row['medical_no']) ?></td>
                <td><?= e($row['department']) ?></td>
                <td><?= e($row['doctor']) ?></td>
                <td class="sub"><?= e($row['visit_time']) ?></td>
                <td class="sub"><?= e($row['diagnosis']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td style="text-align:center;"><a href="/visit_detail.php?id=<?= (int)$row['id'] ?>">查看</a></td>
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
