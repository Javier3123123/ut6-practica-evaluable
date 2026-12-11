<?php
require __DIR__ . '/seguridad.php';
// PRÁCTICA «Securiza tu CRUD» · Devoluciones · detalle (versión SEGURA)
// ✅ R5: autorización por objeto: solo el propietario o un admin (404 + registro si no)
// ✅ R2: id validado como entero y todas las salidas escapadas con e()
$uid = requiere_login();
$id = id_o_404($_GET['id'] ?? null);
$st = pdo()->prepare('SELECT d.*, u.email, p.nombre AS producto, l.precio_cent
                      FROM devoluciones d JOIN usuarios u ON u.id = d.usuario_id
                      JOIN lineas_pedido l ON l.id = d.linea_id JOIN productos p ON p.id = l.producto_id
                      WHERE d.id = ?');
$st->execute([$id]);
// Requisito 5: el cliente solo ve las suyas; el admin (rol leído de la BD) ve todas.
// Ana con ?id=1 (de Luis) → 404 y línea «idor_bloqueado» en data/seguridad.log.
$d = exigir_propietario($st->fetch() ?: null, $uid, 'devolucion', $id, adminPuede: true);
// Importe en céntimos (enteros): sin errores de redondeo de float hasta el formateo final.
$reembolso = number_format($d['cantidad'] * $d['precio_cent'] / 100, 2, ',', '.');
?>
<!doctype html><meta charset="utf-8"><title>Devolución <?= e($d['id']) ?></title>
<h1>Devolución n.º <?= e($d['id']) ?></h1>
<ul>
  <li>Cliente: <?= e($d['email']) ?></li>
  <li>Producto: <?= e($d['producto']) ?> · <?= e($d['cantidad']) ?> uds. · reembolso <?= e($reembolso) ?> €</li>
  <li>Motivo: <?= e($d['motivo']) ?></li>
  <li>Estado: <?= e($d['estado']) ?></li>
</ul>
<p><a href="devoluciones.php">Volver</a></p>
