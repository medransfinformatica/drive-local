<?php
declare(strict_types=1);

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

csrfCheck();

$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if ($email === '' || $password === '') {
    flashSet('error', 'Correo y contraseña son obligatorios.');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id, nombre, email, password, rol FROM usuarios WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $usuario = $stmt->fetch();

    if (!$usuario || !password_verify($password, $usuario['password'])) {
        flashSet('error', 'Credenciales inválidas.');
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }

    // Regenerar ID de sesión para evitar fijación de sesión
    session_regenerate_id(true);

    $_SESSION['usuario_id'] = (int)$usuario['id'];
    $_SESSION['nombre'] = $usuario['nombre'];
    $_SESSION['email'] = $usuario['email'];
    $_SESSION['rol'] = $usuario['rol'];

    flashSet('success', 'Bienvenido, ' . e($usuario['nombre']) . '.');

    $destino = $usuario['rol'] === 'profesor'
        ? BASE_URL . '/profesor/dashboard.php'
        : BASE_URL . '/estudiante/dashboard.php';

    header('Location: ' . $destino);
    exit;
} catch (PDOException $e) {
    flashSet('error', 'Error interno al iniciar sesión.');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}
