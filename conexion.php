<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

// IDENTIDAD DEL PROYECTO 
define('SITE_NAME', 'UrbeActiva');
define('SITE_SLOGAN', 'Gestión de Incidencias Urbanas · ODS 11');
define('LOGO_PATH', 'assets/img/logo.png');

// CREDENCIALES DE MYSQL 
$db_host = getenv('DB_HOST') ?: '127.0.0.1';
$db_port = getenv('DB_PORT') ?: '3306';
$db_name = getenv('DB_NAME') ?: 'ensu_inegi';
$db_user = getenv('DB_USER') ?: 'root';
$db_pass = getenv('DB_PASSWORD') ?: 'P0kem@na'; // 
try {
    $pdo = new PDO(
        "mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4",
        $db_user,
        $db_pass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die(
        '<div style="font-family:sans-serif;max-width:600px;margin:2rem auto;padding:1.5rem;border:1px solid #fca5a5;background:#fef2f2;border-radius:10px;">'
        . '<h3>Error de conexión a MySQL</h3>'
        . '<p>Abre <code>conexion.php</code> y verifica <code>$db_user</code>, <code>$db_pass</code> y que hayas importado <code>database.sql</code>.</p>'
        . '<p><strong>Detalle:</strong> ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
        . '</div>'
    );
}

// Cifra automáticamente la contraseña del administrador inicial la primera vez que se ejecuta
try {
    $stInit = $pdo->prepare('SELECT id_admin FROM administrador WHERE password_hash = ?');
    $stInit->execute(['__SET_ON_FIRST_RUN__']);
    $pendientes = $stInit->fetchAll();
    if ($pendientes) {
        $updInit = $pdo->prepare('UPDATE administrador SET password_hash = ? WHERE id_admin = ?');
        $hashInicial = password_hash('Admin1234!', PASSWORD_DEFAULT);
        foreach ($pendientes as $adm) {
            $updInit->execute([$hashInicial, $adm['id_admin']]);
        }
    }
} catch (PDOException $ignored) {
    
}

// Catálogos de etiquetas
const ESTADOS = [
    'pendiente'  => 'Pendiente',
    'en_proceso' => 'En proceso',
    'resuelto'   => 'Resuelto',
];

const PRIORIDADES = [
    'baja'    => 'Baja',
    'media'   => 'Media',
    'alta'    => 'Alta',
    'critica' => 'Crítica',
];

// Escape HTML contra XSS
function e($texto) {
    return htmlspecialchars((string)($texto ?? ''), ENT_QUOTES, 'UTF-8');
}

// Control de sesión exclusiva del administrador
function es_admin() {
    return !empty($_SESSION['admin_id']);
}

// Protección CSRF para formularios POST
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verificar_csrf() {
    $enviado = $_POST['csrf_token'] ?? '';
    $sesion  = $_SESSION['csrf_token'] ?? '';
    if ($sesion === '' || !hash_equals($sesion, (string)$enviado)) {
        http_response_code(403);
        die('Solicitud no válida (token de seguridad incorrecto). Recarga la página e intenta de nuevo.');
    }
}

// Guardar imagen de evidencia de forma segura
function subir_foto($archivo) {
    if (!isset($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('No se pudo subir la imagen.');
    }
    if ($archivo['size'] > 5 * 1024 * 1024) {
        throw new Exception('La imagen no puede superar 5 MB.');
    }
    $ext = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        throw new Exception('Solo se permiten imágenes JPG, PNG o WEBP.');
    }
    if (@getimagesize($archivo['tmp_name']) === false) {
        throw new Exception('El archivo subido no es una imagen válida.');
    }

    $carpeta = __DIR__ . '/assets/uploads';
    if (!is_dir($carpeta)) {
        mkdir($carpeta, 0755, true);
    }
    $nombre = 'foto_' . bin2hex(random_bytes(8)) . '.' . $ext;
    move_uploaded_file($archivo['tmp_name'], "$carpeta/$nombre");
    return $nombre;
}
