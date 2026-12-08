<?php
/**
 * 明瑞门诊管理系统 - 退出登录
 */

require_once __DIR__ . '/../app/bootstrap.php';

logout_session();
header('Location: /index.php?notice=logout');
exit;
