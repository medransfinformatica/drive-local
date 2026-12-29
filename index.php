<?php
declare(strict_types=1);
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/config/db.php';

$error = flashGet('error') ?? ($_GET['error'] ?? null);
$success = flashGet('success') ?? ($_GET['success'] ?? null);

// Si ya hay sesión activa, redirigir al dashboard según rol.
// Solo se redirige si el rol es válido; un rol inválido/vacío no se envía a
// ningún dashboard protegido (evita el ciclo dashboard->index->dashboard).
if (!empty($_SESSION['usuario_id'])) {
    $rol = strtolower(trim($_SESSION['rol'] ?? ''));
    if ($rol === 'profesor') {
        header('Location: ' . BASE_URL . '/profesor/dashboard.php');
        exit;
    } elseif ($rol === 'estudiante') {
        header('Location: ' . BASE_URL . '/estudiante/dashboard.php');
        exit;
    }
    // Rol inválido: anular sesión incompleta y mostrar login (rompe el bucle).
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
  <title>Drive Local Escolar - Iniciar sesión</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/styles.css?v=<?= filemtime(__DIR__ . '/assets/css/styles.css') ?>">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
</head>
<body class="login-page">
  <nav class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-icon"><i class="fas fa-school" aria-hidden="true"></i></div>
        Drive Local Escolar
      </div>
      <div class="login-nav-note">Acceso al sistema</div>
    </div>
  </nav>

  <main class="login-main">
    <div class="login-shell">
      <section class="login-card" aria-labelledby="login-title">
        <header class="login-card-header">
          <div class="login-icon" aria-hidden="true"><i class="fas fa-sign-in-alt"></i></div>
          <h2 id="login-title" class="login-title">Iniciar sesión</h2>
          <p class="login-subtitle">Bienvenido de vuelta a Drive Local Escolar</p>
        </header>

        <?= flashHtml() ?>

        <?php if ($error): ?>
          <div role="alert" class="login-alert">
            <?= e($error) ?>
          </div>
        <?php endif; ?>

        <form action="<?= BASE_URL ?>/actions/login.php" method="POST" class="login-form">
          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

          <div class="form-group">
            <label for="email"><i class="fas fa-envelope" aria-hidden="true"></i> Correo electrónico</label>
            <input type="email" name="email" id="email" required
                   class="login-input" placeholder="usuario@ejemplo.com">
          </div>

          <div class="form-group">
            <label for="password"><i class="fas fa-lock" aria-hidden="true"></i> Contraseña</label>
            <input type="password" name="password" id="password" required
                   class="login-input" placeholder="••••••••">
          </div>

          <button type="submit" class="login-submit">
            <i class="fas fa-sign-in-alt" aria-hidden="true"></i>
            <span>Iniciar sesión</span>
          </button>
        </form>

        <p class="login-register">
          ¿No tienes cuenta? <a href="<?= BASE_URL ?>/register.php">Regístrate aquí</a>
        </p>
      </section>

      <p class="login-footer">Drive Local Escolar &middot; Red local Wi-Fi</p>
    </div>
  </main>
</body>
</html>
