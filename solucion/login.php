<?php
require __DIR__ . '/seguridad.php';
// =============================================================================
// solucion/login.php · login seguro (E1, E7 y E8)
//  · consulta preparada (adiós a «' OR '1'='1»)
//  · claves con Argon2id; las MD5 heredadas se migran en el primer login correcto
//  · límite de intentos: 5 fallos → cuenta bloqueada 15 minutos (429)
//  · mensaje genérico (no revela si el email existe) y salida escapada
//  · token CSRF y nuevo id de sesión al entrar (fijación de sesión)
// =============================================================================
const MAX_INTENTOS   = 5;
const MINUTOS_BLOQUEO = 15;

$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verificar()) {
        terminar(419, 'La sesión ha caducado. Recarga la página e inténtalo de nuevo.');
    }
    $email = trim((string) ($_POST['email'] ?? ''));
    $clave = (string) ($_POST['clave'] ?? '');

    $st = pdo()->prepare('SELECT id, email, hash, intentos, bloqueado_hasta,
                                 (bloqueado_hasta IS NOT NULL AND bloqueado_hasta > NOW()) AS bloqueado
                          FROM usuarios WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();

    if ($u && $u['bloqueado']) {
        registrar_evento('login_bloqueado', ['email' => $email]);
        http_response_code(429);
        $mensaje = 'Demasiados intentos. Espera unos minutos y vuelve a probar.';
    } else {
        $ok = false;
        if ($u) {
            if (str_starts_with($u['hash'], '$')) {
                $ok = password_verify($clave, $u['hash']);
            } else {
                // Hash MD5 heredado: se compara en tiempo constante y se migra si es correcto.
                $ok = hash_equals($u['hash'], md5($clave));
            }
        } else {
            // Usuario inexistente: se calcula un Argon2id igualmente para tardar lo mismo
            // y no revelar por el tiempo de respuesta qué emails existen.
            password_hash($clave, PASSWORD_ARGON2ID);
        }

        if ($ok) {
            $nuevo = !str_starts_with($u['hash'], '$') || password_needs_rehash($u['hash'], PASSWORD_ARGON2ID)
                ? password_hash($clave, PASSWORD_ARGON2ID)
                : $u['hash'];
            pdo()->prepare('UPDATE usuarios SET hash = ?, intentos = 0, bloqueado_hasta = NULL WHERE id = ?')
                 ->execute([$nuevo, $u['id']]);
            session_regenerate_id(true);                  // id de sesión nuevo tras autenticarse
            $_SESSION = ['usuario_id' => (int) $u['id'], 'ultimo_uso' => time()];
            // El rol NO se guarda en la sesión: se lee de la BD en cada petición (requisito 5).
            registrar_evento('login_correcto', ['email' => $u['email']]);
            header('Location: devoluciones.php');
            exit;
        }

        if ($u) {
            // Cuenta el fallo; al llegar al máximo, bloquea y reinicia el contador.
            // OJO: MySQL evalúa el SET de izquierda a derecha, por eso bloqueado_hasta va
            // primero (usa el valor de intentos de antes de ponerlo a 0).
            pdo()->prepare('UPDATE usuarios
                            SET bloqueado_hasta = IF(intentos + 1 >= ?, NOW() + INTERVAL ? MINUTE, NULL),
                                intentos = IF(intentos + 1 >= ?, 0, intentos + 1)
                            WHERE id = ?')
                 ->execute([MAX_INTENTOS, MINUTOS_BLOQUEO, MAX_INTENTOS, $u['id']]);
        }
        registrar_evento('login_fallido', ['email' => $email]);
        http_response_code(401);
        $mensaje = 'Email o clave incorrectos.';
    }
}
?>
<!doctype html><meta charset="utf-8"><title>Login</title>
<h1>Acceso</h1>
<p><?= e($mensaje) ?></p>
<form method="post">
  <?= csrf_campo() ?>
  <input name="email" type="email" placeholder="email" required>
  <input name="clave" type="password" placeholder="clave" required>
  <button>Entrar</button>
</form>
