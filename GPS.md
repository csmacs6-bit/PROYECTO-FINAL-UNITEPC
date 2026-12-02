# GPS de Protrack365

La sección GPS consulta la ubicación real mediante Laravel; Quasar no recibe las credenciales ni el token de Protrack. No se generan posiciones simuladas.

## Activar

En `backend/.env`, completa `PROTRACK_ACCOUNT` y `PROTRACK_PASSWORD` con tu cuenta de Protrack. Ya se prepararon el IMEI y la etiqueta del camión localmente. No compartas este archivo. En una instalación nueva configura también `PROTRACK_IMEI` y `PROTRACK_LABEL`.

Desde PowerShell:

```powershell
cd backend
php artisan config:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Desde Git Bash, en otra terminal:

```bash
cd frontend
quasar dev
```

Inicia sesión en el sistema y entra en **GPS**. La cuenta debe tener acceso API y el dispositivo debe pertenecer a ella. La integración no cambia la configuración del GPS ni envía comandos al vehículo.

## Funcionamiento

- Consulta cada 30 segundos mientras la página esté visible y al volver a ella.
- El servidor reutiliza posiciones durante 15 segundos y el token durante 90 minutos, con bloqueo para evitar autenticaciones simultáneas.
- La hora de la posición corresponde al reporte GPS; la hora de consulta no implica una posición nueva. Una posición de más de dos minutos se marca como antigua. Ese umbral es informativo y no implica una avería.
- Si falla una consulta, se identifica la ubicación anterior como no confirmada. Sin coordenadas válidas no aparece un marcador.
- El mapa integrado usa OpenStreetMap y requiere Internet. Su proveedor recibe las coordenadas necesarias para mostrarlo.
- El acceso utiliza la protección de sesión existente: los roles admitidos por `TransportAccess` pueden consultar el dispositivo configurado.
- Esta versión muestra un solo GPS configurado. No modifica ni vincula automáticamente registros de camiones en la base de datos.

Documentación del proveedor: https://www.protrack365.com/api.jsp (autorización y Track).

## Verificación

```powershell
cd backend
php artisan test --filter=GpsTest
```

Las pruebas usan respuestas simuladas del proveedor y no contactan tu cuenta. La comprobación real requiere tus credenciales configuradas y abrir GPS en el sistema.

## Seguimiento mediante enlace compartido

Configura PROTRACK_SHARE_URL en backend/.env con el enlace HTTPS generado en Protrack. Ejecuta php artisan config:clear desde backend al cambiarlo.

Cuando existe el enlace, GPS muestra el seguimiento de Protrack dentro de la misma pantalla mediante un iframe. Conserva un botón para abrirlo en otra pestaña si el navegador no logra cargarlo. No se consulta la API ni se requieren sus credenciales. El enlace se entrega únicamente a usuarios autorizados de la sección GPS y no se incluye en el código del frontend.

Al vencer, genera otro enlace y reemplaza PROTRACK_SHARE_URL. El sistema no verifica su vencimiento ni extrae coordenadas. La actualización depende de Protrack y del dispositivo. Deja la variable vacía para volver al modo API.
