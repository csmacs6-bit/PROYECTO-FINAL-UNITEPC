# Verificación de entrega — 2 de diciembre de 2026

Resultados locales de esta revisión:

| Comprobación | Resultado |
|---|---|
| `php artisan test` desde backend | 32 pruebas aprobadas, 510 verificaciones |
| `npm test` | Cálculos, componentes Vue y reportes aprobados |
| `npm run build` | Compilación de producción aprobada |
| `npm run test:browser` | Recorrido en Microsoft Edge aprobado con base SQLite aislada |

El navegador verificó validaciones de campos vacíos; registro y persistencia de viaje al recargar; entrega de ida; retorno con carga; remisión, facturación y cobro persistente; apertura de todos los módulos; filtro mensual real; generación del documento de impresión; acceso móvil y ausencia de desbordamiento horizontal de página a 390 y 768 px; permisos del chofer; sesión inválida; error de red con reintento. La vista de escritorio se ejecutó a 1440 px. Las tablas anchas conservan desplazamiento dentro de su contenedor.

Las pruebas PHP incluyen regreso vacío, integridad de operaciones, cobros históricos, permisos, GPS con proveedor simulado y recuperación de respaldo cifrado con usuarios, viajes, combustible y relaciones. Se comprobó que la restauración rechace datos existentes y archivos no válidos.

Las pruebas de navegador usan datos ficticios y una clave temporal; no modifican los registros operativos. Las capturas quedan localmente en `.verification/`, excluida de Git. La colección Postman se generó sin credenciales. Las bases locales, respaldos y `.env` no se incluyen en la entrega.

Estos resultados no acreditan la ubicación del GPS físico, conectividad del proveedor, disponibilidad de Railway, prueba en teléfono físico ni carga masiva. La defensa oral y la correspondencia visual de los diagramas Word deben ensayarse y revisarse antes de presentar.
