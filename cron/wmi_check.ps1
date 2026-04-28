<#
.SYNOPSIS
    Collect system health metrics from a remote Windows machine via WMI/CIM.
    Called by ICT Monitor's WMI check type.

.PARAMETER ComputerName
    Hostname or IP of the target machine.

.OUTPUTS
    JSON object with metrics. Always outputs valid JSON, even on failure.

.NOTES
    Requires:
      - WMI (DCOM) or WinRM access to the remote host
      - The monitoring service account must be a local administrator on the target
        OR be in the "Remote Management Users" group.
    Run on the monitoring server (domain-joined Windows).
#>

param(
    [Parameter(Mandatory)]
    [string]$ComputerName
)

$result = [ordered]@{
    reachable        = $false
    check_type       = 'wmi'
    computer         = $ComputerName
    collected_at     = (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')
}

# ── 1. Ping reachability ────────────────────────────────────────────────────
try {
    $ping = Test-Connection -ComputerName $ComputerName -Count 2 -Quiet -ErrorAction Stop
    $result.reachable = [bool]$ping
} catch {
    $result.reachable = $false
    $result.error = "Ping failed: $($_.Exception.Message)"
    $result | ConvertTo-Json -Compress -Depth 4
    exit 0
}

if (-not $result.reachable) {
    $result.error = 'Host did not respond to ping'
    $result | ConvertTo-Json -Compress -Depth 4
    exit 0
}

# ── 2. WMI/CIM collection ───────────────────────────────────────────────────
$cimSession = $null
try {
    # Try WSMan (WinRM) first; fall back to DCOM
    try {
        $sessionOpt = New-CimSessionOption -Protocol Wsman
        $cimSession = New-CimSession -ComputerName $ComputerName -SessionOption $sessionOpt -ErrorAction Stop
    } catch {
        $sessionOpt = New-CimSessionOption -Protocol Dcom
        $cimSession = New-CimSession -ComputerName $ComputerName -SessionOption $sessionOpt -ErrorAction Stop
    }

    # ── OS & uptime ─────────────────────────────────────────────────────────
    $os = Get-CimInstance -CimSession $cimSession -ClassName Win32_OperatingSystem -ErrorAction Stop
    $result.os_name       = $os.Caption
    $result.os_version    = $os.Version
    $result.last_boot     = $os.LastBootUpTime.ToString('yyyy-MM-dd HH:mm')
    $result.uptime_days   = [math]::Round(((Get-Date) - $os.LastBootUpTime).TotalDays, 1)

    # ── Memory ──────────────────────────────────────────────────────────────
    $totalKB = $os.TotalVisibleMemorySize
    $freeKB  = $os.FreePhysicalMemory
    if ($totalKB -gt 0) {
        $result.memory_total_gb = [math]::Round($totalKB / 1MB, 1)
        $result.memory_free_gb  = [math]::Round($freeKB  / 1MB, 1)
        $result.memory_used_pct = [math]::Round(($totalKB - $freeKB) / $totalKB * 100, 1)
    }

    # ── CPU ─────────────────────────────────────────────────────────────────
    $cpuLoad = Get-CimInstance -CimSession $cimSession -ClassName Win32_Processor -ErrorAction Stop |
               Measure-Object -Property LoadPercentage -Average
    $result.cpu_pct = [math]::Round($cpuLoad.Average, 1)

    # ── Disks (fixed drives only) ────────────────────────────────────────────
    $diskObjs = Get-CimInstance -CimSession $cimSession -ClassName Win32_LogicalDisk `
                    -Filter 'DriveType=3' -ErrorAction Stop
    $result.disks = @(
        $diskObjs | Where-Object { $_.Size -gt 0 } | ForEach-Object {
            [ordered]@{
                drive    = $_.DeviceID
                total_gb = [math]::Round($_.Size     / 1GB, 1)
                free_gb  = [math]::Round($_.FreeSpace / 1GB, 1)
                used_pct = [math]::Round(($_.Size - $_.FreeSpace) / $_.Size * 100, 1)
            }
        }
    )

    # ── Windows Defender / AV ───────────────────────────────────────────────
    try {
        $avWmi = Get-CimInstance -CimSession $cimSession `
                     -Namespace 'root/Microsoft/Windows/Defender' `
                     -ClassName 'MSFT_MpComputerStatus' -ErrorAction Stop
        $result.av_enabled        = [bool]$avWmi.AntivirusEnabled
        $result.av_realtime       = [bool]$avWmi.RealTimeProtectionEnabled
        $result.av_signature_age  = [int]$avWmi.AntivirusSignatureAge
        $result.av_product        = 'Windows Defender'
    } catch {
        # Fallback to SecurityCenter2 (works on workstations, not always servers)
        try {
            $sc = Get-CimInstance -CimSession $cimSession `
                      -Namespace 'root/SecurityCenter2' `
                      -ClassName 'AntiVirusProduct' -ErrorAction Stop
            if ($sc) {
                $first = $sc | Select-Object -First 1
                # productState hex: bits 12-19 = enabled, bits 4-11 = signature status
                $state = [int]"0x$($first.productState.ToString('X'))"
                $result.av_enabled   = ($state -band 0x001000) -ne 0
                $result.av_product   = $first.displayName
                $result.av_signature_age = -1  # not available via this namespace
            }
        } catch {
            $result.av_info = 'AV status unavailable (WMI access denied)'
        }
    }

    # ── Pending Windows Updates ─────────────────────────────────────────────
    try {
        $updateCount = Invoke-Command -ComputerName $ComputerName -ErrorAction Stop -ScriptBlock {
            try {
                $s = New-Object -ComObject Microsoft.Update.Session
                $s.CreateUpdateSearcher().Search("IsInstalled=0 and Type='Software'").Updates.Count
            } catch { -1 }
        }
        $result.pending_updates = if ($null -ne $updateCount) { [int]$updateCount } else { -1 }
    } catch {
        $result.pending_updates = -1   # WinRM not available or access denied
    }

} catch {
    # WMI connection failed but host is reachable (ping passed)
    $result.wmi_error = $_.Exception.Message
    $result.wmi_available = $false
} finally {
    if ($cimSession) {
        Remove-CimSession $cimSession -ErrorAction SilentlyContinue
    }
}

$result | ConvertTo-Json -Compress -Depth 4
