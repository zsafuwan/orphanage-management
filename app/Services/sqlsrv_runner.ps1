param(
    [string]$PayloadFile
)

$ErrorActionPreference = "Stop"

try {
    $raw = [System.IO.File]::ReadAllText($PayloadFile, [System.Text.Encoding]::UTF8)
    if ($PayloadFile -and (Test-Path -LiteralPath $PayloadFile)) {
        Remove-Item -LiteralPath $PayloadFile -Force -ErrorAction SilentlyContinue
    }
    $payload = ConvertFrom-Json $raw

    $connStrWithTimeout = if ($payload.connStr -match "Connection Timeout=") { $payload.connStr } else { $payload.connStr + "Connection Timeout=10;" }
    $conn = New-Object System.Data.SqlClient.SqlConnection($connStrWithTimeout)
    try {
        $conn.Open()
    } catch {
        $primaryError = $_
        $opened = $false

        # One quick retry against the configured server for transient ZeroTier/LAN hiccups
        try {
            Start-Sleep -Milliseconds 500
            $conn.Dispose()
            $conn = New-Object System.Data.SqlClient.SqlConnection($connStrWithTimeout)
            $conn.Open()
            $opened = $true
        } catch {
            $primaryError = $_
        }

        # Fallback to localhost only if this machine IS the SQL Server host and its LAN IP changed
        if (-not $opened -and $connStrWithTimeout -notmatch "Server=127\.0\.0\.1") {
            try {
                $localConnStr = ($connStrWithTimeout -replace "Server=[^;]+;", "Server=127.0.0.1,1433;") -replace "Connection Timeout=\d+;", "Connection Timeout=2;"
                $conn.Dispose()
                $conn = New-Object System.Data.SqlClient.SqlConnection($localConnStr)
                $conn.Open()
                $opened = $true
            } catch {
                throw $primaryError
            }
        } elseif (-not $opened) {
            throw $primaryError
        }
    }

    function Convert-Table($table) {
        $rows = @()
        foreach ($r in $table.Rows) {
            $obj = [ordered]@{}
            foreach ($c in $table.Columns) {
                $val = $r[$c.ColumnName]
                if ($val -is [System.DBNull]) {
                    $obj[$c.ColumnName] = $null
                } elseif ($val -is [datetime]) {
                    $obj[$c.ColumnName] = $val.ToString("yyyy-MM-dd HH:mm:ss")
                } else {
                    $obj[$c.ColumnName] = $val
                }
            }
            $rows += [pscustomobject]$obj
        }
        return ,$rows
    }

    function Run-Statement($cmdObj, $mode) {
        if ($mode -eq "scalar") {
            $res = $cmdObj.ExecuteScalar()
            if ($res -is [System.DBNull]) { return $null }
            return $res
        } elseif ($mode -eq "nonquery") {
            return $cmdObj.ExecuteNonQuery()
        } else {
            $adapter = New-Object System.Data.SqlClient.SqlDataAdapter($cmdObj)
            $table = New-Object System.Data.DataTable
            [void]$adapter.Fill($table)
            return ,(Convert-Table $table)
        }
    }

    function Bind-Params($cmdObj, $paramsObj) {
        if ($null -eq $paramsObj -or $paramsObj -is [System.Array]) { return }
        foreach ($prop in $paramsObj.PSObject.Properties) {
            if ($prop.MemberType -ne 'NoteProperty') { continue }
            $pName = if ($prop.Name.StartsWith("@")) { $prop.Name } else { "@" + $prop.Name }
            $pVal = $prop.Value
            if ($null -eq $pVal) {
                [void]$cmdObj.Parameters.AddWithValue($pName, [System.DBNull]::Value)
            } else {
                [void]$cmdObj.Parameters.AddWithValue($pName, $pVal)
            }
        }
    }

    $output = [ordered]@{ ok = $true }

    if ($payload.batch) {
        $results = [ordered]@{}
        foreach ($q in $payload.batch) {
            $cmd = $conn.CreateCommand()
            $cmd.CommandText = $q.sql
            Bind-Params $cmd $q.params
            $mode = if ($q.mode) { $q.mode } else { "query" }
            $results[$q.key] = Run-Statement $cmd $mode
        }
        $output["results"] = $results
    } else {
        $cmd = $conn.CreateCommand()
        $cmd.CommandText = $payload.sql
        Bind-Params $cmd $payload.params
        $mode = if ($payload.mode) { $payload.mode } else { "query" }
        $output["result"] = Run-Statement $cmd $mode
    }

    $conn.Close()
    Write-Output ($output | ConvertTo-Json -Depth 10 -Compress)
} catch {
    $err = [ordered]@{
        ok = $false
        error = $_.Exception.Message
    }
    Write-Output ($err | ConvertTo-Json -Compress)
    exit 1
}
