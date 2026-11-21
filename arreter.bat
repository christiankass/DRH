@echo off
rem Arrete SIGRH ; les donnees sont conservees.
rem Stops SIGRH; data is kept.
title SIGRH - Arret
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\windows\sigrh.ps1" stop
echo.
pause
