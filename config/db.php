<?php
// =============================================================================
// Configuración de conexión a la base de datos (Laragon)
// =============================================================================
// Edita estos valores si tu entorno lo requiere.
// Por defecto en Laragon: host = localhost, usuario = root, sin contraseña.
$host     = 'localhost';
$dbname   = 'driver_local';
$username = 'root';
$password = ''; // Sin contraseña por defecto en Laragon
$charset  = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false, // Sentencias preparadas reales
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    // En entorno de desarrollo mostramos el error; en producción ocultar detalles.
    http_response_code(500);
    die('<div style="padding:20px;font-family:sans-serif;color:#7f1d1d;background:#fee2e2;border:1px solid #fecaca;">
         <strong>Error de conexión a la base de datos:</strong><br>' . htmlspecialchars($e->getMessage()) . 
         '<br><br>Verifica <code>config/db.php</code> y que MySQL esté corriendo en Laragon.</div>');
}

// =============================================================================
// URL base centralizada (funciona en localhost, 127.0.0.1 o IP LAN)
// =============================================================================
$httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

$appRealPath = realpath(__DIR__); // .../drive_local/config
$docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');

if ($appRealPath && $docRoot && strpos($appRealPath, $docRoot) === 0) {
    $rel = str_replace('\\', '/', substr($appRealPath, strlen($docRoot)));
    $basePath = rtrim(dirname($rel), '/'); // sube un nivel desde /config a /drive_local
} else {
    $basePath = '/drive_local'; // fallback
}

define('BASE_URL', $scheme . '://' . $httpHost . $basePath);
define('BASE_PATH', $basePath);
