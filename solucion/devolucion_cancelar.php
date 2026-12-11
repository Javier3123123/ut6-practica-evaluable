<?php
require __DIR__ . '/seguridad.php';
// PRÁCTICA «Securiza tu CRUD» · Devoluciones · cancelar (versión SEGURA)
// ✅ R3: solo POST (405 con GET) y con token CSRF (419 sin token)
// ✅ R1: id en sentencia preparada
// ❌ no comprueba de quién es ni en qué estado está (se cancela una ya aprobada o la de otro)
$uid = requiere_login();
solo_post();      // devolucion_cancelar.php?id=1 en la barra de direcciones o en un <img> → 405
exigir_csrf();    // un formulario de otra web no conoce el token → 419
$id = id_o_404($_POST['id'] ?? null);
// Requisito 1: sentencia preparada; el id viaja aparte del SQL.
pdo()->prepare("UPDATE devoluciones SET estado = 'cancelada' WHERE id = ?")->execute([$id]);
header('Location: devoluciones.php');
