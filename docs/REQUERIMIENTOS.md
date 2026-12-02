# Requerimientos y evidencia

Esta matriz describe la versión implementada; no acredita un levantamiento previo firmado. Las pruebas técnicas se complementan con la demostración.

| ID | Requerimiento | Evidencia |
|---|---|---|
| RF01 | Autenticar y limitar acceso por rol | Login/logout, TransportAccess, RegistrationTest |
| RF02 | Gestionar clientes, camiones y conductores | Formularios compartidos, RegistrationController, pruebas de registros |
| RF03 | Registrar viaje, carga y gastos | RegistrationDialog, transacciones, sincronización de combustible |
| RF04 | Registrar entrega y regreso con o sin carga | TripOperationsController, ReturnCargoDialog, TripOperationsTest |
| RF05 | Remisión, factura y cobro COBOCE | FletesPage, RemisionesPage y pruebas de ciclo/cobros históricos |
| RF06 | Consultar y cobrar fletes de retorno | Endpoint de cobro y pruebas de regreso |
| RF07 | Registrar mantenimiento | Formularios y API; pruebas de cálculos/componentes |
| RF08 | Paneles y reportes filtrados | DashboardPage, ReportesPage y pruebas de cálculos/reportes |
| RF09 | Consultar GPS | GpsController, Protrack y pruebas con proveedor simulado; falta validación física |
| RF10 | Chofer consulta sus viajes | DriverDashboardController, driver_id y pruebas de permisos |
| RNF01 | Persistencia e integridad | Migraciones, claves foráneas, campos únicos y transacciones |
| RNF02 | Proteger contraseñas y acceso | Hash, tokens con vencimiento, permisos del servidor, ApiErrorsTest |
| RNF03 | Validación y comunicación de errores | Reglas Vue/Laravel, JSON, carga y prueba de navegador |
| RNF04 | Interfaz adaptable | Estilos y comprobación de navegador a 390, 768 y 1440 px |
| RNF05 | Instalación y pruebas reproducibles | README, archivos lock, migraciones, Dockerfile y scripts |
| RNF06 | Respaldo y recuperación | TransportBackup, comandos y pruebas de cifrado/restauración |
| RNF07 | Imprimir reportes completos | report-print, escape de contenido y pruebas de filas/fechas |

## Límites

- Los reportes calculan sobre registros consultados; no hay prueba de carga masiva ni garantía de rendimiento bajo concurrencia.
- PDF se obtiene desde la impresión del navegador. No se implementaron todos los formatos opcionales de la rúbrica.
- GPS depende de Protrack y conectividad; las pruebas no contactan al proveedor real.
- El respaldo es manual, requiere la APP_KEY original y no incluye archivos externos.
- No existe historial completo de cambios de estado ni sincronización automática XAMPP/Railway.
- La revisión visual de diagramas Word y la defensa oral siguen pendientes para la entrega académica.
