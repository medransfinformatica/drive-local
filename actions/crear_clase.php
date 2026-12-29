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

$nombreClase = trim($_POST['nombre_clase'] ?? '');
$materia = trim($_POST['materia'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');
$profesorId = currentUserId();

if ($nombreClase === '' || $materia === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Nombre de clase y materia son obligatorios.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Generar código alfanumérico único de 6 caracteres
$caracteres = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
$codigo = '';
$intentos = 0;
do {
    $codigo = '';
    for ($i = 0; $i < 6; $i++) {
        $codigo .= $caracteres[random_int(0, strlen($caracteres) - 1)];
    }
    $stmt = $pdo->prepare("SELECT id FROM clases WHERE codigo_acceso = ? LIMIT 1");
    $stmt->execute([$codigo]);
    $intentos++;
} while ($stmt->fetch() && $intentos < 100);

if ($intentos >= 100) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'No se pudo generar un código único. Intenta de nuevo.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO clases (profesor_id, nombre_clase, materia, descripcion, codigo_acceso)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$profesorId, $nombreClase, $materia, $descripcion, $codigo]);
    $claseId = (int)$pdo->lastInsertId();

    echo json_encode([
        'ok' => true,
        'message' => 'Clase creada correctamente.',
        'clase_id' => $claseId,
        'codigo_acceso' => $codigo,
        'reload' => true,
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Error al crear la clase.'], JSON_UNESCAPED_UNICODE);
    exit;
}
