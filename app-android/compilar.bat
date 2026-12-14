@echo off
rem Compila la APK firmada de RepaPOS (sin Gradle ni internet) y la copia a la web. Ver LEEME.md
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0compilar.ps1"
if errorlevel 1 pause
