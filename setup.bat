@echo off
REM AIDFOS Setup Script for Windows
REM This script prepares the system for use

echo.
echo ====================================================
echo AIDFOS - Setup Script
echo ====================================================
echo.

echo [1/3] Checking Python Installation...
python --version >nul 2>&1
if %errorlevel% neq 0 (
    echo Error: Python is not installed or not in PATH
    echo Please install Python 3.8+ from https://www.python.org
    pause
    exit /b 1
)
echo OK - Python is installed

echo.
echo [2/3] Installing Python Dependencies...
pip install -r requirements.txt
if %errorlevel% neq 0 (
    echo Error: Failed to install dependencies
    pause
    exit /b 1
)
echo OK - Dependencies installed

echo.
echo [3/3] Creating Directories...
if not exist uploads mkdir uploads
if not exist logs mkdir logs
echo OK - Directories created

echo.
echo ====================================================
echo Setup Complete!
echo ====================================================
echo.
echo Next Steps:
echo 1. Open phpMyAdmin: http://localhost/phpmyadmin
echo 2. Create database named 'aidfos_db'
echo 3. Import src/database/schema.sql
echo 4. Update config.php with your database credentials
echo 5. Start XAMPP (Apache + MySQL)
echo 6. Open http://localhost/AI-Solution
echo.
pause
