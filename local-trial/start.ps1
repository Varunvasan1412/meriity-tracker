# Runs Meriity Teams on this computer only, for trying it out. Started by TRY-LOCALLY.bat.
# It keeps everything in local-trial\data: PHP, a copy of the app, the trial database and uploads. The libraries come from
# meriity-teams.zip, the same one that goes to Hostinger. The app itself is copied from the folders beside it, and while
# the window is open, any change there is copied over too: refresh the browser to see it.
# Works with the Windows PowerShell 5.1 that comes with Windows. Keep this file plain ASCII.

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$teams = Split-Path -Parent $PSScriptRoot
$data = Join-Path $PSScriptRoot 'data'
$app = Join-Path $data 'app'
$zip = Join-Path $teams 'meriity-teams.zip'
$ini = Join-Path $data 'php.ini'
$db = Join-Path $data 'trial.sqlite'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function Say($text) { Write-Host ''; Write-Host "> $text" -ForegroundColor Cyan }
function Stop-With($text) { Write-Host ''; Write-Host $text -ForegroundColor Red; exit 1 }

# Can this PHP run the app? Writes the settings file it would use, then asks it.
function Test-Php($exe) {
    if (-not (Test-Path -LiteralPath $exe)) { return $false }
    $ext = Join-Path (Split-Path -Parent $exe) 'ext'
    $lines = @("extension_dir=`"$ext`"", 'extension=curl', 'extension=fileinfo', 'extension=mbstring', 'extension=openssl', 'extension=pdo_sqlite',
        'upload_max_filesize=32M', 'post_max_size=64M', 'memory_limit=256M', 'display_startup_errors=0', 'realpath_cache_size=4M', 'realpath_cache_ttl=600')
    # Keeps the compiled app in memory. Without it PHP on Windows reads hundreds of files again for every page.
    if (-not $script:plain -and (Test-Path -LiteralPath (Join-Path $ext 'php_opcache.dll'))) {
        $lines += @('zend_extension=opcache', 'opcache.memory_consumption=128', 'opcache.interned_strings_buffer=16', 'opcache.max_accelerated_files=20000', 'opcache.revalidate_freq=0')
    }
    [IO.File]::WriteAllText($ini, ($lines -join "`r`n"), $utf8)
    try {
        & $exe -c $ini (Join-Path $PSScriptRoot 'check-php.php') | Out-Null
        return ($LASTEXITCODE -eq 0)
    } catch { return $false }
}

function Find-Php {
    $list = @()
    if ($env:TEAMS_PHP) { $list += $env:TEAMS_PHP }
    $list += Join-Path $data 'php/php.exe'
    $onPath = Get-Command php.exe -ErrorAction SilentlyContinue
    if ($onPath) { $list += @($onPath)[0].Source }
    foreach ($drive in 'C:\', 'D:\') {
        if (-not (Test-Path $drive)) { continue }
        foreach ($p in 'laragon\bin\php\*\php.exe', 'xampp*\php\php.exe', 'xaamp*\php\php.exe') {
            $list += @(Get-ChildItem -Path ($drive + $p) -ErrorAction SilentlyContinue | ForEach-Object { $_.FullName })
        }
    }
    foreach ($exe in $list) { if (Test-Php $exe) { return $exe } }
    return $null
}

function Get-Php {
    Say 'No PHP 8.3 or newer found. Downloading a private copy from php.net (about 30 MB)'
    [Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
    $file = Join-Path $data 'php.zip'
    $name = 'php-8.3-nts-Win32-vs16-x64-latest.zip'
    foreach ($base in 'https://windows.php.net/downloads/releases/latest/', 'https://downloads.php.net/~windows/releases/latest/') {
        try {
            Invoke-WebRequest -Uri ($base + $name) -OutFile $file -UseBasicParsing -UserAgent 'Mozilla/5.0'
            Expand-Archive -LiteralPath $file -DestinationPath (Join-Path $data 'php') -Force
            break
        } catch { Write-Host "  Could not get it from $base" }
    }
    $exe = Join-Path $data 'php/php.exe'
    if (-not (Test-Path -LiteralPath $exe)) {
        Stop-With "PHP could not be downloaded. Get the PHP 8.3 'x64 Non Thread Safe' zip from https://windows.php.net/download/ , unzip it into`n  $(Join-Path $data 'php')`nand run this again."
    }
    if (-not (Test-Php $exe)) {
        Stop-With "PHP was downloaded but will not start. It needs Microsoft's Visual C++ Redistributable (2015-2022, x64). Install that and run this again."
    }
    return $exe
}

function Invoke-Php {
    & $php -c $ini @args
    if ($LASTEXITCODE -ne 0) { Stop-With 'That step failed. Copy the message above into the chat and I will sort it out.' }
}

New-Item -ItemType Directory -Force -Path $data | Out-Null
if (-not (Test-Path -LiteralPath $zip)) { Stop-With "meriity-teams.zip is missing from $teams." }

Say 'Looking for PHP'
$php = Find-Php
if (-not $php) { $php = Get-Php }
Write-Host "  Using $php"
$env:PHP_INI_SCAN_DIR = ''

# ---------- the app: libraries from the zip, everything else from the folders beside it ----------
$lock = Join-Path $teams 'composer.lock'
$live = (Test-Path -LiteralPath $lock) -and (Test-Path -LiteralPath (Join-Path $teams 'app'))
$seen = @{}
$pending = @() # copied, but the steps they need are not done yet

function Get-Hash($file) {
    if (-not (Test-Path -LiteralPath $file)) { return '' }
    return (Get-FileHash -LiteralPath $file -Algorithm SHA256).Hash
}

# Every file of the app with its size and time. Quick enough to do once a second.
function Get-Files {
    $now = @{}
    foreach ($d in 'app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes') {
        $dir = New-Object IO.DirectoryInfo (Join-Path $teams $d)
        if (-not $dir.Exists) { continue }
        foreach ($f in $dir.EnumerateFiles('*', [IO.SearchOption]::AllDirectories)) {
            $name = $f.FullName.Substring($teams.Length + 1).Replace('\', '/')
            if ($name -like 'bootstrap/cache/*' -or $name -like '*.sqlite') { continue }
            $now[$name] = "$($f.Length) $($f.LastWriteTimeUtc.Ticks)"
        }
    }
    return $now
}

# Copies what differs from the running copy, and notes the names in $pending.
function Copy-Changes($files) {
    foreach ($name in @($files.Keys)) {
        if ($seen[$name] -eq $files[$name]) { continue }
        $bytes = [IO.File]::ReadAllBytes((Join-Path $teams $name))
        $to = Join-Path $app $name
        if (-not (Test-Path -LiteralPath $to) -or [Convert]::ToBase64String([IO.File]::ReadAllBytes($to)) -cne [Convert]::ToBase64String($bytes)) {
            New-Item -ItemType Directory -Force -Path (Split-Path -Parent $to) | Out-Null
            [IO.File]::WriteAllBytes($to, $bytes)
            $script:pending += $name
        }
        $seen[$name] = $files[$name]
    }
}

# Unpack the first time, and again only when the libraries change. The trial database and uploads are kept.
$ready = Join-Path $data 'ready.txt' # what the last complete start was made for
$mark = Join-Path $data 'unpacked.txt'
if ($live) {
    $mark = Join-Path $data 'libraries.txt'
    $want = Get-Hash $lock
    # An app unpacked by the version before this one is fine as it is.
    if (-not (Test-Path -LiteralPath $mark) -and (Test-Path -LiteralPath (Join-Path $data 'unpacked.txt')) -and (Get-Hash (Join-Path $app 'composer.lock')) -eq $want) {
        [IO.File]::WriteAllText($mark, $want, $utf8)
    }
} else { $want = Get-Hash $zip }
if (-not (Test-Path -LiteralPath $mark) -or [IO.File]::ReadAllText($mark) -ne $want) {
    Say 'Unpacking the app (a minute or two, only the first time)'
    Remove-Item -LiteralPath $ready -ErrorAction SilentlyContinue
    New-Item -ItemType Directory -Force -Path $app | Out-Null
    $tar = "$env:SystemRoot\System32\tar.exe" # part of Windows 10 and 11, and much faster than Expand-Archive
    $done = $false
    if ($env:SystemRoot -and (Test-Path -LiteralPath $tar)) {
        & $tar -xf $zip -C $app
        $done = ($LASTEXITCODE -eq 0)
    }
    if (-not $done) { Expand-Archive -LiteralPath $zip -DestinationPath $app -Force }
    Remove-Item -Path (Join-Path $app 'bootstrap/cache/*.php') -ErrorAction SilentlyContinue # lists made by the version before
    [IO.File]::WriteAllText($mark, $want, $utf8)
}
if ($live) {
    Copy-Changes (Get-Files)
    if ($pending.Count) { Remove-Item -LiteralPath $ready -ErrorAction SilentlyContinue }
}
foreach ($d in 'storage/app/private', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache') {
    New-Item -ItemType Directory -Force -Path (Join-Path $app $d) | Out-Null
}

$envFile = Join-Path $app '.env'
if (-not (Test-Path -LiteralPath $envFile)) {
    $bytes = New-Object byte[] 32
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    $rng.GetBytes($bytes)
    $settings = @('APP_NAME="Meriity Teams"', 'APP_ENV=local', 'APP_DEBUG=true', ('APP_KEY=base64:' + [Convert]::ToBase64String($bytes)), 'APP_URL=http://127.0.0.1',
        'TEAMS_TIMEZONE=Asia/Kolkata', 'TEAMS_SETUP_KEY=trial', 'LOG_CHANNEL=single', 'DB_CONNECTION=sqlite', ('DB_DATABASE="' + $db.Replace('\', '/') + '"'),
        'SESSION_DRIVER=file', 'SESSION_LIFETIME=840', 'SESSION_COOKIE=meriity_teams_trial', 'SESSION_SECURE_COOKIE=false', 'CACHE_STORE=file', 'QUEUE_CONNECTION=sync')
    [IO.File]::WriteAllText($envFile, ($settings -join "`n") + "`n", $utf8)
}

if ([IO.File]::ReadAllText($envFile) -notmatch 'TEAMS_CLIENT_PORTAL') {
    [IO.File]::AppendAllText($envFile, "TEAMS_CLIENT_PORTAL=true`n", $utf8) # added after the first version
}

# The question about sample data is asked once. sample-3.txt means it has been answered.
$asked = Join-Path $data 'sample-3.txt'
$fill = $false
if (-not (Test-Path -LiteralPath $asked)) {
    Write-Host ''
    if (-not (Test-Path -LiteralPath $db)) {
        $fill = (Read-Host 'Add sample people, projects and tasks to click around in? (Y/N)') -match '^\s*y'
    } elseif (Test-Path -LiteralPath (Join-Path $data 'sample.txt')) {
        $fill = (Read-Host 'Start again with your own people and project names? Your trial so far is kept as a copy. (Y/N)') -match '^\s*y'
        if ($fill) {
            $copy = Join-Path $data ('trial-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.sqlite')
            Move-Item -LiteralPath $db -Destination $copy
            Write-Host "  The old one is $copy"
        }
    }
}
$fresh = -not (Test-Path -LiteralPath $db)
if ($fresh) { [IO.File]::WriteAllText($db, '') }
# The first free port, in case another project is using one.
$port = 0
foreach ($try in 8010..8030) {
    $l = New-Object Net.Sockets.TcpListener([Net.IPAddress]::Loopback, $try)
    try { $l.Start(); $l.Stop(); $port = $try; break } catch { }
}
if ($port -eq 0) { Stop-With 'Ports 8010 to 8030 are all in use. Close another local server and run this again.' }
$url = "http://127.0.0.1:$port"
$env:APP_URL = $url # so links and calendar addresses open this copy

Set-Location -LiteralPath $app
# Nothing changed since the last start: go straight to it.
$made = "$port " + (Get-Hash $envFile)
if ($fill -or $fresh -or -not (Test-Path -LiteralPath $ready) -or [IO.File]::ReadAllText($ready) -ne $made) {
    Remove-Item -LiteralPath $ready -ErrorAction SilentlyContinue
    Remove-Item -Path (Join-Path $app 'bootstrap/cache/config.php'), (Join-Path $app 'bootstrap/cache/routes-v7.php') -ErrorAction SilentlyContinue
    Say 'Preparing the trial database'
    Invoke-Php artisan migrate --force
    if ($fill) { Invoke-Php (Join-Path $PSScriptRoot 'sample-data.php') $app }
    [IO.File]::WriteAllText($asked, 'asked', $utf8)
    Say 'Getting the pages ready'
    foreach ($c in 'config:cache', 'route:cache', 'view:cache') { Invoke-Php artisan $c --quiet }
    [IO.File]::WriteAllText($ready, $made, $utf8)
}
$pending = @()
$router = Join-Path $app 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'

# One step for a change made while the app is running. A problem is shown, and the app keeps running.
function Invoke-Step {
    & $php -c $ini artisan @args | Out-Host
    if ($LASTEXITCODE -ne 0) { $script:trouble = $true }
}

function Update-App($files) {
    $script:trouble = $false
    Copy-Changes $files
    $changed = $script:pending
    if (-not $changed.Count) { return }
    Remove-Item -LiteralPath $ready -ErrorAction SilentlyContinue # until all of it has worked
    if ($changed -like 'config/*') { Invoke-Step config:cache --quiet }
    if ($changed -like 'routes/*') { Invoke-Step route:cache --quiet }
    if ($changed -like 'database/migrations/*') { Invoke-Step migrate --force }
    if ($script:trouble) { Write-Host "$(Get-Date -Format 'HH:mm:ss')  A change did not go through. Copy the message above into the chat and I will sort it out." -ForegroundColor Red; return }
    [IO.File]::WriteAllText($ready, $made, $utf8)
    $script:pending = @()
    Write-Host "$(Get-Date -Format 'HH:mm:ss')  Updated ($($changed.Count) changed). Refresh your browser to see it." -ForegroundColor Green
}

function Start-App {
    $script:server = Start-Process -FilePath $php -ArgumentList "-c `"$ini`" -S 127.0.0.1:$port `"$router`"" -WorkingDirectory (Join-Path $app 'public') -NoNewWindow -PassThru -RedirectStandardError (Join-Path $data 'server.log')
    foreach ($i in 1..100) {
        Start-Sleep -Milliseconds 200
        try { Invoke-WebRequest -Uri "$url/up" -UseBasicParsing -TimeoutSec 10 | Out-Null; return $true } catch { }
        if ($script:server.HasExited) { return $false }
    }
    return $false
}
try {
    $up = Start-App
    if (-not $up) {
        # A few computers can't share that memory. Slower without it, but it works.
        if (-not $server.HasExited) { $server.Kill() }
        $plain = $true
        Test-Php $php | Out-Null
        $up = Start-App
    }
    if (-not $up) { Stop-With "The app did not start. Send me this file: $(Join-Path $data 'server.log')" }
    Write-Host ''
    Write-Host "Meriity Teams is running at $url" -ForegroundColor Green
    if (Test-Path -LiteralPath (Join-Path $data 'sample.txt')) { Write-Host ([IO.File]::ReadAllText((Join-Path $data 'sample.txt'))) }
    else { Write-Host 'First time: create the owner account. The setup key is: trial' }
    Write-Host 'Only this computer can open it. Close this window to stop it.'
    if ($live) { Write-Host 'Leave this window open. When the app is changed, it is updated here by itself: just refresh your browser.' }
    if (-not $env:TEAMS_NO_BROWSER) { Start-Process $url }
    # What Hostinger's cron job does on the live site: recurring tasks and alerts, once a minute here.
    $last = ''
    $self = Get-Hash $PSCommandPath
    while (-not $server.WaitForExit(1000)) {
        if ($live) {
            try {
                $files = Get-Files
                $look = (@($files.Keys | Sort-Object | ForEach-Object { "$_ $($files[$_])" }) -join "`n")
                if ($look -ceq $last) {
                    if ($look -cne $settled) { Update-App $files; $settled = $look } # the same twice: nothing is still being written
                }
                $last = $look
            } catch { } # a file was busy; the next look gets it
        }
        if ($null -eq $next -or (Get-Date) -ge $next) {
            $next = (Get-Date).AddMinutes(1)
            if ($live -and -not $told -and ((Get-Hash $lock) -ne $want -or (Get-Hash $PSCommandPath) -ne $self)) {
                $told = $true
                Write-Host "$(Get-Date -Format 'HH:mm:ss')  This update needs one restart: close this window and run TRY-LOCALLY.bat again." -ForegroundColor Yellow
            }
            try { Start-Process -FilePath $php -ArgumentList "-c `"$ini`" artisan teams:tick" -WorkingDirectory $app -NoNewWindow -Wait -RedirectStandardOutput (Join-Path $data 'job.log') -RedirectStandardError (Join-Path $data 'job-errors.log') } catch { }
        }
    }
} finally {
    if (-not $server.HasExited) { $server.Kill() }
}
