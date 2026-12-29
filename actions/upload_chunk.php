<?php
declare(strict_types=1);

// Garantizar buffer de salida y respuesta JSON limpia incluso ante errores
// fatales inesperados (evita que se imprima HTML dentro del toast).
ob_start();
ini_set('display_errors', '0');

register_shutdown_function(static function (): void {
    $lastError = error_get_last();
    if ($lastError === null) {
        return;
    }
    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if (!in_array($lastError['type'], $fatalTypes, true)) {
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'ok' => false,
        'error' => 'Error interno del servidor al procesar el fragmento.',
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
});

/**
 * Emite una respuesta JSON limpia (sin HTML ni warnings) y termina la ejecución.
 */
function respondJson(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    if (ob_get_level() > 0) {
        ob_clean();
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/**
 * Devuelve el mapa [columna => true] con las columnas reales de una tabla
 * (cacheado durante la petición). Solo permite las tablas de archivos.
 *
 * @return array<string, bool>
 */
function columnasRealesDeTabla(PDO $pdo, string $tabla): array
{
    static $cache = [];

    if (!in_array($tabla, ['materiales', 'entregas'], true)) {
        throw new InvalidArgumentException('Tabla no permitida: ' . $tabla);
    }

    if (!array_key_exists($tabla, $cache)) {
        $stmt = $pdo->prepare("
            SELECT COLUMN_NAME
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
        ");
        $stmt->execute([$tabla]);
        $nombres = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $cache[$tabla] = array_fill_keys($nombres, true);
    }

    return $cache[$tabla];
}

/**
 * Inserta un registro de archivo usando SOLO columnas que existen realmente en
 * la tabla. Si una instalación local aún no ejecutó migrations/add_entregas_meta.sql
 * y faltan tipo_mime/tamano, esas columnas se omiten en lugar de fallar con
 * SQLSTATE[42S22]: Column not found: 1054 Unknown column 'tipo_mime'.
 *
 * @param array<string, mixed> $datosBase Columnas obligatorias => valor
 * @return string[] Columnas opcionales omitidas (p. ej. ['tipo_mime', 'tamano'])
 */
function insertarArchivoEnTabla(PDO $pdo, string $tabla, array $datosBase, ?string $mime, int $tamano): array
{
    $columnasTabla = columnasRealesDeTabla($pdo, $tabla);
    $columnas = [];
    $valores = [];

    foreach ($datosBase as $columna => $valor) {
        if (!isset($columnasTabla[$columna])) {
            throw new RuntimeException(
                "La tabla '{$tabla}' no tiene la columna requerida '{$columna}'. "
                . 'Ejecuta migrations/add_entregas_meta.sql o revisa database.sql.'
            );
        }
        $columnas[] = $columna;
        $valores[] = $valor;
    }

    $omitidas = [];
    foreach (['tipo_mime' => $mime, 'tamano' => $tamano] as $columna => $valor) {
        if (isset($columnasTabla[$columna])) {
            $columnas[] = $columna;
            $valores[] = $valor;
        } else {
            $omitidas[] = $columna;
        }
    }

    $sql = 'INSERT INTO `' . $tabla . '` (`' . implode('`, `', $columnas) . '`) VALUES ('
        . implode(', ', array_fill(0, count($columnas), '?')) . ')';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($valores);

    return $omitidas;
}

// =============================================================================
// Endpoint de subida por fragmentos (Chunked Upload)
// Permite subir archivos de cualquier tamaño (AutoCAD, Rhino, 3D, etc.)
// sin depender de upload_max_filesize de PHP.
// =============================================================================

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';

set_time_limit(0);
ignore_user_abort(true);

// -------------------------------------------------------------------------
// 1. Exigir método POST
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respondJson(['ok' => false, 'error' => 'Método no permitido. Se requiere POST.'], 405);
}

// -------------------------------------------------------------------------
// 2. Detección de límite de servidor (post_max_size / upload_max_filesize)
//    Si hay cuerpo pero no llegaron ni $_POST ni $_FILES, PHP no pudo
//    parsear el multipart/form-data (probablemente excede post_max_size).
// -------------------------------------------------------------------------
$contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 0 && empty($_POST) && empty($_FILES)) {
    respondJson([
        'ok' => false,
        'error' => 'El cuerpo de la petición supera los límites del servidor (post_max_size / upload_max_filesize). Revisa php.ini de Laragon o usa chunks más pequeños.',
        'received_keys' => ['post' => [], 'files' => []],
    ], 413);
}

// -------------------------------------------------------------------------
// 3. Validar CSRF (token via $_POST o header X-CSRF-TOKEN)
// -------------------------------------------------------------------------
csrfCheck();

// -------------------------------------------------------------------------
// 4. Extraer y validar campos del FormData
// -------------------------------------------------------------------------
$uploadIdRaw    = $_POST['upload_id'] ?? '';
$nombreOrigRaw  = $_POST['nombre_original'] ?? '';
$tipoRaw        = $_POST['tipo'] ?? $_POST['tipo_destino'] ?? '';
$tituloRaw      = $_POST['titulo'] ?? '';
$comentarioRaw  = $_POST['comentario'] ?? '';

// Normalizar a string: si llegara un array (campo[]=x) no debe provocar
// TypeError en trim(), concatenaciones ni consultas.
$uploadId       = is_string($uploadIdRaw) ? trim($uploadIdRaw) : '';
$nombreOriginal = is_string($nombreOrigRaw) ? trim($nombreOrigRaw) : '';
$tipo           = is_string($tipoRaw) ? trim($tipoRaw) : '';
$titulo         = is_string($tituloRaw) ? trim($tituloRaw) : '';
$comentario     = is_string($comentarioRaw) ? trim($comentarioRaw) : '';

$chunkIndexRaw  = $_POST['chunk_index'] ?? null;
$totalChunksRaw = $_POST['total_chunks'] ?? null;
$tamanoTotalRaw = $_POST['tamano_total'] ?? null;
$claseIdRaw     = $_POST['clase_id'] ?? null;
$estudianteId   = currentUserId();

// Validar con filter_var (acepta 0, nunca usa empty()).
// filter_var devuelve int|false; la validez se comprueba con === false.
$chunkIndex  = filter_var($chunkIndexRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
$totalChunks = filter_var($totalChunksRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$tamanoTotal = filter_var($tamanoTotalRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$claseId     = filter_var($claseIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

// upload_id se usa como nombre de carpeta temporal: solo caracteres seguros.
$uploadIdValido = preg_match('/^[A-Za-z0-9_-]{1,64}$/', $uploadId) === 1;

// Reporte de campos faltantes o inválidos
$missing = [];
$receivedPost = array_keys($_POST);
$receivedFiles = array_keys($_FILES);

if ($uploadId === '' || !$uploadIdValido) $missing[] = 'upload_id';
if ($chunkIndex === false)   $missing[] = 'chunk_index';
if ($totalChunks === false)  $missing[] = 'total_chunks';
if ($nombreOriginal === '')  $missing[] = 'nombre_original';
if ($tamanoTotal === false)  $missing[] = 'tamano_total';
if ($tipo === '')            $missing[] = 'tipo';
if ($claseId === false)      $missing[] = 'clase_id';

if (!empty($missing)) {
    respondJson([
        'ok' => false,
        'error' => 'Parámetros de fragmento inválidos.',
        'missing_fields' => $missing,
        'received_keys' => ['post' => $receivedPost, 'files' => $receivedFiles],
    ], 400);
}

if (!in_array($tipo, ['material', 'entrega'], true)) {
    respondJson([
        'ok' => false,
        'error' => 'Tipo de archivo inválido.',
        'missing_fields' => ['tipo'],
        'received_keys' => ['post' => $receivedPost, 'files' => $receivedFiles],
    ], 400);
}

// -------------------------------------------------------------------------
// 5. Autorización por rol y pertenencia a clase
// -------------------------------------------------------------------------
if ($tipo === 'material') {
    requireRole('profesor');
    $stmt = $pdo->prepare("SELECT id FROM clases WHERE id = ? AND profesor_id = ? LIMIT 1");
    $stmt->execute([$claseId, currentUserId()]);
    if (!$stmt->fetch()) {
        respondJson(['ok' => false, 'error' => 'No tienes permiso para subir materiales a esta clase.'], 403);
    }
} else {
    requireRole('estudiante');
    $stmt = $pdo->prepare("SELECT id FROM inscripciones WHERE clase_id = ? AND estudiante_id = ? LIMIT 1");
    $stmt->execute([$claseId, $estudianteId]);
    if (!$stmt->fetch()) {
        respondJson(['ok' => false, 'error' => 'No estás inscrito en esta clase.'], 403);
    }
}

// -------------------------------------------------------------------------
// 6. Recibir el chunk de archivo (campo 'chunk')
// -------------------------------------------------------------------------
if (!isset($_FILES['chunk']) || !is_array($_FILES['chunk']) || ($_FILES['chunk']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    respondJson([
        'ok' => false,
        'error' => 'No se recibió el fragmento de archivo.',
        'missing_fields' => ['chunk'],
        'received_keys' => ['post' => $receivedPost, 'files' => $receivedFiles],
    ], 400);
}

$chunkFile = $_FILES['chunk'];
$tempDir = __DIR__ . '/../uploads/temp/' . $uploadId;
if (!is_dir($tempDir)) {
    @mkdir($tempDir, 0777, true);
    @chmod($tempDir, 0777);
}

// Cast explícito a string: con declare(strict_types=1) str_pad() lanza TypeError si recibe int.
$chunkPath = $tempDir . '/chunk_' . str_pad((string) $chunkIndex, 6, '0', STR_PAD_LEFT);

if (!move_uploaded_file((string) $chunkFile['tmp_name'], $chunkPath)) {
    respondJson(['ok' => false, 'error' => 'No se pudo guardar el fragmento temporal.'], 500);
}

// -------------------------------------------------------------------------
// 7. Si es el último chunk, ensamblar archivo final por streaming
// -------------------------------------------------------------------------
if ($chunkIndex === $totalChunks - 1) {
    $out = null;
    $in = null;
    try {
        // Nombre del archivo final: único, SIN extensión ejecutable (seguridad)
        $nombreArchivoFinal = uniqid('up_', true) . '.bin';

        if ($tipo === 'material') {
            $rutaRelativa = 'uploads/materiales/' . $nombreArchivoFinal;
            $destinoDir = __DIR__ . '/../uploads/materiales/';
        } else {
            $rutaRelativa = 'uploads/entregas/' . $nombreArchivoFinal;
            $destinoDir = __DIR__ . '/../uploads/entregas/';
        }

        $destino = $destinoDir . $nombreArchivoFinal;

        // Ensamblar por streaming (buffer 64 KB, no satura RAM)
        $out = fopen($destino, 'wb');
        if ($out === false) {
            throw new Exception('No se pudo crear el archivo de destino.');
        }

        $bufferSize = 64 * 1024;
        for ($i = 0; $i < $totalChunks; $i++) {
            // Cast explícito a string: $i es int y str_pad() exige string en strict_types.
            $cPath = $tempDir . '/chunk_' . str_pad((string) $i, 6, '0', STR_PAD_LEFT);
            $in = fopen($cPath, 'rb');
            if ($in === false) {
                throw new Exception('No se pudo leer el fragmento ' . $i);
            }
            while (!feof($in)) {
                $data = fread($in, $bufferSize);
                if ($data === false) {
                    throw new Exception('Error leyendo el fragmento ' . $i);
                }
                if (fwrite($out, $data) === false) {
                    throw new Exception('Error escribiendo el archivo final.');
                }
            }
            fclose($in);
            $in = null;
            @unlink($cPath);
        }
        fclose($out);
        $out = null;

        @rmdir($tempDir);

        // Detectar MIME (informativo, no restrictivo)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($destino) ?: 'application/octet-stream';
        $tamanoReal = (int)filesize($destino);

        // Registrar en base de datos.
        // El INSERT se arma con las columnas reales de la tabla: si una
        // instalación local aún no ejecutó migrations/add_entregas_meta.sql,
        // se omite tipo_mime/tamano (con aviso en la respuesta) en vez de
        // romper con SQLSTATE[42S22] Unknown column 'tipo_mime'.
        if ($tipo === 'material') {
            $columnasOmitidas = insertarArchivoEnTabla(
                $pdo,
                'materiales',
                [
                    'clase_id' => $claseId,
                    'titulo' => $titulo,
                    'descripcion' => $comentario,
                    'nombre_original' => $nombreOriginal,
                    'ruta_archivo' => $rutaRelativa,
                ],
                $mime,
                $tamanoReal
            );
            $redirect = BASE_URL . '/profesor/clase.php?clase_id=' . $claseId . '&success=material_subido';
        } else {
            $columnasOmitidas = insertarArchivoEnTabla(
                $pdo,
                'entregas',
                [
                    'clase_id' => $claseId,
                    'estudiante_id' => $estudianteId,
                    'titulo' => $titulo,
                    'comentario' => $comentario,
                    'nombre_original' => $nombreOriginal,
                    'ruta_archivo' => $rutaRelativa,
                ],
                $mime,
                $tamanoReal
            );
            $redirect = BASE_URL . '/estudiante/clase.php?id=' . $claseId . '&success=entrega_enviada';
        }

        $respuesta = [
            'ok' => true,
            'message' => 'Archivo subido correctamente.',
            'redirect' => $redirect,
            'reload' => true,
            'tamano' => $tamanoReal,
        ];
        if (!empty($columnasOmitidas)) {
            $respuesta['migracion_pendiente'] = $columnasOmitidas;
            $respuesta['aviso'] = 'Faltan las columnas ' . implode(', ', $columnasOmitidas)
                . ' en la tabla. Ejecuta migrations/add_entregas_meta.sql para guardar los metadatos del archivo.';
        }

        respondJson($respuesta);

    } catch (Throwable $e) {
        if (is_resource($in)) {
            fclose($in);
            $in = null;
        }
        if (is_resource($out)) {
            fclose($out);
            $out = null;
        }
        if (isset($destino) && is_file($destino)) {
            @unlink($destino);
        }
        $restantes = glob($tempDir . '/chunk_*') ?: [];
        foreach ($restantes as $f) {
            @unlink($f);
        }
        @rmdir($tempDir);

        respondJson(['ok' => false, 'error' => $e->getMessage()], 500);
    }
}

// Chunk intermedio guardado correctamente
respondJson([
    'ok' => true,
    'message' => 'Fragmento ' . ($chunkIndex + 1) . ' de ' . $totalChunks . ' recibido.',
    'chunk_index' => $chunkIndex,
]);
