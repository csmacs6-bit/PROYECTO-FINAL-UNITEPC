# Sistema de gestión de transporte de carga pesada

Proyecto final de Taller de Ingeniería de Software, Ingeniería de Sistemas — UNITEPC.

Centraliza clientes, camiones, conductores, viajes, gastos, mantenimiento, remisiones y cobros. Quasar/Vue consume una API Laravel con persistencia en MySQL/MariaDB o SQLite.

## Funciones disponibles

- Administrador: registro, consulta, edición y eliminación de registros permitidos; administración de cuentas y vinculación de choferes.
- Chofer: consulta de sus viajes mediante una cuenta vinculada a un conductor.
- Viajes: carga integrada en el formulario, gastos iniciales, entrega de ida, retorno con carga y regreso vacío.
- Combustible: registro automático desde el viaje, sin duplicarlo en los totales. Precio configurable en `shared/fuel.json`.
- Remisiones COBOCE: número único, facturación, cobro y asignación explícita de cobros históricos.
- Fletes de ida y retorno con cobros independientes; separación de ingresos previstos y dinero cobrado.
- Paneles, filtros e impresión/guardado PDF desde el navegador.
- GPS mediante enlace compartido o API Protrack, con mensajes de disponibilidad y antigüedad de posición.
- Respaldo cifrado y recuperación de registros en una base vacía.

## Instalación local

Requisitos: PHP 8.2 o superior, Composer, extensiones PDO, mbstring y OpenSSL; Node.js 18 o superior y npm. Para las pruebas de navegador, Node.js 20 o superior. MySQL requiere `pdo_mysql`; SQLite requiere `pdo_sqlite`.

Desde la raíz:

```powershell
npm ci
cd backend
composer install
Copy-Item .env.example .env # Solo en una instalación nueva
php artisan key:generate # Solo en una instalación nueva
```

Configura la base en `backend/.env`. Para XAMPP, inicia MySQL y ajusta host, puerto, nombre y credenciales a tu equipo. El ejemplo usa el puerto local 3303; otras instalaciones pueden usar 3306.

```powershell
php artisan transport:database # Crear la base MySQL si no existe
php artisan migrate
php artisan transport:admin # Pide las credenciales del administrador inicial
php artisan serve --host=127.0.0.1 --port=8000
```

En otra terminal, desde la raíz:

```powershell
npm run dev
```

Abre la dirección de Quasar, normalmente `http://127.0.0.1:9000`. Mantén ambos servidores y MySQL activos. Consulta [XAMPP.md](XAMPP.md).

Para SQLite, crea un archivo vacío `backend/database/database.sqlite`, configura `DB_CONNECTION=sqlite` y la ruta absoluta del archivo en `DB_DATABASE`, y ejecuta migraciones. Omite `transport:database`; no necesitas MySQL. No cambies la conexión de trabajo para ejecutar una demostración.

## Cuentas y acceso

El administrador inicial se crea con `transport:admin`. Las demás cuentas se crean desde Usuarios; selecciona el conductor para cada chofer. Los roles son Administrador y Chofer. Las cuentas inactivas no pueden ingresar y los tokens vencen a las 12 horas.

`PUBLIC_REGISTRATION=false` es el valor predeterminado. Si habilitas el registro público en un entorno controlado, solo crea cuentas Chofer, sin conductor vinculado. Nunca crea administradores. Las contraseñas se guardan con hash y no se devuelven en la API.

## Verificación

Desde la raíz:

```powershell
npm test
npm run build
npm run test:browser
```

Desde `backend`:

```powershell
php artisan test
```

El backend se prueba con SQLite en memoria. El navegador usa el frontend compilado, Laravel y una base temporal en `.verification/` con datos ficticios. No modifica tu `.env` ni tus registros. Por defecto utiliza Microsoft Edge; para Chromium ejecuta `npx playwright install chromium` y configura `PLAYWRIGHT_CHANNEL=chromium`. Las capturas quedan fuera de Git.

## Documentación de entrega

- [Guion y comprobaciones](docs/PRESENTACION.md).
- [Resultados de verificación](docs/VERIFICACION.md).
- [Requerimientos y evidencia](docs/REQUERIMIENTOS.md).
- [API y colección Postman](docs/API.md).
- [Respaldo y recuperación](docs/RESPALDOS.md).
- [Flujo operativo de viajes](VIAJES.md).
- [Configuración GPS](GPS.md).
- [Registros y validaciones](REGISTROS.md).

## Organización y arquitectura

`frontend/src` contiene páginas, componentes, servicios HTTP y navegación. `backend/app` contiene controladores, permisos y servicios; `backend/routes`, las rutas y comandos. `backend/database` conserva migraciones y datos de demostración. `shared` define campos de formularios y combustible. `scripts` contiene comprobaciones y empaquetado; `docs`, la documentación.

El navegador solicita datos a la API. Laravel verifica token y rol, valida entradas y ejecuta operaciones relacionadas en transacciones. Las claves foráneas protegen las relaciones. Los cálculos y reportes consumen los registros guardados.

## Despliegue

El `Dockerfile` compila Quasar y sirve Laravel y la interfaz con FrankenPHP bajo el mismo dominio. El arranque aplica migraciones y escucha `PORT`. En Railway, configura healthcheck `/up`, una réplica y un volumen en `/data`.

Variables mínimas: `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` propia, `APP_URL` HTTPS, `DB_CONNECTION=sqlite`, `DB_DATABASE=/data/transportes.sqlite`, `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `LOG_CHANNEL=stderr` y `PUBLIC_REGISTRATION=false`. Configura GPS según [GPS.md](GPS.md).

`node scripts/package-railway.mjs` prepara una carpeta de actualización sin credenciales, bases locales, dependencias ni respaldos. Conserva el volumen y la APP_KEY. XAMPP y Railway no se sincronizan automáticamente: respalda el entorno que utilices. La configuración incluida no acredita por sí sola que el servicio remoto esté disponible.
