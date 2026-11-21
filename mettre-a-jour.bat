@echo off
rem Recupere la derniere version du code puis redemarre SIGRH.
rem Pulls the latest code, then restarts SIGRH.
title SIGRH - Mise a jour
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\windows\sigrh.ps1" update
echo.
pause
