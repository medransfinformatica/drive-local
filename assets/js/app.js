// =============================================================================
// Drive Local Escolar - JavaScript Vanilla (ES6+)
// Soporte de subida por fragmentos (Chunked Upload) para archivos pesados
// =============================================================================

const API_BASE = 'actions';
const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
const BASE_URL_JS = document.querySelector('meta[name="base-url"]')?.content || '';
const CHUNK_SIZE = 2 * 1024 * 1024; // 2 MB por fragmento (seguro, muy por debajo del post_max_size por defecto)

// ---------------------------------------------------------------------------
// showToast global (a prueba de orden de carga).
// Se asigna explícitamente a window para que los scripts inline de las vistas
// lo encuentren siempre (sin type="module" que oculte símbolos).
// Acepta: string plano, string JSON (incluso doblemente serializado) u objeto
// { ok, message, error, reload }. Nunca muestra JSON crudo.
// ---------------------------------------------------------------------------
function parseToastJsonString(text) {
  if (typeof text !== 'string') return null;
  const trimmed = text.trim();
  if (!trimmed || (trimmed[0] !== '{' && trimmed[0] !== '[' && trimmed[0] !== '"')) return null;
  try {
    const parsed = JSON.parse(trimmed);
    return parsed === text ? null : parsed;
  } catch (_) {
    return null;
  }
}

function parseToastPayload(input, fallbackType = 'info') {
  let data = input;

  // Desenvolver strings JSON (soporta JSON.stringify(JSON.stringify(obj))).
  for (let depth = 0; depth < 4 && typeof data === 'string'; depth++) {
    const parsed = parseToastJsonString(data);
    if (parsed === null) break;
    data = parsed;
  }

  let message = '';
  let type = fallbackType || 'info';
  let reload = false;
  let ok;

  if (data && typeof data === 'object' && !Array.isArray(data)) {
    ok = data.ok;
    reload = data.reload === true || data.reload === 1 || data.reload === '1' || data.reload === 'true';

    // Extraer mensaje limpio; si message/error contiene JSON serializado, desenvolverlo.
    let candidates = [data.message, data.error, data.msg];
    for (let depth = 0; depth < 3 && !message; depth++) {
      let nested = null;
      for (const candidate of candidates) {
        if (typeof candidate !== 'string') continue;
        const trimmed = candidate.trim();
        if (!trimmed) continue;
        const parsed = parseToastJsonString(trimmed);
        if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
          nested = parsed;
          break;
        }
        message = trimmed;
        break;
      }
      if (nested) {
        if (nested.ok === false) ok = false;
        if (nested.reload === true) reload = true;
        candidates = [
          nested.message,
          nested.error,
          nested.msg,
          nested.already_enrolled ? 'Ya estás inscrito en esta clase.' : '',
        ];
      }
    }

    if (!message) {
      if (data.already_enrolled) message = 'Ya estás inscrito en esta clase.';
      else message = ok === false ? 'No se pudo completar la operación.' : 'Operación completada.';
    }

    if (ok === false) {
      type = 'error';
    } else if (ok === true && (!fallbackType || fallbackType === 'info')) {
      type = 'success';
    }
  } else if (typeof data === 'string' || typeof data === 'number') {
    message = String(data).trim();
    if (/^[\[{]/.test(message)) {
      // JSON inválido o mensaje que sigue siendo un objeto: nunca mostrar JSON crudo.
      message = 'Respuesta inválida del servidor.';
    }
  } else if (Array.isArray(data)) {
    message = data
      .map((item) => {
        if (typeof item === 'string') return item.trim();
        if (item && typeof item === 'object') return String(item.message || item.error || item.msg || '').trim();
        return '';
      })
      .filter(Boolean)
      .join(', ');
  }

  // Limpiar etiquetas HTML accidentales en el texto visible.
  if (typeof message === 'string') {
    message = message.replace(/<br\s*\/?>/gi, ' ').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
  }

  if (!message) {
    message = type === 'error' ? 'Ocurrió un error.' : 'Operación completada.';
  }

  return { message, type, reload };
}

window.showToast = function (input, type = 'info') {
  const payload = parseToastPayload(input, type);

  // `toast` es una function declaration más abajo (hoisted): disponible al llamar.
  if (typeof window.toast === 'function') {
    window.toast(payload.message, payload.type);
  } else {
    renderToast(payload.message, payload.type);
  }

  if (payload.reload) {
    setTimeout(() => { window.location.reload(); }, 900);
    return true;
  }
  return false;
};

// ---------------------------------------------------------------------------
// Sistema de toasts (notificaciones flotantes)
// ---------------------------------------------------------------------------
function renderToast(message, type = 'info') {
  let container = document.getElementById('toast-container');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toast-container';
    (document.body || document.documentElement).appendChild(container);
  }

  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.textContent = message;
  container.appendChild(el);

  setTimeout(() => {
    el.style.opacity = '0';
    el.style.transform = 'translateX(30px)';
    setTimeout(() => el.remove(), 300);
  }, 4000);
}

function toast(message, type = 'info') {
  // `toast` también normaliza: aunque reciba un string JSON crudo, muestra solo texto limpio.
  const payload = parseToastPayload(message, type);
  renderToast(payload.message, payload.type);
}

// ---------------------------------------------------------------------------
// Copiar texto al portapapeles
// ---------------------------------------------------------------------------
async function copyToClipboard(text) {
  try {
    await navigator.clipboard.writeText(text);
    toast('Código copiado al portapapeles', 'success');
    return true;
  } catch (err) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    try {
      document.execCommand('copy');
      toast('Código copiado al portapapeles', 'success');
    } catch (e) {
      toast('No se pudo copiar el código', 'error');
    }
    document.body.removeChild(ta);
    return false;
  }
}

// ---------------------------------------------------------------------------
// Helper fetch con JSON y CSRF
// ---------------------------------------------------------------------------
async function fetchJson(url, options = {}) {
  const headers = {
    'Accept': 'application/json',
    ...options.headers,
  };

  if (options.body && !(options.body instanceof FormData)) {
    headers['Content-Type'] = 'application/json';
  }

  if (CSRF_TOKEN && !(options.body instanceof FormData)) {
    headers['X-CSRF-TOKEN'] = CSRF_TOKEN;
  }

  const res = await fetch(url, {
    ...options,
    headers,
    credentials: 'same-origin',
  });

  // Leer siempre como texto y parsear con JSON.parse dentro de try/catch.
  const text = await res.text();
  let data;
  try {
    data = text ? JSON.parse(text) : {};
  } catch (_) {
    data = { ok: false, error: text || res.statusText || 'Respuesta inválida del servidor.' };
  }

  // Si la respuesta no es exitosa, lanzar error limpio (nunca JSON crudo)
  if (!res.ok) {
    const msg = data && (data.error || data.message) ? (data.error || data.message) : 'Error en la petición';
    const err = new Error(msg);
    err.data = data;
    err.status = res.status;
    throw err;
  }

  return data;
}

// Extraer mensaje legible de una respuesta de datos (para datos ok:false con HTTP 200)
function extractMessage(data) {
  if (!data) return 'Respuesta vacía del servidor.';
  if (data.message) return data.message;
  if (data.error) return data.error;
  if (data.msg) return data.msg;
  return 'Operación completada.';
}

// ---------------------------------------------------------------------------
// Petición POST JSON segura para subidas chunked (FormData).
// - No fuerza Content-Type: el navegador asigna automáticamente
//   multipart/form-data con boundary (no se debe sobrescribir).
// - Parsea el cuerpo como JSON de forma segura (nunca expone JSON crudo).
// - Lanza Error limpio con data.error / data.message cuando HTTP falla o ok:false.
// - CSRF via header X-CSRF-TOKEN (defensa en profundidad) + campo csrf_token en el FormData.
// ---------------------------------------------------------------------------
async function postJson(url, formData) {
  const res = await fetch(url, {
    method: 'POST',
    body: formData,
    credentials: 'same-origin',
    headers: {
      'Accept': 'application/json',
      ...(CSRF_TOKEN ? { 'X-CSRF-TOKEN': CSRF_TOKEN } : {}),
    },
  });

  const text = await res.text();
  let data = {};
  try {
    data = text ? JSON.parse(text) : {};
  } catch (_) {
    data = { ok: false, error: text || res.statusText || 'Respuesta inválida del servidor.' };
  }

  if (!res.ok || data.ok === false) {
    const msg = data && (data.error || data.message) ? (data.error || data.message) : 'Error en la petición';
    const err = new Error(msg);
    err.data = data;
    err.status = res.status;
    throw err;
  }

  return data;
}

// ---------------------------------------------------------------------------
// Utilidad para mostrar/ocultar estado de carga en botones
// ---------------------------------------------------------------------------
function setLoading(btn, isLoading) {
  if (!btn) return;
  if (isLoading) {
    btn.disabled = true;
    btn.dataset.original = btn.innerHTML;
    btn.innerHTML = '<span class="loading"></span> Procesando...';
  } else {
    btn.disabled = false;
    btn.innerHTML = btn.dataset.original || btn.innerHTML;
  }
}

// ---------------------------------------------------------------------------
// Detectar extensión y devolver clase de ícono FontAwesome
// ---------------------------------------------------------------------------
function getFileIconClass(nombreArchivo) {
  const ext = (nombreArchivo ? nombreArchivo.split('.').pop() : '').toLowerCase();
  const iconMap = {
    // Documentos ofimáticos
    'pdf': 'fa-file-pdf',
    'doc': 'fa-file-word', 'docx': 'fa-file-word',
    'xls': 'fa-file-excel', 'xlsx': 'fa-file-excel',
    'ppt': 'fa-file-powerpoint', 'pptx': 'fa-file-powerpoint',
    'odt': 'fa-file-word', 'ods': 'fa-file-excel', 'odp': 'fa-file-powerpoint',
    // Imágenes
    'jpg': 'fa-file-image', 'jpeg': 'fa-file-image', 'png': 'fa-file-image', 'gif': 'fa-file-image', 'svg': 'fa-file-image',
    // Texto / datos
    'txt': 'fa-file-alt', 'csv': 'fa-file-alt', 'md': 'fa-file-alt',
    // Comprimidos
    'zip': 'fa-file-archive', 'rar': 'fa-file-archive', '7z': 'fa-file-archive', 'iso': 'fa-file-archive', 'tar': 'fa-file-archive',
    // CAD / Diseño técnico / 3D
    'dwg': 'fa-file-cad',      'dxf': 'fa-file-cad',
    'dwt': 'fa-file-cad',      'bak': 'fa-file-cad',
    'ctb': 'fa-file-cad',      'stb': 'fa-file-cad',
    '3dm': 'fa-file-cad',      '3dmbak': 'fa-file-cad', 'rhl': 'fa-file-cad',
    'skp': 'fa-file-cad',      'blend': 'fa-file-cad',
    'stl': 'fa-file-cad',      'obj': 'fa-file-cad',
    'fbx': 'fa-file-cad',      'step': 'fa-file-cad', 'stp': 'fa-file-cad',
    'iges': 'fa-file-cad',     'igs': 'fa-file-cad',  'sat': 'fa-file-cad',
    // Electrónica / código
    'ino': 'fa-file-code',     'fzz': 'fa-file-code',
  };
  return iconMap[ext] ?? 'fa-file';
}

// ---------------------------------------------------------------------------
// Clase de color CSS para el contenedor del ícono según extensión
// ---------------------------------------------------------------------------
function getFileIconColorClass(nombreArchivo) {
  const ext = (nombreArchivo ? nombreArchivo.split('.').pop() : '').toLowerCase();
  const cadExts = ['dwg','dxf','dwt','bak','ctb','stb','3dm','3dmbak','rhl','skp','blend','stl','obj','fbx','step','stp','iges','igs','sat'];
  const zipExts = ['zip','rar','7z','iso','tar'];
  const imgExts = ['jpg','jpeg','png','gif','svg'];
  const pdfExts = ['pdf'];
  const docExts = ['doc','docx','odt'];
  const xlsExts = ['xls','xlsx','ods'];
  const pptExts = ['ppt','pptx','odp'];
  const txtExts = ['txt','csv','md','ino','fzz'];

  if (cadExts.includes(ext)) return 'file-icon-cad';
  if (zipExts.includes(ext)) return 'file-icon-zip';
  if (imgExts.includes(ext)) return 'file-icon-img';
  if (pdfExts.includes(ext)) return 'file-icon-pdf';
  if (docExts.includes(ext)) return 'file-icon-doc';
  if (xlsExts.includes(ext)) return 'file-icon-xls';
  if (pptExts.includes(ext)) return 'file-icon-ppt';
  if (txtExts.includes(ext)) return 'file-icon-txt';
  return 'file-icon-default';
}

// ---------------------------------------------------------------------------
// Formatear tamaño de bytes a cadena legible
// ---------------------------------------------------------------------------
function formatBytes(bytes, decimals = 2) {
  if (bytes === 0) return '0 Bytes';
  const k = 1024;
  const dm = decimals < 0 ? 0 : decimals;
  const sizes = ['Bytes', 'KB', 'MB', 'GB', 'TB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
}

// ---------------------------------------------------------------------------
// Barra de progreso de subida (inyecta HTML dinámico)
// ---------------------------------------------------------------------------
function createUploadProgress(containerId, fileName) {
  let container = document.getElementById(containerId);
  if (!container) {
    container = document.createElement('div');
    container.id = containerId;
    container.className = 'upload-progress-card card mb-4';
    // Insertar después del toast container o al inicio del main
    document.querySelector('main')?.prepend(container);
    document.body?.prepend(container);
  }

  container.innerHTML = `
    <div class="card-title flex items-center justify-between">
      <div><i class="fas fa-cloud-upload-alt text-primary mr-1"></i> Subiendo archivo</div>
      <button type="button" class="btn btn-danger btn-sm" onclick="cancelUpload()"><i class="fas fa-times"></i> Cancelar</button>
    </div>
    <div class="flex flex-col gap-2">
      <div class="flex justify-between text-xs mb-1">
        <span id="progress-file-name" class="truncate max-w-xs" title="${eHtml(fileName)}">${eHtml(fileName)}</span>
        <span id="progress-percent">0%</span>
      </div>
      <div class="w-full bg-gray-200 rounded-full h-2">
        <div id="progress-bar" class="bg-primary h-2 rounded-full" style="width: 0%"></div>
      </div>
      <div class="flex justify-between text-xs text-gray-500">
        <span id="progress-bytes">0 / 0</span>
        <span id="progress-status">Preparando...</span>
      </div>
    </div>
  `;

  return {
    setPercent: (pct) => {
      const bar = document.getElementById('progress-bar');
      const txt = document.getElementById('progress-percent');
      if (bar) bar.style.width = pct + '%';
      if (txt) txt.textContent = pct.toFixed(0) + '%';
    },
    setBytes: (subido, total) => {
      const el = document.getElementById('progress-bytes');
      if (el) el.textContent = formatBytes(subido) + ' / ' + formatBytes(total);
    },
    setStatus: (status) => {
      const el = document.getElementById('progress-status');
      if (el) el.textContent = status;
    },
    remove: () => {
      container.remove();
    },
  };
}

let uploadController = null; // { cancel: () => void }

function cancelUpload() {
  if (uploadController) {
    uploadController.cancel();
    uploadController = null;
    toast('Subida cancelada por el usuario', 'info');
  }
}

// Escape HTML simple
function eHtml(s) {
  return String(s ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

// ---------------------------------------------------------------------------
// Subida por fragmentos (Chunked Upload) de 5 MB
// ---------------------------------------------------------------------------
async function uploadFileChunks(file, metadata, onProgress) {
  const totalChunks = Math.ceil(file.size / CHUNK_SIZE);
  const uploadId = 'up_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);

  let cancelled = false;
  uploadController = {
    cancel: () => { cancelled = true; },
  };

  let bytesSubidos = 0;
  let ultimaRespuesta = null;

  for (let i = 0; i < totalChunks; i++) {
    if (cancelled) {
      throw new Error('Subida cancelada');
    }

    const start = i * CHUNK_SIZE;
    const end = Math.min(start + CHUNK_SIZE, file.size);
    const chunk = file.slice(start, end);

    // Cada petición lleva TODOS los campos que valida actions/upload_chunk.php:
    // upload_id, chunk_index, total_chunks, nombre_original, tamano_total, chunk,
    // csrf_token, tipo, clase_id, titulo, comentario
    const formData = new FormData();
    formData.append('upload_id', uploadId);
    formData.append('chunk_index', String(i));
    formData.append('total_chunks', String(totalChunks));
    formData.append('nombre_original', metadata.nombreOriginal);
    formData.append('tamano_total', String(file.size));
    formData.append('tipo', metadata.tipo); // coincide con $_POST['tipo'] de upload_chunk.php
    formData.append('tipo_destino', metadata.tipo); // alias de alineación defensiva
    formData.append('clase_id', String(meta(metadata.claseId)));
    if (metadata.estudianteId !== undefined) {
      formData.append('estudiante_id', String(metadata.estudianteId));
    }
    formData.append('titulo', metadata.titulo);
    formData.append('comentario', metadata.comentario ?? '');
    formData.append('csrf_token', CSRF_TOKEN);
    formData.append('chunk', chunk);

    // SIN headers personalizados de Content-Type: el navegador pone automáticamente
    // Content-Type: multipart/form-data; boundary=------WebKitFormBoundaryxxx
    const data = await postJson(BASE_URL_JS + '/actions/upload_chunk.php', formData);
    ultimaRespuesta = data;

    bytesSubidos = end;
    const pct = (bytesSubidos / file.size) * 100;
    onProgress?.(pct, bytesSubidos, file.size);

    // Pequeña pausa para permitir actualización de UI en archivos muy rápidos
    await new Promise(r => setTimeout(r, 10));
  }

  uploadController = null;
  return { ok: true, uploadId, response: ultimaRespuesta };
}

function meta(v) {
  return v ?? 0;
}

// ---------------------------------------------------------------------------
// Manejo global de formularios con fetch (para acciones sin archivos)
// ---------------------------------------------------------------------------
function setupFetchForms() {
  document.querySelectorAll('form[data-fetch="1"]').forEach((form) => {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();

      const btn = form.querySelector('button[type="submit"]');
      const originalText = btn ? btn.innerHTML : '';
      if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="loading"></span> Procesando...';
      }

      const formData = new FormData(form);
      if (CSRF_TOKEN && !formData.has('csrf_token')) {
        formData.append('csrf_token', CSRF_TOKEN);
      }

      try {
        const data = await fetchJson(form.action, {
          method: form.method || 'POST',
          body: formData,
        });

        if (data.ok || data.already_enrolled) {
          // already_enrolled puede venir con ok:true (endpoint actual) o con
          // ok:false (compatibilidad): en ambos casos se refresca el listado
          // con un toast limpio, nunca con error rojo ni JSON crudo.
          const payload = data.ok === true
            ? data
            : {
                ok: true,
                already_enrolled: true,
                message: data.message || data.error || 'Ya estás inscrito en esta clase.',
                clase_id: data.clase_id,
                reload: true,
              };
          showToast(payload, payload.already_enrolled ? 'info' : 'success');

          if (data.redirect && !payload.reload) {
            setTimeout(() => { window.location.href = data.redirect; }, 900);
          }
          if (typeof window.onFetchSuccess === 'function') {
            window.onFetchSuccess(data, form);
          }
        } else {
          showToast(data, 'error');
        }
      } catch (err) {
        // err.message ya viene limpio (fetchJson extrae error/message del JSON).
        toast(err.message || 'Error de red', 'error');
        console.error(err);
      } finally {
        if (btn) {
          btn.disabled = false;
          btn.innerHTML = originalText;
        }
      }
    });
  });
}

// ---------------------------------------------------------------------------
// Interceptar formularios de subida de archivos (chunked upload)
// ---------------------------------------------------------------------------
function setupChunkedUploads() {
  document.querySelectorAll('form[data-chunked="1"]').forEach((form) => {
    // Evita vincular dos veces el mismo formulario si setupChunkedUploads se ejecuta más de una vez
    if (form.dataset.chunkedInit === '1') {
      return;
    }
    form.dataset.chunkedInit = '1';

    form.addEventListener('submit', async (e) => {
      e.preventDefault();

      const fileInput = form.querySelector('input[type="file"]');
      if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
        toast('Selecciona un archivo para subir.', 'error');
        return;
      }

      const file = fileInput.files[0];
      if (!file || file.size === 0) {
        toast('El archivo seleccionado está vacío o no es válido.', 'error');
        return;
      }
      const btn = form.querySelector('button[type="submit"]');
      const originalBtnText = btn ? btn.innerHTML : '';
      const estadoId = 'estado-' + form.id;
      const estadoEl = document.getElementById(estadoId);

      // Recopilar metadatos del formulario (csrf_token se inyecta en cada fragmento desde CSRF_TOKEN)
      const formData = new FormData(form);

      const metadata = {
        nombreOriginal: file.name,
        tipo: formData.get('tipo') || '',
        claseId: formData.get('clase_id') || 0,
        estudianteId: formData.get('estudiante_id') || undefined,
        titulo: formData.get('titulo') || '',
        comentario: formData.get('comentario') || '',
      };

      if (!metadata.tipo || !metadata.claseId || !metadata.titulo) {
        const msg = 'Faltan datos obligatorios del formulario.';
        showToast({ error: msg }, 'error');
        if (estadoEl) {
          estadoEl.classList.remove('hidden', 'text-green-600');
          estadoEl.classList.add('text-red-600');
          estadoEl.textContent = msg;
        }
        return;
      }

      const progress = createUploadProgress('chunk-progress-container', file.name);
      setLoading(btn, true);
      btn.innerHTML = '<span class="loading"></span> Subiendo por fragmentos...';
      if (estadoEl) {
        estadoEl.classList.add('hidden');
        estadoEl.textContent = '';
      }

      try {
        const result = await uploadFileChunks(file, metadata, (pct, bytes, total) => {
          progress.setPercent(pct);
          progress.setBytes(bytes, total);
          progress.setStatus('Subiendo fragmentos...');
        });

        progress.setPercent(100);
        progress.setStatus('Ensamblando archivo en el servidor...');

        // Respuesta centralizada y parseada de forma segura (nunca JSON crudo)
        const data = result.response || { ok: true, message: 'Archivo subido correctamente.' };
        showToast(data, 'success');
        if (estadoEl) {
          estadoEl.classList.remove('hidden', 'text-red-600');
          estadoEl.classList.add('text-green-600');
          estadoEl.textContent = data.message || 'Archivo subido correctamente.';
        }

        // Respetar la señal de recarga / redirección del servidor tras mostrar el mensaje.
        // showToast ya recarga si data.reload === true; aquí solo manejamos redirect sin reload.
        if (data.redirect && !data.reload) {
          setTimeout(() => {
            progress.remove();
            window.location.href = data.redirect;
          }, 900);
        } else if (!data.reload) {
          setTimeout(() => {
            progress.remove();
            window.location.reload();
          }, 900);
        }

      } catch (err) {
        progress.remove();
        const msg = err.message || 'Error al subir el archivo.';
        toast(msg, 'error');
        if (estadoEl) {
          estadoEl.classList.remove('hidden', 'text-green-600');
          estadoEl.classList.add('text-red-600');
          estadoEl.textContent = msg;
        }
        console.error(err);
      } finally {
        setLoading(btn, false);
        btn.innerHTML = originalBtnText;
      }
    });
  });
}

// ---------------------------------------------------------------------------
// Pequeño spinner CSS inline
// ---------------------------------------------------------------------------
const style = document.createElement('style');
style.textContent = `
  .loading::after {
    content: '';
    display: inline-block;
    width: 12px;
    height: 12px;
    border: 2px solid rgba(255,255,255,0.3);
    border-top-color: #fff;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
    margin-left: 6px;
  }
  @keyframes spin { to { transform: rotate(360deg); } }
  .upload-progress-card .file-icon-cad { background: #fde68a; color: #92400e; }
  .upload-progress-card .file-icon-zip { background: #bbf7d0; color: #14532d; }
  .upload-progress-card .file-icon-img { background: #93c5fd; color: #1e3a8a; }
  .upload-progress-card .file-icon-pdf { background: #fca5a5; color: #991b1b; }
  .upload-progress-card .file-icon-doc { background: #a78bfa; color: #5b21b6; }
  .upload-progress-card .file-icon-xls { background: #86efac; color: #166534; }
  .upload-progress-card .file-icon-ppt { background: #fdb2ff; color: #9d174d; }
  .upload-progress-card .file-icon-txt { background: #cbd5e1; color: #334155; }
  .upload-progress-card .file-icon-default { background: #e2e8f0; color: #64748b; }
`;
document.head.appendChild(style);

// ---------------------------------------------------------------------------
// Inicialización al cargar
// ---------------------------------------------------------------------------
document.addEventListener('DOMContentLoaded', () => {
  setupFetchForms();
  setupChunkedUploads();

  // Copiar códigos de acceso al hacer clic en botones .copy-btn
  document.querySelectorAll('.copy-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const text = btn.dataset.code || btn.getAttribute('data-code');
      if (text) copyToClipboard(text);
    });
  });
});

// ---------------------------------------------------------------------------
// Drenar la cola de llamadas tempranas a showToast (shim defensivo de las vistas).
// Si un script inline llamó a showToast antes de que app.js cargara, quedó encolado.
// ---------------------------------------------------------------------------
if (Array.isArray(window.__toastQueue)) {
  const queuedToasts = window.__toastQueue.splice(0);
  queuedToasts.forEach((args) => {
    try {
      window.showToast(args[0], args[1]);
    } catch (_) { /* noop */ }
  });
}
