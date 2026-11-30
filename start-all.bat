@echo off
REM Men Baytak - start everything for local development.
REM Needs WAMP running first (MySQL 8 on port 3307).
REM Each part opens in its own window; close a window to stop that part.
REM Parts that are already running (port in use) are skipped.

cd /d "%~dp0"

netstat -ano | findstr ":3307 " | findstr LISTENING >nul
if errorlevel 1 (
  echo MySQL is not running on port 3307. Start WAMP first, then run this again.
  pause
  exit /b 1
)

netstat -ano | findstr ":8010 " | findstr LISTENING >nul
if errorlevel 1 (start "MenBaytak API" /d backend cmd /k php artisan serve --host=0.0.0.0 --port=8010) else (echo API already running on 8010)

netstat -ano | findstr ":8090 " | findstr LISTENING >nul
if errorlevel 1 (start "MenBaytak Reverb" /d backend cmd /k php artisan reverb:start) else (echo Reverb already running on 8090)

start "MenBaytak Queue" /d backend cmd /k php artisan queue:work --queue=dispatch,notifications,default
start "MenBaytak Scheduler" /d backend cmd /k php artisan schedule:work

netstat -ano | findstr ":3000 " | findstr LISTENING >nul
if errorlevel 1 (start "MenBaytak Website" /d web cmd /k npx next dev -p 3000) else (echo Website already running on 3000)

netstat -ano | findstr ":8081 " | findstr LISTENING >nul
if errorlevel 1 (start "MenBaytak Expo" /d mobile cmd /k npx expo start --go --lan --port 8081) else (echo Expo already running on 8081)

echo.
echo Admin CMS : http://localhost:8010/admin
echo Website   : http://localhost:3000
echo Phone app : scan the QR code in the "MenBaytak Expo" window with the iPhone camera
echo.
pause
