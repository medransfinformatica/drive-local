<?php
declare(strict_types=1);

// =============================================================================
// Módulo de Asistencia - Guardar / actualizar asistencia de una clase (profesor)
// POST: clase_id, fecha (YYYY-MM-DD), asistencias[estudiante_id] => estado,
//       observaciones[estudiante_id] (opcional), csrf_token
// Responde siempre JSON limpio.
// =============================================================================

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/asistencia.php';

/**
 * Devuelve JSON limpio con la cabecera correcta y termina la ejecución.
 */
function asistenciaResponderJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// --- Sesión activa y rol profesor (siempre en JSON, sin redirecciones HTML) ---
if (empty($_SESSION['usuario_id'])) {
    asistenciaResponderJson(['ok' => false, 'error' => 'Sesión expirada. Inicia sesión nuevamente.'], 401);
}
if (strtolower(trim((string)($_SESSION['rol'] ?? ''))) !== 'profesor') {
    asistenciaResponderJson(['ok' => false, 'error' => 'Acceso denegado. Solo los profesores pueden registrar asistencia.'], 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    asistenciaResponderJson(['ok' => false, 'error' => 'Método no permitido. Se requiere POST.'], 405);
}

csrfCheck();

$profesorId = currentUserId();

// --- clase_id ---
$claseId = (int)($_POST['clase_id'] ?? 0);
if ($claseId <= 0) {
    asistenciaResponderJson(['ok' => false, 'error' => 'ID de clase inválido.'], 400);
}

// --- fecha (YYYY-MM-DD) ---
$fechaRaw = $_POST['fecha'] ?? '';
if (!is_string($fechaRaw) || !fechaAsistenciaValida($fechaRaw)) {
    asistenciaResponderJson(['ok' => false, 'error' => 'La fecha debe tener un formato válido YYYY-MM-DD.'], 400);
}
$fecha = trim($fechaRaw);

// --- asistencias[estudiante_id] => estado ---
$asistenciasRaw = $_POST['asistencias'] ?? null;
if (!is_array($asistenciasRaw) || count($asistenciasRaw) === 0) {
    asistenciaResponderJson(['ok' => false, 'error' => 'Debes indicar al menos un estado de asistencia.'], 400);
}

// --- observaciones[estudiante_id] (opcional) ---
$observacionesRaw = $_POST['observaciones'] ?? [];
if (!is_array($observacionesRaw)) {
    asistenciaResponderJson(['ok' => false, 'error' => 'El formato de las observaciones es inválido.'], 400);
}

try {
    // Propiedad de la clase: solo su profesor puede registrar asistencia.
    $stmt = $pdo->prepare('SELECT id, nombre_clase FROM clases WHERE id = ? AND profesor_id = ? LIMIT 1');
    $stmt->execute([$claseId, $profesorId]);
    $clase = $stmt->fetch();
    if (!$clase) {
        asistenciaResponderJson(['ok' => false, 'error' => 'No tienes permiso para registrar asistencia en esta clase.'], 403);
    }

    // Estudiantes inscritos en la clase (solo se aceptan ellos).
    $stmt = $pdo->prepare('SELECT estudiante_id FROM inscripciones WHERE clase_id = ?');
    $stmt->execute([$claseId]);
    $inscritos = [];
    foreach ($stmt->fetchAll() as $fila) {
        $inscritos[(int)$fila['estudiante_id']] = true;
    }

    // Validar y normalizar cada entrada antes de escribir en la BD.
    $registros = [];
    foreach ($asistenciasRaw as $estudianteKey => $estadoRaw) {
        $estudianteId = filter_var((string)$estudianteKey, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($estudianteId === false) {
            asistenciaResponderJson(['ok' => false, 'error' => 'El identificador de estudiante es inválido.'], 400);
        }
        $estudianteId = (int)$estudianteId;

        if (!isset($inscritos[$estudianteId])) {
            asistenciaResponderJson(['ok' => false, 'error' => 'El estudiante #' . $estudianteId . ' no está inscrito en esta clase.'], 400);
        }

        $estado = is_string($estadoRaw) ? trim($estadoRaw) : '';
        if (!asistenciaEstadoValido($estado)) {
            asistenciaResponderJson([
                'ok' => false,
                'error' => 'Estado de asistencia inválido para el estudiante #' . $estudianteId . '. Valores permitidos: presente, ausente, tarde, justificada.',
            ], 400);
        }

        $obsRaw = '';
        if (array_key_exists($estudianteKey, $observacionesRaw)) {
            $obsRaw = $observacionesRaw[$estudianteKey];
        } elseif (array_key_exists($estudianteId, $observacionesRaw)) {
            $obsRaw = $observacionesRaw[$estudianteId];
        }
        if (is_array($obsRaw) || is_object($obsRaw)) {
            asistenciaResponderJson(['ok' => false, 'error' => 'La observación del estudiante #' . $estudianteId . ' es inválida.'], 400);
        }
        $observacion = trim((string)$obsRaw);
        if (asistenciaLongitud($observacion) > 255) {
            asistenciaResponderJson(['ok' => false, 'error' => 'La observación del estudiante #' . $estudianteId . ' supera los 255 caracteres permitidos.'], 400);
        }

        $registros[$estudianteId] = [
            'estado' => $estado,
            'observacion' => $observacion === '' ? null : $observacion,
        ];
    }

    // INSERT ... ON DUPLICATE KEY UPDATE con sentencia preparada (sin VALUES()
    // para mantener compatibilidad MySQL 8.4 / MariaDB sin avisos de deprecación).
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO asistencias (clase_id, estudiante_id, fecha, estado, observacion, registrado_por)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                estado = ?,
                observacion = ?,
                registrado_por = ?'
        );
        foreach ($registros as $estudianteId => $datos) {
            $stmt->execute([
                $claseId,
                $estudianteId,
                $fecha,
                $datos['estado'],
                $datos['observacion'],
                $profesorId,
                $datos['estado'],
                $datos['observacion'],
                $profesorId,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // Resumen actualizado por estudiante (histórico completo de la clase).
    $stmt = $pdo->prepare(
        'SELECT u.id, u.nombre
         FROM inscripciones i
         INNER JOIN usuarios u ON u.id = i.estudiante_id
         WHERE i.clase_id = ?
         ORDER BY i.unido_en ASC, u.id ASC'
    );
    $stmt->execute([$claseId]);
    $estudiantesClase = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        'SELECT a.estudiante_id, a.estado, COUNT(*) AS cantidad
         FROM asistencias a
         INNER JOIN inscripciones i
            ON i.clase_id = a.clase_id AND i.estudiante_id = a.estudiante_id
         WHERE a.clase_id = ?
         GROUP BY a.estudiante_id, a.estado'
    );
    $stmt->execute([$claseId]);
    $conteos = [];
    foreach ($stmt->fetchAll() as $fila) {
        $conteos[(int)$fila['estudiante_id']][(string)$fila['estado']] = (int)$fila['cantidad'];
    }

    $resumenEstudiantes = [];
    foreach ($estudiantesClase as $est) {
        $estId = (int)$est['id'];
        $resumenEstudiantes[] = array_merge(
            ['estudiante_id' => $estId, 'nombre' => $est['nombre']],
            calcularResumenAsistencia($conteos[$estId] ?? [])
        );
    }

    $guardados = count($registros);
    $mensaje = $guardados === 1
        ? 'Asistencia guardada correctamente para 1 estudiante.'
        : 'Asistencia guardada correctamente para ' . $guardados . ' estudiantes.';

    asistenciaResponderJson([
        'ok' => true,
        'message' => $mensaje,
        'clase_id' => $claseId,
        'fecha' => $fecha,
        'guardados' => $guardados,
        'resumen' => [
            'fecha' => $fecha,
            'total_estudiantes' => count($resumenEstudiantes),
            'estudiantes' => $resumenEstudiantes,
        ],
    ]);
} catch (Throwable $e) {
    $sqlState = $e instanceof PDOException ? (string)$e->getCode() : '';
    if ($sqlState === '42S02' || $sqlState === '42S22') {
        asistenciaResponderJson([
            'ok' => false,
            'error' => 'La tabla de asistencias no está disponible. Ejecuta la migración migrations/add_asistencias.sql.',
        ], 500);
    }
    asistenciaResponderJson(['ok' => false, 'error' => 'Error al guardar la asistencia. Inténtalo de nuevo.'], 500);
}
