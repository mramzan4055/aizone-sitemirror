@echo off
setlocal
set /p FIGMA_ID=Paste the Figma-assigned plugin ID: 
if "%FIGMA_ID%"=="" (
  echo No ID entered.
  exit /b 1
)
node "%~dp0prepare-manifest.mjs" "%FIGMA_ID%"
if errorlevel 1 exit /b 1
echo.
echo manifest.json is ready. Import it from Figma Desktop - Plugins - Development.
pause
