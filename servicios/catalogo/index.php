<?php
//servicio de catalogo: solo LECTURA de productos(la ve cualquier usuario con sesion)
require __DIR__ . '/../compartido/bootstrap.php';
init_api('GET');
require_method('GET');
$user = require_token();

$items = db()->query('SELECT id, nombre, precio, stock, descripcion, version FROM productos ORDER BY id')
             ->fetchAll(PDO::FETCH_ASSOC);

json_out(200, [
    'status'  => 'success',
    'usuario' => $user['username'] ?? '',
    'rol'     => $user['rol'] ?? 'usuario',
    'items'   => $items,
]);
