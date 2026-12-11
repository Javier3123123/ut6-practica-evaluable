<?php
require __DIR__ . '/seguridad.php';
// PRÁCTICA «Securiza tu CRUD» · Devoluciones · aprobar o rechazar (versión INICIAL, vulnerable A PROPÓSITO)
// ✅ R3: solo POST y con token CSRF; ❌ el rol se lee de la sesión
// ✅ R1/R2: decisión en sentencia preparada y validada con lista blanca (422); id validado
// ❌ cuatro escrituras sin transacción: si una falla, el dinero o el stock quedan a medias
// ❌ no comprueba que siga pendiente: aprobar dos veces reembolsa dos veces
$uid = requiere_login();
solo_post();      // Requisito 3: resolver modifica datos → solo POST (405)
exigir_csrf();    // y con el token de la sesión (419)
if (($_SESSION['rol'] ?? '') !== 'admin') { http_response_code(403); exit('Solo administración'); }
$id = id_o_404($_POST['id'] ?? null);
// Requisito 2: solo «aprobada» o «rechazada»; cualquier otro valor (p. ej. «cancelada» o «x») → 422.
$decision = lista_blanca($_POST['decision'] ?? null, DECISIONES_DEVOLUCION);
if ($decision === null) {
    terminar(422, 'Decisión no válida: debe ser aprobada o rechazada.');
}
$pdo = pdo();
// Requisito 1: sentencia preparada; ni la decisión ni el id se concatenan en el SQL.
$pdo->prepare('UPDATE devoluciones SET estado = ?, resuelta_por = ?, resuelta_en = NOW() WHERE id = ?')
    ->execute([$decision, $_SESSION['usuario_id'], $id]);

if ($decision === 'aprobada') {
    $st = $pdo->prepare('SELECT d.usuario_id, d.cantidad, l.producto_id, l.precio_cent
                         FROM devoluciones d JOIN lineas_pedido l ON l.id = d.linea_id WHERE d.id = ?');
    $st->execute([$id]);
    $d = $st->fetch();
    $importe = $d['cantidad'] * $d['precio_cent'];
    $pdo->prepare('UPDATE productos SET stock = stock + ? WHERE id = ?')->execute([$d['cantidad'], $d['producto_id']]);
    $pdo->prepare('UPDATE cuentas SET saldo_cent = saldo_cent - ? WHERE id = 3')->execute([$importe]);   // cuenta de la tienda
    if (!empty($_POST['simular_fallo'])) { throw new RuntimeException('Fallo simulado a mitad de operación'); }
    $st = $pdo->prepare('SELECT id FROM cuentas WHERE titular = ? LIMIT 1');
    $st->execute([$d['usuario_id']]);
    $cuenta = $st->fetchColumn();
    $pdo->prepare('UPDATE cuentas SET saldo_cent = saldo_cent + ? WHERE id = ?')->execute([$importe, $cuenta]);
    $pdo->prepare('INSERT INTO movimientos (origen, destino, importe_cent, referencia) VALUES (3, ?, ?, ?)')
        ->execute([$cuenta, $importe, 'devolucion-' . $id . '-' . uniqid()]);
}
header('Location: devoluciones.php');
