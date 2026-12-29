<?php
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';

requireRole('estudiante');

/**
 * Devuelve JSON limpio con cabecera correcta y termina la ejecución.
 */
function unirseResponderJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    unirseResponderJson(['ok' => false, 'error' => 'Método no permitido. Se requiere POST.'], 405);
}

csrfCheck();

$codigoRaw = $_POST['codigo_acceso'] ?? '';
$codigo = is_string($codigoRaw) ? strtoupper(trim($codigoRaw)) : '';
$estudianteId = currentUserId();

if ($codigo === '') {
    unirseResponderJson(['ok' => false, 'error' => 'El código de acceso es obligatorio.'], 400);
}

try {
    // Buscar la clase por código (misma fuente de datos que usa el dashboard).
    $stmt = $pdo->prepare("
        SELECT c.id, c.nombre_clase, c.materia, c.codigo_acceso, c.profesor_id, u.nombre AS profesor_nombre
        FROM clases c
        JOIN usuarios u ON u.id = c.profesor_id
        WHERE c.codigo_acceso = ?
        LIMIT 1
    ");
    $stmt->execute([$codigo]);
    $clase = $stmt->fetch();

    if (!$clase) {
        unirseResponderJson(['ok' => false, 'error' => 'Código de clase inválido.'], 404);
    }

    $claseId = (int)$clase['id'];

    // Respuesta idempotente si el alumno ya está inscrito:
    // ok:true + reload:true para que el frontend refresque el listado (nunca error rojo).
    $respuestaYaInscrito = [
        'ok' => true,
        'already_enrolled' => true,
        'message' => 'Ya estás inscrito en esta clase. Actualizando tu listado...',
        'clase_id' => $claseId,
        'nombre_clase' => $clase['nombre_clase'],
        'materia' => $clase['materia'],
        'profesor_nombre' => $clase['profesor_nombre'],
        'reload' => true,
    ];

    // Verificar inscripción con los mismos campos que usa el dashboard:
    // inscripciones.estudiante_id = currentUserId() e inscripciones.clase_id = clase encontrada.
    $stmt = $pdo->prepare("SELECT id FROM inscripciones WHERE clase_id = ? AND estudiante_id = ? LIMIT 1");
    $stmt->execute([$claseId, $estudianteId]);
    if ($stmt->fetch()) {
        unirseResponderJson($respuestaYaInscrito);
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO inscripciones (clase_id, estudiante_id)
            VALUES (?, ?)
        ");
        $stmt->execute([$claseId, $estudianteId]);
    } catch (PDOException $e) {
        // Doble clic / peticiones concurrentes: si la clave única (clase_id, estudiante_id)
        // ya existe (MySQL 1062), devolver el mismo éxito idempotente.
        $mysqlCode = (int)($e->errorInfo[1] ?? 0);
        if ($mysqlCode === 1062) {
            unirseResponderJson($respuestaYaInscrito);
        }
        throw $e;
    }

    unirseResponderJson([
        'ok' => true,
        'already_enrolled' => false,
        'message' => 'Te has unido a la clase correctamente.',
        'clase_id' => $claseId,
        'nombre_clase' => $clase['nombre_clase'],
        'materia' => $clase['materia'],
        'profesor_nombre' => $clase['profesor_nombre'],
        'reload' => true,
    ]);
} catch (Throwable $e) {
    unirseResponderJson(['ok' => false, 'error' => 'Error al unirse a la clase.'], 500);
}
