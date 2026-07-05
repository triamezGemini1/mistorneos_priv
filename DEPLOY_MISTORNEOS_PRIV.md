# Despliegue — mistorneos_priv (producción)

**Dominio:** [laestaciondeldominohoy.com](https://laestaciondeldominohoy.com)  
**Ruta en servidor:** `html_public/mistorneos_priv`  
**Base de datos:** `laestaci1_mistorneos_priv`  
**URL de la aplicación:** `https://laestaciondeldominohoy.com/mistorneos_priv`

---

## 1. Respaldo local (en su PC)

Desde la raíz del proyecto:

```bash
php scripts/respaldo_deploy_mistorneos_priv.php
```

Genera en `storage/backups/`:

| Archivo | Contenido |
|---------|-----------|
| `mistorneos_priv_codigo_*.zip` | Código listo para subir (sin `.env`, sin logs) |
| `mistorneos_local_*.sql` | Dump de la BD local (`mistorneos`) para importar o comparar |
| `MANIFEST_MISTORNEOS_PRIV_*.txt` | Resumen y checklist |

Alternativa solo ZIP:

```bash
php scripts/crear_paquete_produccion.php
```

---

## 2. Respaldo en el servidor (obligatorio antes de subir)

En **phpMyAdmin** (cPanel):

1. Seleccionar `laestaci1_mistorneos_priv` (si ya existe) o la BD actual del sitio.
2. **Exportar** → método rápido → SQL → descargar.
3. Guardar también una copia de la carpeta `html_public/mistorneos_priv` por FTP.

---

## 3. Subir archivos

1. Descomprimir el ZIP en `html_public/mistorneos_priv` (mantener estructura: `public/`, `config/`, `lib/`, `modules/`, etc.).
2. **No sobrescribir** el `.env` del servidor si ya está configurado; si es instalación nueva, crear `.env` desde la plantilla.

### Archivo `.env` en el servidor

Copiar `config/env.production.mistorneos_priv.example` → `.env` en la raíz y completar:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://laestaciondeldominohoy.com/mistorneos_priv

DB_DATABASE=laestaci1_mistorneos_priv
DB_USERNAME=laestaci1_admin
DB_PASSWORD="su_password_real"
```

### `.htaccess` (subcarpeta mistorneos_priv)

| Origen en el repo | Destino en servidor |
|-------------------|---------------------|
| `deploy/mistorneos_priv/.htaccess.root` | `.htaccess` (raíz del proyecto) |
| `deploy/mistorneos_priv/.htaccess.public` | `public/.htaccess` |

---

## 4. Base de datos

### Instalación nueva o migración desde local

1. Crear BD `laestaci1_mistorneos_priv` en cPanel (si no existe).
2. Asignar usuario `laestaci1_admin` con todos los privilegios.
3. Importar `storage/backups/mistorneos_local_*.sql` **o** el dump de producción actualizado.
4. Si la BD en producción ya tenía otro nombre, ejecutar solo migraciones pendientes en `sql/` (ver abajo).

### Migraciones SQL (si aplica)

Ejecutar en phpMyAdmin sobre `laestaci1_mistorneos_priv` solo las que falten:

- `sql/migracion_produccion_2026.sql`
- `sql/migracion_estructura_organizaciones_2026.sql`

---

## 5. Permisos

En cPanel o FTP, que PHP pueda escribir:

- `storage/logs/`
- `storage/cache/`
- `storage/sessions/`
- `upload/` (y subcarpetas)

Recomendado: directorios `755`, archivos `644`.

---

## 6. Verificación post-despliegue

1. `https://laestaciondeldominohoy.com/mistorneos_priv/login.php`
2. Landing: `https://laestaciondeldominohoy.com/mistorneos_priv/landing-spa.php` → sección **Afiliación** / `affiliate_request.php`
3. Login administrador → panel torneo → generar/ver mesas (modalidad equipos).
4. Admin general → **Gestión de Usuarios** o **Crear administrador** en el panel operativo.
5. `public/check_env.php` (opcional; **eliminar o proteger** después de verificar).

### Redirección desde instalación antigua (`/mistorneos/`)

Si el dominio aún apunta a `html_public/mistorneos/`, copiar `deploy/mistorneos_legacy_redirect/.htaccess` como `.htaccess` en esa carpeta vieja para redirigir a `/mistorneos_priv/`.

Variables obligatorias en `.env` del servidor:

```ini
APP_SEGMENT=asoc
APP_URL=https://laestaciondeldominohoy.com/mistorneos_priv
BASE_PATH=/mistorneos_priv/public/
```

---

## 7. Cambios recientes incluidos en este paquete

- Asignación de mesas **torneos por equipos** (`config/MesaAsignacionEquiposService.php`): vectores R1, bloques 4 / cola 5–7, anti-repetición de parejas (secuencias 1–2 y 3–4).
- Reporte flujo asignaciones equipos.
- Inscripción equipos en sitio (tipografía/listados).

---

## 8. Rollback

1. Restaurar ZIP/carpeta respaldada en el servidor.
2. Restaurar SQL de phpMyAdmin (export previo al despliegue).
3. Restaurar `.env` anterior.

---

## Contacto técnico

Si la URL no carga assets o redirecciones fallan, revisar `APP_URL` y `RewriteBase` en ambos `.htaccess` (deben coincidir con `/mistorneos_priv`).
