<?php
/**
 * 明瑞门诊管理系统 - 挂号登记
 *
 * 窗口挂号：选既有患者或现场建档，生成就诊号并分配接诊医生，状态为待就诊。
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$errors = [];
$today = business_day($pdo);
$departments = clinic_departments();
$doctorMap = clinic_doctors();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $medicalNo = post_param('medical_no');
    $doctorPick = post_param('doctor');
    $complaint = post_param('chief_complaint');

    // 下拉框按“科室|医生”提交，一次选择同时确定接诊科室与医生
    $selection = explode('|', $doctorPick, 2);
    $department = $selection[0] ?? '';
    $doctor = $selection[1] ?? '';

    $newName = post_param('new_name');
    $newGender = post_param('new_gender');
    $newAge = (int)post_param('new_age', '0');
    $newPhone = post_param('new_phone');
    $newInsurance = post_param('new_insurance');

    if (!in_array($department, $departments, true)) {
        $errors[] = '请选择接诊科室与医生。';
    } elseif (!in_array($doctor, $doctorMap[$department] ?? [], true)) {
        $errors[] = '接诊医生与科室不匹配。';
    }

    $patient = null;

    if ($medicalNo !== '') {
        $stmt = $pdo->prepare('SELECT medical_no, name, gender, age, insurance_type FROM patients WHERE medical_no = :m LIMIT 1');
        $stmt->execute([':m' => $medicalNo]);
        $patient = $stmt->fetch();
        if (!$patient) {
            $errors[] = '未找到病历号 ' . $medicalNo . ' 的患者档案。';
        }
    } elseif ($newName !== '') {
        if (!in_array($newGender, ['男', '女'], true)) {
            $errors[] = '新患者需填写性别。';
        } elseif ($newAge < 0 || $newAge > 120) {
            $errors[] = '患者年龄需在 0 至 120 岁之间。';
        } elseif (!preg_match('/^1[3-9]\d{9}$/', $newPhone)) {
            $errors[] = '新患者需填写 11 位手机号码。';
        } elseif (!in_array($newInsurance, ['居民医保', '职工医保', '自费'], true)) {
            $errors[] = '请选择医保类型。';
        }
    } else {
        $errors[] = '请选择既有患者，或填写新患者姓名、性别、年龄与电话。';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            if ($patient === null) {
                $medicalNo = next_medical_no($pdo);
                $insert = $pdo->prepare(
                    'INSERT INTO patients (medical_no, name, gender, age, phone, insurance_type, address, allergy, created_at)
                     VALUES (:mn, :n, :g, :a, :p, :ins, :addr, :al, :ca)'
                );
                $insert->execute([
                    ':mn' => $medicalNo,
                    ':n' => $newName,
                    ':g' => $newGender,
                    ':a' => $newAge,
                    ':p' => $newPhone,
                    ':ins' => $newInsurance,
                    ':addr' => '',
                    ':al' => '无',
                    ':ca' => $today,
                ]);
                $patient = [
                    'medical_no' => $medicalNo,
                    'name' => $newName,
                    'gender' => $newGender,
                    'age' => $newAge,
                    'insurance_type' => $newInsurance,
                ];
            }

            $now = date('Y-m-d H:i:s');
            $visitNo = next_serial($pdo, 'visits', 'visit_no', 'GH', $today, 3);
            $insert = $pdo->prepare(
                'INSERT INTO visits (visit_no, medical_no, patient_name, department, doctor, visit_time, status, chief_complaint, diagnosis, created_at)
                 VALUES (:vn, :mn, :pn, :dp, :dr, :vt, :st, :cc, :dg, :ca)'
            );
            $insert->execute([
                ':vn' => $visitNo,
                ':mn' => $patient['medical_no'],
                ':pn' => $patient['name'],
                ':dp' => $department,
                ':dr' => $doctor,
                ':vt' => $now,
                ':st' => '待就诊',
                ':cc' => $complaint === '' ? '患者自述不适，待接诊医生补充' : $complaint,
                ':dg' => '',
                ':ca' => $now,
            ]);

            $visitId = (int)$pdo->lastInsertId();
            $pdo->commit();

            flash('已为 ' . $patient['name'] . ' 挂号，就诊号 ' . $visitNo . '，请到 ' . $department . ' 候诊。');
            header('Location: /visit_detail.php?id=' . $visitId);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = '挂号失败：' . $ex->getMessage();
        }
    }
}

$stmt = $pdo->prepare('SELECT medical_no, name, gender, age, phone, insurance_type FROM patients ORDER BY created_at DESC, id DESC LIMIT 300');
$stmt->execute();
$recentPatients = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, visit_no, patient_name, medical_no, department, doctor, visit_time, status FROM visits WHERE substr(visit_time, 1, 10) = :d ORDER BY visit_time DESC, id DESC LIMIT 12');
$stmt->execute([':d' => $today]);
$todayVisits = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM visits WHERE substr(visit_time, 1, 10) = :d');
$stmt->execute([':d' => $today]);
$todayCount = (int)$stmt->fetchColumn();

$token = csrf_token();

render_header('挂号登记', 'visits');
?>
<?php if ($errors): ?>
<div class="alert alert-danger">
    <?php foreach ($errors as $msg): ?>
    <div><?= e($msg) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <h2 class="card-title">窗口挂号 <small>挂号后生成就诊号，进入接诊队列</small></h2>
        <form method="post" action="/register.php" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">

            <div class="field">
                <label for="medical_no">既有患者（病历号 / 姓名 / 电话）</label>
                <select id="medical_no" name="medical_no">
                    <option value="">— 新患者，见下方建档信息 —</option>
                    <?php foreach ($recentPatients as $row): ?>
                    <option value="<?= e($row['medical_no']) ?>"><?= e($row['medical_no']) ?> · <?= e($row['name']) ?> · <?= e($row['gender']) ?> <?= (int)$row['age'] ?> 岁 · <?= e($row['phone']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid-3" style="gap:12px;">
                <div class="field">
                    <label for="new_name">新患者姓名</label>
                    <input type="text" id="new_name" name="new_name" placeholder="留空则按既有患者挂号">
                </div>
                <div class="field">
                    <label for="new_gender">性别</label>
                    <select id="new_gender" name="new_gender">
                        <option value="女">女</option>
                        <option value="男">男</option>
                    </select>
                </div>
                <div class="field">
                    <label for="new_age">年龄</label>
                    <input type="number" id="new_age" name="new_age" min="0" max="120" value="35">
                </div>
            </div>
            <div class="grid-3" style="gap:12px;">
                <div class="field" style="grid-column: span 2;">
                    <label for="new_phone">联系电话</label>
                    <input type="tel" id="new_phone" name="new_phone" placeholder="新患者必填，11 位手机号">
                </div>
                <div class="field">
                    <label for="new_insurance">医保类型</label>
                    <select id="new_insurance" name="new_insurance">
                        <option value="居民医保">居民医保</option>
                        <option value="职工医保">职工医保</option>
                        <option value="自费">自费</option>
                    </select>
                </div>
            </div>

            <div class="field">
                <label for="doctor">接诊科室与医生</label>
                <select id="doctor" name="doctor" required>
                    <?php foreach ($doctorMap as $dept => $doctors): ?>
                    <optgroup label="<?= e($dept) ?>">
                        <?php foreach ($doctors as $dr): ?>
                        <option value="<?= e($dept . '|' . $dr) ?>"><?= e($dept) ?> · <?= e($dr) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="chief_complaint">主诉</label>
                <input type="text" id="chief_complaint" name="chief_complaint" placeholder="如 咽痛发热两天">
            </div>

            <button type="submit" class="btn">挂号并生成就诊号</button>
            <a class="btn btn-ghost" href="/visits.php">返回就诊列表</a>
        </form>
        <div class="notice-block" style="margin-top:16px;">
            挂号时间取当前服务器时间，就诊号按当日流水生成；接诊医生在诊室完成诊断后于就诊详情页回写结果，收费窗口再按项目开单。
        </div>
    </div>

    <div class="card">
        <h2 class="card-title">今日挂号 <small>共 <?= e($todayCount) ?> 人次</small></h2>
        <div class="table-wrap" style="box-shadow:none;border:none;">
            <table class="data" style="min-width:0;">
                <thead>
                    <tr><th>就诊号</th><th>患者</th><th>科室</th><th>医生</th><th>状态</th></tr>
                </thead>
                <tbody>
                    <?php if (!$todayVisits): ?>
                    <tr><td colspan="5"><div class="empty"><strong>今日暂无挂号</strong>使用左侧表单登记第一位患者</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($todayVisits as $row): ?>
                    <tr>
                        <td class="mono"><a href="/visit_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['visit_no']) ?></a></td>
                        <td><?= e($row['patient_name']) ?></td>
                        <td><?= e($row['department']) ?></td>
                        <td><?= e($row['doctor']) ?></td>
                        <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
render_footer();
