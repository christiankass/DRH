@echo off
rem Efface TOUTES les donnees locales de SIGRH puis redemarre sur une base neuve.
rem Erases ALL local SIGRH data, then restarts on a fresh database.
title SIGRH - Reinitialisation
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\windows\sigrh.ps1" reset
echo.
pause
