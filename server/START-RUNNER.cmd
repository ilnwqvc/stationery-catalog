@echo off
cd /d "%~dp0.runtime\gitverse-runner"
act_runner.exe --config config.yaml daemon
pause
