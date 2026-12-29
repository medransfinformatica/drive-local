<?php
declare(strict_types=1);

// =============================================================================
// Módulo de Asistencia - funciones compartidas (sin salida ni efectos)
// =============================================================================

/**
 * Estados válidos de asistencia (coinciden con el ENUM de la tabla `asistencias`).
 */
const ASISTENCIA_ESTADOS = ['presente', 'ausente', 'tarde', 'justificada'];

/**
 * Etiquetas legibles para mostrar en la interfaz.
 *
 * @return array<string,string>
 */
function asistenciaEtiquetas(): array
{
    return [
        'presente' => 'Presente',
        'ausente' => 'Ausente',
        'tarde' => 'Llegada tarde',
        'justificada' => 'Justificada',
    ];
}

function asistenciaEtiquetaEstado(string $estado): string
{
    $etiquetas = asistenciaEtiquetas();
    return $etiquetas[$estado] ?? $estado;
}

function asistenciaEstadoValido(string $estado): bool
{
    return in_array($estado, ASISTENCIA_ESTADOS, true);
}

/**
 * Valida una fecha con formato estricto YYYY-MM-DD y fecha de calendario real
 * dentro del rango admitido por MySQL DATE (año >= 1000).
 */
function fechaAsistenciaValida(string $fecha): bool
{
    $fecha = trim($fecha);
    if ($fecha === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        return false;
    }
    if ((int)substr($fecha, 0, 4) < 1000) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    return $dt !== false && $dt->format('Y-m-d') === $fecha;
}

/**
 * Longitud en caracteres (no bytes) para respetar VARCHAR(255) en utf8mb4.
 */
function asistenciaLongitud(string $texto): int
{
    return function_exists('mb_strlen') ? mb_strlen($texto, 'UTF-8') : strlen($texto);
}

/**
 * Calcula el resumen de asistencia de un estudiante a partir de sus conteos por estado.
 *
 * Fórmula definida para todo el módulo:
 *   total          = presente + ausente + tarde + justificada
 *   % Asistencia   = (presente + tarde + justificada) / total * 100
 *   % Inasistencia = 100 - % Asistencia  (equivale a ausente / total * 100)
 * Si total === 0, ambos porcentajes son 0.0 (evita la división por cero).
 * Los porcentajes se redondean a 1 decimal.
 *
 * @param array<string,int|string> $conteosPorEstado p. ej. ['presente' => 3, 'ausente' => 1]
 * @return array{p:int,a:int,t:int,j:int,total:int,porcentaje_asistencia:float,porcentaje_inasistencia:float}
 */
function calcularResumenAsistencia(array $conteosPorEstado): array
{
    $p = max(0, (int)($conteosPorEstado['presente'] ?? 0));
    $a = max(0, (int)($conteosPorEstado['ausente'] ?? 0));
    $t = max(0, (int)($conteosPorEstado['tarde'] ?? 0));
    $j = max(0, (int)($conteosPorEstado['justificada'] ?? 0));
    $total = $p + $a + $t + $j;

    if ($total === 0) {
        $porcentajeAsistencia = 0.0;
        $porcentajeInasistencia = 0.0;
    } else {
        // Presente, llegada tarde y justificada cuentan como asistencia efectiva.
        $porcentajeAsistencia = round((($p + $t + $j) / $total) * 100, 1);
        $porcentajeInasistencia = round(100 - $porcentajeAsistencia, 1);
    }

    return [
        'p' => $p,
        'a' => $a,
        't' => $t,
        'j' => $j,
        'total' => $total,
        'porcentaje_asistencia' => $porcentajeAsistencia,
        'porcentaje_inasistencia' => $porcentajeInasistencia,
    ];
}
