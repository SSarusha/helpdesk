@echo off
setlocal

set PHP_BIN=php
where php >nul 2>nul
if %ERRORLEVEL% NEQ 0 (
    if exist "C:\xampp74\php\php.exe" (
        set PHP_BIN=C:\xampp74\php\php.exe
    ) else if exist "C:\xampp\php\php.exe" (
        set PHP_BIN=C:\xampp\php\php.exe
    ) else (
        echo [ERROR] PHP executable was not found in PATH or at C:\xampp74\php\php.exe
        exit /b 1
    )
)

"%PHP_BIN%" "%~dp0seed_demo_data.php" %*
endlocal

