@echo off
chcp 65001 >nul
cd /d "%~dp0"

echo ============================================================
echo   明瑞门诊管理系统 启动
echo   主站        http://127.0.0.1:8601
echo   联调网关    http://127.0.0.1:8602
echo ============================================================
echo.

if not exist "..\php81\php.exe" (
    echo [错误] 未找到便携 PHP：..\php81\php.exe
    pause
    exit /b 1
)

if not exist "data" mkdir data

echo 正在启动主站 8601 ...
start "mrmed-main-8601" /b "..\php81\php.exe" -S 127.0.0.1:8601 -t public

echo 正在启动联调网关 8602 ...
start "mrmed-bridge-8602" /b "..\php81\php.exe" -S 127.0.0.1:8602 -t "..\partner-mrmed-bridge\public"

echo.
echo 两个服务已在后台运行。
echo   主站       http://127.0.0.1:8601/index.php
echo   联调网关   http://127.0.0.1:8602/index.php
echo.
echo 关闭服务：在任务管理器中结束对应的 php.exe 进程，
echo           或执行 netstat -ano ^| findstr :8601 找到 PID 后 taskkill /PID ^<PID^> /F
echo.
pause
