<?php
// Servicio de pedidos: GET = historial de pedidos / POST = checkout del carrito con bloqueo optimista (columna "version")
require __DIR__ . '/../compartido/bootstrap.php';
init_api('GET, POST');
$user   = require_token();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$pdo    = db();

// ---------- HISTORIAL: cada usuario ve lo suyo; el administrador ve todo ----------
if ($method === 'GET') {
    $esAdmin = ($user['rol'] ?? 'usuario') === 'admin';
    $sql = "SELECT p.id, p.usuario, p.producto_id, p.cantidad, p.fecha,
                   COALESCE(p.producto_nombre, (SELECT nombre FROM productos x WHERE x.id = p.producto_id), 'Producto eliminado') AS producto,
                   COALESCE(p.precio_unitario, (SELECT precio FROM productos x WHERE x.id = p.producto_id), 0) AS precio_unitario
            FROM pedidos p" . ($esAdmin ? '' : ' WHERE p.usuario = :u') . ' ORDER BY p.id DESC LIMIT 300';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($esAdmin ? [] : ['u' => $user['username'] ?? '']);
    json_out(200, ['status' => 'success', 'todos' => $esAdmin, 'items' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}

if ($method !== 'POST') {
    json_out(405, ['status' => 'error', 'message' => 'Método no permitido']);
}

// ---------- CHECKOUT ----------
$d = read_json();
$items = $d['items'] ?? null;
if (!is_array($items)) {   // compatibilidad: compra de 1 unidad {producto_id, version}
    if (!isset($d['producto_id'], $d['version'])) {
        json_out(400, ['status' => 'error', 'message' => 'Faltan items (producto_id, version, cantidad)']);
    }
    $items = [['producto_id' => $d['producto_id'], 'version' => $d['version'], 'cantidad' => 1]];
}

// Normaliza y junta repetidos
$lineas = [];
foreach ($items as $it) {
    $id = (int)($it['producto_id'] ?? 0);
    $v  = (int)($it['version'] ?? 0);
    $c  = (int)($it['cantidad'] ?? 1);
    if ($id <= 0 || $c < 1 || $c > 99) {
        json_out(400, ['status' => 'error', 'message' => 'Item inválido en el carrito']);
    }
    if (isset($lineas[$id])) { $lineas[$id]['cantidad'] += $c; } else { $lineas[$id] = ['id' => $id, 'v' => $v, 'c' => $c]; }
}
if (!$lineas) {
    json_out(400, ['status' => 'error', 'message' => 'El carrito está vacío']);
}

$pdo->beginTransaction();
$total = 0.0;
try {
    foreach ($lineas as $l) {
        $stmt = $pdo->prepare('UPDATE productos SET stock = stock - :c, version = version + 1 WHERE id = :id AND version = :v AND stock >= :c2');
        $stmt->execute(['c' => $l['c'], 'c2' => $l['c'], 'id' => $l['id'], 'v' => $l['v']]);

        $s = $pdo->prepare('SELECT nombre, precio, stock FROM productos WHERE id = :id');
        $s->execute(['id' => $l['id']]);
        $prod = $s->fetch(PDO::FETCH_ASSOC);

        if ($stmt->rowCount() === 0) {
            $pdo->rollBack();   // todo o nada: si un producto falla no se confirma ninguno
            if (!$prod) {
                json_out(404, ['status' => 'error', 'message' => 'Un producto del carrito ya no existe. Recargá la tienda.']);
            }
            if ((int)$prod['stock'] < $l['c']) {
                json_out(409, ['status' => 'error', 'message' => "Stock insuficiente de «{$prod['nombre']}» (quedan {$prod['stock']})."]);
            }
            json_out(409, ['status' => 'error', 'message' => "Conflicto de concurrencia (Bloqueo Optimista): «{$prod['nombre']}» fue modificado por otro usuario. Recargá la tienda."]);
        }

        $o = $pdo->prepare('INSERT INTO pedidos (usuario, producto_id, cantidad, producto_nombre, precio_unitario) VALUES (:u, :pid, :c, :n, :p)');
        $o->execute(['u' => $user['username'] ?? '', 'pid' => $l['id'], 'c' => $l['c'], 'n' => $prod['nombre'], 'p' => $prod['precio']]);
        $total += (float)$prod['precio'] * $l['c'];
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}

json_out(200, ['status' => 'success', 'message' => 'Compra confirmada por el servicio de pedidos (Bloqueo Optimista OK)', 'total' => $total]);
