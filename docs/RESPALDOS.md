# Respaldo y recuperación

Los comandos respaldan camiones, conductores, clientes, usuarios, cargas, viajes, combustible y mantenimiento, incluyendo hashes de contraseñas y relaciones. No respaldan código, archivos externos, tablas internas de Laravel ni sesiones. Cada usuario debe iniciar sesión después de recuperar los registros.

## Crear una copia

Desde `backend`, en el entorno cuyos datos quieres conservar:

```powershell
php artisan transport:backup
php artisan transport:backup --path="C:/respaldos/transportes" # Destino opcional
```

Sin destino, el archivo `.enc` queda en `backend/storage/app/private/backups/`, fuera de Git. El comando verifica escritura y hash. El contenido utiliza cifrado autenticado de Laravel. Conserva el archivo y la APP_KEY original en ubicaciones privadas separadas. Sin esa clave no se puede descifrar.

## Recuperar en otra base

1. Instala la misma versión en otra carpeta o entorno.
2. Configura una base nueva y vacía en el `.env` de esa instalación. Verifica que no apunte a tus datos de trabajo.
3. Configura la APP_KEY original. Si había configuración en caché, ejecuta `php artisan config:clear`.
4. Aplica migraciones sin crear usuarios ni datos iniciales.
5. Recupera el respaldo:

```powershell
php artisan migrate
php artisan transport:restore "C:/respaldos/transportes/transportes-FECHA.enc"
```

El comando rechaza bases con registros del transporte o tokens. La recuperación usa una transacción, conserva identificadores y relaciones y revierte las inserciones si hay errores. Un archivo alterado o una clave incorrecta se rechazan.

Comprueba los conteos, inicia sesión y revisa viajes, cobros y reportes. Prueba las copias periódicamente en una base separada. No hay programación automática de respaldos incluida.

La restauración inicial de Railway (`deploy/restore.php`) es un mecanismo distinto para una instantánea de instalación y no sustituye este respaldo operativo.
