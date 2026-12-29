<?php
declare(strict_types=1);
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';
requireRole('profesor');

$profesorId = currentUserId();
$nombre = $_SESSION['nombre'] ?? '';

// Eliminar clase (POST desde el mismo panel)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_clase') {
    csrfCheck();
    $claseId = (int)($_POST['clase_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT id FROM clases WHERE id = ? AND profesor_id = ? LIMIT 1");
    $stmt->execute([$claseId, $profesorId]);
    if ($stmt->fetch()) {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM materiales WHERE clase_id = ?")->execute([$claseId]);
        $pdo->prepare("DELETE FROM entregas WHERE clase_id = ?")->execute([$claseId]);
        $pdo->prepare("DELETE FROM inscripciones WHERE clase_id = ?")->execute([$claseId]);
        $pdo->prepare("DELETE FROM clases WHERE id = ?")->execute([$claseId]);
        $pdo->commit();
        flashSet('success', 'Clase eliminada correctamente.');
    } else {
        flashSet('error', 'No tienes permiso para eliminar esa clase.');
    }
    header('Location: ' . BASE_URL . '/profesor/dashboard.php');
    exit;
}

// Obtener clases del profesor con conteos
$stmt = $pdo->prepare("
    SELECT c.*,
           (SELECT COUNT(*) FROM inscripciones i WHERE i.clase_id = c.id) AS total_estudiantes,
           (SELECT COUNT(*) FROM materiales m WHERE m.clase_id = c.id) AS total_materiales,
           (SELECT COUNT(*) FROM entregas e WHERE e.clase_id = c.id) AS total_entregas
    FROM clases c
    WHERE c.profesor_id = ?
    ORDER BY c.creado_en DESC
");
$stmt->execute([$profesorId]);
$clases = $stmt->fetchAll();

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
  <title>Panel del Profesor - Drive Local Escolar</title>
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
        <div class="brand-icon"><i class="fas fa-chalkboard-teacher"></i></div>
        Drive Local Escolar
      </div>
      <div class="user-area">
        <span class="text-sm text-gray-600 hidden md:inline">
          <i class="fas fa-user mr-1"></i><?= e($nombre) ?> <span class="text-primary font-bold ml-2">Profesor</span>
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
      <p class="page-subtitle">Gestiona tus cursos, sube materiales y revisa entregas.</p>
    </div>

    <?= flashHtml() ?>

    <?php if ($error): ?>
      <div role="alert" class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div role="alert" class="mb-4 p-3 rounded-lg bg-green-50 border border-green-200 text-green-800 text-sm"><?= e($success) ?></div>
    <?php endif; ?>

    <!-- Crear clase -->
    <div class="card">
      <div class="card-title">
        <i class="fas fa-plus-circle text-primary"></i> Crear nueva clase
      </div>
      <form action="<?= BASE_URL ?>/actions/crear_clase.php" method="POST" id="form-crear-clase" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <div class="form-group">
          <label>Nombre de la clase / curso</label>
          <input type="text" name="nombre_clase" required class="form-control"
                 placeholder="Ej. 4° 1° Electromecánica">
        </div>
        <div class="form-group">
          <label>Materia</label>
          <input type="text" name="materia" required class="form-control"
                 placeholder="Ej. Laboratorio de Mediciones">
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
          <label>Descripción breve (opcional)</label>
          <textarea name="descripcion" class="form-control" placeholder="¿De qué trata este curso?"></textarea>
        </div>
        <div class="form-group" style="grid-column: 1 / -1;">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-plus mr-2"></i>Crear clase y generar código
          </button>
        </div>
      </form>
    </div>

    <!-- Listado de clases -->
    <?php if (empty($clases)): ?>
      <div class="empty-state">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                d="M19.428 15.428a2 2 0 00-1.022-.547l-2.384-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
        </svg>
        <h3 class="font-bold text-gray-800 mb-2">No tienes clases creadas aún</h3>
        <p class="text-gray-500">Crea tu primera clase y comparte el código de acceso con tus estudiantes.</p>
      </div>
    <?php else: ?>
      <div class="classes-grid">
        <?php foreach ($clases as $c): ?>
          <div class="class-card">
            <div>
              <h3><?= e($c['nombre_clase']) ?></h3>
              <p><i class="fas fa-book mr-1 text-primary"></i> <?= e($c['materia']) ?></p>
              <?php if ($c['descripcion']): ?>
                <p class="text-sm text-gray-500 mt-1"><?= e($c['descripcion']) ?></p>
              <?php endif; ?>
              <div class="mt-2 text-xs text-gray-400 border-t pt-2">
                <div class="flex justify-between mb-1">
                  <span><i class="fas fa-users mr-1"></i> <?= (int)$c['total_estudiantes'] ?> estudiante(s)</span>
                  <span><i class="fas fa-file mr-1"></i> <?= (int)$c['total_materiales'] ?> material(es)</span>
                </div>
                <div class="flex justify-between">
                  <span><i class="fas fa-paper-plane mr-1"></i> <?= (int)$c['total_entregas'] ?> entrega(s)</span>
                  <span class="text-xs text-gray-300"><?= date('d/m/Y', strtotime($c['creado_en'])) ?></span>
                </div>
              </div>
            </div>
            <div class="flex flex-col sm:flex-row sm:items-end gap-2 pt-3 border-t">
              <div class="flex items-center gap-2">
                <span class="text-xs font-bold text-primary bg-blue-50 px-2 py-1 rounded">
                  Código: <span class="font-mono"><?= e($c['codigo_acceso']) ?></span>
                </span>
                <button type="button" class="copy-btn btn-sm" data-code="<?= e($c['codigo_acceso']) ?>">
                  <i class="fas fa-copy"></i> Copiar
                </button>
              </div>
              <div class="flex gap-2">
                <a href="clase.php?clase_id=<?= (int)$c['id'] ?>" class="btn btn-outline btn-sm flex-1">
                  <i class="fas fa-folder-open mr-1"></i>Ver clase
                </a>
                <form method="POST" style="display:inline;" onsubmit="return confirm('¿Eliminar esta clase? Se borrarán sus materiales, inscripciones y entregas.')">
                  <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                  <input type="hidden" name="action" value="delete_clase">
                  <input type="hidden" name="clase_id" value="<?= (int)$c['id'] ?>">
                  <button type="submit" class="btn btn-danger btn-sm" title="Eliminar clase">
                    <i class="fas fa-trash"></i>
                  </button>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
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

    // Manejo del formulario "Crear clase" vía Fetch (sin recargar la página)
    const formCrearClase = document.getElementById('form-crear-clase');
    if (formCrearClase) {
      formCrearClase.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = formCrearClase.querySelector('button[type="submit"]');
        const original = btn.innerHTML;
        setLoading(btn, true);

        const formData = new FormData(formCrearClase);
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        if (csrfMeta && !formData.has('csrf_token')) {
          formData.append('csrf_token', csrfMeta.content);
        }

        try {
          const data = await fetchJson('<?= BASE_URL ?>/actions/crear_clase.php', {
            method: 'POST',
            body: formData,
          });

          if (data.ok) {
            // showToast renderiza texto limpio (nunca JSON crudo) y recarga si data.reload === true
            showToast(data, 'success');
            formCrearClase.reset();
          } else {
            showToast(data, 'error');
          }
        } catch (err) {
          toast(err.message || 'Error de red al crear la clase', 'error');
          console.error(err);
        } finally {
          setLoading(btn, false);
        }
      });
    }
  </script>
</body>
</html>
