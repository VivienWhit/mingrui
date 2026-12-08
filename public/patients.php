<?php
/**
 * 明瑞门诊管理系统 - 患者档案（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$gender = query_param('gender');
$insuranceType = query_param('insurance_type');
$dateFrom = query_param('date_from');
$dateTo = query_param('date_to');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(medical_no LIKE :kw OR name LIKE :kw OR phone LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($gender !== '') {
    $where[] = 'gender = :gender';
    $params[':gender'] = $gender;
}
if ($insuranceType !== '') {
    $where[] = 'insurance_type = :ins';
    $params[':ins'] = $insuranceType;
}
if ($dateFrom !== '') {
    $where[] = 'created_at >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'created_at <= :dt';
    $params[':dt'] = $dateTo;
}

$sql = 'SELECT id, medical_no, name, gender, age, phone, insurance_type, allergy, created_at FROM patients';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT DISTINCT insurance_type FROM patients ORDER BY insurance_type');
$stmt->execute();
$schemes = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 新增患者建档
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $name = post_param('name');
    $newGender = post_param('gender');
    $age = (int)post_param('age', '0');
    $phone = post_param('phone');
    $scheme = post_param('insurance_type');
    $address = post_param('address');
    $allergy = post_param('allergy');

    if ($name === '' || $phone === '' || !in_array($newGender, ['男', '女'], true) || $scheme === '') {
        flash('建档失败：姓名、性别、联系电话与医保类型均为必填项。', 'danger');
    } elseif ($age < 0 || $age > 120) {
        flash('建档失败：年龄需在 0 至 120 岁之间。', 'danger');
    } elseif (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
        flash('建档失败：请填写 11 位手机号码。', 'danger');
    } else {
        $maxStmt = $pdo->prepare("SELECT MAX(CAST(substr(medical_no, 3) AS INTEGER)) FROM patients WHERE medical_no LIKE 'BL%'");
        $maxStmt->execute();
        $nextSeq = (int)$maxStmt->fetchColumn() + 1;
        $medicalNo = 'BL' . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);

        $insert = $pdo->prepare(
            'INSERT INTO patients (medical_no, name, gender, age, phone, insurance_type, address, allergy, created_at)
             VALUES (:mn, :n, :g, :a, :p, :ins, :addr, :al, :ca)'
        );
        $insert->execute([
            ':mn' => $medicalNo,
            ':n' => $name,
            ':g' => $newGender,
            ':a' => $age,
            ':p' => $phone,
            ':ins' => $scheme,
            ':addr' => $address,
            ':al' => $allergy === '' ? '无' : $allergy,
            ':ca' => date('Y-m-d'),
        ]);

        flash('患者档案已建立，病历号 ' . $medicalNo . '。');
        header('Location: /patients.php');
        exit;
    }
}

$token = csrf_token();

$stmt = $pdo->prepare('SELECT insurance_type, COUNT(*) AS total FROM patients GROUP BY insurance_type');
$stmt->execute();
$insuranceTotals = ['职工医保' => 0, '居民医保' => 0];
foreach ($stmt->fetchAll() as $row) {
    $insuranceTotals[(string)$row['insurance_type']] = (int)$row['total'];
}

render_header('患者档案', 'patients');
?>
<div class="grid-3" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 建档人数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">人</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">职工医保</p>
        <p class="stat-value"><?= (int)($insuranceTotals['职工医保'] ?? 0) ?><span class="unit">人</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">居民医保</p>
        <p class="stat-value"><?= (int)($insuranceTotals['居民医保'] ?? 0) ?><span class="unit">人</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/patients.php">
    <div class="field">
        <label for="keyword">病历号 / 姓名 / 电话</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 BL0003 或 王淑芬">
    </div>
    <div class="field">
        <label for="gender">性别</label>
        <select id="gender" name="gender">
            <option value="">全部</option>
            <?php foreach (['男', '女'] as $item): ?>
            <option value="<?= e($item) ?>"<?= $gender === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="insurance_type">医保类型</label>
        <select id="insurance_type" name="insurance_type">
            <option value="">全部类型</option>
            <?php foreach ($schemes as $item): ?>
            <option value="<?= e($item) ?>"<?= $insuranceType === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="date_from">建档起始</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
    </div>
    <div class="field">
        <label for="date_to">建档截止</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/patients.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>病历号</th>
                <th>姓名</th>
                <th>性别</th>
                <th style="text-align:right;">年龄</th>
                <th>联系电话</th>
                <th>医保类型</th>
                <th>过敏史</th>
                <th>建档日期</th>
                <th style="text-align:center;">操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="9"><div class="empty"><strong>没有符合条件的患者档案</strong>请调整筛选条件后重试</div></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><a href="/patient_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['medical_no']) ?></a></td>
                <td><?= e($row['name']) ?></td>
                <td><span class="badge <?= e(gender_class((string)$row['gender'])) ?>"><?= e($row['gender']) ?></span></td>
                <td class="num" style="text-align:right;"><?= (int)$row['age'] ?></td>
                <td class="mono sub"><?= e($row['phone']) ?></td>
                <td><?= e($row['insurance_type']) ?></td>
                <td class="sub"><?= e($row['allergy']) ?></td>
                <td class="sub"><?= e($row['created_at']) ?></td>
                <td style="text-align:center;"><a href="/patient_detail.php?id=<?= (int)$row['id'] ?>">档案</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:20px;">
    <h2 class="card-title">新建患者档案 <small>窗口建档，病历号按当日流水自动生成</small></h2>
    <form method="post" action="/patients.php">
        <input type="hidden" name="_csrf" value="<?= e($token) ?>">
        <div class="grid-3">
            <div class="field">
                <label for="name">姓名</label>
                <input type="text" id="name" name="name" required>
            </div>
            <div class="field">
                <label for="new_gender">性别</label>
                <select id="new_gender" name="gender">
                    <option value="男">男</option>
                    <option value="女">女</option>
                </select>
            </div>
            <div class="field">
                <label for="age">年龄</label>
                <input type="number" id="age" name="age" min="0" max="120" value="35" required>
            </div>
            <div class="field">
                <label for="phone">联系电话</label>
                <input type="tel" id="phone" name="phone" placeholder="11 位手机号码" required>
            </div>
            <div class="field">
                <label for="new_insurance">医保类型</label>
                <select id="new_insurance" name="insurance_type">
                    <option value="居民医保">居民医保</option>
                    <option value="职工医保">职工医保</option>
                    <option value="自费">自费</option>
                </select>
            </div>
            <div class="field">
                <label for="allergy">过敏史</label>
                <input type="text" id="allergy" name="allergy" placeholder="无则留空">
            </div>
        </div>
        <div class="field">
            <label for="address">联系地址</label>
            <input type="text" id="address" name="address" placeholder="如 成都市青羊区清江中路 12 号">
        </div>
        <button type="submit" class="btn">保存建档</button>
    </form>
</div>
<?php
render_footer();
