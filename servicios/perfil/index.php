<?php
// Servicio de perfil: GET datos del usuario (?usuarios=1 → lista de usuarios, solo admin); PUT actualiza nombre y/o contraseña
require __DIR__ . '/../compartido/bootstrap.php';
init_api('GET, PUT');
$user = require_token();
$pdo  = db();
$username = $user['username'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET' && isset($_GET['usuarios'])) {
    require_admin();
    $rows = $pdo->query('SELECT id, username, nombre, rol FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    json_out(200, ['status' => 'success', 'items' => $rows]);
}

if ($method === 'GET') {
    $stmt = $pdo->prepare('SELECT username, nombre, rol FROM usuarios WHERE username = :u');
    $stmt->execute(['u' => $username]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_out(404, ['status' => 'error', 'message' => 'Usuario no encontrado']);
    }
    json_out(200, ['status' => 'success', 'username' => $row['username'], 'email' => $row['username'], 'nombre' => $row['nombre'], 'rol' => $row['rol']]);
}

if ($method === 'PUT') {
    $d = read_json();
    $nombre = trim((string)($d['nombre'] ?? ''));
    $pass   = (string)($d['password'] ?? '');
    if ($nombre === '') {
        json_out(400, ['status' => 'error', 'message' => 'El nombre no puede estar vacío']);
    }
    if ($pass !== '' && strlen($pass) < 6) {
        json_out(400, ['status' => 'error', 'message' => 'La contraseña debe tener al menos 6 caracteres']);
    }
    if ($pass !== '') {
        $stmt = $pdo->prepare('UPDATE usuarios SET nombre = :n, password = :p WHERE username = :u');
        $stmt->execute(['n' => $nombre, 'p' => password_hash($pass, PASSWORD_DEFAULT), 'u' => $username]);
    } else {
        $stmt = $pdo->prepare('UPDATE usuarios SET nombre = :n WHERE username = :u');
        $stmt->execute(['n' => $nombre, 'u' => $username]);
    }
    json_out(200, ['status' => 'success', 'message' => 'Perfil actualizado por el servicio de perfil']);
}

json_out(405, ['status' => 'error', 'message' => 'Método no permitido']);
