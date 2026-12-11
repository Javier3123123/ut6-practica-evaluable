<?php
require __DIR__ . '/seguridad.php';
// PRÁCTICA «Securiza tu CRUD» · Devoluciones · cancelar (versión INICIAL, vulnerable A PROPÓSITO)
// ❌ modifica datos con un GET (basta un <img src="…"> en otra web: CSRF)
// ✅ R1: id en sentencia preparada
// ❌ no comprueba de quién es ni en qué estado está (se cancela una ya aprobada o la de otro)
if (!isset($_SESSION['usuario_id'])) { http_response_code(401); exit('Inicia sesión'); }
$id = $_GET['id'] ?? 0;
// Requisito 1: sentencia preparada; el id viaja aparte del SQL.
pdo()->prepare("UPDATE devoluciones SET estado = 'cancelada' WHERE id = ?")->execute([$id]);
header('Location: devoluciones.php');
