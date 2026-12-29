# 🏫 Drive Local Escolar

Sistema tipo Google Classroom / Google Drive local para funcionar en **Laragon (Windows 11)** y ser accesible desde otras PCs o celulares en la misma red Wi-Fi.

---

## 📁 Estructura del proyecto

```
drive_local/
├── database.sql              # Script de base de datos (MySQL/MariaDB)
├── migrations/
│   ├── add_entregas_meta.sql # Migración idempotente (tipo_mime / tamano en entregas y materiales)
│   └── add_asistencias.sql   # Migración idempotente (tabla asistencias)
├── README.md                 # Este archivo
├── config/
│   └── db.php                # Conexión PDO (host, usuario, contraseña, BD)
├── includes/
│   ├── auth.php              # Sesiones, control de roles y CSRF
│   └── asistencia.php        # Helpers del módulo de asistencia (estados, fechas, resumen)
├── uploads/
│   ├── .htaccess             # Bloquea ejecución directa de PHP en archivos subidos
│   ├── materiales/           # Archivos subidos por profesores
│   └── entregas/             # Trabajos entregados por estudiantes
├── assets/
│   ├── css/styles.css        # Estilos personalizados
│   ├── css/asistencia.css    # Estilos del módulo de asistencia
│   ├── js/app.js             # JavaScript Vanilla (Fetch API, toasts, portapapeles)
│   └── js/asistencia.js      # Guardado de asistencia vía fetch (profesor)
├── actions/                  # Endpoints que procesan formularios
│   ├── login.php
│   ├── register.php
│   ├── crear_clase.php
│   ├── unirse_clase.php
│   ├── subir_material.php    # Fallback directo (sin chunks)
│   ├── subir_entrega.php     # Fallback directo (sin chunks)
│   ├── upload_chunk.php      # Subida por fragmentos (Chunked Upload, 5 MB)
│   ├── guardar_asistencia.php # Guardado/actualización de asistencia (JSON)
│   ├── calificar.php
│   └── descargar.php
├── index.php                 # Login
├── register.php              # Registro con selección de rol
├── logout.php                # Cierre de sesión
├── profesor/
│   ├── dashboard.php         # Mis clases + crear clase
│   └── clase.php             # Materiales, estudiantes, entregas, calificaciones y asistencia
└── estudiante/
    ├── dashboard.php         # Mis clases + unirse por código
    └── clase.php             # Descargar materiales, subir entregas, ver historial y mi asistencia
├── uploads/
│   ├── .htaccess             # Bloquea ejecución de PHP y scripts en archivos subidos
│   ├── materiales/           # Archivos subidos por profesores (nombre .bin en disco)
│   ├── entregas/             # Trabajos entregados por estudiantes (nombre .bin en disco)
│   └── temp/                 # Carpeta temporal de fragmentos durante subida chunked
```

---

## ⚡ Instalación en Laragon

### 1. Copiar el proyecto
Copia la carpeta `drive_local/` dentro de:
```
C:\laragon\www\drive_local\
```

### 2. Crear la base de datos
1. Inicia Laragon (Apache + MySQL).
2. Abre **phpMyAdmin** o **HeidiSQL**.
3. Crea una base de datos llamada `driver_local` (codificación `utf8mb4_unicode_ci`).
4. Importa el archivo `database.sql`.

### 3. Configurar la conexión
Edita `config/db.php` si es necesario:

```php
$host     = 'localhost';
$dbname   = 'driver_local';
$username = 'root';
$password = ''; // Sin contraseña por defecto en Laragon
```

Por defecto ya está configurado para Laragon (`root` sin contraseña).

### 4. Acceder al sistema
- Desde el servidor: `http://localhost/drive_local/`
- Desde otra PC o celular en la misma Wi-Fi: `http://<IP-de-la-PC-servidor>/drive_local/`
  - Ejemplo: `http://192.168.1.15/drive_local/`

> Asegúrate de que el **Firewall de Windows** permita a Apache recibir conexiones en el puerto 80 (o el puerto que uses).

### 5. Actualizar una base de datos existente (migraciones)

Si tu base de datos `driver_local` se creó con una versión anterior de `database.sql`, verás errores como
`SQLSTATE[42S22]: Column not found: 1054 Unknown column 'tipo_mime' in 'field list'` al enviar trabajos.
Aplica la migración idempotente `migrations/add_entregas_meta.sql`, que:

- Añade `tipo_mime VARCHAR(150) NULL` y `tamano BIGINT UNSIGNED NOT NULL DEFAULT 0` a **`entregas`** (después de `ruta_archivo`, en ese orden).
- Alinea **`materiales`** a la misma definición (`tipo_mime VARCHAR(150) NULL` y `tamano BIGINT UNSIGNED NOT NULL DEFAULT 0`), conservando los datos existentes.

Puedes ejecutarla varias veces sin riesgo (consulta `information_schema` antes de cada `ALTER TABLE`):

- **phpMyAdmin:** selecciona la base de datos `driver_local` → pestaña **Importar** → elige `migrations/add_entregas_meta.sql` → **Continuar** (o pestaña **SQL** → pega el contenido → **Continuar**).
- **HeidiSQL:** conecta al servidor, selecciona `driver_local` → pestaña **Consulta** → pega el contenido (o **Archivo → Ejecutar archivo SQL...**) → **F9**.
- **Consola (Laragon):**
  ```powershell
  C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe -u root driver_local < migrations\add_entregas_meta.sql
  ```

Equivalente directo para una instalación donde las columnas de `entregas` aún no existen (el script lo hace de forma condicional):

```sql
ALTER TABLE `entregas` ADD COLUMN `tipo_mime` VARCHAR(150) NULL AFTER `ruta_archivo`;
ALTER TABLE `entregas` ADD COLUMN `tamano` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `tipo_mime`;
-- materiales ya suele tener ambas columnas, pero con tipos más estrechos:
ALTER TABLE `materiales` MODIFY COLUMN `tipo_mime` VARCHAR(150) NULL;
ALTER TABLE `materiales` MODIFY COLUMN `tamano` BIGINT UNSIGNED NOT NULL DEFAULT 0;
```

> `actions/upload_chunk.php` incluye además un fallback: si `tipo_mime` o `tamano` todavía no existen en la tabla, el archivo se guarda igualmente sin esos metadatos y la respuesta JSON incluye `migracion_pendiente`. Aun así, aplica la migración para registrar MIME y tamaño correctamente.

#### Módulo de Asistencia (tabla `asistencias`)

Si la base de datos `driver_local` se creó antes de añadir el módulo de Asistencia, las vistas de clase mostrarán un aviso de migración pendiente (sin romper el resto de la vista) y `actions/guardar_asistencia.php` responderá con error indicando aplicar `migrations/add_asistencias.sql`. Esta migración idempotente crea la tabla `asistencias` con su clave única `uq_clase_estudiante_fecha (clase_id, estudiante_id, fecha)` y claves foráneas `ON DELETE CASCADE` hacia `clases(id)` y `usuarios(id)`.

- **phpMyAdmin:** selecciona `driver_local` → **Importar** → `migrations/add_asistencias.sql` → **Continuar**.
- **Consola (Laragon):**
  ```powershell
  C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe -u root driver_local < migrations\add_asistencias.sql
  ```

Las instalaciones nuevas que importen `database.sql` ya incluyen la tabla `asistencias`.

---

## 🔐 Seguridad implementada

- **Contraseñas hasheadas** con `password_hash()` / `password_verify()`.
- **Sentencias preparadas PDO** (contra inyección SQL).
- **Control de sesiones** con `session_start()` y `session_regenerate_id(true)` al iniciar sesión.
- **Control de acceso por rol** (`profesor` / `estudiante`) en todas las rutas y endpoints.
- **CSRF Token** en formularios y peticiones Fetch.
- **Validación de archivos:** se acepta **cualquier formato** (sin whitelist de extensiones ni MIME), incluyendo AutoCAD (`.dwg`, `.dxf`), Rhino (`.3dm`), 3D (`.skp`, `.blend`, `.stl`, `.obj`, `.fbx`, `.step`, `.stp`), comprimidos (`.zip`, `.rar`, `.7z`, `.iso`) y cualquier otro.
- **Seguridad obligatoria:** los archivos se guardan en disco con nombre aleatorio único y extensión `.bin` (sin extensión ejecutable), impidiendo que Apache/PHP los ejecute como scripts.
- **Prevención de path traversal** en descargas (`realpath` dentro de `/uploads/`).
- **`.htaccess`** en `/uploads/` que desactiva la ejecución de PHP y deniega acceso directo a scripts.
- Al descargar, `descargar.php` devuelve siempre el `nombre_original` real (con su extensión `.dwg`, `.3dm`, etc.) y fuerza la descarga (`Content-Disposition: attachment`).
- Escapado HTML (`htmlspecialchars`) para prevenir XSS.

---

## 📦 Configuración de php.ini (Laragon)

Gracias al **Chunked Upload** (subida por fragmentos de 5 MB), el sistema funciona incluso con la configuración por defecto de Laragon. No obstante, se recomienda dejar los límites amplios como respaldo:

1. En Laragon: **Menú → PHP → php.ini**
2. Busca y modifica:

```ini
file_uploads = On
upload_max_filesize = 0          ; 0 = sin límite (o usa 2048M para 2 GB)
post_max_size = 0                ; 0 = sin límite (o usa 2048M)
memory_limit = 512M
max_execution_time = 0           ; 0 = sin límite de tiempo
max_input_time = 0               ; 0 = sin límite de tiempo
```

3. Guarda y reinicia los servicios de Laragon.

> Cada fragmento enviado al servidor pesa máximo 5 MB, por lo que no se activa el límite de `upload_max_filesize` por archivo completo. El archivo final se ensambla en el servidor vía streaming (`fopen`/`fread` de 64 KB) para no saturar la RAM de PHP.

### Verificar tamaño de archivo y carpeta temporal

- **Tamaño en base de datos:** el campo `tamano` de las tablas `materiales` y `entregas` es `BIGINT UNSIGNED`, soporta tamaños mayores a 2 GB sin desbordarse.
- **Carpeta temporal de chunks:** durante una subida, los fragmentos se guardan en `uploads/temp/{upload_id}/chunk_N`. Una vez ensamblado el archivo final, la carpeta temporal se borra automáticamente. Si una subida falla a mitad, puedes revisar esa carpeta para depurar.
- **Tamaño real en disco:** usa el explorador de Windows o `dir` en PowerShell sobre `uploads/materiales/` y `uploads/entregas/` para ver el peso real de los archivos `.bin`.


---

## 👥 Roles y funcionalidades

### Profesor
- Crear clases (nombre, materia, descripción).
- Código de acceso automático de 6 caracteres con botón **Copiar código**.
- Subir materiales (título, descripción, archivo).
- Ver estudiantes unidos a la clase.
- Ver, descargar y calificar entregas de alumnos (nota + devolución).
- Registrar y actualizar la asistencia por fecha (presente, ausente, tarde o justificada) con observación breve, y ver el resumen histórico por estudiante (P, A, T, J, % asistencia y % inasistencia).
- Eliminar clases, materiales y entregas.

### Estudiante
- Unirse a una clase por código de 6 caracteres (evita duplicados).
- Ver sus clases inscritas.
- Descargar materiales del profesor.
- Subir trabajos (archivo + título + comentario).
- Ver historial de entregas con estado (Entregado / Calificado), fecha y devolución del profesor.
- Ver **Mi asistencia**: % asistencia, % inasistencia, contadores por estado e historial cronológico con observaciones.

---

## 🛠 Tecnologías

- **Frontend:** HTML5, CSS3 (Tailwind CSS vía CDN + CSS propio), JavaScript Vanilla (ES6+, Fetch API).
- **Backend:** PHP 8.x con PDO y sentencias preparadas, sesiones PHP.
- **Base de datos:** MySQL / MariaDB.
- **Servidor local:** Laragon (Apache + MySQL).

---

## ✅ Requisitos previos

- PHP 8.x
- MySQL / MariaDB
- Extensiones PHP: `pdo`, `pdo_mysql`, `fileinfo` (para validación MIME)
- `mod_rewrite` no es necesario (no se usan URLs amigables).

---

Desarrollado para uso educativo en red local Wi-Fi. 🚀
