<?php
// =============================================================================
// solucion/seguridad.php · funciones reutilizables de la versión segura (UT6)
// Cada página de solucion/ empieza con: require __DIR__ . '/seguridad.php';
// Aquí vive todo lo común para no copiar el mismo código en cada página.
// =============================================================================
declare(strict_types=1);

// --- Errores (UT6 4.3) --------------------------------------------------------
// El usuario nunca ve trazas ni rutas (dan pistas al atacante): se registran.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

const RUTA_LOG = __DIR__ . '/../data/seguridad.log';   // data/ tiene .htaccess: no se sirve por URL

// --- Registro de eventos de seguridad (A09: fallos de registro y monitorización)
// Una línea por evento: fecha, evento, usuario, IP y contexto en JSON.
// Nunca se registran claves ni tokens.
function registrar_evento(string $evento, array $ctx = []): void
{
    $linea = sprintf(
        "%s\t%s\tusuario=%s\tip=%s\t%s\n",
        date('c'),
        $evento,
        $_SESSION['usuario_id'] ?? '-',
        $_SERVER['REMOTE_ADDR'] ?? 'cli',
        json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
    file_put_contents(RUTA_LOG, $linea, FILE_APPEND | LOCK_EX);
}

// --- Respuesta de error y fin -------------------------------------------------
// Un único sitio para cortar la petición con su código HTTP (401, 403, 404, 409…).
function terminar(int $codigo, string $mensaje): never
{
    http_response_code($codigo);
    echo '<!doctype html><meta charset="utf-8"><title>', $codigo, '</title>',
         '<p>', e($mensaje), '</p><p><a href="devoluciones.php">Volver</a></p>';
    exit;
}

// Cualquier excepción no capturada: 500 genérico al usuario y detalle en el log.
set_exception_handler(function (Throwable $ex): void {
    registrar_evento('error_interno', [
        'tipo' => get_class($ex), 'mensaje' => $ex->getMessage(),
        'fichero' => basename($ex->getFile()), 'linea' => $ex->getLine(),
    ]);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!doctype html><meta charset="utf-8"><p>Se ha producido un error. Inténtalo más tarde.</p>';
});

// --- Escapado de salida (XSS, UT6 3.1) ----------------------------------------
// ENT_QUOTES escapa también comillas: sirve dentro de atributos value="…".
function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// --- Credenciales fuera del código (E9) ----------------------------------------
// solucion/.env no se sube a Git (.gitignore) ni se sirve por URL (.htaccess).
function env(string $clave): string
{
    static $vars = null;
    if ($vars === null) {
        $ruta = __DIR__ . '/.env';
        $vars = is_readable($ruta) ? (parse_ini_file($ruta, false, INI_SCANNER_RAW) ?: []) : [];
    }
    if (!array_key_exists($clave, $vars)) {
        throw new RuntimeException("Falta la variable $clave en solucion/.env");
    }
    return (string) $vars[$clave];
}

// --- Conexión PDO ---------------------------------------------------------------
// Usuario ut6_app con permisos mínimos (no root), excepciones activadas y
// sentencias preparadas REALES (EMULATE_PREPARES=false): el dato nunca se mezcla con el SQL.
function pdo(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', env('DB_HOST'), (int) env('DB_PORT'), env('DB_NAME'));
        $pdo = new PDO($dsn, env('DB_USER'), env('DB_PASS'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

// --- Cabeceras de seguridad ------------------------------------------------------
// CSP sin scripts: aunque se colara un <script>, el navegador no lo ejecutaría (defensa en profundidad).
if (!headers_sent()) {
    header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self' 'unsafe-inline'; object-src 'none'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');                     // evita clickjacking en navegadores antiguos
    header('Referrer-Policy: same-origin');
}

// --- Sesión segura (UT6 3.2) -------------------------------------------------------
// HttpOnly: JavaScript no puede leer la cookie. SameSite=Strict: no viaja en peticiones
// desde otras webs (primera barrera contra CSRF). strict_mode: rechaza IDs inventados
// (fijación de sesión). Nombre propio para no mezclarla con la sesión de inicial/.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
session_name('UT6SOLSESS');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

// Caducidad por inactividad: 30 minutos.
const SESION_INACTIVIDAD = 1800;
if (isset($_SESSION['ultimo_uso']) && time() - $_SESSION['ultimo_uso'] > SESION_INACTIVIDAD) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['ultimo_uso'] = time();

// --- CSRF (E4) ----------------------------------------------------------------------
// Token aleatorio por sesión; cada formulario POST lo lleva en un campo oculto y el
// servidor lo compara en tiempo constante. Una web ajena no puede leerlo ni adivinarlo.
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verificar(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && is_string($_POST['csrf'])
        && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

// Corta con 419 si la petición POST no trae el token de la sesión.
function exigir_csrf(): void
{
    if (!csrf_verificar()) {
        registrar_evento('csrf_rechazado', ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        terminar(419, 'La sesión ha caducado o el formulario no es válido. Recarga la página.');
    }
}

// Las acciones que modifican datos solo se aceptan por POST: un enlace o un
// <img src="…"> en otra web hacen GET, así que con GET se responde 405.
function solo_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        terminar(405, 'Método no permitido: esta acción solo se acepta por POST.');
    }
}

// --- Listas blancas (UT6 1.x y 3.3) --------------------------------------------------
// Solo se acepta un valor que esté en la lista; cualquier otra cosa se sustituye por el
// valor por defecto. Sirve para lo que NO se puede parametrizar (ORDER BY) y para campos
// con un conjunto cerrado de valores (estado, decisión).
function lista_blanca(mixed $valor, array $permitidos, ?string $defecto = null): ?string
{
    return is_string($valor) && in_array($valor, $permitidos, true) ? $valor : $defecto;
}

// --- Validación de enteros ------------------------------------------------------------
// Devuelve el entero si es un número entero dentro del rango; si no, null.
// ("3abc", "-3", "1.5" o un array no pasan).
function entero(mixed $valor, int $min, int $max): ?int
{
    $n = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    return $n === false ? null : $n;
}

// Id de una URL o formulario: entero positivo o 404 (no se distingue «mal formado» de «no existe»).
function id_o_404(mixed $valor): int
{
    return entero($valor, 1, PHP_INT_MAX) ?? terminar(404, 'No existe.');
}

// --- Devoluciones: valores permitidos ---------------------------------------------------
// Los mismos que exige el CHECK de bd/04_restricciones_devoluciones.sql.
const ESTADOS_DEVOLUCION = ['pendiente', 'aprobada', 'rechazada', 'cancelada'];

// Lo único que puede decidir el administrador al resolver.
const DECISIONES_DEVOLUCION = ['aprobada', 'rechazada'];

// Longitud del motivo (igual que el CHECK de bd/04).
const MOTIVO_MIN = 10;
const MOTIVO_MAX = 300;

// --- Errores de la base de datos traducidos (requisito 4) -----------------------------
// Las restricciones de bd/04 tienen nombre: se busca en el mensaje de MySQL/MariaDB y se
// devuelve [código HTTP, campo, mensaje para el usuario]. El mensaje técnico va al log,
// nunca a la pantalla. Si no es una restricción conocida, null (el llamador la relanza → 500).
function traducir_error_bd(PDOException $ex): ?array
{
    $conocidas = [
        'chk_devoluciones_cantidad'       => [422, 'cantidad', 'Las unidades deben ser al menos 1.'],
        'chk_devoluciones_estado'         => [422, 'estado',   'Estado de la devolución no permitido.'],
        'chk_devoluciones_motivo'         => [422, 'motivo',   'El motivo debe tener entre ' . MOTIVO_MIN . ' y ' . MOTIVO_MAX . ' caracteres.'],
        'uq_devoluciones_linea_pendiente' => [409, 'linea',    'Ya tienes una solicitud pendiente para este producto. Espera a que se resuelva o cancélala.'],
        'referencia'                      => [409, 'id',       'Esta devolución ya se había reembolsado.'],
    ];
    if (($ex->errorInfo[0] ?? $ex->getCode()) !== '23000') {   // 23000 = violación de integridad
        return null;
    }
    foreach ($conocidas as $nombre => $traduccion) {
        if (str_contains($ex->getMessage(), $nombre)) {
            registrar_evento('restriccion_bd', ['restriccion' => $nombre]);
            return $traduccion;
        }
    }
    return null;
}

// Órdenes del listado: el usuario elige una CLAVE; el fragmento SQL lo pone el servidor.
// Un ORDER BY no admite parámetros (?), por eso se usa esta lista blanca.
// clave => [texto del desplegable, fragmento ORDER BY]. Añadir un orden = añadir una línea.
const ORDENES_DEVOLUCION = [
    'recientes' => ['más recientes', 'd.creada_en DESC, d.id DESC'],
    'producto'  => ['producto',      'p.nombre ASC, d.id DESC'],
    'estado'    => ['estado',        'd.estado ASC, d.id DESC'],
];

// --- Autenticación ---------------------------------------------------------------
// Devuelve el id del usuario con sesión iniciada o corta con 401.
function requiere_login(): int
{
    if (empty($_SESSION['usuario_id'])) {
        terminar(401, 'Inicia sesión.');
    }
    return (int) $_SESSION['usuario_id'];
}

// --- Autorización (requisito 5, E8) -------------------------------------------------
// El rol se lee de la BASE DE DATOS en cada petición, nunca de $_SESSION: si a alguien
// le quitan el rol de admin, deja de serlo al instante, y no se puede «fabricar» en la sesión.
function es_admin(int $uid): bool
{
    static $cache = [];                    // una consulta por petición como mucho
    if (!isset($cache[$uid])) {
        $st = pdo()->prepare('SELECT rol FROM usuarios WHERE id = ?');
        $st->execute([$uid]);
        $cache[$uid] = $st->fetchColumn() === 'admin';
    }
    return $cache[$uid];
}

// Solo administración: si no lo es, 403 y queda en el registro.
function exigir_admin(int $uid): void
{
    if (!es_admin($uid)) {
        registrar_evento('acceso_denegado_admin', ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        terminar(403, 'Solo administración.');
    }
}

// Autorización por objeto: si el recurso no es del usuario (y no es admin cuando se
// permite), 404 como si no existiera — así no se confirma qué ids existen — y se registra
// el intento (un IDOR suele ser alguien recorriendo ids).
function exigir_propietario(?array $recurso, int $uid, string $tipo, int $id, bool $adminPuede = false): array
{
    $esSuyo = $recurso && (int) $recurso['usuario_id'] === $uid;
    if (!$esSuyo && !($recurso && $adminPuede && es_admin($uid))) {
        if ($recurso) {
            registrar_evento('idor_bloqueado', ['recurso' => $tipo, 'id' => $id, 'propietario' => (int) $recurso['usuario_id']]);
        }
        terminar(404, 'No existe.');
    }
    return $recurso;
}
