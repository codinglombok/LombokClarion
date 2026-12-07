@echo off
rem LombokClarion console shim for CMD / PowerShell (finding D8):
rem `lombokclarion doctor` instead of `php bin\lombokclarion doctor`.
php "%~dp0lombokclarion" %*
