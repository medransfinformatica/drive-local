<?php
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';

requireRole('profesor');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Location: ' . BASE_URL . '/profesor/dashboard.php');
    exit;
}

// Validar CSRF desde POST
if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    header('Location: ' . BASE_URL . '/profesor/clase.php?error=csrf');
    exit;
}

$claseId = (int)($_POST['clase_id'] ?? 0);
$titulo = trim($_POST['titulo'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');

if ($claseId <= 0 || $titulo === '') {
    header('Location: ' . BASE_URL . '/profesor/clase.php?clase_id=' . $claseId . '&error=campos');
    exit;
}

// Verificar que la clase pertenezca al profesor logueado
$stmt = $pdo->prepare("SELECT id FROM clases WHERE id = ? AND profesor_id = ? LIMIT 1");
$stmt->execute([$claseId, currentUserId()]);
if (!$stmt->fetch()) {
    header('Location: ' . BASE_URL . '/profesor/dashboard.php?error=acceso_denegado');
    exit;
}

// Validar archivo subido (endpoint directo sin chunks - fallback)
if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
    $error = 'No se recibió el archivo.';
    switch ($_FILES['archivo']['error'] ?? UPLOAD_ERR_NO_FILE) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            $error = 'El archivo supera el tamaño máximo permitido.';
            break;
        case UPLOAD_ERR_PARTIAL:
            $error = 'El archivo se subió parcialmente.';
            break;
    }
    header('Location: ' . BASE_URL . '/profesor/clase.php?clase_id=' . $claseId . '&error=' . urlencode($error));
    exit;
}

$file = $_FILES['archivo'];

// Sin whitelist de extensiones ni MIME: se acepta cualquier formato.
// Seguridad: nombre único SIN extensión ejecutable (.bin) para evitar ejecución de scripts.
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$nombreUnico = uniqid('mat_', true) . '.bin'; // sin extensión original en el disco
$rutaRelativa = 'uploads/materiales/' . $nombreUnico;
$destino = __DIR__ . '/../' . $rutaRelativa;

if (!move_uploaded_file($file['tmp_name'], $destino)) {
    header('Location: ' . BASE_URL . '/profesor/clase.php?clase_id=' . $claseId . '&error=guardado');
    exit;
}

try {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($destino) ?: 'application/octet-stream';

    $stmt = $pdo->prepare("
        INSERT INTO materiales (clase_id, titulo, descripcion, nombre_original, ruta_archivo, tipo_mime, tamano)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $claseId,
        $titulo,
        $descripcion,
        $file['name'], // nombre_original conserva la extensión real (.dwg, .3dm, etc.)
        $rutaRelativa,
        $mime,
        (int)$file['size'],
    ]);

    header('Location: ' . BASE_URL . '/profesor/clase.php?clase_id=' . $claseId . '&success=material_subido');
    exit;
} catch (PDOException $e) {
    @unlink($destino);
    header('Location: ' . BASE_URL . '/profesor/clase.php?clase_id=' . $claseId . '&error=bd');
    exit;
}
