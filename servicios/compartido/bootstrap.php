<?php
//codigo comun de todos los servicios: CORS, JSON, base de datos y validacion del token SSO
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

function json_out(int $code, array $body): never
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function init_api(string $methods): void
{
    header('Access-Control-Allow-Origin: *');
    header("Access-Control-Allow-Methods: $methods, OPTIONS");
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Content-Type: application/json; charset=UTF-8');

    // Cualquier error no controlado sale como JSON (no como pantalla en blanco)
    set_exception_handler(function (Throwable $e) {
        error_log($e->getMessage());
        json_out(500, ['status' => 'error', 'message' => 'Error interno: ' . $e->getMessage()]);
    });

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function sso_secret(): string
{
    return getenv('SSO_SECRET') ?: 'mi_clave_secreta_del_sso';
}

function db(): PDO
{
    static $migrado = false;
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST') ?: 'db', getenv('DB_NAME') ?: 'ecommerce_mvp'),
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASS') ?: 'root_password'
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    if (!$migrado) {
        $migrado = true;
        ensure_schema($pdo);
    }
    return $pdo;
}

//migracion automatica: agrega las columnas nuevas si la base ya existia (el volumen de Docker conserva datos viejos)
function ensure_schema(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('usuarios', 'pedidos')");
    $cols = [];
    foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$t, $c]) {
        $cols[strtolower($t) . '.' . strtolower($c)] = true;
    }
    try {
        if (!isset($cols['usuarios.rol'])) {
            $pdo->exec("ALTER TABLE usuarios ADD COLUMN rol ENUM('admin','usuario') NOT NULL DEFAULT 'usuario'");
            $pdo->exec("UPDATE usuarios SET rol = 'admin' WHERE username = 'admin'");
        }
        if (!isset($cols['pedidos.producto_nombre'])) {
            $pdo->exec('ALTER TABLE pedidos ADD COLUMN producto_nombre VARCHAR(255) NULL');
        }
        if (!isset($cols['pedidos.precio_unitario'])) {
            $pdo->exec('ALTER TABLE pedidos ADD COLUMN precio_unitario DECIMAL(10,2) NULL');
        }
    } catch (PDOException $e) {
        error_log('ensure_schema: ' . $e->getMessage());   // p. ej. otro servicio migró al mismo tiempo
    }
}

function read_json(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($data) ? $data : [];
}

function issue_token(array $payload): string
{
    $data = base64_encode(json_encode($payload));
    return $data . '.' . hash_hmac('sha256', $data, sso_secret());
}

//devuelve el payload del token o corta con 401
function require_token(): array
{
    $headers = array_change_key_case(getallheaders(), CASE_LOWER);
    $token = trim(preg_replace('/^Bearer\s+/i', '', $headers['authorization'] ?? ''));
    $parts = explode('.', $token);

    if (count($parts) !== 2) {
        json_out(401, ['status' => 'error', 'message' => 'Formato de token inválido']);
    }
    if (!hash_equals(hash_hmac('sha256', $parts[0], sso_secret()), $parts[1])) {

        json_out(401, ['status' => 'error', 'message' => 'Firma de token inválida']);
    }
    $payload = json_decode(base64_decode($parts[0]), true);
    if (!is_array($payload) || ($payload['exp'] ?? 0) < time()) {

        json_out(401, ['status' => 'error', 'message' => 'Token expirado']);
    }
    return $payload;
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        json_out(405, ['status' => 'error', 'message' => "Método no permitido (se esperaba $method)"]);
    }
}

// Solo administradores: devuelve el payload del token o corta con 403
function require_admin(): array
{
    $payload = require_token();
    if (($payload['rol'] ?? 'usuario') !== 'admin') {
        json_out(403, ['status' => 'error', 'message' => 'Acceso denegado: esta accion es solo para administradores']);
    }
    return $payload;
}
