<?php
declare(strict_types=1);
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../config/db.php';
requireRole('estudiante');

$estudianteId = currentUserId();
$nombre = $_SESSION['nombre'] ?? '';

// Ruta canónica del estudiante: estudiante/clase.php?id={clase_id}
// Se mantiene compatibilidad con el parámetro antiguo ?clase_id=.
$claseId = 0;
foreach (['id', 'clase_id'] as $param) {
    if (!isset($_GET[$param])) {
        continue;
    }
    $valor = filter_var($_GET[$param], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($valor !== false) {
        $claseId = (int)$valor;
        break;
    }
}

if ($claseId <= 0) {
    header('Location: dashboard.php?error=clase_invalida');
    exit;
}

// Verificar inscripción con los mismos campos de la tabla inscripciones:
// estudiante_id = currentUserId() (sesión: $_SESSION['usuario_id']) y clase_id = clases.id.
$stmt = $pdo->prepare("
    SELECT c.*, u.nombre AS profesor_nombre
    FROM clases c
    INNER JOIN usuarios u ON u.id = c.profesor_id
    INNER JOIN inscripciones i ON i.clase_id = c.id AND i.estudiante_id = ?
    WHERE c.id = ?
    LIMIT 1
");
$stmt->execute([$estudianteId, $claseId]);
$clase = $stmt->fetch();
if (!$clase) {
    header('Location: dashboard.php?error=no_inscrito');
    exit;
}

// Materiales de la clase
$stmt = $pdo->prepare("SELECT * FROM materiales WHERE clase_id = ? ORDER BY subido_en DESC");
$stmt->execute([$claseId]);
$materiales = $stmt->fetchAll();

// Mis entregas
$stmt = $pdo->prepare("
    SELECT * FROM entregas WHERE clase_id = ? AND estudiante_id = ? ORDER BY entregado_en DESC
");
$stmt->execute([$claseId, $estudianteId]);
$misEntregas = $stmt->fetchAll();

// =============================================================================
// Módulo de Asistencia (nuevo): historial y resumen del estudiante en la clase.
// Si la migración aún no se aplicó, la sección muestra un aviso sin romper la vista.
// =============================================================================
require_once __DIR__ . '/../includes/asistencia.php';

$asistenciaTablaDisponible = true;
$misAsistencias = [];
$resumenMiAsistencia = calcularResumenAsistencia([]);

try {
    // Orden cronológico (más antigua primero).
    $stmt = $pdo->prepare("
        SELECT fecha, estado, observacion
        FROM asistencias
        WHERE clase_id = ? AND estudiante_id = ?
        ORDER BY fecha ASC, id ASC
    ");
    $stmt->execute([$claseId, $estudianteId]);
    $misAsistencias = $stmt->fetchAll();

    $conteosMiAsistencia = [];
    foreach ($misAsistencias as $fila) {
        $estado = (string)$fila['estado'];
        $conteosMiAsistencia[$estado] = ($conteosMiAsistencia[$estado] ?? 0) + 1;
    }
    $resumenMiAsistencia = calcularResumenAsistencia($conteosMiAsistencia);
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
  <title><?= e($clase['nombre_clase']) ?> - Estudiante</title>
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
        <div class="brand-icon"><i class="fas fa-user-graduate"></i></div>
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
          <span class="ml-3 text-gray-400">·</span>
          Profesor: <?= e($clase['profesor_nombre']) ?>
        </p>
      </div>
      <div class="text-right hidden md:block">
        <div class="text-xs font-bold text-primary bg-blue-50 px-2 py-1 rounded inline-block">
          Código: <span class="font-mono"><?= e($clase['codigo_acceso']) ?></span>
        </div>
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

      <!-- Materiales -->
      <div class="lg:col-span-7 space-y-6">
        <div class="card">
          <div class="card-title">
            <i class="fas fa-folder text-primary mr-1"></i>
            Materiales y consignas
            <span class="ml-2 badge badge-info"><?= count($materiales) ?></span>
          </div>
          <?php if (empty($materiales)): ?>
            <div class="empty-state py-8">
              <p class="text-gray-500">El profesor aún no ha subido materiales.</p>
            </div>
          <?php else: ?>
            <div class="space-y-3">
              <?php foreach ($materiales as $m): ?>
                <div class="file-list-item">
                  <div class="file-icon default">
                    <?php
                      $ext = strtolower(pathinfo($m['nombre_original'], PATHINFO_EXTENSION));
                      $iconMap = [
                        // Documentos ofimáticos
                        'pdf' => 'fa-file-pdf', 'doc' => 'fa-file-word', 'docx' => 'fa-file-word',
                        'xls' => 'fa-file-excel', 'xlsx' => 'fa-file-excel',
                        'ppt' => 'fa-file-powerpoint', 'pptx' => 'fa-file-powerpoint',
                        'odt' => 'fa-file-word', 'ods' => 'fa-file-excel', 'odp' => 'fa-file-powerpoint',
                        // Imágenes
                        'jpg' => 'fa-file-image', 'jpeg' => 'fa-file-image', 'png' => 'fa-file-image', 'gif' => 'fa-file-image', 'svg' => 'fa-file-image',
                        // Texto / datos
                        'txt' => 'fa-file-alt', 'csv' => 'fa-file-alt', 'md' => 'fa-file-alt',
                        // Comprimidos
                        'zip' => 'fa-file-archive', 'rar' => 'fa-file-archive', '7z' => 'fa-file-archive', 'iso' => 'fa-file-archive',
                        // CAD / Diseño técnico / 3D
                        'dwg' => 'fa-file-cad', 'dxf' => 'fa-file-cad', 'dwt' => 'fa-file-cad', 'bak' => 'fa-file-cad',
                        'ctb' => 'fa-file-cad', 'stb' => 'fa-file-cad', '3dm' => 'fa-file-cad', '3dmbak' => 'fa-file-cad',
                        'rhl' => 'fa-file-cad', 'skp' => 'fa-file-cad', 'blend' => 'fa-file-cad',
                        'stl' => 'fa-file-cad', 'obj' => 'fa-file-cad', 'fbx' => 'fa-file-cad',
                        'step' => 'fa-file-cad', 'stp' => 'fa-file-cad', 'iges' => 'fa-file-cad', 'igs' => 'fa-file-cad', 'sat' => 'fa-file-cad',
                        // Electrónica / código
                        'ino' => 'fa-file-code', 'fzz' => 'fa-file-code',
                      ];
                      $iconClass = $iconMap[$ext] ?? 'fa-file';
                    ?>
                    <i class="fas <?= $iconClass ?>"></i>
                  </div>
                  <div class="file-meta">
                    <div class="file-name"><?= e($m['titulo']) ?></div>
                    <?php if ($m['descripcion']): ?>
                      <div class="file-desc"><?= e($m['descripcion']) ?></div>
                    <?php endif; ?>
                    <div class="file-size">
                      <i class="fas fa-clock mr-1"></i><?= date('d/m/Y H:i', strtotime($m['subido_en'])) ?>
                      &middot;
                      <i class="fas fa-weight-hanging mr-1"></i><?= number_format($m['tamano'] / 1024, 1) ?> KB
                    </div>
                  </div>
                  <a href="<?= BASE_URL ?>/actions/descargar.php?tipo=material&id=<?= (int)$m['id'] ?>" class="btn btn-primary btn-sm">
                    <i class="fas fa-download"></i> Descargar
                  </a>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Subir entrega -->
        <div class="card">
          <div class="card-title">
            <i class="fas fa-paper-plane text-primary"></i> Enviar trabajo
          </div>
          <form action="<?= BASE_URL ?>/actions/upload_chunk.php" method="POST" enctype="multipart/form-data" class="space-y-3" data-chunked="1" id="form-subir-entrega">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="tipo" value="entrega">
            <input type="hidden" name="clase_id" value="<?= $claseId ?>">
            <div class="form-group">
              <label for="titulo-entrega">Título del trabajo</label>
              <input type="text" name="titulo" id="titulo-entrega" required class="form-control"
                     placeholder="Ej. Informe de laboratorio N°1">
            </div>
            <div class="form-group">
              <label for="comentario-entrega">Comentario (opcional)</label>
              <textarea name="comentario" id="comentario-entrega" class="form-control" placeholder="Algún comentario para el profesor..."></textarea>
            </div>
            <div class="form-group">
              <label for="archivo-entrega">Archivo a entregar (cualquier formato: CAD, 3D, PDF, ZIP, etc.)</label>
              <input type="file" name="chunk" id="archivo-entrega" required class="form-control">
              <p class="form-hint">Sin límite de peso por fragmento (subida por bloques de 5 MB). Extensiones: DWG, DXF, 3DM, SKP, STL, ZIP, RAR, PDF y cualquier otro.</p>
            </div>
            <button type="submit" class="w-full btn btn-primary py-2.5" id="btn-subir-entrega">
              <i class="fas fa-paper-plane mr-2"></i>Enviar trabajo
            </button>
            <div id="estado-subir-entrega" class="mt-2 text-sm hidden"></div>
          </form>
        </div>
      </div>

      <!-- Mis entregas -->
      <div class="lg:col-span-5 space-y-6">
        <div class="card">
          <div class="card-title flex items-center justify-between">
            <div>
              <i class="fas fa-clipboard-list text-primary mr-1"></i>
              Mis entregas
              <span class="ml-2 badge badge-info"><?= count($misEntregas) ?></span>
            </div>
          </div>
          <?php if (empty($misEntregas)): ?>
            <div class="empty-state py-8">
              <p class="text-gray-500">No has entregado trabajos aún.</p>
            </div>
          <?php else: ?>
            <div class="space-y-4">
              <?php foreach ($misEntregas as $e): ?>
                <div class="border rounded-lg p-3 bg-white border-gray-100">
                  <div class="flex justify-between items-start mb-1">
                    <div class="font-semibold text-gray-800"><?= e($e['titulo']) ?></div>
                    <span class="badge <?= $e['calificacion'] ? 'badge-success' : 'badge-warning' ?>">
                      <?= $e['calificacion'] ? 'Calificado' : 'Entregado' ?>
                    </span>
                  </div>
                  <?php if ($e['comentario']): ?>
                    <div class="text-sm text-gray-600 mb-2"><?= e($e['comentario']) ?></div>
                  <?php endif; ?>
                  <div class="flex items-center gap-2 mb-2">
                    <a href="<?= BASE_URL ?>/actions/descargar.php?tipo=entrega&id=<?= (int)$e['id'] ?>" class="text-sm text-primary hover:underline flex items-center gap-1">
                      <i class="fas fa-download"></i> Descargar archivo
                    </a>
                    <span class="text-xs text-gray-400">
                      <?= date('d/m/Y H:i', strtotime($e['entregado_en'])) ?>
                    </span>
                  </div>
                  <?php if ($e['calificacion']): ?>
                    <div class="flex items-center gap-3 text-xs">
                      <span class="text-gray-600 font-semibold">Calificación:</span>
                      <span class="font-bold text-green-700 bg-green-50 px-2 py-0.5 rounded"><?= e($e['calificacion']) ?></span>
                      <?php if ($e['devolucion']): ?>
                        <span class="text-gray-600">·</span>
                        <span class="text-gray-600 italic max-w-xs truncate block md:inline-block" title="<?= e($e['devolucion']) ?>">Devolución: <?= e($e['devolucion']) ?></span>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div>

    <!-- ===================== Módulo de Asistencia (nuevo) ===================== -->
    <div class="card asistencia-card" id="seccion-mi-asistencia">
      <div class="card-title">
        <i class="fas fa-calendar-check text-primary"></i>
        Mi asistencia
        <span class="ml-2 badge badge-info"><?= count($misAsistencias) ?> registros</span>
      </div>

      <?php if (!$asistenciaTablaDisponible): ?>
        <div class="asistencia-aviso">
          <i class="fas fa-triangle-exclamation mr-1"></i>
          El módulo de asistencia aún no está disponible. El profesor debe aplicar la migración
          <code>migrations/add_asistencias.sql</code>.
        </div>
      <?php else: ?>
        <div class="asistencia-stats">
          <div class="asistencia-stat asistencia">
            <span class="valor"><?= number_format((float)$resumenMiAsistencia['porcentaje_asistencia'], 1) ?>%</span>
            <span class="etiqueta">% Asistencia</span>
          </div>
          <div class="asistencia-stat inasistencia">
            <span class="valor"><?= number_format((float)$resumenMiAsistencia['porcentaje_inasistencia'], 1) ?>%</span>
            <span class="etiqueta">% Inasistencia</span>
          </div>
          <div class="asistencia-stat presente">
            <span class="valor"><?= (int)$resumenMiAsistencia['p'] ?></span>
            <span class="etiqueta">Presentes</span>
          </div>
          <div class="asistencia-stat tarde">
            <span class="valor"><?= (int)$resumenMiAsistencia['t'] ?></span>
            <span class="etiqueta">Llegadas tarde</span>
          </div>
          <div class="asistencia-stat justificada">
            <span class="valor"><?= (int)$resumenMiAsistencia['j'] ?></span>
            <span class="etiqueta">Justificadas</span>
          </div>
          <div class="asistencia-stat ausente">
            <span class="valor"><?= (int)$resumenMiAsistencia['a'] ?></span>
            <span class="etiqueta">Ausentes</span>
          </div>
        </div>

        <?php if (empty($misAsistencias)): ?>
          <div class="empty-state py-8">
            <p class="text-gray-500">Aún no tienes registros de asistencia en esta clase.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="asistencia-table">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Estado</th>
                  <th>Observación</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($misAsistencias as $asistencia): ?>
                  <?php
                    $estadoAsistencia = (string)$asistencia['estado'];
                    $claseEstado = in_array($estadoAsistencia, ASISTENCIA_ESTADOS, true) ? $estadoAsistencia : 'presente';
                  ?>
                  <tr>
                    <td class="asistencia-fecha-celda"><?= e(date('d/m/Y', strtotime((string)$asistencia['fecha']))) ?></td>
                    <td>
                      <span class="asistencia-badge <?= e($claseEstado) ?>"><?= e(asistenciaEtiquetaEstado($estadoAsistencia)) ?></span>
                    </td>
                    <td>
                      <?php if ($asistencia['observacion'] !== null && trim((string)$asistencia['observacion']) !== ''): ?>
                        <span class="asistencia-obs-texto"><?= e((string)$asistencia['observacion']) ?></span>
                      <?php else: ?>
                        <span class="text-gray-400">—</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <p class="asistencia-ayuda mt-2 mb-2">
          <strong>% Asistencia</strong> = (Presente + Llegada tarde + Justificada) / Total × 100 ·
          <strong>% Inasistencia</strong> = 100 − % Asistencia. Total de registros: <strong><?= (int)$resumenMiAsistencia['total'] ?></strong>.
        </p>
      <?php endif; ?>
    </div>

  </div>

  <nav class="nav-links" id="mobile-menu">
    <a href="clase.php?id=<?= $claseId ?>">Ver clase</a>
    <a href="dashboard.php">Mis clases</a>
    <a href="<?= BASE_URL ?>/logout.php">Cerrar sesión</a>
  </nav>

  <script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?: '1' ?>"></script>
  <script>
    document.querySelector('.menu-toggle')?.addEventListener('click', () => {
      document.getElementById('mobile-menu').classList.toggle('open');
    });
  </script>
</body>
</html>
