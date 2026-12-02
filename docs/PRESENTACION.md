# Presentación práctica

## Preparación

Inicia MySQL, Laravel en el puerto 8000 y Quasar con `npm run dev`. Verifica el acceso y realiza un respaldo con `php artisan transport:backup`. El GPS necesita configuración real y conexión; comprueba el enlace antes de exponer.

Para una demostración aparte, configura una base vacía en otra instalación y ejecuta migraciones. Define una contraseña privada antes de cargar datos ficticios:

```powershell
$env:DEMO_PASSWORD = Read-Host 'Contraseña de demostración'
php artisan db:seed --class=TransportDemoSeeder
Remove-Item Env:DEMO_PASSWORD
```

Las cuentas son `demo.admin` y `demo.chofer`, con tu contraseña. El seeder crea camión, conductor, dos clientes y cuentas vinculadas; los viajes se registran durante la demostración. Solo funciona en local/testing y rechaza bases con registros. Nunca ejecutes `migrate:fresh` sobre los datos reales.

## Recorrido sugerido

1. Ingresa como administrador y muestra clientes, camiones y conductores. Explica sus relaciones.
2. Intenta guardar Nuevo Viaje vacío para mostrar validaciones. Registra cliente, descripción de carga, camión, conductor, ruta, fecha, flete y gastos.
3. Recarga para demostrar persistencia. En Combustible muestra el diésel automático.
4. Registra entrega de ida: el viaje queda pendiente de retorno.
5. Para COBOCE, registra la remisión y muestra facturación y cobro en ese orden.
6. Registra retorno con otro cliente y su flete: se completa el viaje y el retorno tiene cobro independiente. En otro viaje puedes demostrar regreso vacío.
7. Muestra filtros, panel y reportes. Distingue fletes, dinero cobrado y gastos. Abre impresión y selecciona Guardar PDF.
8. Ingresa como chofer vinculado: muestra sus viajes y las restricciones de administración.
9. Muestra la vista móvil y, si está disponible y configurado, el GPS real.
10. Enseña pruebas, respaldo y recuperación en una base aparte.

## Defensa técnica

Explica Vue/Quasar, servicios HTTP, Laravel, validaciones, tokens, roles y relaciones de BD. Muestra una operación que usa transacción y explica por qué evita datos parciales. Explica también cómo se evita duplicar el diésel inicial y la diferencia entre ingresos previstos y cobros.

## Comprobaciones

Desde la raíz: `npm test`, `npm run build` y `npm run test:browser`. Desde `backend`: `php artisan test`.

El navegador de prueba usa una base temporal. No verifica el GPS físico ni el servicio remoto. Ensaya también con tus cuentas y conexión reales. Revisa visualmente que los documentos Word originales representen los módulos finales.
