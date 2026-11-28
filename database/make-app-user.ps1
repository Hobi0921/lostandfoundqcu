# One-time setup: gives the app its own MariaDB user instead of root, and limits MariaDB to this PC.
# Run from the project folder:  powershell -ExecutionPolicy Bypass -File database\make-app-user.ps1
# Then restart MySQL in XAMPP and run: npm test
$ErrorActionPreference = 'Stop'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$ini = 'C:\xampp\mysql\bin\my.ini'
$cfg = Join-Path $PSScriptRoot '..\config.php'
if (-not (Test-Path $cfg)) { throw 'config.php not found. Copy config.example.php first.' }

$pw = -join ((1..24) | ForEach-Object { '{0:x}' -f (Get-Random -Max 16) })
$sql = foreach ($h in 'localhost', '127.0.0.1') {
    "CREATE USER IF NOT EXISTS 'ifind'@'$h' IDENTIFIED BY '$pw'; ALTER USER 'ifind'@'$h' IDENTIFIED BY '$pw';"
    foreach ($db in 'ifind\_qcu', 'ifind\_qcu\_test') { "GRANT ALL ON ``$db``.* TO 'ifind'@'$h';" }
}
& $mysql -u root -e ($sql -join ' ')
if ($LASTEXITCODE -ne 0) { throw 'MariaDB refused the grants. Is it running, and does root still have no password?' }

# Point the app at the new user (config.php is gitignored).
$text = Get-Content $cfg -Raw
$new = $text -replace "'user' => '[^']*', 'pass' => '[^']*'", "'user' => 'ifind', 'pass' => '$pw'"
if ($new -eq $text) { throw "Could not find the 'user'/'pass' pair in config.php. Edit it by hand: user ifind, password $pw" }
Set-Content $cfg $new -NoNewline

# Listen on localhost only (backs up my.ini first).
$i = Get-Content $ini -Raw
if ($i -match '(?m)^bind-address\s*=\s*"?127\.0\.0\.1"?') { Write-Host 'bind-address already set.' }
elseif ($i -match '(?m)^#\s*bind-address\s*=\s*"127\.0\.0\.1"') {
    Copy-Item $ini "$ini.bak"
    Set-Content $ini ($i -replace '(?m)^#\s*bind-address\s*=\s*"127\.0\.0\.1"', 'bind-address="127.0.0.1"') -NoNewline
} else { Write-Host 'Could not find the bind-address line in my.ini; add bind-address="127.0.0.1" under [mysqld] yourself.' }

Write-Host 'Done. Restart MySQL in XAMPP, then run: npm test'
