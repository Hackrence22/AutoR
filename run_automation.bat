@echo off
REM Auto Repair Shop - Appointment Automation Batch File
REM This file can be run manually or scheduled

echo Starting Appointment Automation...
echo Time: %date% %time%

REM Change to the project directory
cd /d "C:\Users\User\Desktop\Auto_Repair_Shop_System"

REM Run the automation script
php appointment_automation.php

echo.
echo Automation completed at %date% %time%
echo.

REM Optional: Keep window open for 10 seconds to see results
timeout /t 10 /nobreak >nul

REM Uncomment the line below if you want to keep the window open
REM pause
