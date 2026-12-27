# Installs the Windows till on this computer, opens it, reads the first screen and removes it. No POS address is entered.
param([Parameter(Mandatory)][string]$Installer)
$ErrorActionPreference = 'Stop'
$setup = Get-ChildItem $Installer | Select-Object -First 1
"installer $($setup.Name) $($setup.Length) bytes, signature: $((Get-AuthenticodeSignature $setup.FullName).Status)"
Start-Process $setup.FullName -ArgumentList '/S' -Wait
$app = Get-ChildItem "$env:LOCALAPPDATA/Programs" -Recurse -Filter 'Repair Access Till.exe' | Select-Object -First 1
if (-not $app) { throw 'the app was not installed' }
"installed in $($app.DirectoryName)"
Get-CimInstance Win32_OperatingSystem | ForEach-Object { "$($_.Caption) $($_.Version)" }
$p = Start-Process $app.FullName -ArgumentList '--remote-debugging-port=9333' -PassThru
$page = $null
foreach ($i in 1..30) { Start-Sleep 2; try { $page = (Invoke-RestMethod http://127.0.0.1:9333/json/list) | Where-Object { $_.type -eq 'page' } | Select-Object -First 1; if ($page) { break } } catch {} }
if (-not $page) { throw 'the app did not open a window' }
Start-Sleep 3
"window: $($page.title) | $($page.url)"
$env:PAGE_WS = $page.webSocketDebuggerUrl
node -e "const w=new WebSocket(process.env.PAGE_WS);w.onopen=()=>w.send(JSON.stringify({id:1,method:'Runtime.evaluate',params:{expression:'document.querySelector(\'#setup\').hidden+\' | \'+document.querySelector(\'#setup\').innerText',returnByValue:true}}));w.onmessage=m=>{const t=String(JSON.parse(m.data).result.result.value);console.log('first screen (hidden, words): '+t.replace(/\s+/g,' '));process.exit(t.startsWith('false')&&/Set up this till/.test(t)?0:1)}"
if ($LASTEXITCODE -ne 0) { throw 'the first screen is not the set-up screen' }
Stop-Process -Name 'Repair Access Till' -Force
$un = Get-ChildItem $app.DirectoryName -Filter 'Uninstall*.exe' | Select-Object -First 1
"uninstaller $($un.Name) $($un.Length) bytes"
$u = Start-Process $un.FullName -ArgumentList '/S' -Wait -PassThru
"uninstaller finished with code $($u.ExitCode)"
foreach ($i in 1..30) { if (-not (Test-Path $app.FullName)) { break }; Start-Sleep 2 }
if (Test-Path $app.FullName) { Get-ChildItem $app.DirectoryName | Select-Object -First 8 -ExpandProperty Name; throw 'uninstalling did not remove the app' }
"removed again: True, after about $($i * 2) seconds"
