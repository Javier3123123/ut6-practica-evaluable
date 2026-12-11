<?php
require __DIR__ . '/seguridad.php';
// PRÁCTICA «Securiza tu CRUD» · Devoluciones · aprobar o rechazar (versión SEGURA)
// ✅ R3: solo POST y con token CSRF; ✅ R5: solo admin, con el rol leído de la BD (403)
// ✅ R1/R2: decisión en sentencia preparada y validada con lista blanca (422); id validado
// ✅ R4: estado + stock + dos cuentas + movimiento en UNA transacción, con rollBack en el catch
// ✅ R4: solo se resuelve si sigue pendiente: aprobar dos veces → 409 y un solo movimiento
$uid = requiere_login();
solo_post();      // Requisito 3: resolver modifica datos → solo POST (405)
exigir_csrf();    // y con el token de la sesión (419)
exigir_admin($uid);   // Requisito 5: rol leído de la BD, no de $_SESSION (403 + registro)
$id = id_o_404($_POST['id'] ?? null);
// Requisito 2: solo «aprobada» o «rechazada»; cualquier otro valor (p. ej. «cancelada» o «x») → 422.
$decision = lista_blanca($_POST['decision'] ?? null, DECISIONES_DEVOLUCION);
if ($decision === null) {
    terminar(422, 'Decisión no válida: debe ser aprobada o rechazada.');
}

const CUENTA_TIENDA = 3;   // bd/03: de esta cuenta sale el dinero de los reembolsos

$pdo = pdo();
// Requisito 4: todo o nada. Si cualquier paso falla (incluido simular_fallo), rollBack
// deshace también lo que ya se había escrito: ni el stock ni los saldos quedan a medias.
$pdo->beginTransaction();
try {
    // FOR UPDATE bloquea la fila hasta el commit: una segunda petición simultánea espera
    // aquí y, cuando entra, ya la ve resuelta (no hay carrera entre leer y escribir).
    $st = $pdo->prepare('SELECT d.id, d.usuario_id, d.cantidad, d.estado, l.producto_id, l.precio_cent
                         FROM devoluciones d JOIN lineas_pedido l ON l.id = d.linea_id
                         WHERE d.id = ? FOR UPDATE');
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) {
        $pdo->rollBack();
        terminar(404, 'No existe.');
    }

    // El cambio de estado lleva la condición «AND estado = 'pendiente'»: si ya estaba
    // aprobada, rechazada o cancelada no cambia ninguna fila → 409 Conflict.
    $st = $pdo->prepare("UPDATE devoluciones SET estado = ?, resuelta_por = ?, resuelta_en = NOW()
                         WHERE id = ? AND estado = 'pendiente'");
    $st->execute([$decision, $uid, $id]);
    if ($st->rowCount() !== 1) {
        $pdo->rollBack();
        registrar_evento('devolucion_ya_resuelta', ['id' => $id, 'estado' => $d['estado'], 'decision' => $decision]);
        terminar(409, 'Esta devolución ya no está pendiente (estado: ' . $d['estado'] . ').');
    }

    if ($decision === 'aprobada') {
        $importe = (int) $d['cantidad'] * (int) $d['precio_cent'];   // céntimos: enteros, sin float

        // 1) Se reponen las existencias.
        $pdo->prepare('UPDATE productos SET stock = stock + ? WHERE id = ?')
            ->execute([$d['cantidad'], $d['producto_id']]);

        // 2) Sale de la cuenta de la tienda (el CHECK saldo_cent >= 0 impide dejarla en negativo).
        $pdo->prepare('UPDATE cuentas SET saldo_cent = saldo_cent - ? WHERE id = ?')
            ->execute([$importe, CUENTA_TIENDA]);

        // Se mantiene para poder probar la transacción (tabla de ataques de la práctica).
        if (!empty($_POST['simular_fallo'])) {
            throw new RuntimeException('Fallo simulado a mitad de operación');
        }

        // 3) Entra en la cuenta del cliente.
        $st = $pdo->prepare('SELECT id FROM cuentas WHERE titular = ? ORDER BY id LIMIT 1 FOR UPDATE');
        $st->execute([$d['usuario_id']]);
        $cuenta = $st->fetchColumn();
        if ($cuenta === false) {
            throw new RuntimeException("El cliente {$d['usuario_id']} no tiene cuenta para el reembolso");
        }
        $pdo->prepare('UPDATE cuentas SET saldo_cent = saldo_cent + ? WHERE id = ?')
            ->execute([$importe, $cuenta]);

        // 4) Movimiento con referencia FIJA por devolución (antes llevaba uniqid()):
        //    movimientos.referencia es UNIQUE, así que la BD tampoco admite un segundo reembolso.
        $pdo->prepare('INSERT INTO movimientos (origen, destino, importe_cent, referencia) VALUES (?, ?, ?, ?)')
            ->execute([CUENTA_TIENDA, $cuenta, $importe, 'devolucion-' . $id]);
    }

    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();                 // deshace estado, stock y saldos
    }
    if ($ex instanceof PDOException && ($t = traducir_error_bd($ex))) {
        terminar($t[0], $t[2]);           // restricción conocida → mensaje para el usuario
    }
    throw $ex;                            // el resto → 500 genérico y detalle en data/seguridad.log
}

registrar_evento('devolucion_resuelta', ['id' => $id, 'decision' => $decision]);
header('Location: devoluciones.php');
