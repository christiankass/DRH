@echo off
rem Demarre SIGRH avec Docker Desktop (double-clic).
rem Starts SIGRH with Docker Desktop (double-click).
title SIGRH - Demarrage
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\windows\sigrh.ps1" start
echo.
pause
