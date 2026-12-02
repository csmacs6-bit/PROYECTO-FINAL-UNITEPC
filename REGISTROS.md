# Registros y validaciones

La API Laravel permite crear, consultar, editar y eliminar los registros autorizados de usuarios, camiones, conductores, clientes, cargas, viajes, combustible y mantenimiento. La interfaz integra la carga en el formulario de viaje; `/cargas` redirige a Viajes.

Combustible se consulta desde su módulo; el importe inicial se crea y corrige desde el viaje. Los viajes con cobros, facturación o retorno tienen restricciones de modificación y eliminación. Un registro con dependencias no se elimina.

La definición de campos en `shared/registrations.json` se aplica a formularios y validaciones del backend. Las relaciones deben existir; placas, usuarios, licencias, documentos y NIT no se duplican. Se validan fechas e importes y se protegen las referencias con claves foráneas.

El administrador gestiona los registros. El chofer consulta su resumen mediante una cuenta vinculada; no administra módulos. Los tokens vencen a las 12 horas y las cuentas inactivas pierden acceso. Los administradores se crean desde Usuarios o con `php artisan transport:admin`, nunca desde el registro público.

La instalación utiliza frontend y backend separados, con proxy a `http://127.0.0.1:8000`. Sigue [README.md](README.md) y [XAMPP.md](XAMPP.md). SQLite es una alternativa para una instalación nueva; no transfiere automáticamente los datos MySQL.

Reportes, filtros, paneles, edición y eliminación ya están implementados. El flujo de entrega, regreso y cobro se explica en [VIAJES.md](VIAJES.md); las rutas y ejemplos están en [docs/API.md](docs/API.md).
