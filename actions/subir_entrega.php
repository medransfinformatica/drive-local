<?php
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';

requireRole('estudiante');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Location: ' . BASE_URL . '/estudiante/dashboard.php');
    exit;
}

csrfCheck();

$claseId = (int)($_POST['clase_id'] ?? 0);
$estudianteId = currentUserId();
$titulo = trim($_POST['titulo'] ?? '');
$comentario = trim($_POST['comentario'] ?? '');

if ($claseId <= 0 || $titulo === '') {
    header('Location: ' . BASE_URL . '/estudiante/clase.php?id=' . $claseId . '&error=campos');
    exit;
}

// Verificar que el estudiante esté inscrito en la clase
$stmt = $pdo->prepare("SELECT id FROM inscripciones WHERE clase_id = ? AND estudiante_id = ? LIMIT 1");
$stmt->execute([$claseId, $estudianteId]);
if (!$stmt->fetch()) {
    header('Location: ' . BASE_URL . '/estudiante/dashboard.php?error=no_inscrito');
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
    header('Location: ' . BASE_URL . '/estudiante/clase.php?id=' . $claseId . '&error=' . urlencode($error));
    exit;
}

$file = $_FILES['archivo'];

// Sin whitelist de extensiones ni MIME: se acepta cualquier formato.
// Seguridad: nombre único SIN extensión ejecutable (.bin).
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$nombreUnico = uniqid('ent_', true) . '.bin';
$rutaRelativa = 'uploads/entregas/' . $nombreUnico;
$destino = __DIR__ . '/../' . $rutaRelativa;

if (!move_uploaded_file($file['tmp_name'], $destino)) {
    header('Location: ' . BASE_URL . '/estudiante/clase.php?id=' . $claseId . '&error=guardado');
    exit;
}

try {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($destino) ?: 'application/octet-stream';

    $stmt = $pdo->prepare("
        INSERT INTO entregas (clase_id, estudiante_id, titulo, comentario, nombre_original, ruta_archivo, tipo_mime, tamano)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $claseId,
        $estudianteId,
        $titulo,
        $comentario,
        $file['name'], // nombre_original conserva la extensión real
        $rutaRelativa,
        $mime,
        (int)$file['size'],
    ]);

    header('Location: ' . BASE_URL . '/estudiante/clase.php?id=' . $claseId . '&success=entrega_enviada');
    exit;
} catch (PDOException $e) {
    @unlink($destino);
    header('Location: ' . BASE_URL . '/estudiante/clase.php?id=' . $claseId . '&error=bd');
    exit;
}
