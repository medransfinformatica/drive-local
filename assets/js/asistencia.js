// =============================================================================
// Drive Local Escolar - Módulo de Asistencia (profesor)
// Envía el formulario de asistencia vía fetch() y muestra mensajes legibles
// (nunca JSON crudo). Actualiza los contadores/porcentajes sin recargar.
// =============================================================================
(function () {
  'use strict';

  const form = document.getElementById('form-asistencia');
  if (!form) return;

  const btn = document.getElementById('btn-guardar-asistencia');
  const msgBox = document.getElementById('asistencia-mensaje');

  function mostrarMensaje(texto, tipo) {
    if (!msgBox) return;
    msgBox.textContent = String(texto || '');
    msgBox.className = 'asistencia-mensaje ' + (tipo || 'info');
    msgBox.setAttribute('role', tipo === 'error' ? 'alert' : 'status');
  }

  function pintarSelect(select) {
    select.classList.remove('estado-presente', 'estado-ausente', 'estado-tarde', 'estado-justificada');
    if (select.value) {
      select.classList.add('estado-' + select.value);
    }
  }

  form.querySelectorAll('.asistencia-select').forEach((select) => {
    pintarSelect(select);
    select.addEventListener('change', () => pintarSelect(select));
  });

  function formatearPorcentaje(valor) {
    const num = Number(valor);
    return (Number.isFinite(num) ? num : 0).toFixed(1) + '%';
  }

  function actualizarResumen(resumen) {
    if (!resumen || !Array.isArray(resumen.estudiantes)) return;
    resumen.estudiantes.forEach((est) => {
      const fila = form.querySelector('tr[data-estudiante-id="' + String(est.estudiante_id) + '"]');
      if (!fila) return;
      const set = (campo, valor) => {
        const el = fila.querySelector('[data-resumen="' + campo + '"]');
        if (el) el.textContent = String(valor);
      };
      set('p', est.p);
      set('a', est.a);
      set('t', est.t);
      set('j', est.j);
      set('asistencia', formatearPorcentaje(est.porcentaje_asistencia));
      set('inasistencia', formatearPorcentaje(est.porcentaje_inasistencia));
    });
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (btn && btn.disabled) return;

    const contenidoOriginal = btn ? btn.innerHTML : '';
    if (btn) {
      btn.disabled = true;
      btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Guardando...';
    }
    mostrarMensaje('Guardando asistencia...', 'info');

    try {
      const formData = new FormData(form);
      const url = form.getAttribute('action') || '';
      const res = await fetch(url, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' },
      });

      const texto = await res.text();
      let data = null;
      try {
        data = texto ? JSON.parse(texto) : null;
      } catch (_) {
        data = null;
      }

      if (!res.ok || !data || data.ok !== true) {
        const mensaje = data && (data.error || data.message)
          ? String(data.error || data.message)
          : 'No se pudo guardar la asistencia (HTTP ' + res.status + ').';
        mostrarMensaje(mensaje, 'error');
        if (typeof window.toast === 'function') window.toast(mensaje, 'error');
        return;
      }

      const mensaje = String(data.message || 'Asistencia guardada correctamente.');
      actualizarResumen(data.resumen);
      mostrarMensaje(mensaje, 'success');
      if (typeof window.toast === 'function') window.toast(mensaje, 'success');
    } catch (_) {
      const mensaje = 'Error de conexión al guardar la asistencia. Inténtalo de nuevo.';
      mostrarMensaje(mensaje, 'error');
      if (typeof window.toast === 'function') window.toast(mensaje, 'error');
    } finally {
      if (btn) {
        btn.disabled = false;
        btn.innerHTML = contenidoOriginal;
      }
    }
  });
})();
