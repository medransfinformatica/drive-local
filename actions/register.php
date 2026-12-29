<?php
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Location: ' . BASE_URL . '/register.php');
    exit;
}

csrfCheck();

$nombre = trim($_POST['nombre'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$rol = $_POST['rol'] ?? '';

if ($nombre === '' || $email === '' || $password === '') {
    flashSet('error', 'Todos los campos son obligatorios.');
    header('Location: ' . BASE_URL . '/register.php');
    exit;
}

if (!in_array($rol, ['profesor', 'estudiante'], true)) {
    flashSet('error', 'Rol inválido.');
    header('Location: ' . BASE_URL . '/register.php');
    exit;
}

if (strlen($password) < 6) {
    flashSet('error', 'La contraseña debe tener al menos 6 caracteres.');
    header('Location: ' . BASE_URL . '/register.php');
    exit;
}

try {
    // Verificar email único
    $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        flashSet('error', 'El correo electrónico ya está registrado.');
        header('Location: ' . BASE_URL . '/register.php');
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare("
        INSERT INTO usuarios (nombre, email, password, rol)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$nombre, $email, $hash, $rol]);

    flashSet('success', 'Cuenta creada correctamente. Ahora puedes iniciar sesión.');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
} catch (PDOException $e) {
    flashSet('error', 'Error al crear la cuenta.');
    header('Location: ' . BASE_URL . '/register.php');
    exit;
}
