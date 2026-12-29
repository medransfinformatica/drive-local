<?php
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';

requireRole('profesor');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Método no permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

csrfCheck();

$entregaId = (int)($_POST['entrega_id'] ?? 0);
$calificacion = trim($_POST['calificacion'] ?? '');
$devolucion = trim($_POST['devolucion'] ?? '');
$profesorId = currentUserId();

if ($entregaId <= 0) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'ID de entrega inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // Verificar que el profesor sea dueño de la clase de la entrega
    $stmt = $pdo->prepare("
        SELECT e.id, c.profesor_id
        FROM entregas e
        JOIN clases c ON c.id = e.clase_id
        WHERE e.id = ? LIMIT 1
    ");
    $stmt->execute([$entregaId]);
    $entrega = $stmt->fetch();

    if (!$entrega) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Entrega no encontrada.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ((int)$entrega['profesor_id'] !== $profesorId) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'No eres el profesor de esta clase.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $pdo->prepare("
        UPDATE entregas
        SET calificacion = ?, devolucion = ?
        WHERE id = ?
    ");
    $stmt->execute([$calificacion === '' ? null : $calificacion, $devolucion === '' ? null : $devolucion, $entregaId]);

    echo json_encode([
        'ok' => true,
        'message' => 'Calificación guardada correctamente.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Error al guardar la calificación.'], JSON_UNESCAPED_UNICODE);
    exit;
}
