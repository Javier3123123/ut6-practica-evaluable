<?php
require __DIR__ . '/seguridad.php';
// PRÁCTICA «Securiza tu CRUD» · Devoluciones · cancelar (versión SEGURA)
// ✅ R3: solo POST (405 con GET) y con token CSRF (419 sin token)
// ✅ R1: id en sentencia preparada
// ✅ R4: solo se cancela si sigue pendiente (409 si no)
// ❌ no comprueba de quién es (se cancela la de otro)
$uid = requiere_login();
solo_post();      // devolucion_cancelar.php?id=1 en la barra de direcciones o en un <img> → 405
exigir_csrf();    // un formulario de otra web no conoce el token → 419
$id = id_o_404($_POST['id'] ?? null);
// Requisito 1: sentencia preparada; el id viaja aparte del SQL.
// Requisito 4: solo se cancela si sigue pendiente (una aprobada ya se reembolsó).
$st = pdo()->prepare("UPDATE devoluciones SET estado = 'cancelada' WHERE id = ? AND estado = 'pendiente'");
$st->execute([$id]);
if ($st->rowCount() !== 1) {
    terminar(409, 'Esta devolución ya no está pendiente y no se puede cancelar.');
}
registrar_evento('devolucion_cancelada', ['id' => $id]);
header('Location: devoluciones.php');
