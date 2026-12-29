<?php
declare(strict_types=1);
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/config/db.php';

$error = flashGet('error') ?? ($_GET['error'] ?? null);
$success = flashGet('success') ?? ($_GET['success'] ?? null);

// Si ya hay sesión activa, redirigir al dashboard según rol.
// Solo se redirige si el rol es válido; un rol inválido/vacío no se envía a
// ningún dashboard protegido (evita ciclos de redirección).
if (!empty($_SESSION['usuario_id'])) {
    $rol = strtolower(trim($_SESSION['rol'] ?? ''));
    if ($rol === 'profesor') {
        header('Location: ' . BASE_URL . '/profesor/dashboard.php');
        exit;
    } elseif ($rol === 'estudiante') {
        header('Location: ' . BASE_URL . '/estudiante/dashboard.php');
        exit;
    }
    // Rol inválido: anular sesión incompleta y mostrar registro (rompe el bucle).
    unset($_SESSION['usuario_id'], $_SESSION['rol'], $_SESSION['nombre'], $_SESSION['email']);
    $error = 'La sesión tiene un rol inválido. Inicie sesión nuevamente.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
  <meta name="base-url" content="<?= BASE_URL ?>">
  <title>Drive Local Escolar - Registro</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/styles.css">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-gray-50 min-h-screen flex flex-col">
  <nav class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-icon"><i class="fas fa-school"></i></div>
        Drive Local Escolar
      </div>
      <a href="<?= BASE_URL ?>/index.php" class="text-sm text-gray-500 hover:text-primary">Volver al login</a>
    </div>
  </nav>

  <main class="flex-1 flex items-center justify-center p-4">
    <div class="w-full max-w-md">
      <div class="card">
        <div class="text-center mb-6">
          <div class="w-16 h-16 bg-green-600 rounded-2xl flex items-center justify-center mx-auto mb-3 text-white font-bold text-2xl">
            <i class="fas fa-user-plus"></i>
          </div>
          <h2 class="text-2xl font-800 text-gray-800">Crear cuenta</h2>
          <p class="text-gray-500 text-sm">Únete a Drive Local Escolar</p>
        </div>

        <?= flashHtml() ?>

        <?php if ($error): ?>
          <div role="alert" class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">
            <?= e($error) ?>
          </div>
        <?php endif; ?>

        <form action="<?= BASE_URL ?>/actions/register.php" method="POST" class="space-y-3">
          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

          <div class="form-group">
            <label for="nombre"><i class="fas fa-user mr-2"></i> Nombre completo</label>
            <input type="text" name="nombre" id="nombre" required
                   class="form-control" placeholder="Juan Pérez García">
          </div>

          <div class="form-group">
            <label for="email"><i class="fas fa-envelope mr-2"></i> Correo electrónico</label>
            <input type="email" name="email" id="email" required
                   class="form-control" placeholder="usuario@ejemplo.com">
          </div>

          <div class="form-group">
            <label for="password"><i class="fas fa-lock mr-2"></i> Contraseña</label>
            <input type="password" name="password" id="password" required
                   class="form-control" placeholder="••••••••"
                   minlength="6">
            <p class="form-hint">Mínimo 6 caracteres.</p>
          </div>

          <div class="form-group">
            <label for="rol"><i class="fas fa-tag mr-2"></i> Rol (obligatorio)</label>
            <select name="rol" id="rol" class="form-control">
              <option value="profesor">Profesor</option>
              <option value="estudiante">Estudiante</option>
            </select>
            <p class="form-hint">Selecciona tu rol. Los profesores crean clases; los estudiantes se unen a clases.</p>
          </div>

          <button type="submit" class="w-full btn btn-primary py-2.5">
            Crear cuenta
          </button>
        </form>

        <p class="mt-5 text-center text-sm text-gray-600">
          ¿Ya tienes cuenta? <a href="<?= BASE_URL ?>/index.php" class="font-semibold">Inicia sesión</a>
        </p>
      </div>
    </div>
  </main>
</body>
</html>
