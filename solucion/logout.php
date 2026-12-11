<?php
require __DIR__ . '/seguridad.php';
// Cerrar sesión: solo por POST y con token (un <img src="logout.php"> en otra web no te echa).
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    terminar(405, 'Método no permitido.');
}
if (!csrf_verificar()) {
    terminar(419, 'La sesión ha caducado. Recarga la página.');
}
registrar_evento('logout');
$_SESSION = [];
session_regenerate_id(true);
session_destroy();
header('Location: login.php');
