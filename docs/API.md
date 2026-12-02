# API del sistema de transportes

Base local: `http://127.0.0.1:8000/api`. Todas las solicitudes aceptan `Accept: application/json`; los cuerpos JSON usan `Content-Type: application/json`. En producción se utiliza el mismo dominio HTTPS de la interfaz.

Importa [transportes.postman_collection.json](transportes.postman_collection.json) en Postman. Completa las variables `baseUrl`, `username` y `password` solo en tu copia local. Login guarda el token automáticamente; las solicitudes Crear guardan el identificador. Ejecuta solicitudes individualmente sobre una base de demostración. Editar y eliminar son ejemplos para usar cuando corresponda, no pasos que deban ejecutarse junto con el flujo de negocio.

## Autenticación

`POST /login` recibe `{"username":"tu_usuario","password":"tu_contraseña"}` y devuelve `{"user":{...},"token":"..."}`. Los tokens duran 12 horas. Usa `Authorization: Bearer TOKEN` en las siguientes solicitudes.

`POST /logout` invalida el token y devuelve 204. `GET /auth/options` informa si está habilitado el registro público. `POST /register` solo está disponible con `PUBLIC_REGISTRATION=true`: recibe fullName, username, password, password_confirmation y role=Chofer. Nunca crea administradores ni vincula un conductor automáticamente.

## Registros del administrador

Para `usuarios`, `camiones`, `conductores`, `clientes`, `cargas`, `viajes`, `combustible` y `mantenimiento`:

| Método y ruta | Resultado |
|---|---|
| `GET /{modulo}` | 200, `{"data":[...]}` |
| `POST /{modulo}` | 201, registro en `data` |
| `PUT /{modulo}/{id}` | 200, registro actualizado en `data` |
| `DELETE /{modulo}/{id}` | 204, sin cuerpo; rechaza dependencias y operaciones protegidas |

Los campos y reglas se encuentran en `shared/registrations.json`; la colección incluye ejemplos por módulo. PUT requiere los campos obligatorios, no es una actualización parcial genérica. Las contraseñas se omiten en respuestas y se pueden dejar vacías al editar para conservarlas.

Al crear un viaje, `cargo_id` es opcional: sin él, se crea la carga a partir de descripción, cliente, origen, destino, flete y fecha. `fuel`, `food` y `others` registran los gastos. El combustible inicial se corrige desde el viaje, no desde su registro derivado. La respuesta del viaje puede incluir `fuelRecords` para actualizar la interfaz.

## Operaciones del viaje

| Método y ruta | Cuerpo principal |
|---|---|
| `PUT /viajes/{id}/entrega` | `arrivalDate` |
| `PUT /viajes/{id}/remision` | `remissionNumber`, `invoiced`, `paid`, `useLegacyPayment`, según operación |
| `POST /viajes/{id}/retorno-simple` | `client_id`, `description`, `origin`, `freight`, `returnedAt` |
| `PUT /viajes/{id}/sin-carga` | `returnedAt` |
| `POST /viajes/{id}/retorno` | Flujo compatible anterior: cliente, descripción, origen, peso, flete y fechas; ver controlador |
| `PUT /viajes/{id}/regreso` | `returnedAt`, para cerrar retornos del flujo anterior |
| `PUT /fletes/{id}/cobro` | `paymentStatus` Pendiente/Cobrado y `paidAt` al cobrar; id de la carga |

Las fechas usan `AAAA-MM-DD`. No se permite regreso anterior a la entrega. Las remisiones COBOCE deben entregarse y facturarse antes de cobrarse. El retorno con carga crea otro flete sin volver a sumar gastos iniciales.

## Consultas especiales

`GET /chofer/resumen` devuelve el resumen vinculado a la identidad del usuario. Es la única ruta de consulta de negocio autorizada para Chofer; los otros módulos responden 403.

`GET /gps/location` requiere administrador. Devuelve `data` con posición/estado/antigüedad, o `data: null` y `share_url` si hay enlace compartido. GPS puede responder 502/503 por proveedor o configuración; nunca devuelve sus credenciales.

## Errores

Los errores incluyen `message` y `errors`. Las validaciones devuelven 422 con mensajes por campo:

```json
{"message":"Revisa los datos enviados.","errors":{"freight":["El campo Flete (Bs) debe tener un valor mínimo de 0."]}}
```

El texto concreto puede variar según la regla. Los errores sin campos utilizan `errors: {}`. Códigos: 401 sin sesión/vencida; 403 sin permisos; 404 recurso inexistente; 405 método no admitido; 409 dependencia; 422 validación/regla de negocio; 429 límite de solicitudes; 500 error interno seguro; 502/503 GPS no disponible. Los detalles internos de excepciones no se exponen en la API.

Login/registro admiten 10 solicitudes por minuto; logout 30; consultas autenticadas 120; opciones públicas 120. No reintentes automáticamente escrituras que hayan quedado sin respuesta: consulta primero si se guardaron.
