<?php
// =============================================================================
// Funciones de autenticación, sesiones y control de acceso por rol
// =============================================================================

// Configuración de sesión DEBE ir ANTES de session_start()
ini_set('session.cookie_httponly', '1');
ini_set('session.use_only_cookies', '1');

session_start();

// Genera o recupera un token CSRF para proteger formularios POST
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Valida el token CSRF enviado por POST (o por header X-CSRF-TOKEN para fetch)
function csrfCheck(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) && isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'];
    }

    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido.']);
        exit;
    }
}

// Verifica que exista una sesión activa. Redirige al login si no.
// No redirige si ya estamos en index.php (evita bucles de 1 sola página).
function requireAuth(): void
{
    if (empty($_SESSION['usuario_id'])) {
        $destino = BASE_URL . '/index.php?error=sesion_expirada';
        if ((basename($_SERVER['PHP_SELF'] ?? 'index.php') ?? 'index.php') !== 'index.php') {
            header('Location: ' . $destino);
            exit;
        }
    }
}

// Verifica sesión y rol específico. Redirige si no coincide.
// Compara roles normalizados (minúsculas, sin espacios) para que 'Estudiante',
// ' ESTUDIANTE ' o '' no provoquen un rebote falso.
function requireRole(string $rol): void
{
    requireAuth();
    $rolActual  = strtolower(trim($_SESSION['rol'] ?? ''));
    $rolEsperado = strtolower(trim($rol));
    if ($rolActual !== $rolEsperado) {
        $destino = BASE_URL . '/index.php?error=acceso_denegado';
        // No redirigir si ya estamos en index.php: rompe el posible ciclo
        // index.php -> dashboard(req rol invalido) -> index.php -> ...
        if ((basename($_SERVER['PHP_SELF'] ?? 'index.php') ?? 'index.php') !== 'index.php') {
            header('Location: ' . $destino);
            exit;
        }
    }
}

// Devuelve el rol del usuario logueado o cadena vacía
function currentRole(): string
{
    return $_SESSION['rol'] ?? '';
}

// Devuelve el ID del usuario logueado o 0
function currentUserId(): int
{
    return (int)($_SESSION['usuario_id'] ?? 0);
}

// Mensajes flash (éxito / error) que persisten una sola solicitud
function flashSet(string $key, string $message): void
{
    $_SESSION['flash'][$key] = $message;
}

function flashGet(string $key): ?string
{
    $val = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $val;
}

function flashHtml(): string
{
    $html = '';
    foreach (['success' => 'bg-green-100 border-green-400 text-green-800', 'error' => 'bg-red-100 border-red-400 text-red-800'] as $key => $cls) {
        $msg = flashGet($key);
        if ($msg) {
            $icon = $key === 'success'
                ? '<path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>'
                : '<path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.512 2.98H5.283c-1.3 0-2.262-1.646-1.512-2.98l5.58-9.92z" clip-rule="evenodd"/>';

            $html .= '<div role="alert" class="flash-msg mb-4 p-4 rounded-lg border ' . htmlspecialchars($cls) . ' text-sm flex items-center gap-3">
                        <svg class="w-5 h-5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">' . $icon . '</svg>
                        <span>' . htmlspecialchars($msg) . '</span>
                      </div>';
        }
    }
    return $html;
}

// Escapa HTML para prevenir XSS
function e(string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Formatea fecha para mostrar
function fechaLegible(string $fecha): string
{
    $dt = new DateTime($fecha, new DateTimeZone('America/Bogota'));
    return $dt->format('d/m/Y H:i');
}
