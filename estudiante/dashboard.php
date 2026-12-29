<?php
declare(strict_types=1);
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';
requireRole('estudiante');

$estudianteId = currentUserId();
$nombre = $_SESSION['nombre'] ?? '';

// Unirse a clase se maneja vía fetch (unirse_clase.php devuelve JSON)

// "Clases inscritas" se alinea exactamente con la inscripción:
//   inscripciones.estudiante_id = currentUserId() (sesión: $_SESSION['usuario_id'])
//   inscripciones.clase_id      = clases.id
//   clases.profesor_id          = usuarios.id
// Un solo parámetro enlazado y "mis_entregas" referencia al mismo estudiante
// de la inscripción (i.estudiante_id), evitando desajustes de binding.
$stmt = $pdo->prepare("
    SELECT c.*, u.nombre AS profesor_nombre,
           (SELECT COUNT(*) FROM materiales m WHERE m.clase_id = c.id) AS total_materiales,
           (SELECT COUNT(*) FROM entregas e WHERE e.clase_id = c.id AND e.estudiante_id = i.estudiante_id) AS mis_entregas
    FROM inscripciones i
    INNER JOIN clases c ON c.id = i.clase_id
    INNER JOIN usuarios u ON u.id = c.profesor_id
    WHERE i.estudiante_id = ?
    ORDER BY i.unido_en DESC, c.id DESC
");
$stmt->execute([$estudianteId]);
$misClases = $stmt->fetchAll();

$error = flashGet('error') ?? ($_GET['error'] ?? null);
$success = flashGet('success') ?? ($_GET['success'] ?? null);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
  <meta name="base-url" content="<?= BASE_URL ?>">
  <title>Mis Clases - Estudiante</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/styles.css">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <script>
    // Shim defensivo de showToast: encola llamadas tempranas hasta que cargue app.js
    (function () {
      if (typeof window.showToast === 'function') return;
      window.__toastQueue = window.__toastQueue || [];
      window.showToast = function (input, type) {
        if (window.__toastQueue) {
          window.__toastQueue.push([input, type]);
        }
      };
    })();
  </script>
</head>
<body class="bg-gray-50 min-h-screen flex flex-col">
  <nav class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <div class="brand-icon"><i class="fas fa-user-graduate"></i></div>
        Drive Local Escolar
      </div>
      <div class="user-area">
        <span class="text-sm text-gray-600 hidden md:inline">
          <i class="fas fa-user mr-1"></i><?= e($nombre) ?> <span class="text-primary font-bold ml-2">Estudiante</span>
        </span>
        <button class="menu-toggle md:hidden" aria-label="Menú">
          <i class="fas fa-bars text-xl"></i>
        </button>
        <a href="<?= BASE_URL ?>/logout.php" class="btn btn-danger btn-sm"><i class="fas fa-sign-out-alt mr-2"></i>Cerrar sesión</a>
      </div>
    </div>
  </nav>

  <div class="container">
    <div class="page-header">
      <h1 class="page-title">Mis Clases</h1>
      <p class="page-subtitle">Cursos en los que estás inscrito y materiales disponibles.</p>
    </div>

    <?= flashHtml() ?>

    <?php if ($error): ?>
      <div role="alert" class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div role="alert" class="mb-4 p-3 rounded-lg bg-green-50 border border-green-200 text-green-800 text-sm"><?= e($success) ?></div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

      <!-- Unirse a clase -->
      <div class="lg:col-span-4">
        <div class="card">
          <div class="card-title">
            <i class="fas fa-door-open text-primary"></i> Unirse a una clase
          </div>
          <form action="<?= BASE_URL ?>/actions/unirse_clase.php" method="POST" class="space-y-3" id="form-unirse" data-fetch="1">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <div class="form-group">
              <label>Código de acceso (6 caracteres)</label>
              <input type="text" name="codigo_acceso" required class="form-control text-center uppercase"
                     maxlength="6" placeholder="A7K9M2" autocomplete="off">
            </div>
            <button type="submit" class="w-full btn btn-primary py-2.5">
              <i class="fas fa-sign-in-alt mr-2"></i>Unirme a la clase
            </button>
          </form>
          <p class="mt-3 text-xs text-gray-400 text-center">
            Pide el código a tu profesor. No te puedes unir dos veces a la misma clase.
          </p>
        </div>
      </div>

      <!-- Mis clases inscritas -->
      <div class="lg:col-span-8">
        <div class="card">
          <div class="card-title flex items-center justify-between">
            <div>
              <i class="fas fa-school text-primary mr-1"></i>
              Clases inscritas
              <span class="ml-2 badge badge-info"><?= count($misClases) ?></span>
            </div>
          </div>
          <?php if (empty($misClases)): ?>
            <div class="empty-state py-8">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" class="mx-auto mb-3">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                      d="M19.428 15.428a2 2 0 00-1.022-.547l-2.384-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
              </svg>
              <h3 class="font-bold text-gray-800 mb-2">No estás inscrito en ninguna clase</h3>
              <p class="text-gray-500">Ingresa el código de acceso que te dio tu profesor para unirte.</p>
            </div>
          <?php else: ?>
            <div class="classes-grid">
              <?php foreach ($misClases as $c): ?>
                <div class="class-card">
                  <div>
                    <h3><?= e($c['nombre_clase']) ?></h3>
                    <p><i class="fas fa-book mr-1 text-primary"></i> <?= e($c['materia']) ?></p>
                    <p class="text-sm text-gray-500 mt-1">
                      <i class="fas fa-user mr-1"></i> Profesor: <?= e($c['profesor_nombre']) ?>
                    </p>
                    <div class="mt-2 text-xs text-gray-400 border-t pt-2">
                      <div class="flex justify-between mb-1">
                        <span><i class="fas fa-file mr-1"></i> <?= (int)$c['total_materiales'] ?> material(es)</span>
                        <span><i class="fas fa-paper-plane mr-1"></i> <?= (int)$c['mis_entregas'] ?> entrega(s) tuya(s)</span>
                      </div>
                    </div>
                  </div>
                  <a href="<?= BASE_URL ?>/estudiante/clase.php?id=<?= (int)$c['id'] ?>" class="w-full btn btn-primary mt-3 py-2" data-clase-id="<?= (int)$c['id'] ?>">
                    <i class="fas fa-folder-open mr-2"></i>Entrar a la clase
                  </a>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div>
  </div>

  <nav class="nav-links" id="mobile-menu">
    <a href="dashboard.php" class="active">Mis clases</a>
    <a href="<?= BASE_URL ?>/logout.php">Cerrar sesión</a>
  </nav>

  <script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?: '1' ?>"></script>
  <script>
    document.querySelector('.menu-toggle')?.addEventListener('click', () => {
      document.getElementById('mobile-menu').classList.toggle('open');
    });
    // El formulario #form-unirse (data-fetch="1") lo maneja app.js:
    // fetchJson parsea la respuesta y showToast muestra solo texto limpio,
    // recargando el listado cuando el servidor envía reload:true
    // (incluido el caso already_enrolled:true).
  </script>
</body>
</html>
