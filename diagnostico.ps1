# Ejecutar desde la carpeta del proyecto:  powershell -ExecutionPolicy Bypass -File .\diagnostico.ps1
$base = "http://localhost:8090"

Write-Host "`n=== 0. Carpeta y compose ===" -ForegroundColor Cyan
Write-Host ("Carpeta actual: " + (Get-Location))
if (-not (Test-Path .\docker-compose.yml)) { Write-Host "ERROR: aca no hay docker-compose.yml. Entra a la carpeta del proyecto corregido." -ForegroundColor Red; exit }
if (Select-String -Path .\docker-compose.yml -Pattern "servicios-tienda" -Quiet) { Write-Host "OK: es el docker-compose actual (tiene servicios-tienda)" } else { Write-Host "ERROR: este docker-compose.yml es el VIEJO (no tiene servicios-tienda)" -ForegroundColor Red }

Write-Host "`n=== 1. Contenedores ===" -ForegroundColor Cyan
docker compose ps

Write-Host "`n=== 2. Productos en MySQL ===" -ForegroundColor Cyan
docker exec ecommerce_db mysql -uroot -proot_password ecommerce_mvp -e "SELECT id, nombre, stock FROM productos;" 2>&1

Write-Host "`n=== 3. Login por el gateway ===" -ForegroundColor Cyan
$token = $null
try {
    $r = Invoke-RestMethod -Method Post -Uri "$base/api/auth/login" -ContentType 'application/json' -Body '{"username":"admin","password":"universidad2026"}'
    $token = $r.access_token
    Write-Host "OK: token recibido"
} catch {
    Write-Host ("FALLO login: " + $_.Exception.Message) -ForegroundColor Red
    if ($_.ErrorDetails) { Write-Host $_.ErrorDetails.Message }
}

Write-Host "`n=== 4. Catalogo por el gateway ===" -ForegroundColor Cyan
if ($token) {
    try {
        $c = Invoke-RestMethod -Uri "$base/api/catalogo" -Headers @{ Authorization = "Bearer $token" }
        Write-Host ("OK: el servicio de catalogo devolvio " + $c.items.Count + " productos")
        $c.items | Format-Table id, nombre, precio, stock
    } catch {
        Write-Host ("FALLO catalogo: " + $_.Exception.Message) -ForegroundColor Red
        if ($_.ErrorDetails) { Write-Host $_.ErrorDetails.Message }
    }
}

Write-Host "`n=== 5. Que index.html esta sirviendo nginx ===" -ForegroundColor Cyan
try {
    $html = (Invoke-WebRequest -Uri "$base/index.html" -UseBasicParsing).Content
    if ($html -match "No se pudo cargar el cat") { Write-Host "OK: nginx sirve el index.html NUEVO" } else { Write-Host "ERROR: nginx sirve un index.html VIEJO" -ForegroundColor Red }
    if ($html -match "localhost:8090") { Write-Host "ERROR: el index.html todavia tiene URLs con localhost:8090 escritas a mano" -ForegroundColor Red }
} catch { Write-Host ("FALLO al pedir index.html: " + $_.Exception.Message) -ForegroundColor Red }

Write-Host "`n=== 6. Ultimos logs ===" -ForegroundColor Cyan
Write-Host "--- servicios_tienda ---"; docker logs servicios_tienda --tail 8 2>&1
Write-Host "--- servicio_auth ---"; docker logs servicio_auth --tail 8 2>&1
Write-Host "--- gateway ---";     docker logs ecommerce_gateway --tail 8 2>&1
Write-Host "`nListo. Copia TODO este resultado y mandalo." -ForegroundColor Green
