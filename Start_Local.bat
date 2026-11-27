@echo off
cd /d "%~dp0"
set "SCOREBOARD_PHP=C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe"
if not exist "%SCOREBOARD_PHP%" set "SCOREBOARD_PHP=php"
echo Esport Scoreboard - http://127.0.0.1:8088
echo Please start MySQL in Laragon first. Press Ctrl+C to stop.
cd /d "%~dp0public"
"%SCOREBOARD_PHP%" -d zend_extension=opcache -d opcache.enable_cli=1 -d opcache.memory_consumption=128 -d opcache.validate_timestamps=1 -S 127.0.0.1:8088 "..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php"
pause
