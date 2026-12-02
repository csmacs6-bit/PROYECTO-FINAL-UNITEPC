# Inicio separado del frontend y el backend

Inicia MySQL desde el panel de XAMPP. Conserva el puerto y las credenciales de backend/.env (en este equipo, puerto 3303). Apache no es necesario para usar Artisan.

En Git Bash, desde la carpeta principal:

```bash
cd frontend
quasar dev
```

En otra terminal PowerShell, desde la carpeta principal:

```powershell
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```

El frontend se abre normalmente en http://127.0.0.1:9000 y conecta /api con Laravel en http://127.0.0.1:8000. Quasar solo inicia la interfaz; Laravel y MySQL se inician por separado. Sin el backend, las funciones que consultan o guardan datos no funcionan.

Mantén ambas terminales abiertas. Ctrl+C detiene el servidor de esa terminal. Reinicia Quasar si estaba abierto antes del cambio.

Si PowerShell no reconoce php, desde backend ejecuta:

```powershell
& C:\xampp\php\php.exe artisan serve --host=127.0.0.1 --port=8000
```

## Apache opcional

La configuración de Apache apunta a `backend/public` mediante un alias local, por lo que puedes conservar el proyecto en el escritorio. El instalador conserva los otros ajustes de Apache y verifica su sintaxis.

## Instalación inicial con Apache (opcional)

1. La configuración de Apache se instala desde la carpeta principal con `powershell -ExecutionPolicy Bypass -File scripts/install-xampp.ps1`. Si ya fue instalada, no necesitas repetirlo. Si falta permiso de escritura en XAMPP, ejecuta este comando desde una terminal como administrador.
2. Abre el panel de XAMPP y pulsa **Start** en **Apache** y **MySQL**. Si Apache ya estaba iniciado durante la configuración, pulsa **Stop** y luego **Start**.
3. En una terminal de VS Code, desde la carpeta principal:

```powershell
cd backend
php artisan config:clear
php artisan transport:database
php artisan migrate
php artisan transport:admin
```

`transport:database` crea `transportes` si no existe, sin borrar otra base ni sus datos. `transport:admin` pide tus credenciales y se ejecuta solo al crear el administrador inicial. Los registros anteriores de SQLite permanecen en su archivo; no se trasladan a MySQL automáticamente.

4. En una segunda terminal, desde la carpeta principal:

```powershell
cd frontend
npm install
quasar dev
```

Abre la dirección que muestra Quasar e inicia sesión. Reinicia Quasar si ya estaba ejecutándose cuando se cambió la configuración.

## En las siguientes sesiones

Inicia MySQL en XAMPP y los dos servidores por separado, siguiendo los comandos anteriores.

## Verificar

Abre `http://localhost/transportes/up`: debe responder correctamente cuando Apache y Laravel estén disponibles. La interfaz se abre en la dirección de Quasar, no en esa dirección del backend. Puedes ver las tablas en `http://localhost/phpmyadmin`, dentro de `transportes`.

Si falla la conexión a MySQL, verifica que esté iniciado y que `backend/.env` coincida con su puerto y credenciales. Aquí está configurado con `127.0.0.1:3303`, usuario `root` y contraseña vacía, según la configuración local de XAMPP.
