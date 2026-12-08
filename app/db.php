<?php
/**
 * 明瑞门诊管理系统 - 数据库连接与初始化
 *
 * 首次访问时自动创建 SQLite 数据库、业务表与初始业务数据。
 * 初始数据按门诊真实运营节奏生成：跨一年的完整跨度、按星期与季节波动的日门诊量、
 * 收费晚于接诊、医保结算晚于收费，并带药房出入库台账，避免各模块互相矛盾。
 */

declare(strict_types=1);

require_once __DIR__ . '/roster.php';

/** 初始数据结构版本；版本变化时自动重建初始业务数据。 */
const MR_SEED_VERSION = 'mrmed-2026-12-r4';

/**
 * 获取全局 PDO 连接（单例）。
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $needInit = !is_file(DB_PATH) || filesize(DB_PATH) === 0;

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA synchronous = NORMAL');

    if (!$needInit) {
        try {
            $check = $pdo->prepare('SELECT COUNT(*) FROM users');
            $check->execute();
            $check->fetchColumn();

            $meta = $pdo->prepare("SELECT v FROM app_meta WHERE k = 'seed_version' LIMIT 1");
            $meta->execute();
            if ((string)$meta->fetchColumn() !== MR_SEED_VERSION) {
                $needInit = true;
            }
        } catch (PDOException $ex) {
            $needInit = true;
        }
    }

    if ($needInit) {
        db_drop_schema($pdo);
        db_create_schema($pdo);
        db_seed_data($pdo);
    }

    return $pdo;
}

/**
 * 重建前清空旧表。
 */
function db_drop_schema(PDO $pdo): void
{
    foreach (['app_meta', 'stock_moves', 'settings', 'insurance', 'lab_reports', 'drugs', 'charges', 'visits', 'patients', 'users'] as $table) {
        $pdo->exec('DROP TABLE IF EXISTS ' . $table);
    }
}

/**
 * 建表。
 */
function db_create_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_meta (
            k TEXT PRIMARY KEY,
            v TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password TEXT NOT NULL,
            display_name TEXT NOT NULL,
            role TEXT NOT NULL,
            dept TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS patients (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            medical_no TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            gender TEXT NOT NULL,
            age INTEGER NOT NULL DEFAULT 0,
            phone TEXT NOT NULL,
            insurance_type TEXT NOT NULL,
            address TEXT NOT NULL DEFAULT '',
            allergy TEXT NOT NULL DEFAULT '无',
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS visits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            visit_no TEXT NOT NULL UNIQUE,
            medical_no TEXT NOT NULL,
            patient_name TEXT NOT NULL,
            department TEXT NOT NULL,
            doctor TEXT NOT NULL,
            visit_time TEXT NOT NULL,
            status TEXT NOT NULL,
            chief_complaint TEXT NOT NULL DEFAULT '',
            diagnosis TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS charges (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            charge_no TEXT NOT NULL UNIQUE,
            visit_no TEXT NOT NULL,
            patient_name TEXT NOT NULL,
            item TEXT NOT NULL,
            amount REAL NOT NULL DEFAULT 0,
            pay_method TEXT NOT NULL,
            charged_at TEXT NOT NULL,
            cashier TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS drugs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            drug_no TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            spec TEXT NOT NULL,
            stock INTEGER NOT NULL DEFAULT 0,
            expiry TEXT NOT NULL,
            cost_price REAL NOT NULL DEFAULT 0,
            retail_price REAL NOT NULL DEFAULT 0,
            category TEXT NOT NULL,
            supplier TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS stock_moves (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            move_no TEXT NOT NULL UNIQUE,
            drug_no TEXT NOT NULL,
            drug_name TEXT NOT NULL,
            change_qty INTEGER NOT NULL,
            balance INTEGER NOT NULL,
            reason TEXT NOT NULL,
            operator TEXT NOT NULL,
            moved_at TEXT NOT NULL,
            note TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS lab_reports (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            report_no TEXT NOT NULL UNIQUE,
            medical_no TEXT NOT NULL,
            patient_name TEXT NOT NULL,
            item TEXT NOT NULL,
            result_summary TEXT NOT NULL,
            doctor TEXT NOT NULL,
            issued_at TEXT NOT NULL,
            status TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS insurance (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            settle_no TEXT NOT NULL UNIQUE,
            visit_no TEXT NOT NULL DEFAULT '',
            patient_name TEXT NOT NULL,
            medical_no TEXT NOT NULL,
            scheme TEXT NOT NULL,
            total_amount REAL NOT NULL DEFAULT 0,
            reimburse_amount REAL NOT NULL DEFAULT 0,
            self_pay REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL,
            settle_time TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            clinic_name TEXT NOT NULL,
            address TEXT NOT NULL,
            phone TEXT NOT NULL,
            business_hours TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )"
    );

    foreach ([
        'CREATE INDEX IF NOT EXISTS idx_visits_time ON visits (visit_time)',
        'CREATE INDEX IF NOT EXISTS idx_visits_patient ON visits (medical_no)',
        'CREATE INDEX IF NOT EXISTS idx_charges_time ON charges (charged_at)',
        'CREATE INDEX IF NOT EXISTS idx_charges_visit ON charges (visit_no)',
        'CREATE INDEX IF NOT EXISTS idx_reports_time ON lab_reports (issued_at)',
        'CREATE INDEX IF NOT EXISTS idx_insurance_visit ON insurance (visit_no)',
        'CREATE INDEX IF NOT EXISTS idx_moves_time ON stock_moves (moved_at)',
        'CREATE INDEX IF NOT EXISTS idx_moves_drug ON stock_moves (drug_no)',
    ] as $sql) {
        $pdo->exec($sql);
    }
}

/**
 * 写入初始业务数据。
 */
function db_seed_data(PDO $pdo): void
{
    mt_srand(20260916);

    $pdo->beginTransaction();

    try {
        seed_users($pdo);
        $timeline = seed_timeline();
        seed_patients($pdo, $timeline['patients']);
        seed_clinic_records($pdo, $timeline);
        seed_stock_moves($pdo, $timeline['drug_events']);
        seed_settings($pdo);

        $pdo->prepare('INSERT INTO app_meta (k, v) VALUES (?, ?)')
            ->execute(['seed_version', MR_SEED_VERSION]);
        $pdo->prepare('INSERT INTO app_meta (k, v) VALUES (?, ?)')
            ->execute(['seeded_at', date('Y-m-d H:i:s')]);

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/**
 * 门诊账号。
 */
function seed_users(PDO $pdo): void
{
    $users = [
        ['admin@mingrui-med.cn', 'Mrmed@2026', '林书瑶', '系统管理员', '门诊办公室', '2025-10-28 09:00:00'],
        ['li.jianguo@mingrui-med.cn', 'Clinic@2026', '李建国', '内科医生', '内科', '2025-10-29 09:10:00'],
        ['wang.lijuan@mingrui-med.cn', 'Clinic@2026', '王丽娟', '妇科医生', '妇科', '2025-10-29 09:15:00'],
        ['he.xiaoqin@mingrui-med.cn', 'Clinic@2026', '何晓琴', '收费员', '收费处', '2025-10-30 08:40:00'],
        ['wang.fang@mingrui-med.cn', 'Clinic@2026', '王芳', '药房管理员', '药房', '2025-10-30 09:05:00'],
        ['feng.xiaodong@mingrui-med.cn', 'Clinic@2026', '冯晓东', '检验技师', '检验科', '2025-10-31 08:30:00'],
    ];

    $stmt = $pdo->prepare('INSERT INTO users (username, password, display_name, role, dept, created_at) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($users as $row) {
        $stmt->execute([
            $row[0],
            password_hash($row[1], PASSWORD_DEFAULT),
            $row[2],
            $row[3],
            $row[4],
            $row[5],
        ]);
    }
}

/**
 * 生成患者名册、就诊时间线与收费明细（纯内存计算，不落库）。
 *
 * 规则：
 * - 就诊时间落在 08:00–19:15 的门诊时段内，各时段按真实就诊高峰加权；
 * - 收费一律晚于就诊时间，检验报告晚于对应收费，医保结算晚于当日最后一笔医保收费；
 * - 待就诊与已退号的就诊不产生收费，避免“没看诊先结算”。
 *
 * @return array{patients: array, days: array, drug_events: array}
 */
function seed_timeline(): array
{
    $surnames = ['王', '李', '张', '刘', '陈', '杨', '赵', '黄', '周', '吴', '徐', '孙', '胡', '朱', '高', '林', '何', '郭', '马',
        '罗', '梁', '宋', '郑', '谢', '韩', '唐', '冯', '于', '董', '萧', '程', '曹', '袁', '邓', '许', '傅', '沈', '曾', '彭',
        '吕', '苏', '卢', '蒋', '蔡', '贾', '丁', '魏', '薛', '叶', '阎', '余', '潘', '杜', '戴', '夏', '钟', '汪', '田', '任'];
    $maleNames = ['建国', '长明', '志强', '国栋', '春生', '建华', '德全', '志军', '海涛', '文博', '晓峰', '永强', '立新', '伟民',
        '俊杰', '明辉', '庆华', '守义', '少华', '怀民', '振宇', '宏斌', '学军', '秋生', '培德', '锦程', '子敬', '嘉禾', '望舒', '之涣'];
    $femaleNames = ['淑芬', '慧兰', '晓梅', '玉华', '秀英', '桂芳', '丽娟', '丽萍', '雅琴', '雪梅', '晓燕', '慧敏', '静怡', '婉如',
        '书瑶', '文静', '春梅', '红梅', '亚楠', '海燕', '凤仪', '兰英', '巧云', '彩霞', '若彤', '沐阳', '语桐', '清妍', '和靖', '知微'];
    $districts = ['青羊区清江中路', '青羊区光华村街', '金牛区茶店子西街', '武侯区科华北路', '锦江区东大路', '成华区建设北路三段',
        '高新区天府三街', '温江区柳城大道', '双流区东升街道紫东阁街', '龙泉驿区龙泉中街', '新都区育英路', '郫都区犀浦街道银河路'];
    $allergies = ['青霉素过敏', '磺胺类过敏', '头孢类过敏', '海鲜过敏', '花粉过敏', '阿司匹林过敏'];

    $deptWeights = ['内科' => 33, '外科' => 18, '妇科' => 17, '口腔科' => 16, '中医科' => 16];
    $templates = visit_templates();
    $doctorMap = clinic_doctors();
    $cashiers = clinic_cashiers();
    $labDoctors = clinic_lab_doctors();
    $catalog = charge_catalog();
    $drugCatalog = $catalog['药品'];
    $drugItems = array_keys($drugCatalog);

    $insuranceTypes = ['居民医保' => 46, '职工医保' => 38, '自费' => 16];
    $offlinePayMethods = ['微信支付', '支付宝', '现金', '银行卡'];

    $today = date('Y-m-d');
    $now = time();
    $nowLimit = date('Y-m-d H:i:s', $now - 60);
    $dayCount = 400;

    $patients = [];
    $days = [];
    $drugEvents = [];

    /** 按权重取键。 */
    $pickWeighted = static function (array $weights) {
        $total = 0;
        foreach ($weights as $w) {
            $total += $w;
        }
        $hit = mt_rand(1, max(1, $total));
        foreach ($weights as $key => $w) {
            $hit -= $w;
            if ($hit <= 0) {
                return $key;
            }
        }

        return array_key_first($weights);
    };

    /** 当天门诊时刻：上午高峰、午间低谷、下午次高峰、傍晚收尾。 */
    $pickMinute = static function (): int {
        $roll = mt_rand(1, 100);
        if ($roll <= 45) {
            return mt_rand(8 * 60, 11 * 60 + 30);
        }
        if ($roll <= 53) {
            return mt_rand(11 * 60 + 30, 13 * 60 + 30);
        }
        if ($roll <= 88) {
            return mt_rand(13 * 60 + 30, 17 * 60 + 30);
        }

        return mt_rand(17 * 60 + 30, 19 * 60 + 15);
    };

    $fmt = static function (string $date, int $minute): string {
        return sprintf('%s %02d:%02d:00', $date, intdiv($minute, 60), $minute % 60);
    };

    /** 时间顺延并按门诊时段与当前时刻封顶。 */
    $shift = static function (string $datetime, int $min) use ($nowLimit, $today): string {
        $ts = strtotime($datetime) + $min * 60;
        $day = substr($datetime, 0, 10);
        $cap = strtotime($day . ' 19:50:00');
        if ($ts > $cap) {
            $ts = $cap;
        }
        if ($day === $today && $ts > strtotime($nowLimit)) {
            $ts = strtotime($nowLimit);
        }

        return date('Y-m-d H:i:s', $ts);
    };

    $seqVisit = [];
    $seqCharge = [];
    $seqReport = [];
    $seqSettle = [];

    for ($d = $dayCount - 1; $d >= 0; $d--) {
        $date = date('Y-m-d', strtotime('-' . $d . ' day'));
        $weekday = (int)date('N', strtotime($date));
        $month = (int)date('n', strtotime($date));
        $isToday = $date === $today;

        // 日门诊量：工作日高、周末低，冬春呼吸道季节偏高，全年缓慢增长
        $base = $weekday >= 6 ? 24 : 34;
        if (in_array($month, [11, 12, 1, 2], true)) {
            $base += 5;
        } elseif (in_array($month, [7, 8], true)) {
            $base -= 3;
        }
        $growth = 1 + (($dayCount - $d) / $dayCount) * 0.18;
        $planned = (int)round($base * $growth * (mt_rand(88, 112) / 100));

        $times = [];
        for ($i = 0; $i < $planned; $i++) {
            $times[] = $pickMinute();
        }
        sort($times);

        $dayVisits = [];
        $dayCharges = [];
        $dayReports = [];
        $daySettles = [];

        foreach ($times as $minute) {
            $visitTime = $fmt($date, $minute);
            $ts = strtotime($visitTime);

            if ($ts > $now) {
                continue;
            }

            // 三成新患者，其余在既有档案中复诊
            $useNew = !$patients || mt_rand(1, 100) <= 30;
            if ($useNew) {
                $gender = mt_rand(1, 100) <= 54 ? '女' : '男';
                $namePool = $gender === '女' ? $femaleNames : $maleNames;
                $patients[] = [
                    'name' => $surnames[mt_rand(0, count($surnames) - 1)] . $namePool[mt_rand(0, count($namePool) - 1)],
                    'gender' => $gender,
                    'age' => mt_rand(3, 88),
                    'phone' => '1' . ['3', '5', '7', '8', '9'][mt_rand(0, 4)] . str_pad((string)mt_rand(0, 999999999), 9, '0', STR_PAD_LEFT),
                    'insurance_type' => $pickWeighted($insuranceTypes),
                    'address' => '成都市' . $districts[mt_rand(0, count($districts) - 1)] . ' ' . mt_rand(1, 199) . ' 号'
                        . (mt_rand(1, 100) <= 60 ? ' ' . mt_rand(1, 30) . ' 栋' . mt_rand(1, 6) . ' 单元' . mt_rand(101, 2602) . ' 室' : ''),
                    'allergy' => mt_rand(1, 100) <= 88 ? '无' : $allergies[mt_rand(0, count($allergies) - 1)],
                    'first_day' => $date,
                ];
                $patientIndex = count($patients) - 1;
            } else {
                $patientIndex = mt_rand(0, count($patients) - 1);
            }

            $patient = $patients[$patientIndex];
            $dept = $pickWeighted($deptWeights);
            $doctors = $doctorMap[$dept];
            $doctor = $doctors[mt_rand(0, count($doctors) - 1)];
            $template = $templates[$dept][mt_rand(0, count($templates[$dept]) - 1)];

            // 状态：当天最近 45 分钟挂号的在候诊，其余为已完成；历史日少量退号
            if ($isToday) {
                $status = ($now - $ts) <= 45 * 60 ? '待就诊' : '已完成';
                if ($status === '已完成' && mt_rand(1, 1000) <= 8) {
                    $status = '已退号';
                }
            } else {
                $status = mt_rand(1, 1000) <= 955 ? '已完成' : '已退号';
            }

            $seqVisit[$date] = ($seqVisit[$date] ?? 0) + 1;
            $visitNo = 'GH' . str_replace('-', '', $date) . '-' . str_pad((string)$seqVisit[$date], 3, '0', STR_PAD_LEFT);

            $dayVisits[] = [
                'visit_no' => $visitNo,
                'patient_index' => $patientIndex,
                'patient_name' => $patient['name'],
                'department' => $dept,
                'doctor' => $doctor,
                'visit_time' => $visitTime,
                'status' => $status,
                'chief_complaint' => $template[0],
                'diagnosis' => $status === '待就诊' ? '' : $template[1],
            ];

            // 未接诊或已退号：不产生任何收费、报告与结算
            if ($status !== '已完成') {
                continue;
            }

            $serviceNames = array_keys(dept_service_items($dept));
            $extra = match ($dept) {
                '内科' => mt_rand(1, 3),
                '外科' => mt_rand(1, 2),
                '妇科' => mt_rand(1, 2),
                '口腔科' => mt_rand(2, 3),
                default => mt_rand(1, 3),
            };

            $plan = [[
                'item' => '门诊诊查费',
                'amount' => 12.00,
                'qty' => 1,
                'time' => $shift($visitTime, mt_rand(2, 6)),
            ]];

            $cursor = $plan[0]['time'];
            for ($k = 0; $k < $extra; $k++) {
                $isDrug = mt_rand(1, 100) <= 34;
                $itemName = $isDrug
                    ? $drugItems[mt_rand(0, count($drugItems) - 1)]
                    : $serviceNames[mt_rand(0, count($serviceNames) - 1)];
                $price = charge_price($itemName);
                if ($price === null) {
                    continue;
                }

                $qty = $isDrug && mt_rand(1, 100) <= 18 ? 2 : 1;
                $cursor = $shift($cursor, mt_rand(5, 22));
                $plan[] = [
                    'item' => $itemName,
                    'amount' => round($price * $qty, 2),
                    'qty' => $qty,
                    'time' => $cursor,
                ];
            }

            $labItems = [];
            $insuredTotal = 0.0;
            $lastChargeAt = '';

            foreach ($plan as $row) {
                $isDrugItem = isset($drugCatalog[$row['item']]);
                $payMethod = $patient['insurance_type'] === '自费'
                    ? $offlinePayMethods[mt_rand(0, count($offlinePayMethods) - 1)]
                    : (mt_rand(1, 100) <= 62 ? '医保统筹' : $offlinePayMethods[mt_rand(0, count($offlinePayMethods) - 1)]);

                $seqCharge[$date] = ($seqCharge[$date] ?? 0) + 1;
                $dayCharges[] = [
                    'charge_no' => 'SF' . str_replace('-', '', $date) . '-' . str_pad((string)$seqCharge[$date], 4, '0', STR_PAD_LEFT),
                    'visit_no' => $visitNo,
                    'patient_name' => $patient['name'],
                    'item' => $row['item'],
                    'amount' => $row['amount'],
                    'pay_method' => $payMethod,
                    'charged_at' => $row['time'],
                    'cashier' => $cashiers[mt_rand(0, count($cashiers) - 1)],
                ];

                if ($payMethod === '医保统筹') {
                    $insuredTotal += (float)$row['amount'];
                }
                $lastChargeAt = $row['time'];

                if ($isDrugItem) {
                    foreach (clinic_drugs() as $drug) {
                        if (drug_item_label($drug[1], $drug[2]) === $row['item']) {
                            $drugEvents[$drug[0]]['name'] = $drug[1];
                            $drugEvents[$drug[0]]['events'][] = ['at' => $row['time'], 'qty' => $qty];
                            break;
                        }
                    }
                }

                $labItem = lab_item_for_charge($row['item']);
                if ($labItem !== null) {
                    $labItems[] = ['item' => $labItem, 'time' => $row['time']];
                }
            }

            // 检验报告：收费后 25–95 分钟出具，同一项目当日只出一次
            $seenReport = [];
            foreach ($labItems as $lab) {
                if (isset($seenReport[$lab['item']])) {
                    continue;
                }
                $seenReport[$lab['item']] = true;

                $issuedAt = $shift($lab['time'], mt_rand(25, 95));
                $samples = lab_result_samples()[$lab['item']] ?? ['结果在参考范围内，建议结合临床判断'];
                $reportStatus = '已出具';
                if (strtotime($issuedAt) > $now - 86400 && mt_rand(1, 100) <= 35) {
                    $reportStatus = '审核中';
                }

                $seqReport[$date] = ($seqReport[$date] ?? 0) + 1;
                $dayReports[] = [
                    'report_no' => 'JY' . str_replace('-', '', $date) . '-' . str_pad((string)$seqReport[$date], 2, '0', STR_PAD_LEFT),
                    'patient_index' => $patientIndex,
                    'patient_name' => $patient['name'],
                    'item' => $lab['item'],
                    'result_summary' => $samples[mt_rand(0, count($samples) - 1)],
                    'doctor' => $labDoctors[mt_rand(0, count($labDoctors) - 1)],
                    'issued_at' => $issuedAt,
                    'status' => $reportStatus,
                ];
            }

            // 医保结算：晚于该次就诊最后一笔收费
            if ($patient['insurance_type'] !== '自费' && $insuredTotal > 0.0) {
                $ratio = $patient['insurance_type'] === '职工医保' ? 0.70 : 0.60;
                $reimburse = round($insuredTotal * $ratio, 2);
                $settleAt = $shift($lastChargeAt, mt_rand(4, 18));

                $settleStatus = '已结算';
                if ($isToday) {
                    $settleStatus = '待审核';
                } elseif (mt_rand(1, 1000) <= 12) {
                    $settleStatus = '已退回';
                } elseif ($date === date('Y-m-d', strtotime('-1 day')) && mt_rand(1, 100) <= 25) {
                    $settleStatus = '待审核';
                }

                $seqSettle[$date] = ($seqSettle[$date] ?? 0) + 1;
                $daySettles[] = [
                    'settle_no' => 'YB' . str_replace('-', '', $date) . '-' . str_pad((string)$seqSettle[$date], 3, '0', STR_PAD_LEFT),
                    'visit_no' => $visitNo,
                    'patient_index' => $patientIndex,
                    'patient_name' => $patient['name'],
                    'scheme' => $patient['insurance_type'] === '职工医保'
                        ? '成都市城镇职工基本医疗保险'
                        : '成都市城乡居民基本医疗保险',
                    'total_amount' => round($insuredTotal, 2),
                    'reimburse_amount' => $reimburse,
                    'self_pay' => round($insuredTotal - $reimburse, 2),
                    'status' => $settleStatus,
                    'settle_time' => $settleAt,
                ];
            }
        }

        $days[] = [
            'date' => $date,
            'visits' => $dayVisits,
            'charges' => $dayCharges,
            'reports' => $dayReports,
            'settles' => $daySettles,
        ];
    }

    return [
        'patients' => $patients,
        'days' => $days,
        'drug_events' => $drugEvents,
    ];
}

/**
 * 写入患者名册。
 *
 * 建档日期取该患者首次就诊当天，少数提前 1–3 天窗口建档。
 */
function seed_patients(PDO $pdo, array $patients): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO patients (medical_no, name, gender, age, phone, insurance_type, address, allergy, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($patients as $index => $patient) {
        $first = (string)$patient['first_day'];
        $lead = mt_rand(1, 100) <= 18 ? mt_rand(1, 3) : 0;
        $createdAt = $lead > 0 ? date('Y-m-d', strtotime($first . ' -' . $lead . ' day')) : $first;

        $stmt->execute([
            patient_medical_no($index + 1),
            $patient['name'],
            $patient['gender'],
            (int)$patient['age'],
            $patient['phone'],
            $patient['insurance_type'],
            $patient['address'],
            $patient['allergy'],
            $createdAt,
        ]);
    }
}

/**
 * 按序号生成病历号。
 */
function patient_medical_no(int $index): string
{
    return 'BL' . str_pad((string)$index, 4, '0', STR_PAD_LEFT);
}

/**
 * 写入就诊、收费、检验报告与医保结算。
 */
function seed_clinic_records(PDO $pdo, array $timeline): void
{
    $visitStmt = $pdo->prepare(
        'INSERT INTO visits (visit_no, medical_no, patient_name, department, doctor, visit_time, status, chief_complaint, diagnosis, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $chargeStmt = $pdo->prepare(
        'INSERT INTO charges (charge_no, visit_no, patient_name, item, amount, pay_method, charged_at, cashier, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $reportStmt = $pdo->prepare(
        'INSERT INTO lab_reports (report_no, medical_no, patient_name, item, result_summary, doctor, issued_at, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $settleStmt = $pdo->prepare(
        'INSERT INTO insurance (settle_no, visit_no, patient_name, medical_no, scheme, total_amount, reimburse_amount, self_pay, status, settle_time, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($timeline['days'] as $day) {
        foreach ($day['visits'] as $visit) {
            $visitStmt->execute([
                $visit['visit_no'],
                patient_medical_no($visit['patient_index'] + 1),
                $visit['patient_name'],
                $visit['department'],
                $visit['doctor'],
                $visit['visit_time'],
                $visit['status'],
                $visit['chief_complaint'],
                $visit['diagnosis'],
                $visit['visit_time'],
            ]);
        }

        foreach ($day['charges'] as $charge) {
            $chargeStmt->execute([
                $charge['charge_no'],
                $charge['visit_no'],
                $charge['patient_name'],
                $charge['item'],
                $charge['amount'],
                $charge['pay_method'],
                $charge['charged_at'],
                $charge['cashier'],
                $charge['charged_at'],
            ]);
        }

        foreach ($day['reports'] as $report) {
            $reportStmt->execute([
                $report['report_no'],
                patient_medical_no($report['patient_index'] + 1),
                $report['patient_name'],
                $report['item'],
                $report['result_summary'],
                $report['doctor'],
                $report['issued_at'],
                $report['status'],
                $report['issued_at'],
            ]);
        }

        foreach ($day['settles'] as $settle) {
            $settleStmt->execute([
                $settle['settle_no'],
                $settle['visit_no'],
                $settle['patient_name'],
                patient_medical_no($settle['patient_index'] + 1),
                $settle['scheme'],
                $settle['total_amount'],
                $settle['reimburse_amount'],
                $settle['self_pay'],
                $settle['status'],
                $settle['settle_time'],
                $settle['settle_time'],
            ]);
        }
    }
}

/**
 * 写入药品库存与最近 30 天出入库台账。
 *
 * 台账按时间顺序累计：月初采购入库 → 按收费单单笔发药，最后一笔结存与库存字段完全一致，
 * 因此药房页、工作台低库存提醒与库存流水三处口径相同。
 */
function seed_stock_moves(PDO $pdo, array $drugEvents): void
{
    $windowStart = date('Y-m-d', strtotime('-30 day'));
    $operators = ['王芳', '周敏'];

    $drugStmt = $pdo->prepare(
        'INSERT INTO drugs (drug_no, name, spec, stock, expiry, cost_price, retail_price, category, supplier, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $moveStmt = $pdo->prepare(
        'INSERT INTO stock_moves (move_no, drug_no, drug_name, change_qty, balance, reason, operator, moved_at, note, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $moveSeq = 0;
    $pushMove = static function (
        string $drugNo,
        string $name,
        int $change,
        int $balance,
        string $reason,
        string $operator,
        string $movedAt,
        string $note
    ) use ($moveStmt, &$moveSeq): void {
        $moveSeq++;
        $prefix = match ($reason) {
            '采购入库' => 'RK',
            '门诊发药' => 'CK',
            default => 'PD',
        };
        $moveStmt->execute([
            $prefix . date('Ymd', strtotime($movedAt)) . '-' . str_pad((string)$moveSeq, 4, '0', STR_PAD_LEFT),
            $drugNo,
            $name,
            $change,
            $balance,
            $reason,
            $operator,
            $movedAt,
            $note,
            $movedAt,
        ]);
    };

    foreach (clinic_drugs() as $drug) {
        [$drugNo, $name, $spec, $targetStock, $expiryDays, $cost, $retail, $category, $supplier] = $drug;

        $events = $drugEvents[$drugNo]['events'] ?? [];
        usort($events, static fn(array $a, array $b): int => strcmp($a['at'], $b['at']));

        $sold = 0;
        foreach ($events as $event) {
            $sold += max(0, (int)$event['qty']);
        }

        // 期初结存 + 月初采购 = 月末结存 + 期间发出，保证账面与货架一致
        $opening = max(0, min((int)round($targetStock * 0.4), $targetStock - 1));
        $purchase = $targetStock + $sold - $opening;
        if ($purchase < 1) {
            $opening = max(0, $targetStock + $sold - 10);
            $purchase = $targetStock + $sold - $opening;
        }

        $balance = $opening;
        $lastMovedAt = $windowStart . ' 08:40:00';
        $pushMove($drugNo, $name, $purchase, $balance + $purchase, '采购入库', $operators[0], $lastMovedAt, '月初采购，供应商送货验收');
        $balance += $purchase;

        // 月中再补一次小批量，避免货架只剩个位数（跨月批次，按季节用量估）
        $midRestock = (int)round($purchase * 0.35);
        $midDate = date('Y-m-d', strtotime('-17 day'));
        $midAt = $midDate . ' 08:35:00';

        foreach ($events as $event) {
            $qty = (int)$event['qty'];
            if ($qty <= 0) {
                continue;
            }

            if ($midRestock > 0 && $balance - $qty < 5 && $event['at'] > $midAt && $midRestock > 0) {
                $balance += $midRestock;
                $pushMove($drugNo, $name, $midRestock, $balance, '采购入库', $operators[1], $midAt, '库存接近安全线，补货一批');
                $lastMovedAt = $midAt;
                $midRestock = 0;
            }

            $balance -= $qty;
            $pushMove($drugNo, $name, -$qty, $balance, '门诊发药', $operators[mt_rand(0, count($operators) - 1)], $event['at'], '凭收费单发药');
            $lastMovedAt = $event['at'];
        }

        // 台账结存对齐货架实物数（补货批次与发药顺序的差额）
        if ($balance !== $targetStock) {
            $delta = $targetStock - $balance;
            $balance = $targetStock;
            $reconAt = date('Y-m-d H:i:s', min(strtotime($lastMovedAt) + 90, strtotime('+1 minute')));
            $pushMove($drugNo, $name, $delta, $balance, '月度盘点', $operators[0], $reconAt, '月末盘点差异调整');
            $lastMovedAt = $reconAt;
        }

        $drugStmt->execute([
            $drugNo,
            $name,
            $spec,
            $balance,
            date('Y-m-d', strtotime('+' . $expiryDays . ' day')),
            $cost,
            $retail,
            $category,
            $supplier,
            $lastMovedAt,
        ]);
    }
}

/**
 * 门诊基础设置。
 */
function seed_settings(PDO $pdo): void
{
    $pdo->prepare('INSERT INTO settings (clinic_name, address, phone, business_hours, updated_at) VALUES (?, ?, ?, ?, ?)')
        ->execute(['明瑞门诊部', '成都市青羊区清江中路 18 号明瑞大厦 1—2 层', '028-8612 3400', '08:00–20:00（周一至周日）', date('Y-m-d H:i:s')]);
}
