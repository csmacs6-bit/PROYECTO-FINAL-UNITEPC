# Iniciar con quasar dev

El inicio habitual, desde la carpeta principal o desde `frontend`, es:

```powershell
quasar dev
```

Quasar comprueba MySQL y, si está apagado, inicia el MySQL existente de XAMPP.
En este equipo utiliza el puerto **3303**. También inicia automáticamente un
servidor local de Laravel en un puerto libre y conecta `/api` con él. No hace
falta iniciar Apache ni ejecutar `php artisan serve` por separado.

La dirección habitual es `http://127.0.0.1:9000/`. Si el puerto está ocupado,
Quasar muestra el siguiente disponible. Mantén abierta la terminal mientras
uses el sistema; `Ctrl+C` detiene Quasar y su Laravel. MySQL se conserva abierto.

Se necesitan Node.js, PHP, las dependencias instaladas y `backend/.env`
configurado. La ruta de XAMPP es `C:\xampp`; puede cambiarse mediante
`XAMPP_HOME`, y el ejecutable de PHP mediante `PHP_BINARY`.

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

Ejecuta `quasar dev` desde la carpeta principal o `frontend`. MySQL y Laravel se
preparan automáticamente. Apache solo es necesario si quieres usar también el
alias opcional `http://localhost/transportes`.

## Verificar

Abre `http://localhost/transportes/up`: debe responder correctamente cuando Apache y Laravel estén disponibles. La interfaz se abre en la dirección de Quasar, no en esa dirección del backend. Puedes ver las tablas en `http://localhost/phpmyadmin`, dentro de `transportes`.

Si falla la conexión a MySQL, verifica que esté iniciado y que `backend/.env` coincida con su puerto y credenciales. Aquí está configurado con `127.0.0.1:3303`, usuario `root` y contraseña vacía, según la configuración local de XAMPP.
