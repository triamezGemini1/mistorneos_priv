# MisTorneos PRIV — La Estación del Dominó

Aplicación modular para la gestión de torneos de dominó: asociaciones, clubes, afiliados, torneos, inscripciones, sorteos y resultados públicos.

- **Repositorio:** [github.com/triamezGemini1/mistorneos_priv](https://github.com/triamezGemini1/mistorneos_priv)
- **Segmento:** `APP_SEGMENT=asoc` en `.env` (perfil en `config/segments/asoc.php`)
- **Ruta local WAMP:** `http://localhost/mistorneos_priv/public/`

## Características

- **Gestión de Clubes**: CRUD completo de clubes deportivos
- **Gestión de Torneos**: Creación y administración de torneos
- **Sistema de Invitaciones**: Generación de invitaciones con tokens únicos
- **Inscripciones**: Gestión de inscripciones de jugadores y equipos
- **Sorteos**: Ruleta y sorteos por torneo
- **Pagos**: Registro y seguimiento de pagos por club y torneo
- **Autenticación**: Sistema de roles (admin_general, admin_torneo, admin_club, usuario)
- **Seguridad**: CSRF, validación, prepared statements, RBAC

## Instalación

### Requisitos

- PHP >= 8.0
- MySQL >= 8.0
- Composer
- Extensiones PHP: PDO, mbstring, json, openssl

### Pasos

1. **Clonar el proyecto**
   ```bash
   git clone https://github.com/triamezGemini1/mistorneos_priv.git
   cd mistorneos_priv
   ```

2. **Instalar dependencias**
   ```bash
   composer install
   ```

3. **Configurar base de datos**
   - Crear base de datos MySQL (ej. `mistorneos`)
   - Importar el esquema: `schema/schema.sql`
   - Migraciones adicionales en `sql/` según necesidad

4. **Configurar variables de entorno**
   ```bash
   cp .env.example .env
   ```
   En local, si no defines `APP_URL`, se usa `http://localhost/mistorneos_priv`.

5. **Servidor web**
   - Apache/Nginx con DocumentRoot en `public/`
   - O desarrollo: `php -S localhost:8000 -t public`

6. **Documentación de despliegue**
   - Ver `DEPLOY_MISTORNEOS_PRIV.md`

## Estructura del Proyecto

```
mistorneos_priv/
├── config/           # Configuraciones y segmentos
├── deploy/           # Plantillas .htaccess para producción
├── lib/              # Librerías y helpers
├── modules/          # Módulos de la aplicación
├── public/           # Punto de entrada público
├── resources/        # Vistas
├── schema/           # Esquema de base de datos
├── scripts/          # Utilidades de despliegue y pruebas
├── sql/              # Migraciones SQL
└── storage/          # Logs, caché (no versionado)
```

## Seguridad

- PDO con prepared statements
- CSRF en formularios
- RBAC por roles
- No versionar `.env` ni credenciales FTP

## Licencia

Propietaria
