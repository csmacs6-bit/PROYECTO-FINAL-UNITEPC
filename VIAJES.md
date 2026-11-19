# Módulo de Viajes

## Gastos al registrar el viaje

En Nuevo Viaje y Editar, la sección Gastos del viaje permite registrar el importe
de diésel, los viáticos, otros gastos del chofer y un detalle opcional. El total
se calcula en la misma ventana y se incluye en los gastos y la ganancia del viaje.
Los importes pueden quedar en cero y no admiten valores negativos.

El importe de diésel crea automáticamente un registro vinculado en Combustible.
El precio por litro es Bs 17,95: los litros se calculan dividiendo el importe
pagado entre 17,95 y redondeando a dos decimales. El importe pagado se conserva
como costo total, sin recalcularlo a partir de los litros redondeados. No se exige
kilometraje ni estación. Los registros anteriores de viajes que no tenían litros
o precio se completan automáticamente con esta tarifa.
Ese importe se corrige desde el viaje: editarlo actualiza el mismo registro;
ponerlo en cero lo retira de Combustible. El módulo Combustible queda como
consulta de los registros y costos, sin botón Registrar Carga ni acciones de
edición o eliminación. Los importes se registran y corrigen desde el viaje.

Para actualizar otra instalación, ejecutar `php artisan migrate` desde backend.

## Demostración para la entrega

1. Inicia sesión como administrador u operador.
2. Registra un cliente, un camión con capacidad suficiente, un conductor activo con licencia vigente y una carga del cliente.
3. En Viajes, pulsa Nuevo Viaje y selecciona el cliente y su carga. Al crear el viaje, se copian origen, destino, salida, llegada y flete de la carga; puedes revisarlos antes de guardar.
4. Selecciona camión y conductor, revisa los campos y guarda como Programado.
5. Comprueba la tarjeta: carga, cliente, camión, conductor, ruta, salida, llegada, flete y estado.
6. Pulsa Entregué la carga de ida e indica su fecha. La carga de ida queda Entregada, la remisión muestra Completado y el viaje queda Pendiente de retorno. No es necesario conocer todavía la carga de regreso.
7. Usa los filtros para buscar por viaje, estado, camión, conductor, cliente o mes.
8. Cuando el camión vuelva, pulsa Registrar retorno. Solo se pide cliente, qué transportó de vuelta, desde dónde volvió, flete y fecha de regreso a Cochabamba. Al guardar, el viaje queda Completado y el flete de retorno queda Entregado por cobrar, sin repetir combustible ni viáticos.
9. Si regresó vacío, pulsa Volví sin carga e indica la fecha: termina el viaje sin crear otro flete.

El destino Cochabamba, el camión y el conductor se toman del viaje. Los pesos y
fechas de salida de retorno que no se solicitaron quedan sin indicar, sin inventar
datos. Se pueden completar después desde Cargas si se necesitan. Los retornos
guardados con el flujo anterior siguen pudiendo cerrarse con Ya volví a Cochabamba.

En Fletes, Todos los fletes muestra la ida y el retorno desde el inicio. La pestaña
Fletes de retorno permite ver solo los regresos, con su viaje asociado, cliente,
ruta, importe y estado de cobro. No hay que registrar el importe una segunda vez.

## Remisiones y cobros COBOCE R.L.

El cliente se identifica por COBOCE en su nombre. El número se registra únicamente
en el apartado Remisiones del menú: pulsa Registrar remisión, selecciona el viaje
COBOCE R.L. y escribe su número. No se pide en Nuevo Viaje ni en Editar viaje.
Los números ya registrados se conservan y aparecen también en Fletes y Reportes.
Cada viaje tiene una remisión
única. Al entregar la ida (Pendiente de retorno, En retorno o Completado), la remisión muestra Completado.
Después se puede tickear Facturado y finalmente Cobrado. Las fechas se guardan
automáticamente en horario de Bolivia; el cobro estimado es 15 días después de
facturar, sin impedir registrar un cobro real anterior o posterior.

Para revertir una factura, primero se desmarca Cobrado. Los cobros antiguos por
carga se conservan como créditos pendientes de asignación. No reducen los fletes
pendientes de otros viajes ni retornos. Si existe saldo suficiente, al tickear Cobrado se puede elegir
Aplicar cobro anterior (conserva la fecha original) o Cobro nuevo. No se adivina
qué remisión corresponde a un cobro histórico.

Entregados por cobrar suma cada flete entregado cuyo Cobrado no esté marcado.
El registro de una carga sin viaje asociado no genera un flete en los reportes.

## Panel y reportes

El panel y los reportes consultan los registros reales al entrar y se actualizan
cada 30 segundos y al volver a enfocar la ventana. Reportes permite filtrar por
mes de salida, camión, conductor, cliente de ida o retorno y texto. Incluye gastos
mensuales, viajes con su retorno, mantenimiento y cobros/remisiones.

Los gastos iniciales del viaje se agrupan por salida de ida; el combustible
adicional y el mantenimiento, por sus propias fechas. El diésel inicial reflejado
en Combustible no se suma nuevamente. Los ingresos registrados y el resultado
previsto se muestran separados del dinero efectivamente cobrado. Los filtros
mensuales de fletes usan la fecha de salida, no la fecha del cobro.

## Validaciones

- Las cuatro entidades deben existir y la carga debe pertenecer al cliente.
- El peso de la carga no puede superar la capacidad del camión.
- Para viajes programados o en tránsito, el camión no puede estar en mantenimiento; el conductor debe estar activo y su licencia debe cubrir la fecha de salida.
- El flete no puede ser negativo. La llegada no puede ser anterior a la salida y es obligatoria para completar.
- Las validaciones se aplican al crear y editar desde la API. La interfaz muestra los errores en los campos correspondientes.
- La llegada es opcional mientras el viaje está abierto. El estado se sigue mediante el registro actual y su edición; no se incluye un historial de cambios de estado.

## Verificación técnica

Desde backend: `php artisan test` (base SQLite en memoria, sin modificar la base de trabajo).

Desde frontend: `npm run build`.

Desde la raíz: `npm run test:analytics` comprueba totales, decimales, retornos,
reactividad y conciliación histórica; `npm run test:components` comprueba el
renderizado de los componentes Vue con datos de prueba. Esta última verificación
no sustituye una inspección visual del navegador.

Para contrastar con la base local sin modificar registros: `php scripts/verify-local-records.php`
y luego `node scripts/test-components.mjs --local-records`. La copia temporal
excluye usuarios y credenciales, y se elimina al terminar la comprobación.

Desde la raíz: `git ls-files '*node_modules*'` debe quedar sin resultados. Las dependencias locales se conservan; para instalarlas en otra computadora, ejecuta `npm ci` desde frontend y `composer install` desde backend.

La corrección de Git elimina node_modules de los commits nuevos. Los commits anteriores conservan su contenido histórico.
