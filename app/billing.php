<?php
/**
 * 明瑞门诊管理系统 - 收费开单、药房出入库与医保结算联动
 *
 * 业务页（收费开单、药房出入库）与初始数据共用同一套单据规则：
 * 收费单号按当日流水生成；开药品自动扣减库存并写一条发药流水；
 * 医保统筹收费累计后同步生成待审核结算单，避免结算金额与收费明细对不上。
 */

declare(strict_types=1);

/**
 * 读取一次就诊。
 */
function find_visit(PDO $pdo, string $visitNo): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM visits WHERE visit_no = :v LIMIT 1');
    $stmt->execute([':v' => $visitNo]);
    $row = $stmt->fetch();

    return $row === false ? null : $row;
}

/**
 * 按收费项目名称取单价：药品取药房零售价，诊疗项目取价目表。
 */
function billable_price(PDO $pdo, string $item): ?float
{
    $drug = drug_for_item($pdo, $item);
    if ($drug !== null) {
        return (float)$drug['retail_price'];
    }

    return charge_price($item);
}

/**
 * 开一张收费单；药品同时扣减库存。整段在调用方事务内执行。
 *
 * @return array{ok: bool, message: string, charge_no?: string, amount?: float}
 */
function post_charge(PDO $pdo, array $visit, string $item, int $qty, string $payMethod, string $cashier): array
{
    if ($qty < 1 || $qty > 50) {
        return ['ok' => false, 'message' => '数量需在 1 至 50 之间。'];
    }

    $price = billable_price($pdo, $item);
    if ($price === null) {
        return ['ok' => false, 'message' => '收费项目未在价目表中：' . $item];
    }

    if (!in_array($payMethod, pay_methods(), true)) {
        return ['ok' => false, 'message' => '支付方式无效。'];
    }

    $drug = drug_for_item($pdo, $item);
    if ($drug !== null && (int)$drug['stock'] < $qty) {
        return ['ok' => false, 'message' => '药房库存不足：' . $drug['name'] . ' 现存 ' . (int)$drug['stock'] . ' 件。'];
    }

    $now = date('Y-m-d H:i:s');
    $day = business_day($pdo);
    $amount = round($price * $qty, 2);
    $chargeNo = next_serial($pdo, 'charges', 'charge_no', 'SF', $day, 4);

    $insert = $pdo->prepare(
        'INSERT INTO charges (charge_no, visit_no, patient_name, item, amount, pay_method, charged_at, cashier, created_at)
         VALUES (:cn, :vn, :pn, :it, :am, :pm, :ca, :cs, :cr)'
    );
    $insert->execute([
        ':cn' => $chargeNo,
        ':vn' => $visit['visit_no'],
        ':pn' => $visit['patient_name'],
        ':it' => $item,
        ':am' => $amount,
        ':pm' => $payMethod,
        ':ca' => $now,
        ':cs' => $cashier,
        ':cr' => $now,
    ]);

    if ($drug !== null) {
        $balance = (int)$drug['stock'] - $qty;
        $update = $pdo->prepare('UPDATE drugs SET stock = :s, updated_at = :ua WHERE drug_no = :no');
        $update->execute([':s' => $balance, ':ua' => $now, ':no' => $drug['drug_no']]);

        $moveNo = next_serial($pdo, 'stock_moves', 'move_no', 'CK', $day, 4);
        $move = $pdo->prepare(
            'INSERT INTO stock_moves (move_no, drug_no, drug_name, change_qty, balance, reason, operator, moved_at, note, created_at)
             VALUES (:mn, :no, :nm, :cq, :bl, :rs, :op, :at, :nt, :ca)'
        );
        $move->execute([
            ':mn' => $moveNo,
            ':no' => $drug['drug_no'],
            ':nm' => $drug['name'],
            ':cq' => -$qty,
            ':bl' => $balance,
            ':rs' => '门诊发药',
            ':op' => $cashier,
            ':at' => $now,
            ':nt' => '凭收费单 ' . $chargeNo . ' 发药 ' . $qty . ' 件',
            ':ca' => $now,
        ]);
    }

    return ['ok' => true, 'message' => '已开单', 'charge_no' => $chargeNo, 'amount' => $amount];
}

/**
 * 药房出入库（采购入库 / 领用出库 / 盘点调整），写台账并同步库存。
 *
 * @return array{ok: bool, message: string, balance?: int}
 */
function post_stock_move(PDO $pdo, string $drugNo, int $qty, string $reason, string $operator, string $note): array
{
    $reasons = ['采购入库', '领用出库', '盘盈', '盘亏'];
    if (!in_array($reason, $reasons, true)) {
        return ['ok' => false, 'message' => '请选择有效的出入库类型。'];
    }
    if ($qty === 0) {
        return ['ok' => false, 'message' => '数量不能为 0。'];
    }
    if ($qty < 0) {
        return ['ok' => false, 'message' => '数量请填写正整数，出库方向由类型决定。'];
    }

    $drug = drug_by_no($pdo, $drugNo);
    if ($drug === null) {
        return ['ok' => false, 'message' => '未找到药品 ' . $drugNo . '。'];
    }

    $change = in_array($reason, ['领用出库', '盘亏'], true) ? -$qty : $qty;
    $balance = (int)$drug['stock'] + $change;
    if ($balance < 0) {
        return ['ok' => false, 'message' => '出库数量超过当前库存（现存 ' . (int)$drug['stock'] . ' 件）。'];
    }

    $now = date('Y-m-d H:i:s');
    $day = business_day($pdo);
    $prefix = match ($reason) {
        '采购入库' => 'RK',
        '领用出库' => 'CK',
        default => 'PD',
    };
    $moveNo = next_serial($pdo, 'stock_moves', 'move_no', $prefix, $day, 4);

    $update = $pdo->prepare('UPDATE drugs SET stock = :s, updated_at = :ua WHERE drug_no = :no');
    $update->execute([':s' => $balance, ':ua' => $now, ':no' => $drugNo]);

    $move = $pdo->prepare(
        'INSERT INTO stock_moves (move_no, drug_no, drug_name, change_qty, balance, reason, operator, moved_at, note, created_at)
         VALUES (:mn, :no, :nm, :cq, :bl, :rs, :op, :at, :nt, :ca)'
    );
    $move->execute([
        ':mn' => $moveNo,
        ':no' => $drugNo,
        ':nm' => $drug['name'],
        ':cq' => $change,
        ':bl' => $balance,
        ':rs' => $reason,
        ':op' => $operator,
        ':at' => $now,
        ':nt' => $note,
        ':ca' => $now,
    ]);

    return ['ok' => true, 'message' => $drug['name'] . ' 已登记' . $reason . ' ' . $qty . ' 件，结存 ' . $balance . ' 件。', 'balance' => $balance];
}

/**
 * 按收费明细同步医保结算单。
 *
 * 只对已完成就诊、且有医保统筹明细的复算：待审核单更新金额，已结算/已退回保持原样不动，
 * 没有医保明细时删除尚未审核的结算单，避免出现“没收费先结算”。
 */
function sync_settlement(PDO $pdo, string $visitNo): ?string
{
    $visit = find_visit($pdo, $visitNo);
    if ($visit === null) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT insurance_type, medical_no FROM patients WHERE medical_no = :m LIMIT 1');
    $stmt->execute([':m' => $visit['medical_no']]);
    $patient = $stmt->fetch();

    if ($patient === false || $visit['status'] !== '已完成' || $patient['insurance_type'] === '自费') {
        return null;
    }

    $sum = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM charges WHERE visit_no = :v AND pay_method = '医保统筹'");
    $sum->execute([':v' => $visitNo]);
    $total = round((float)$sum->fetchColumn(), 2);

    $existing = $pdo->prepare('SELECT id, settle_no, status FROM insurance WHERE visit_no = :v ORDER BY id DESC LIMIT 1');
    $existing->execute([':v' => $visitNo]);
    $settle = $existing->fetch();

    if ($total <= 0.0) {
        if ($settle !== false && $settle['status'] === '待审核') {
            $pdo->prepare('DELETE FROM insurance WHERE id = :id')->execute([':id' => (int)$settle['id']]);
        }

        return null;
    }

    $ratio = $patient['insurance_type'] === '职工医保' ? 0.70 : 0.60;
    $reimburse = round($total * $ratio, 2);
    $selfPay = round($total - $reimburse, 2);
    $scheme = $patient['insurance_type'] === '职工医保'
        ? '成都市城镇职工基本医疗保险'
        : '成都市城乡居民基本医疗保险';
    $now = date('Y-m-d H:i:s');

    if ($settle !== false && $settle['status'] === '待审核') {
        $update = $pdo->prepare(
            'UPDATE insurance SET total_amount = :t, reimburse_amount = :r, self_pay = :s, settle_time = :st WHERE id = :id'
        );
        $update->execute([
            ':t' => $total,
            ':r' => $reimburse,
            ':s' => $selfPay,
            ':st' => $now,
            ':id' => (int)$settle['id'],
        ]);

        return (string)$settle['settle_no'];
    }

    if ($settle !== false) {
        return (string)$settle['settle_no'];
    }

    $settleNo = next_serial($pdo, 'insurance', 'settle_no', 'YB', business_day($pdo), 3);
    $insert = $pdo->prepare(
        'INSERT INTO insurance (settle_no, visit_no, patient_name, medical_no, scheme, total_amount, reimburse_amount, self_pay, status, settle_time, created_at)
         VALUES (:sn, :vn, :pn, :mn, :sc, :t, :r, :s, :st, :ti, :ca)'
    );
    $insert->execute([
        ':sn' => $settleNo,
        ':vn' => $visitNo,
        ':pn' => $visit['patient_name'],
        ':mn' => $visit['medical_no'],
        ':sc' => $scheme,
        ':t' => $total,
        ':r' => $reimburse,
        ':s' => $selfPay,
        ':st' => '待审核',
        ':ti' => $now,
        ':ca' => $now,
    ]);

    return $settleNo;
}