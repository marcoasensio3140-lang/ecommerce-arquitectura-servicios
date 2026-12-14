<?php
// servicio de autenticacion(auth): registro (con rol) y login (emite el token SSO con el rol dentro)
require __DIR__ . '/../compartido/bootstrap.php';
init_api('POST');
require_method('POST');

$data = read_json();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
$pdo  = db();

//registro 
if (str_ends_with($path, '/registro') || isset($data['nombre'])) {
    $nombre = trim($data['nombre'] ?? '');
    $user   = trim($data['username'] ?? '');
    $pass   = (string)($data['password'] ?? '');
    $rol    = (($data['rol'] ?? 'usuario') === 'admin') ? 'admin' : 'usuario';

    if ($nombre === '' || $user === '' || $pass === '') {
        json_out(400, ['status' => 'error', 'message' => 'Completa todos los campos']);
    }
    if (strlen($pass) < 6) {
        json_out(400, ['status' => 'error', 'message' => 'La contraseña debe tener al menos 6 caracteres']);
    }

    //para registrarse como administrador hace falta el codigo secreto (ADMIN_CODE en el .env)
    //sin esto, cualquiera podria elegir administrador y saltarse toda la proteccion
    if ($rol === 'admin') {
        $esperado = getenv('ADMIN_CODE') ?: 'UCH-ADMIN-2026';
        if (!hash_equals($esperado, (string)($data['codigo_admin'] ?? ''))) {
            json_out(403, ['status' => 'error', 'message' => 'Código de administrador incorrecto']);
        }
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO usuarios (username, password, nombre, rol) VALUES (:u, :p, :n, :r)');
        $stmt->execute(['u' => $user, 'p' => password_hash($pass, PASSWORD_DEFAULT), 'n' => $nombre, 'r' => $rol]);
    } catch (PDOException $e) {
        json_out(409, ['status' => 'error', 'message' => 'Ese nombre de usuario ya existe']);
    }
    json_out(201, ['status' => 'success', 'message' => 'Cuenta creada con éxito como ' . ($rol === 'admin' ? 'Administrador' : 'Usuario')]);
}

//login
$user = trim($data['username'] ?? '');
$pass = (string)($data['password'] ?? '');

$stmt = $pdo->prepare('SELECT id, username, password, nombre, rol FROM usuarios WHERE username = :u');
$stmt->execute(['u' => $user]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

$hashOk  = $row && password_verify($pass, $row['password']);
//acepta la contraseña antigua en texto plano (la del admin inicial) y la convierte a hash en el primer login
$plainOk = $row && !$hashOk && hash_equals($row['password'], $pass);
if (!$hashOk && !$plainOk) {
    json_out(401, ['status' => 'error', 'message' => 'Credenciales incorrectas']);
}
if ($plainOk) {
    $pdo->prepare('UPDATE usuarios SET password = :p WHERE id = :id')
        ->execute(['p' => password_hash($pass, PASSWORD_DEFAULT), 'id' => $row['id']]);
}

json_out(200, [
    'status' => 'success',
    'rol' => $row['rol'],
    'access_token' => issue_token([
        'user_id'  => (int)$row['id'],
        'username' => $row['username'],
        'nombre'   => $row['nombre'],
        'rol'      => $row['rol'],
        'exp'      => time() + 3600,
    ]),
]);
