<?php
require __DIR__ . '/seguridad.php';
// PRÁCTICA «Securiza tu CRUD» · Devoluciones · listado (versión SEGURA)
// ✅ R1: estado como parámetro (?) y orden con lista blanca ORDENES_DEVOLUCION
// ✅ R5: el rol se lee de la base de datos (es_admin), no de $_SESSION
// ✅ R2: todas las salidas escapadas con e() (el <script> del motivo se ve como texto)
// ✅ R3: «Cancelar» y «Resolver» son formularios POST con token CSRF; sesión segura de seguridad.php
$uid = requiere_login();
$esAdmin = es_admin($uid);   // Requisito 5: el cliente ve solo las suyas; el admin, todas
// Requisito 1: estado validado con lista blanca (un valor raro se ignora = «todos»)
// y ORDER BY elegido de una lista blanca: el usuario nunca escribe SQL.
$estado = lista_blanca($_GET['estado'] ?? '', ESTADOS_DEVOLUCION, '');
$orden  = lista_blanca($_GET['orden'] ?? '', array_keys(ORDENES_DEVOLUCION), 'recientes');

$sql = 'SELECT d.id, d.usuario_id, d.cantidad, d.motivo, d.estado, d.creada_en, u.email, p.nombre AS producto
        FROM devoluciones d
        JOIN usuarios u ON u.id = d.usuario_id
        JOIN lineas_pedido l ON l.id = d.linea_id
        JOIN productos p ON p.id = l.producto_id
        WHERE 1 = 1';
$params = [];
if (!$esAdmin) { $sql .= ' AND d.usuario_id = ?'; $params[] = $uid; }
if ($estado !== '') { $sql .= ' AND d.estado = ?'; $params[] = $estado; }
$sql .= ' ORDER BY ' . ORDENES_DEVOLUCION[$orden][1];   // fragmento fijo del servidor, no del usuario
$st = pdo()->prepare($sql);
$st->execute($params);
$devoluciones = $st->fetchAll();
?>
<!doctype html><meta charset="utf-8"><title>Devoluciones</title>
<h1>Devoluciones</h1>
<form method="post" action="logout.php"><?= csrf_campo() ?><button>Cerrar sesión</button></form>
<p><a href="devolucion_nueva.php">Solicitar una devolución</a></p>
<form method="get">
  <!-- Las opciones salen de las mismas listas blancas que valida el servidor -->
  Estado: <select name="estado">
    <option value="">todos</option>
    <?php foreach (ESTADOS_DEVOLUCION as $op): ?>
      <option<?= $op === $estado ? ' selected' : '' ?>><?= e($op) ?></option>
    <?php endforeach; ?>
  </select>
  Orden: <select name="orden">
    <?php foreach (ORDENES_DEVOLUCION as $clave => [$texto]): ?>
      <option value="<?= e($clave) ?>"<?= $clave === $orden ? ' selected' : '' ?>><?= e($texto) ?></option>
    <?php endforeach; ?>
  </select>
  <button>Filtrar</button>
</form>
<p>Filtro: <?= e($estado === '' ? 'todos' : $estado) ?></p>
<table border="1" cellpadding="4">
  <tr><th>N.º</th><th>Cliente</th><th>Producto</th><th>Uds.</th><th>Motivo</th><th>Estado</th><th></th></tr>
  <?php foreach ($devoluciones as $d): ?>
  <tr>
    <!-- Requisito 2: TODO lo que viene de la BD se escapa (el motivo de Luis lleva un <script>) -->
    <td><a href="devolucion_ver.php?id=<?= e($d['id']) ?>"><?= e($d['id']) ?></a></td>
    <td><?= e($d['email']) ?></td>
    <td><?= e($d['producto']) ?></td>
    <td><?= e($d['cantidad']) ?></td>
    <td><?= e($d['motivo']) ?></td>
    <td><?= e($d['estado']) ?></td>
    <td>
      <?php if ($d['estado'] === 'pendiente'): ?>
        <?php if ((int) $d['usuario_id'] === $uid): ?>
          <!-- Requisito 3: cancelar ya no es un enlace GET, sino un POST con token CSRF.
               Requisito 5: solo se ofrece al propietario (y el servidor lo vuelve a comprobar). -->
          <form method="post" action="devolucion_cancelar.php" style="display:inline">
            <?= csrf_campo() ?>
            <input type="hidden" name="id" value="<?= e($d['id']) ?>">
            <button>Cancelar</button>
          </form>
        <?php endif; ?>
        <?php if ($esAdmin): ?>
          <form method="post" action="devolucion_resolver.php" style="display:inline">
            <?= csrf_campo() ?>
            <input type="hidden" name="id" value="<?= e($d['id']) ?>">
            <button name="decision" value="aprobada">Aprobar</button>
            <button name="decision" value="rechazada">Rechazar</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
