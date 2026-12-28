# Installs the app, gives it a pretend POS on this computer that has a newer version, and checks that the app puts it in by itself.
param([Parameter(Mandatory)][string]$Old, [Parameter(Mandatory)][string]$New, [Parameter(Mandatory)][string]$NewVersion)
$ErrorActionPreference = 'Stop'
$here = $PSScriptRoot
$pos = Start-Process node -ArgumentList "`"$here/fake-pos.js`"", "`"$((Get-Item $New).FullName)`"", $NewVersion -PassThru -NoNewWindow
Start-Process (Get-Item $Old).FullName -ArgumentList '/S' -Wait
$app = Get-ChildItem "$env:LOCALAPPDATA/Programs" -Recurse -Filter 'Repair Access Till.exe' | Select-Object -First 1
if (-not $app) { throw 'the app was not installed' }
Start-Process $app.FullName -ArgumentList '--remote-debugging-port=9333' | Out-Null
function Say($js) { node "$here/say.js" $js }
"first screen: $(Say 'document.title')"
Say "till.setup('http://127.0.0.1:8099','Test').then(c=>c)"
Say "till.claim()"
Say "till.openPos(); 'opening'" | Out-Null
Start-Sleep 4
Say "location.href='http://127.0.0.1:8099/pos/this-computer/1'; 'going'" | Out-Null
Start-Sleep 3
$was = Say 'raTill.computer()' | ConvertFrom-Json
"version now: $($was.version), update: $($was.update)"
if ($was.version -eq $NewVersion) { throw 'it is already the new version' }
Say 'raTill.checkUpdate()' | Out-Null
foreach ($i in 1..40) { Start-Sleep 2; $c = Say 'raTill.computer()' | ConvertFrom-Json; if ($c.update -in 'ready', 'failed') { break } }
"after looking: $($c.update) $($c.newer)"
if ($c.update -ne 'ready') { throw 'the new version was not fetched' }
Say "raTill.installUpdate(); 'updating'"
# The app closes, updates and opens again by itself. The new one has no test port, so it is recognised by its file and by asking the pretend POS.
$ok = $false
foreach ($i in 1..60) {
  Start-Sleep 3
  $log = (Invoke-RestMethod http://127.0.0.1:8099/log) -join ' | '
  if ($log -match "Updated from version .* to $([regex]::Escape($NewVersion))") { $ok = $true; break }
}
"the record says: $log"
"running again: $([bool](Get-Process 'Repair Access Till' -ErrorAction SilentlyContinue))"
if (-not $ok) { Get-ChildItem $app.DirectoryName | Select-Object Name, Length, LastWriteTime | Out-String; throw 'the app did not update itself' }
Stop-Process -Name 'Repair Access Till' -Force
Start-Sleep 2
$un = Get-ChildItem $app.DirectoryName -Filter 'Uninstall*.exe' | Select-Object -First 1
Start-Process $un.FullName -ArgumentList '/S' -Wait
foreach ($i in 1..30) { if (-not (Test-Path $app.FullName)) { break }; Start-Sleep 2 }
if (Test-Path $app.FullName) { throw 'uninstalling after an update did not remove the app' }
Stop-Process -Id $pos.Id -Force
"updated itself from $($was.version) to $NewVersion, opened again, and uninstalls"
