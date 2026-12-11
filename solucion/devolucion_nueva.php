<?php
require __DIR__ . '/seguridad.php';
// PRÁCTICA «Securiza tu CRUD» · Devoluciones · alta (versión SEGURA)
// ✅ R3: formulario con token CSRF (419 sin token) y sesión segura
// ✅ R2: la línea tiene que ser de un pedido del cliente (si no, 404)
// ✅ R2: unidades entre 1 y las que le quedan por devolver; motivo de 10 a 300 caracteres (422 por campo)
// ✅ R4: una sola solicitud pendiente por línea (UNIQUE de bd/04, error traducido → 409)
// ✅ R2: todas las salidas escapadas con e()
$uid = requiere_login();

// Líneas de pedido DEL CLIENTE con las unidades que aún puede devolver
// (compradas menos las ya pedidas en devoluciones pendientes o aprobadas).
function lineas_del_cliente(int $uid): array
{
    $st = pdo()->prepare(
        "SELECT l.id, p.nombre, l.cantidad, pe.creado_en,
                l.cantidad - COALESCE((SELECT SUM(d.cantidad) FROM devoluciones d
                                       WHERE d.linea_id = l.id AND d.estado IN ('pendiente', 'aprobada')), 0) AS quedan
         FROM lineas_pedido l
         JOIN pedidos pe ON pe.id = l.pedido_id
         JOIN productos p ON p.id = l.producto_id
         WHERE pe.usuario_id = ?
         ORDER BY pe.creado_en DESC, l.id");
    $st->execute([$uid]);
    return array_column($st->fetchAll(), null, 'id');   // indexadas por id de línea
}

$lineas  = lineas_del_cliente($uid);
$errores = [];
$mensaje = '';
$motivo  = '';
$cantidadTxt = '1';
$lineaId = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();    // Requisito 3: sin token → 419 antes de tocar nada
    // Línea: entero y de un pedido de este cliente. Si es de otro: 404 (no se confirma que exista).
    $lineaId = entero($_POST['linea'] ?? null, 1, PHP_INT_MAX);
    if ($lineaId === null) {
        $errores['linea'] = 'Elige un producto de la lista.';
    } elseif (!isset($lineas[$lineaId])) {
        registrar_evento('devolucion_linea_ajena', ['linea' => $lineaId]);
        terminar(404, 'Esa línea de pedido no existe.');
    }

    // Unidades: entre 1 y las que le quedan por devolver de esa línea.
    $cantidadTxt = is_string($_POST['cantidad'] ?? null) ? $_POST['cantidad'] : '';
    $quedan = isset($lineaId, $lineas[$lineaId]) ? (int) $lineas[$lineaId]['quedan'] : 0;
    $cantidad = entero($_POST['cantidad'] ?? null, 1, max(1, $quedan));
    if ($quedan < 1 && !isset($errores['linea'])) {
        $errores['cantidad'] = 'Ya no quedan unidades de este producto por devolver.';
    } elseif ($cantidad === null) {
        $errores['cantidad'] = 'Las unidades deben ser un número entero entre 1 y ' . max(1, $quedan) . '.';
    }

    // Motivo: texto de 10 a 300 caracteres (mb_strlen cuenta caracteres, no bytes).
    $motivo = is_string($_POST['motivo'] ?? null) ? trim($_POST['motivo']) : '';
    $largo = mb_strlen($motivo);
    if ($largo < MOTIVO_MIN || $largo > MOTIVO_MAX) {
        $errores['motivo'] = 'El motivo debe tener entre ' . MOTIVO_MIN . ' y ' . MOTIVO_MAX . ' caracteres.';
    }

    if ($errores) {
        http_response_code(422);                          // datos con formato correcto pero no válidos
    } else {
        try {
            pdo()->prepare('INSERT INTO devoluciones (linea_id, usuario_id, cantidad, motivo) VALUES (?, ?, ?, ?)')
                 ->execute([$lineaId, $uid, $cantidad, $motivo]);
            registrar_evento('devolucion_creada', ['id' => (int) pdo()->lastInsertId(), 'linea' => $lineaId]);
            $mensaje = 'Solicitud n.º ' . pdo()->lastInsertId() . ' registrada.';
            $lineas = lineas_del_cliente($uid);          // actualiza las unidades que quedan
            $motivo = '';
            $cantidadTxt = '1';
        } catch (PDOException $ex) {
            // Requisito 4: si salta una restricción de bd/04 (p. ej. ya hay una pendiente de
            // esta línea), el usuario ve un mensaje claro en su campo, no el error de MySQL.
            $t = traducir_error_bd($ex) ?? throw $ex;
            http_response_code($t[0]);
            $errores[$t[1]] = $t[2];
        }
    }
}
?>
<!doctype html><meta charset="utf-8"><title>Nueva devolución</title>
<h1>Solicitar una devolución</h1>
<p><?= e($mensaje) ?></p>
<form method="post">
  <?= csrf_campo() ?>
  <p>Producto: <select name="linea">
    <?php foreach ($lineas as $l): ?>
      <option value="<?= e($l['id']) ?>"<?= $lineaId === (int) $l['id'] ? ' selected' : '' ?>>
        <?= e($l['nombre']) ?> (compraste <?= e($l['cantidad']) ?>, quedan <?= e($l['quedan']) ?> por devolver, <?= e($l['creado_en']) ?>)
      </option>
    <?php endforeach; ?>
  </select> <strong><?= e($errores['linea'] ?? '') ?></strong></p>
  <p>Unidades: <input name="cantidad" type="number" min="1" value="<?= e($cantidadTxt) ?>">
     <strong><?= e($errores['cantidad'] ?? '') ?></strong></p>
  <p>Motivo: <textarea name="motivo" minlength="<?= MOTIVO_MIN ?>" maxlength="<?= MOTIVO_MAX ?>" required><?= e($motivo) ?></textarea>
     <strong><?= e($errores['motivo'] ?? '') ?></strong></p>
  <button>Solicitar</button>
</form>
<p><a href="devoluciones.php">Volver</a></p>
