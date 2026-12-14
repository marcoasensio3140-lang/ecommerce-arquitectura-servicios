<?php
// Servicio de productos: ALTA, MODIFICACION y BAJA de productos (CRUD de inventario)
// Solo administradores: el rol se valida aca, en el servidor (ocultar botones en la web no alcanza)
require __DIR__ . '/../compartido/bootstrap.php';
init_api('POST, PUT, DELETE');
require_admin();

$method = $_SERVER['REQUEST_METHOD'] ?? '';
$d   = read_json();
$pdo = db();

function datos_producto(array $d): array
{
    $nombre      = trim((string)($d['nombre'] ?? ''));
    $descripcion = trim((string)($d['descripcion'] ?? ''));
    $precio      = $d['precio'] ?? null;
    $stock       = $d['stock'] ?? null;

    if ($nombre === '' || !is_numeric($precio) || $precio <= 0 || !is_numeric($stock) || (int)$stock < 0) {
        json_out(400, ['status' => 'error', 'message' => 'Datos inválidos: nombre, precio (>0) y stock (>=0) son obligatorios']);
    }
    return ['n' => $nombre, 'p' => (float)$precio, 's' => (int)$stock, 'd' => $descripcion];
}

if ($method === 'POST') {                       // ALTA
    $v = datos_producto($d);
    $stmt = $pdo->prepare('INSERT INTO productos (nombre, precio, stock, descripcion, version) VALUES (:n, :p, :s, :d, 1)');
    $stmt->execute($v);
    json_out(201, ['status' => 'success', 'message' => 'Producto creado', 'id' => (int)$pdo->lastInsertId()]);
}

if ($method === 'PUT') {                        // MODIFICACIÓN
    $id = (int)($d['id'] ?? 0);
    if ($id <= 0) json_out(400, ['status' => 'error', 'message' => 'Falta el id del producto']);
    $v = datos_producto($d);
    // La versión sube en cada cambio: así el checkout (bloqueo optimista) detecta que el producto fue editado.
    $stmt = $pdo->prepare('UPDATE productos SET nombre = :n, precio = :p, stock = :s, descripcion = :d, version = version + 1 WHERE id = :id');
    $stmt->execute($v + ['id' => $id]);
    if ($stmt->rowCount() === 0) {
        json_out(404, ['status' => 'error', 'message' => 'El producto no existe']);
    }
    json_out(200, ['status' => 'success', 'message' => 'Producto actualizado']);
}

if ($method === 'DELETE') {                     // BAJA
    $id = (int)($d['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) json_out(400, ['status' => 'error', 'message' => 'Falta el id del producto']);
    $stmt = $pdo->prepare('DELETE FROM productos WHERE id = :id');
    $stmt->execute(['id' => $id]);
    if ($stmt->rowCount() === 0) {
        json_out(404, ['status' => 'error', 'message' => 'El producto no existe']);
    }
    json_out(200, ['status' => 'success', 'message' => 'Producto eliminado']);
}

json_out(405, ['status' => 'error', 'message' => 'Método no permitido']);
