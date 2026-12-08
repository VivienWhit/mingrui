#!/usr/bin/env bash
# 明瑞门诊管理系统 - 启动脚本
# 同时启动主站（8601）与合作方医保结算联调网关（8602），仅绑定 127.0.0.1

set -e

cd "$(dirname "$0")"

php_bin="../php81/php.exe"

echo "============================================================"
echo "  明瑞门诊管理系统 启动"
echo "  主站        http://127.0.0.1:8601"
echo "  联调网关    http://127.0.0.1:8602"
echo "============================================================"
echo

if [ ! -f "$php_bin" ]; then
    echo "[错误] 未找到便携 PHP：$php_bin"
    exit 1
fi

mkdir -p data

"$php_bin" -S 127.0.0.1:8601 -t public &
MAIN_PID=$!
echo "主站已启动，PID ${MAIN_PID}"

"$php_bin" -S 127.0.0.1:8602 -t "../partner-mrmed-bridge/public" &
BRIDGE_PID=$!
echo "联调网关已启动，PID ${BRIDGE_PID}"

echo
echo "按 Ctrl+C 停止全部服务。"

trap 'kill ${MAIN_PID} ${BRIDGE_PID} 2>/dev/null; exit 0' INT TERM

wait
