<?php
declare(strict_types=1);
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';
requireRole('profesor');

$profesorId = currentUserId();
$nombre = $_SESSION['nombre'] ?? '';
$claseId = (int)($_GET['clase_id'] ?? 0);

if ($claseId <= 0) {
    header('Location: dashboard.php?error=clase_invalida');
    exit;
}

// Verificar que el profesor sea dueño de la clase
$stmt = $pdo->prepare("SELECT * FROM clases WHERE id = ? AND profesor_id = ? LIMIT 1");
$stmt->execute([$claseId, $profesorId]);
$clase = $stmt->fetch();
if (!$clase) {
    header('Location: dashboard.php?error=acceso_denegado');
    exit;
}

// Eliminar material
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_material') {
    csrfCheck();
    $materialId = (int)($_POST['material_id'] ?? 0);
    $stmt = $pdo->prepare("
        SELECT m.ruta_archivo FROM materiales m
        JOIN clases c ON c.id = m.clase_id
        WHERE m.id = ? AND c.profesor_id = ? LIMIT 1
    ");
    $stmt->execute([$materialId, $profesorId]);
    $mat = $stmt->fetch();
    if ($mat) {
        @unlink(__DIR__ . '/../' . $mat['ruta_archivo']);
        $pdo->prepare("DELETE FROM materiales WHERE id = ?")->execute([$materialId]);
        flashSet('success', 'Material eliminado.');
    } else {
        flashSet('error', 'No tienes permiso para eliminar ese material.');
    }
    header('Location: clase.php?clase_id=' . $claseId);
    exit;
}

// Eliminar entrega (archivo + registro)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_entrega') {
    csrfCheck();
    $entregaId = (int)($_POST['entrega_id'] ?? 0);
    $stmt = $pdo->prepare("
        SELECT e.ruta_archivo FROM entregas e
        JOIN clases c ON c.id = e.clase_id
        WHERE e.id = ? AND c.profesor_id = ? LIMIT 1
    ");
    $stmt->execute([$entregaId, $profesorId]);
    $ent = $stmt->fetch();
    if ($ent) {
        @unlink(__DIR__ . '/../' . $ent['ruta_archivo']);
        $pdo->prepare("DELETE FROM entregas WHERE id = ?")->execute([$entregaId]);
        flashSet('success', 'Entrega eliminada.');
    } else {
        flashSet('error', 'No tienes permiso para eliminar esa entrega.');
    }
    header('Location: clase.php?clase_id=' . $claseId);
    exit;
}

// Materiales de la clase
$stmt = $pdo->prepare("
    SELECT * FROM materiales WHERE clase_id = ? ORDER BY subido_en DESC
");
$stmt->execute([$claseId]);
$materiales = $stmt->fetchAll();

// Estudiantes inscritos
$stmt = $pdo->prepare("
    SELECT u.id, u.nombre, u.email, i.unido_en
    FROM inscripciones i
    JOIN usuarios u ON u.id = i.estudiante_id
    WHERE i.clase_id = ?
    ORDER BY i.unido_en ASC
");
$stmt->execute([$claseId]);
$estudiantes = $stmt->fetchAll();

// Entregas con datos del estudiante y calificación
$stmt = $pdo->prepare("
    SELECT e.*, u.nombre AS estudiante_nombre, u.email AS estudiante_email
    FROM entregas e
    JOIN usuarios u ON u.id = e.estudiante_id
    WHERE e.clase_id = ?
    ORDER BY e.entregado_en DESC
");
$stmt->execute([$claseId]);
$entregas = $stmt->fetchAll();

// =============================================================================
// Módulo de Asistencia (nuevo): fecha seleccionada, estados del día y resumen
// histórico por estudiante inscrito. Si la migración aún no se aplicó, la
// sección muestra un aviso y el resto de la vista sigue funcionando igual.
// =============================================================================
require_once __DIR__ . '/../includes/asistencia.php';

$asistenciaFecha = isset($_GET['fecha']) && is_string($_GET['fecha']) ? trim($_GET['fecha']) : '';
if (!fechaAsistenciaValida($asistenciaFecha)) {
    $asistenciaFecha = date('Y-m-d'); // por defecto: hoy
}

$asistenciaTablaDisponible = true;
$asistenciaPorEstudiante = [];  // estudiante_id => ['estado' => ..., 'observacion' => ...]
$resumenAsistencia = [];        // estudiante_id => resumen calculado

try {
    // Asistencia registrada para la fecha seleccionada
    $stmt = $pdo->prepare("
        SELECT estudiante_id, estado, observacion
        FROM asistencias
        WHERE clase_id = ? AND fecha = ?
    ");
    $stmt->execute([$claseId, $asistenciaFecha]);
    foreach ($stmt->fetchAll() as $fila) {
        $asistenciaPorEstudiante[(int)$fila['estudiante_id']] = [
            'estado' => (string)$fila['estado'],
            'observacion' => $fila['observacion'],
        ];
    }

    // Resumen histórico por estudiante (solo inscritos actualmente en la clase)
    $stmt = $pdo->prepare("
        SELECT a.estudiante_id, a.estado, COUNT(*) AS cantidad
        FROM asistencias a
        INNER JOIN inscripciones i
            ON i.clase_id = a.clase_id AND i.estudiante_id = a.estudiante_id
        WHERE a.clase_id = ?
        GROUP BY a.estudiante_id, a.estado
    ");
    $stmt->execute([$claseId]);
    $conteosAsistencia = [];
    foreach ($stmt->fetchAll() as $fila) {
        $conteosAsistencia[(int)$fila['estudiante_id']][(string)$fila['estado']] = (int)$fila['cantidad'];
    }
    foreach ($estudiantes as $est) {
        $estId = (int)$est['id'];
        $resumenAsistencia[$estId] = calcularResumenAsistencia($conteosAsistencia[$estId] ?? []);
    }
} catch (PDOException $e) {
    if ((string)$e->getCode() === '42S02') {
        // Tabla `asistencias` inexistente: migración pendiente, no romper la vista.
        $asistenciaTablaDisponible = false;
    } else {
        throw $e;
    }
}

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
  <title><?= e($clase['nombre_clase']) ?> - Profesor</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/styles.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/asistencia.css">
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
        <a href="dashboard.php" class="btn btn-outline btn-sm"><i class="fas fa-arrow-left mr-2"></i>Volver a mis clases</a>
        <span class="text-sm text-gray-600 hidden md:inline">
          <i class="fas fa-user mr-1"></i><?= e($nombre) ?>
        </span>
        <button class="menu-toggle md:hidden" aria-label="Menú">
          <i class="fas fa-bars text-xl"></i>
        </button>
        <a href="<?= BASE_URL ?>/logout.php" class="btn btn-danger btn-sm"><i class="fas fa-sign-out-alt mr-2"></i>Cerrar sesión</a>
      </div>
    </div>
  </nav>

  <div class="container">
    <div class="page-header flex flex-col md:flex-row md:items-center justify-between gap-3">
      <div>
        <h1 class="page-title"><?= e($clase['nombre_clase']) ?></h1>
        <p class="page-subtitle">
          <i class="fas fa-book mr-1 text-primary"></i><?= e($clase['materia']) ?>
          <?php if ($clase['descripcion']): ?>
            <span class="ml-3 text-gray-400">·</span>
            <?= e($clase['descripcion']) ?>
          <?php endif; ?>
        </p>
      </div>
      <div class="flex gap-2">
        <a href="clase.php?clase_id=<?= $claseId ?>" class="btn btn-outline btn-sm"><i class="fas fa-sync-alt mr-1"></i>Actualizar</a>
        <button type="button" class="copy-btn btn-sm" data-code="<?= e($clase['codigo_acceso']) ?>">
          <i class="fas fa-copy mr-1"></i>Código <?= e($clase['codigo_acceso']) ?>
        </button>
      </div>
    </div>

    <?= flashHtml() ?>

    <?php if ($error): ?>
      <div role="alert" class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div role="alert" class="mb-4 p-3 rounded-lg bg-green-50 border border-green-200 text-green-800 text-sm"><?= e($success) ?></div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

      <!-- Subir material + estudiantes -->
      <div class="lg:col-span-4 space-y-6">
        <div class="card">
          <div class="card-title">
            <i class="fas fa-upload text-primary"></i> Subir material
          </div>
          <form action="<?= BASE_URL ?>/actions/upload_chunk.php" method="POST" enctype="multipart/form-data" class="space-y-3" data-chunked="1" id="form-subir-material">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="tipo" value="material">
            <input type="hidden" name="clase_id" value="<?= $claseId ?>">
            <div class="form-group">
              <label for="titulo-material">Título del material</label>
              <input type="text" name="titulo" id="titulo-material" required class="form-control"
                     placeholder="Ej. Guía de laboratorio N°1">
            </div>
            <div class="form-group">
              <label for="descripcion-material">Descripción (opcional)</label>
              <textarea name="comentario" id="descripcion-material" class="form-control" placeholder="¿Qué contiene este archivo?"></textarea>
            </div>
            <div class="form-group">
              <label for="archivo-material">Archivo (cualquier formato: CAD, 3D, PDF, ZIP, etc.)</label>
              <input type="file" name="chunk" id="archivo-material" required class="form-control">
              <p class="form-hint">Sin límite de peso por fragmento (subida por bloques de 5 MB). Extensiones aceptadas: DWG, DXF, 3DM, SKP, STL, ZIP, RAR, PDF y cualquier otro.</p>
            </div>
            <button type="submit" class="w-full btn btn-primary py-2.5" id="btn-subir-material">
              <i class="fas fa-cloud-upload-alt mr-2"></i>Subir material
            </button>
            <div id="estado-subir-material" class="mt-2 text-sm hidden"></div>
          </form>
        </div>

        <div class="card">
          <div class="card-title">
            <i class="fas fa-users text-primary"></i> Estudiantes unidos
            <span class="ml-2 badge badge-info"><?= count($estudiantes) ?></span>
          </div>
          <?php if (empty($estudiantes)): ?>
            <div class="empty-state py-4">
              <p class="text-sm text-gray-500">Ningún estudiante se ha unido aún.</p>
              <p class="text-xs text-gray-400 mt-2">Comparte el código: <strong><?= e($clase['codigo_acceso']) ?></strong></p>
            </div>
          <?php else: ?>
            <div class="space-y-2">
              <?php foreach ($estudiantes as $est): ?>
                <div class="flex items-center justify-between p-2 rounded bg-gray-50 border border-gray-100 text-sm">
                  <div>
                    <div class="font-semibold text-gray-800"><?= e($est['nombre']) ?></div>
                    <div class="text-xs text-gray-500"><?= e($est['email']) ?></div>
                  </div>
                  <div class="text-xs text-gray-400">
                    <?= date('d/m/Y', strtotime($est['unido_en'])) ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Entregas -->
      <div class="lg:col-span-8 space-y-6">
        <div class="card">
          <div class="card-title flex items-center justify-between">
            <div>
              <i class="fas fa-paper-plane text-primary mr-1"></i>
              Trabajos entregados
              <span class="ml-2 badge badge-info"><?= count($entregas) ?></span>
            </div>
          </div>
          <?php if (empty($entregas)): ?>
            <div class="empty-state py-8">
              <p class="text-gray-500">No hay entregas aún.</p>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table>
                <thead>
                  <tr>
                    <th>Estudiante</th>
                    <th>Título</th>
                    <th>Archivo</th>
                    <th>Fecha</th>
                    <th>Calificación</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($entregas as $e): ?>
                    <tr>
                      <td>
                        <div class="font-semibold"><?= e($e['estudiante_nombre']) ?></div>
                        <div class="text-xs text-gray-500"><?= e($e['estudiante_email']) ?></div>
                      </td>
                      <td><?= e($e['titulo']) ?><?= $e['comentario'] ? '<br><span class="text-xs text-gray-400 truncate max-w-xs block mt-1">"'.e($e['comentario']).'"</span>' : '' ?></td>
                      <td>
                        <a href="<?= BASE_URL ?>/actions/descargar.php?tipo=entrega&id=<?= (int)$e['id'] ?>" class="flex items-center gap-1 text-primary hover:underline text-sm">
                          <i class="fas fa-download"></i> <?= e($e['nombre_original']) ?>
                        </a>
                        <div class="text-xs text-gray-400 mt-1">
                          <?= number_format($e['tamano'] / 1024, 1) ?> KB
                        </div>
                      </td>
                      <td class="text-xs text-gray-600"><?= date('d/m/Y H:i', strtotime($e['entregado_en'])) ?></td>
                      <td>
                        <?php if ($e['calificacion']): ?>
                          <span class="badge badge-success"><?= e($e['calificacion']) ?></span>
                        <?php else: ?>
                          <span class="badge badge-warning">Sin calificar</span>
                        <?php endif; ?>
                        <?php if ($e['devolucion']): ?>
                          <div class="text-xs text-gray-500 mt-1 max-w-xs truncate"><?= e($e['devolucion']) ?></div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <form action="<?= BASE_URL ?>/actions/calificar.php" method="POST" data-fetch="1" class="flex gap-2 items-end" onsubmit="event.preventDefault(); calificarEntrega(this, <?= (int)$e['id'] ?>)">
                          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                          <input type="hidden" name="entrega_id" value="<?= (int)$e['id'] ?>">
                          <input type="text" name="calificacion" value="<?= e($e['calificacion'] ?? '') ?>" class="grade-input text-center" placeholder="Nota">
                          <button type="submit" class="btn btn-primary btn-sm px-3"><i class="fas fa-save"></i></button>
                        </form>
                        <form method="POST" style="display:inline;margin-top:4px;" onsubmit="return confirm('¿Eliminar esta entrega? Se borrará el archivo.')">
                          <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                          <input type="hidden" name="action" value="delete_entrega">
                          <input type="hidden" name="entrega_id" value="<?= (int)$e['id'] ?>">
                          <button type="submit" class="btn btn-danger btn-sm px-2" title="Eliminar entrega"><i class="fas fa-trash"></i></button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div>

    <!-- ===================== Módulo de Asistencia (nuevo) ===================== -->
    <div class="card asistencia-card" id="seccion-asistencia">
      <div class="card-title">
        <i class="fas fa-calendar-check text-primary"></i>
        Asistencia
        <span class="ml-2 badge badge-info"><?= count($estudiantes) ?> estudiantes</span>
      </div>

      <?php if (!$asistenciaTablaDisponible): ?>
        <div class="asistencia-aviso">
          <i class="fas fa-triangle-exclamation mr-1"></i>
          El módulo de asistencia aún no está instalado en la base de datos. Ejecuta la migración
          <code>migrations/add_asistencias.sql</code> para habilitarlo.
        </div>
      <?php else: ?>
        <form method="GET" action="clase.php" class="asistencia-fecha-form" id="form-fecha-asistencia">
          <input type="hidden" name="clase_id" value="<?= $claseId ?>">
          <div class="asistencia-fecha-grupo">
            <label for="asistencia-fecha">Fecha de asistencia</label>
            <input type="date" name="fecha" id="asistencia-fecha" value="<?= e($asistenciaFecha) ?>" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-outline btn-sm" id="btn-cambiar-fecha">
            <i class="fas fa-calendar-day mr-1"></i>Cargar fecha
          </button>
        </form>

        <?php if (empty($estudiantes)): ?>
          <div class="empty-state py-8">
            <p class="text-gray-500">No hay estudiantes inscritos en esta clase para registrar asistencia.</p>
          </div>
        <?php else: ?>
          <p class="asistencia-ayuda">
            <i class="fas fa-circle-info mr-1"></i>
            Fecha seleccionada: <strong><?= e(date('d/m/Y', strtotime($asistenciaFecha))) ?></strong>.
            Si un estudiante no tiene registro ese día, el selector aparece como <strong>Presente</strong> por defecto.
          </p>

          <form action="<?= BASE_URL ?>/actions/guardar_asistencia.php" method="POST" id="form-asistencia">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="clase_id" value="<?= $claseId ?>">
            <input type="hidden" name="fecha" value="<?= e($asistenciaFecha) ?>">

            <div class="table-responsive">
              <table class="asistencia-table">
                <thead>
                  <tr>
                    <th>Estudiante</th>
                    <th class="asistencia-num" title="Presente">P</th>
                    <th class="asistencia-num" title="Ausente">A</th>
                    <th class="asistencia-num" title="Llegada tarde">T</th>
                    <th class="asistencia-num" title="Justificada">J</th>
                    <th class="asistencia-num" title="(Presente + Tarde + Justificada) / Total × 100">% Asistencia</th>
                    <th class="asistencia-num" title="100 − % Asistencia">% Inasistencia</th>
                    <th>Estado del día</th>
                    <th>Observación (opcional)</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($estudiantes as $est): ?>
                    <?php
                      $estId = (int)$est['id'];
                      $registroDia = $asistenciaPorEstudiante[$estId] ?? null;
                      $estadoActual = $registroDia['estado'] ?? 'presente';
                      $observacionActual = (string)($registroDia['observacion'] ?? '');
                      $resumen = $resumenAsistencia[$estId] ?? calcularResumenAsistencia([]);
                    ?>
                    <tr data-estudiante-id="<?= $estId ?>" data-estudiante-nombre="<?= e($est['nombre']) ?>">
                      <td>
                        <div class="asistencia-estudiante-nombre"><?= e($est['nombre']) ?></div>
                        <div class="asistencia-estudiante-email"><?= e($est['email']) ?></div>
                      </td>
                      <td class="asistencia-num" data-resumen="p"><?= (int)$resumen['p'] ?></td>
                      <td class="asistencia-num" data-resumen="a"><?= (int)$resumen['a'] ?></td>
                      <td class="asistencia-num" data-resumen="t"><?= (int)$resumen['t'] ?></td>
                      <td class="asistencia-num" data-resumen="j"><?= (int)$resumen['j'] ?></td>
                      <td class="asistencia-num asistencia-pct asistencia-pct-ok" data-resumen="asistencia" title="Total de registros: <?= (int)$resumen['total'] ?>"><?= number_format((float)$resumen['porcentaje_asistencia'], 1) ?>%</td>
                      <td class="asistencia-num asistencia-pct asistencia-pct-bad" data-resumen="inasistencia"><?= number_format((float)$resumen['porcentaje_inasistencia'], 1) ?>%</td>
                      <td>
                        <select name="asistencias[<?= $estId ?>]" class="asistencia-select estado-<?= e($estadoActual) ?>" aria-label="Estado de asistencia de <?= e($est['nombre']) ?>">
                          <?php foreach (asistenciaEtiquetas() as $valorEstado => $etiquetaEstado): ?>
                            <option value="<?= e($valorEstado) ?>"<?= $estadoActual === $valorEstado ? ' selected' : '' ?>><?= e($etiquetaEstado) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </td>
                      <td>
                        <input type="text" name="observaciones[<?= $estId ?>]" value="<?= e($observacionActual) ?>" maxlength="255" class="form-control asistencia-obs" placeholder="Ej. Llegó 10 min tarde / cita médica" aria-label="Observación de <?= e($est['nombre']) ?>">
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <p class="asistencia-ayuda mt-2 mb-2">
              <strong>P</strong> = Presente · <strong>A</strong> = Ausente · <strong>T</strong> = Llegada tarde · <strong>J</strong> = Justificada.
              <strong>% Asistencia</strong> = (P + T + J) / Total × 100 · <strong>% Inasistencia</strong> = 100 − % Asistencia · Total = registros del estudiante en la clase.
            </p>

            <div class="asistencia-acciones">
              <button type="submit" class="btn btn-primary" id="btn-guardar-asistencia">
                <i class="fas fa-save mr-2"></i>Guardar asistencia
              </button>
            </div>
            <div id="asistencia-mensaje" class="asistencia-mensaje hidden mt-2" role="status" aria-live="polite"></div>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>

  </div>

  <nav class="nav-links" id="mobile-menu">
    <a href="clase.php?clase_id=<?= $claseId ?>">Ver clase</a>
    <a href="dashboard.php">Mis clases</a>
    <a href="<?= BASE_URL ?>/logout.php">Cerrar sesión</a>
  </nav>

  <script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?: '1' ?>"></script>
  <script src="<?= BASE_URL ?>/assets/js/asistencia.js?v=<?= @filemtime(__DIR__ . '/../assets/js/asistencia.js') ?: '1' ?>"></script>
  <script>
    document.querySelector('.menu-toggle')?.addEventListener('click', () => {
      document.getElementById('mobile-menu').classList.toggle('open');
    });

    async function calificarEntrega(form, entregaId) {
      const btn = form.querySelector('button[type="submit"]');
      const notaInput = form.querySelector('input[name="calificacion"]');
      const original = btn.innerHTML;
      setLoading(btn, true);

      const formData = new FormData(form);
      formData.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);

      try {
        const data = await fetchJson('<?= BASE_URL ?>/actions/calificar.php', { method: 'POST', body: formData });
        if (data.ok) {
          toast(data.message || 'Calificación guardada', 'success');
          btn.innerHTML = '<i class="fas fa-check"></i>';
          btn.classList.replace('btn-primary', 'btn-success');
          setTimeout(() => { location.reload(); }, 700);
        } else {
          toast(data.error || 'Error al calificar', 'error');
        }
      } catch (err) {
        toast(err.message || 'Error de red', 'error');
      } finally {
        setLoading(btn, false);
      }
    }
  </script>
</body>
</html>
