<?php
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';

// Se requiere sesión activa (cualquier rol autenticado)
requireAuth();

set_time_limit(0);
ignore_user_abort(true);

$tipoRaw = $_GET['tipo'] ?? ''; // 'material' o 'entrega'
$tipo = is_string($tipoRaw) ? $tipoRaw : '';
$idRaw = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$id = $idRaw === false ? 0 : $idRaw;
$usuarioId = currentUserId();
$rol = currentRole();

if ($id <= 0 || !in_array($tipo, ['material', 'entrega'], true)) {
    http_response_code(400);
    die('Parámetros inválidos.');
}

try {
    if ($tipo === 'material') {
        $stmt = $pdo->prepare("
            SELECT m.ruta_archivo, m.nombre_original, m.tipo_mime, c.profesor_id, c.id AS clase_id
            FROM materiales m
            JOIN clases c ON c.id = m.clase_id
            WHERE m.id = ?
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            http_response_code(404);
            die('Material no encontrado.');
        }

        $esProfesor = ($rol === 'profesor' && (int)$row['profesor_id'] === $usuarioId);
        $esEstudiante = ($rol === 'estudiante');

        if ($esEstudiante) {
            $stmt = $pdo->prepare("SELECT id FROM inscripciones WHERE clase_id = ? AND estudiante_id = ? LIMIT 1");
            $stmt->execute([$row['clase_id'], $usuarioId]);
            if (!$stmt->fetch()) {
                http_response_code(403);
                die('No tienes acceso a este material.');
            }
        } elseif (!$esProfesor) {
            http_response_code(403);
            die('Acceso denegado.');
        }

        $rutaRelativa = (string)($row['ruta_archivo'] ?? '');
        $nombreOriginal = (string)($row['nombre_original'] ?? '');
        $mime = (string)($row['tipo_mime'] ?? '');
    } else {
        $stmt = $pdo->prepare("
            SELECT e.ruta_archivo, e.nombre_original, e.tipo_mime, e.estudiante_id, c.profesor_id
            FROM entregas e
            JOIN clases c ON c.id = e.clase_id
            WHERE e.id = ?
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            http_response_code(404);
            die('Entrega no encontrada.');
        }

        $esProfesor = ($rol === 'profesor' && (int)$row['profesor_id'] === $usuarioId);
        $esEstudianteDueño = ($rol === 'estudiante' && (int)$row['estudiante_id'] === $usuarioId);

        if (!$esProfesor && !$esEstudianteDueño) {
            http_response_code(403);
            die('No tienes acceso a esta entrega.');
        }

        $rutaRelativa = (string)($row['ruta_archivo'] ?? '');
        $nombreOriginal = (string)($row['nombre_original'] ?? '');
        $mime = (string)($row['tipo_mime'] ?? '');
    }

    // Construir ruta absoluta y prevenir path traversal.
    // realpath() devuelve string|false: comprobar ambos antes de strpos()
    // para evitar TypeError con strict_types.
    $raiz = __DIR__ . '/../';
    $rutaAbsoluta = realpath($raiz . $rutaRelativa);
    $raizReal = realpath($raiz);

    if ($rutaAbsoluta === false || $raizReal === false) {
        http_response_code(403);
        die('Ruta de archivo no válida.');
    }

    $prefijoRaiz = rtrim($raizReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strpos($rutaAbsoluta, $prefijoRaiz) !== 0) {
        http_response_code(403);
        die('Ruta de archivo no válida.');
    }

    if (!is_file($rutaAbsoluta) || !is_readable($rutaAbsoluta)) {
        http_response_code(404);
        die('El archivo no existe en el servidor.');
    }

    // Descarga por streaming (buffer 8 KB) para no saturar RAM en archivos grandes
    $tamano = filesize($rutaAbsoluta);
    if ($tamano === false) {
        http_response_code(500);
        die('No se pudo leer el tamaño del archivo.');
    }

    while (ob_get_level()) {
        ob_end_clean();
    }

    // Nombre seguro para cabeceras: sin comillas ni CRLF (evita romper/inyectar headers)
    $nombreDescarga = str_replace(['"', "\r", "\n"], '', basename($nombreOriginal));
    if ($nombreDescarga === '') {
        $nombreDescarga = 'archivo';
    }

    header('Content-Type: ' . ($mime !== '' ? $mime : 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . $nombreDescarga . '"; filename*=UTF-8\'\'' . rawurlencode($nombreDescarga));
    header('Content-Length: ' . (int)$tamano);
    header('Cache-Control: no-cache, must-revalidate');
    header('Pragma: public');
    header('X-Content-Type-Options: nosniff');

    $handle = fopen($rutaAbsoluta, 'rb');
    if ($handle === false) {
        http_response_code(500);
        die('No se pudo abrir el archivo para descarga.');
    }

    $bufferSize = 8 * 1024; // 8 KB
    while (!feof($handle)) {
        $data = fread($handle, $bufferSize);
        if ($data === false) {
            break;
        }
        echo $data;
        flush();
    }
    fclose($handle);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    die('Error interno.');
}
