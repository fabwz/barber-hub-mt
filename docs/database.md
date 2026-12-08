# Base de datos: PostgreSQL 18

BarberHub usa PostgreSQL 18 como único motor, en desarrollo, en pruebas y en producción. Este documento fija cómo se conecta la aplicación y cómo se crean y versionan los objetos de la base.

## Versión

La versión mínima es PostgreSQL 18. Una prueba falla si el servidor es anterior, porque el proyecto usa funciones que no existen antes de esa versión, como `uuidv7()`.

## Bases de datos

| Base | Para qué |
| --- | --- |
| `barberhub` | Desarrollo y despliegue |
| `barberhub_testing` | Exclusivamente la suite de PHPUnit |

`phpunit.xml` fija `barberhub_testing`, así que las pruebas nunca tocan la base de desarrollo. Los traits como `RefreshDatabase` borran datos: nunca se ejecutan contra `barberhub`.

## Roles

La aplicación nunca se conecta con el rol dueño de las tablas.

| Rol | Conexión de Laravel | Qué hace | Qué no puede hacer |
| --- | --- | --- | --- |
| `barberhub_owner` | `pgsql_admin` | Es dueño de las bases y ejecuta las migraciones | No atiende peticiones |
| `barberhub_app` | `pgsql` (por defecto) | Lee y escribe filas | Crear, alterar o borrar tablas; no es superusuario ni tiene `BYPASSRLS` |

El script `database/roles.sql` crea los dos roles y las dos bases. Lo ejecuta una sola vez un superusuario, con las contraseñas como variables de `psql`: nunca se versionan.

La primera migración otorga al rol de la aplicación, con `ALTER DEFAULT PRIVILEGES`, los permisos de lectura y escritura sobre toda tabla y secuencia que el dueño cree después. Ninguna tabla nueva necesita un paso manual.

Por qué importa: en PostgreSQL los superusuarios y los roles con `BYPASSRLS` no pasan por las políticas de seguridad a nivel de fila, y el dueño de una tabla tampoco, salvo que la tabla las fuerce. Las tablas de una barbería las fuerzan, pero la aplicación igual se conecta con un rol que no es dueño ni tiene `BYPASSRLS`: el aislamiento no depende de una sola línea de una migración.

## Migraciones

- Se ejecutan siempre con el rol dueño: `php artisan migrate --database=pgsql_admin`.
- Cada migración tiene su `down()` y una prueba las ejecuta hacia atrás y hacia adelante sobre `barberhub_testing`.
- Un cambio que rompe la versión anterior del código se hace en dos despliegues: primero se expande el esquema y, cuando el código viejo ya no corre, se contrae.

## Convenciones del esquema

| Tema | Convención |
| --- | --- |
| Nombres | Inglés, `snake_case`; tablas en plural |
| Llave primaria | `id` de tipo `uuid`, versión 7, con `DEFAULT uuidv7()` |
| Barbería | Toda tabla que pertenece a una barbería lleva `barbershop_id` |
| Llaves únicas y foráneas | Incluyen `barbershop_id`, para que el aislamiento no dependa del código |
| Fechas | `timestamptz`; la sesión trabaja en `America/Costa_Rica` |
| Horas de pared | `time` sin zona (horarios semanales); se leen en hora de Costa Rica |
| Dinero | Colones enteros en `integer`; nunca decimales ni punto flotante |
| Rangos del negocio | Restricción `CHECK` con nombre `<tabla>_<columna>_check` |
| Intervalos que no se traslapan | Restricción `EXCLUDE` con nombre `<tabla>_no_overlap_excl` |
| Estados | `varchar` con `CHECK` sobre la lista cerrada de valores, en inglés y `snake_case` |
| Normalización | Tercera forma normal; cada excepción se justifica en [data-model.md](data-model.md) |

La aplicación genera el identificador antes de guardar, así el agregado tiene identidad desde que nace. El `DEFAULT uuidv7()` es el respaldo para las filas que no pasan por la aplicación.

## Objetos programables

El constructor de esquemas de Laravel no cubre funciones, procedimientos, triggers, políticas ni vistas. Se crean dentro de una migración con `DB::statement()` o `DB::unprepared()`, y su `down()` los elimina.

| Objeto | Prefijo | Regla |
| --- | --- | --- |
| Función | `fn_` | `SECURITY INVOKER` y `search_path` fijo |
| Procedimiento | `sp_` | Solo para tareas por lotes; se invoca con `CALL` fuera de una transacción |
| Trigger | `trg_` | `BEFORE` por fila para validar o completar; `AFTER` por fila para propagar a otras tablas |
| Vista | `v_` | `security_invoker = true`, para que apliquen las políticas de quien consulta |
| Vista materializada | `mv_` | Índice único para refrescar con `CONCURRENTLY`; se consulta a través de una vista |
| Política | `<tabla>_barbershop_isolation` | Una por tabla de una barbería, con la misma expresión en `USING` y `WITH CHECK` |

## Extensiones y tipos (#47)

Los crea la migración de `opening_hours` (#47); los turnos y las pausas de los colaboradores (#48) usan la misma extensión y el mismo tipo, y las reservas (#126) usan la extensión.

| Objeto | Para qué |
| --- | --- |
| Extensión `btree_gist` | Permite comparar con `=` columnas escalares (`uuid`, `smallint`) dentro de un índice GiST, necesario para las restricciones `EXCLUDE` |
| Tipo `timerange` | Rango de `time` para los horarios semanales, creado con `CREATE TYPE timerange AS RANGE (subtype = time)`; PostgreSQL no lo trae incorporado |

`btree_gist` es una extensión de confianza: el rol dueño de la base la instala sin ser superusuario. `php artisan migrate:fresh` borra las tablas pero no los tipos, por eso la migración elimina `timerange` antes de crearlo. Su `down()` elimina el tipo y la extensión, y una prueba (`OpeningHoursMigrationTest`) verifica que no quedan restos, también con un tipo huérfano. Como los turnos y las pausas dependen del tipo y las reservas de la extensión, esa prueba revierte primero la migración de las reservas y la de los colaboradores. La migración de las reservas no elimina la extensión en su `down()`: es de `opening_hours`, y `ReservationMigrationTest` verifica que revertirla no deja restos y que la extensión sigue.

## Restricciones de exclusión

Una restricción `UNIQUE` solo compara por igualdad. Cuando la regla es «no se traslapan», se usa `EXCLUDE`, que acepta un operador por columna. Cuatro usos: el primero existe desde el #47, el segundo desde el #48 (turnos y pausas, una restricción por tabla con la misma forma, más el colaborador) y el tercero y el cuarto desde el #126 (las reservas de un colaborador y las de un cliente).

```sql
-- Franjas del horario de una barbería (HO-01), creada en el #47: mismo día, sin minutos en común
ALTER TABLE opening_hours ADD CONSTRAINT opening_hours_no_overlap_excl EXCLUDE USING gist (
    barbershop_id WITH =,
    day_of_week WITH =,
    timerange(opens_at, closes_at) WITH &&
);

-- Creada en el #126. Reservas de un colaborador (RE-01): el intervalo incluye la limpieza de 5 minutos
ALTER TABLE reservations ADD CONSTRAINT reservations_no_overlap_excl EXCLUDE USING gist (
    barbershop_id WITH =,
    collaborator_id WITH =,
    tstzrange(starts_at, blocked_until) WITH &&
) WHERE (status IN ('temporary', 'confirmed'));

-- Creada en el #126. Reservas confirmadas de un cliente (RE-06): solo el servicio, sin la limpieza
ALTER TABLE reservations ADD CONSTRAINT reservations_customer_no_overlap_excl EXCLUDE USING gist (
    barbershop_id WITH =,
    customer_membership_id WITH =,
    tstzrange(starts_at, ends_at) WITH &&
) WHERE (status = 'confirmed');
```

La condición `WHERE` es lo que libera el espacio: una reserva que pasa a completada, ausente, cancelada o expirada deja de contar para las dos restricciones, y la siguiente persona puede ocuparlo. `ReservationSchemaTest` prueba cada estado final, el solape rechazado, la limpieza como parte del bloqueo y la contigüidad permitida.

El rango se construye con los límites por defecto `[)`: el inicio está incluido y el fin excluido, así que 09:00–12:00 y 12:00–15:00 no se traslapan. La violación devuelve el SQLSTATE `23P01`, que el repositorio traduce a la excepción del dominio: `TimeSlotOverlapsException` (409 `conflicto`) en las franjas del horario y, desde el #56, `espacio-no-disponible` en las reservas del colaborador y `reserva-solapada` (409 `conflicto`) en las del cliente, que `EloquentReservationRepository` distingue por el nombre de la restricción. El caso de uso ya rechaza el solape antes de guardar; la restricción es la segunda barrera.

La limpieza se guarda ya sumada en `blocked_until`, porque una expresión de índice debe ser inmutable y sumar un intervalo a un `timestamptz` no lo es. Ver la excepción deliberada en [data-model.md](data-model.md).

Una reserva temporal vencida sigue ocupando el espacio hasta que la tarea de expiración cambia su estado (retraso máximo de 1 minuto, NO-04). Por eso el caso de uso de reservar expira, dentro de su propia transacción, las reservas temporales vencidas del mismo colaborador antes de insertar.

## Seguridad a nivel de fila

Es la segunda barrera del aislamiento entre barberías. La primera está en el código: cada repositorio filtra por `barbershop_id`. Si una consulta olvida ese filtro, PostgreSQL igual devuelve solo las filas de la barbería en curso.

### Qué protege

Toda tabla con `barbershop_id` (salvo las excepciones de abajo) tiene la seguridad a nivel de fila habilitada y forzada, con una política por tabla:

```sql
ALTER TABLE services ENABLE ROW LEVEL SECURITY;
ALTER TABLE services FORCE ROW LEVEL SECURITY;
CREATE POLICY services_barbershop_isolation ON services
    USING (barbershop_id = NULLIF(current_setting('app.barbershop_id', true), '')::uuid)
    WITH CHECK (barbershop_id = NULLIF(current_setting('app.barbershop_id', true), '')::uuid);
```

| Parte | Qué hace |
| --- | --- |
| `ENABLE ROW LEVEL SECURITY` | Aplica las políticas a todo rol que no sea el dueño de la tabla; sin una política que lo permita, no se ve ninguna fila |
| `FORCE ROW LEVEL SECURITY` | Las aplica también al dueño, `barberhub_owner` |
| `USING` | Decide qué filas existentes se pueden leer, actualizar o borrar |
| `WITH CHECK` | Valida cada fila insertada o modificada: no se puede crear ni mover una fila a otra barbería |
| `current_setting('app.barbershop_id', true)` | Lee la barbería de la transacción; con `true` devuelve `NULL` en lugar de fallar si la variable no existe |
| `NULLIF(..., '')` | Convierte el texto vacío en `NULL`; `barbershop_id = NULL` nunca es verdadero, así que sin barbería no se ve ninguna fila |

Una escritura que no cumple `WITH CHECK` falla con el SQLSTATE `42501`. Un `UPDATE` o un `DELETE` sin barbería no falla: no encuentra filas.

### Cómo se fija la barbería

La barbería vive en la variable `app.barbershop_id` y se fija con `set_config('app.barbershop_id', ?, true)`. El tercer argumento la limita a la transacción en curso: al confirmar o deshacer, desaparece, y una conexión reutilizada nunca hereda la barbería de la petición anterior. Después de su primera transacción, la variable de esa conexión queda como texto vacío y no como `NULL`; por eso la política usa `NULLIF`.

`BarbershopTransaction`, en `Src\Shared\Infrastructure\Tenancy`, abre una transacción y fija la barbería antes de cualquier consulta; con `null` fija el texto vacío y no se alcanza ninguna fila. El middleware `barbershop` (`ScopeRequestToBarbershop`) la usa. Las transacciones de los casos de uso, anidadas dentro de la suya, son puntos de guardado, así que `DatabaseTransactionRunner` no cambia.

| Rutas | Middleware | Barbería de la transacción |
| --- | --- | --- |
| Con `{barberia}` y sesión | `auth:sanctum` y `barbershop` | La de la ruta, solo si la persona tiene una membresía activa en ella |
| Públicas (servicios activos y disponibilidad) | `barbershop:public` | La de la ruta, sin sesión y sin verificar membresía |
| `GET /api/v1/enlaces/{enlace}` | Ninguno | No fija barbería: lee `barbershops` por su enlace público |
| `GET /api/v1/directorio` | Ninguno | No fija barbería: lee `barbershops` (sin política de fila) y solo las columnas públicas de las que tienen `listed_in_directory`; sin función de base de datos nueva (#223) |

Las rutas con `{barberia}` restringen el parámetro con `whereUuid('barberia')`; un identificador mal formado no encuentra ruta y responde el 404 genérico.

En el modo por defecto, el middleware consulta la membresía **antes** de fijar la barbería (por el puerto `BarbershopRoles`, cuyo adaptador lee `memberships`; por eso esa tabla no tiene política). Una persona sin rol, o con una barbería inexistente, recibe 404 `no-encontrado` antes de tocar las tablas, con el mismo cuerpo que un recurso inexistente. Con rol, el middleware guarda `barbershop_id` y `barbershop_role` en los atributos de la solicitud (de ahí lee el puerto `BarbershopContext`), ejecuta la petición dentro de la transacción y quita los atributos al terminar. El modo público deja el rol vacío.

La primera excepción de RD-18, las operaciones de cliente que crean la primera membresía, es el modo `customer` (`barbershop:customer`), agregado en el #56: deja pasar a una persona sin rol, y responde 403 `prohibido` al dueño o colaborador de esa barbería sin fijar nada. Las lecturas propias (#57) y la propuesta de IA (#70) usan el mismo modo: la propuesta no crea nada, y como el modo deja pasar cualquier dirección, el caso de uso responde 404 `no-encontrado` si la barbería no existe, antes de consultar al proveedor.

Como el dueño de las tablas también está sujeto a las políticas, los sembradores escriben los datos de las barberías de demostración dentro de `BarbershopTransaction`, y en las pruebas cada fábrica fija la barbería de su fila antes de insertarla.

### Excepciones

| Tabla | Por qué no tiene política |
| --- | --- |
| `users` | Las cuentas son globales: el ingreso busca a la persona por su correo antes de saber a qué barbería pertenece |
| `barbershops` | No tiene `barbershop_id`: cada fila es una barbería, y se busca por su enlace público o por el identificador de la ruta |
| `memberships` | Se lee antes de conocer la barbería: para verificar el rol de la persona en `{barberia}` y para listar sus barberías (UP-08). Se protege por código: toda consulta filtra por `user_id` |
| `webhook_events` | El aviso de la pasarela llega sin sesión y antes de saber a qué barbería pertenece el pago. No tiene `barbershop_id`: solo guarda el identificador del evento, su tipo y el pago (#65). Se escribe dentro de la transacción de la barbería del pago, y su única llave `(gateway, event_id)` es la idempotencia del aviso |
| `personal_access_tokens`, `password_reset_tokens` | Tablas de Laravel y Sanctum asociadas a la cuenta, no a una barbería |

### Llaves únicas y foráneas

PostgreSQL revisa las llaves únicas, las restricciones de exclusión y las llaves foráneas sin aplicar las políticas. Por eso todas incluyen `barbershop_id`. Una llave única sin la barbería rechazaría un nombre que ya usa otra barbería y revelaría que existe; una llave foránea sin la barbería permitiría que una reserva apunte al servicio de otra barbería.

### Cómo agregar una tabla de una barbería

1. La tabla lleva `barbershop_id`, y sus llaves únicas y foráneas lo incluyen.
2. Una migración habilita y fuerza la seguridad a nivel de fila y crea la política `<tabla>_barbershop_isolation` con la misma expresión en `USING` y `WITH CHECK`; su `down()` deshace los tres pasos. El SQL se repite en cada migración, sin ayudante: una migración no debe cambiar si cambia el código.
3. Las rutas que la usan pasan por el middleware `barbershop`, y su fábrica fija la barbería de su fila.
4. Su recurso se registra en `tests/Support/Tenancy/TenantResources.php`: la tabla, cómo crear una fila para una barbería, la ruta base con `{barberia}` y las operaciones que ofrece (listar, ver, modificar, borrar). Con eso la suite `tests/Feature/Tenancy` lo prueba contra una segunda barbería. Una ruta pública con `{barberia}` se declara en `PUBLIC_ROUTES` de ese archivo y usa `barbershop:public`. Su caso se agrega también a la matriz de permisos.

**Una tabla con una sola ruta de creación (decisión del #126 y del #56).** `reservations` y `reservation_status_history` tienen `barbershop_id`, así que la prueba de cobertura exige que estén en el registro. La creación (#56) es la ruta de cliente `POST /barberias/{barberia}/reservas`, declarada en `TenantResources::CUSTOMER_ROUTES`, y su aislamiento lo prueba `tests/Feature/Tenancy/ReservationCreationTenancyTest.php`; las consultas llegan con el #57. No hizo falta cambiar el arnés: una entrada con `operations` vacío (como `collaborator_services`, que se sirve dentro del colaborador) no prueba ninguna ruta, y la prueba de aislamiento igual crea una fila en cada barbería y verifica que la base oculta la ajena. Lo que el arnés rechaza, y sus pruebas de detección siguen cubriendo, es declarar una operación cuya ruta no existe. Cuando el #57 cree las rutas, cambia el `operations` de la entrada de `reservations` (por ejemplo `[LIST, SHOW]`) y esa misma prueba empieza a recorrerlas.

**La tabla `payments` (#129).** Sigue la convención completa: `barbershop_id`, llave foránea compuesta `(reservation_id, barbershop_id)` a `reservations` y la política `payments_barbershop_isolation`. Está en el registro con `operations` vacío porque todavía no tiene rutas; cuando los endpoints de cobro existan, esa entrada pasa a listarlas. Su índice único parcial es sobre `(barbershop_id, reservation_id)` y no sobre la reserva sola, por la misma razón que las demás llaves únicas. Desde el #88 un pago es de una reserva o de un bono comprado (`CHECK payments_one_subject_check`): la llave foránea compuesta `(purchased_voucher_id, barbershop_id)` a `purchased_vouchers` impide que apunte a un bono de otra barbería y el índice único parcial `payments_one_active_per_voucher_idx` es la idempotencia de comprar. `locate_payment_of_notice` no cambió: busca por proveedor y referencia, así que también resuelve la barbería de un pago de bono. La compra de un bono (`POST .../bonos/{bono}/compras`) es la ruta de cliente de `purchased_vouchers` en `TenantResources::CUSTOMER_ROUTES`, y la carrera entre comprar y editar un bono se evita con el bloqueo `SELECT ... FOR UPDATE` de la fila de `voucher_definitions` que toman los dos.

La prueba `tests/Feature/Tenancy/BarbershopPolicyCatalogTest.php` revisa el catálogo de PostgreSQL y falla si una tabla con `barbershop_id`, salvo las excepciones listadas, no tiene la seguridad habilitada, forzada y exactamente la política `<tabla>_barbershop_isolation` con la expresión de arriba. Una segunda política también falla, porque las políticas permisivas se suman. La lista de excepciones vive en `tests/Support/Shared/BarbershopIsolation.php` y debe coincidir con la tabla de arriba.

`tests/Feature/Tenancy/TenantResourceCoverageTest.php` falla si una tabla con `barbershop_id` (salvo las excepciones) no figura en el registro de recursos, o si una ruta con `{barberia}` no pasa por el middleware `barbershop` o no pertenece a un recurso del registro ni está en `PUBLIC_ROUTES`. `tests/Feature/Tenancy/TenantResourceIsolationTest.php` recorre el registro con Pura Navaja y Fade Lab (`DemoBarbershopSeeder`): la persona dueña de Pura Navaja que pone en la ruta la barbería o la fila de Fade Lab recibe el mismo 404 que ante un recurso inexistente, ningún listado trae filas ajenas, la fila ajena no cambia y una consulta sin filtro no devuelve filas de la otra barbería. La lógica vive en `tests/Support/Tenancy/TenancyAudit.php`, que devuelve la lista de violaciones, y `tests/Feature/Tenancy/TenancyAuditTest.php` demuestra sobre la tabla `tenancy_probe` que esa lista no queda vacía ante una fuga deliberada (una ruta sin el middleware, una ruta que confía en la barbería de la URL o una tabla sin su política).

`tests/Feature/Tenancy/RowLevelSecurityTest.php` prueba el comportamiento sobre una tabla temporal, `tenancy_probe`, que crea con la conexión administrativa y descarta al terminar la prueba: con el contexto de una barbería solo se ven sus filas, sin contexto no se ve ninguna, un `INSERT` o un `UPDATE` hacia otra barbería falla con el SQLSTATE `42501`, una consulta que olvida el filtro no devuelve filas ajenas y el rol dueño queda limitado igual.

**La tabla `audit_log` (#51).** Sigue la convención completa: `barbershop_id`, llave única `(id, barbershop_id)` y la política `audit_log_barbershop_isolation`, la misma de las demás tablas. Está en el registro de recursos con `operations` vacío porque no tiene rutas ni las tendrá en este issue. Solo crece: el rol de la aplicación pierde `UPDATE` y `DELETE`, y el disparador `trg_audit_log_append_only` los rechaza para todos los roles, el dueño incluido (SQLSTATE `23001`); `AuditLogIsAppendOnlyTest` lo prueba con filas confirmadas. El rol de la aplicación conserva `SELECT` solo porque las pruebas de aislamiento leen cada tabla de una barbería.

**La tabla `waitlist_offers` (#93).** Sigue la convención completa: `barbershop_id`, llave única `(id, barbershop_id)`, llaves foráneas compuestas a `waitlist_entries` y `collaborators` y la política `waitlist_offers_barbershop_isolation`. Está en el registro de recursos sin operaciones, porque todavía no tiene rutas (el cliente responde la oferta en el #94); `WaitlistOffersSchemaTest` prueba la tabla y `WaitlistOffersTenancyTest`, que un espacio liberado y su oferta nunca salen de su barbería. Que un espacio apartado por una oferta no aparezca libre (DI-05) no se expresa con `EXCLUDE`, porque cruza `reservations` y `waitlist_offers`: lo garantizan los casos de uso bajo el bloqueo del colaborador.

**La tabla `reservation_reminders` (#95).** Sigue la convención completa: `barbershop_id`, llaves únicas `(id, barbershop_id)` y `(barbershop_id, reservation_id, kind)`, llave foránea compuesta a `reservations` y la política `reservation_reminders_barbershop_isolation`. Está en el registro de recursos sin rutas (la cola la escribe y nadie la lee por la API), y `EloquentReminderRepositoryTest` prueba que otra barbería ni la ve ni puede reclamar sus filas.

**La tabla `waitlist_entries` (#92).** Sigue la convención completa: `barbershop_id`, llave única `(id, barbershop_id)`, llaves foráneas compuestas a `memberships`, `services` y `collaborators` y la política `waitlist_entries_barbershop_isolation`. Está en el registro de recursos (`TenantResources`) sin operaciones, porque todas sus rutas son de cliente (RD-18) y el dueño del aislamiento no puede usarlas; el aislamiento de una fila lo prueban la matriz de permisos y `WaitlistEntriesTest`, y el de la tabla, `WaitlistSchemaTest`.

**Las tablas de los bonos (#132).** `voucher_definitions`, `voucher_definition_services`, `purchased_vouchers` y `voucher_movements` siguen la convención completa: `barbershop_id`, llaves foráneas compuestas `(x_id, barbershop_id)` y la política `<tabla>_barbershop_isolation`, la misma de las demás tablas, sin abrirla ni cambiarla. Un bono adquirido solo puede apuntar a una definición y a una persona de su barbería, y un movimiento a un bono y una reserva de la suya. Están en el registro de recursos con `operations` vacío porque todavía no tienen rutas; cuando el #87 al #90 las abran, cada ruta nueva se clasifica en la matriz de permisos (`docs/permissions.md` y `AccessMatrix`), o la prueba guardiana del #43 falla.

El saldo se protege en la base de datos con tres capas, de modo que ni un `UPDATE` suelto ni una escritura que no pase por el dominio lo dejan negativo:

| Capa | Qué hace |
| --- | --- |
| `CHECK` | `remaining_sessions >= 0` y `remaining_sessions <= sessions_count`; `purchased_vouchers_activation_check` une el estado con las fechas; `voucher_movements_shape_check` fija el monto de cada tipo de movimiento |
| Actualización condicionada | `PurchasedVoucherRepository::holdSession()` descuenta una sesión con un solo `UPDATE ... SET remaining_sessions = remaining_sessions - 1 WHERE id = ? AND status = 'active' AND remaining_sessions > 0 AND expires_at > ?`. PostgreSQL bloquea la fila para la primera solicitud y, cuando la segunda obtiene el bloqueo, vuelve a evaluar la condición sobre la fila confirmada: la última sesión es de una sola. No lee antes de decidir; si no actualiza ninguna fila, lee el bono solo para decir por qué (`VoucherNotFoundException`, `VoucherNotActiveException`, `VoucherExpiredException` o `InsufficientBalanceException`, que es `saldo-insuficiente`). El movimiento `hold` se agrega en la misma transacción, así que una sesión rechazada no deja registro |
| Aislamiento | Todo ocurre bajo la política de la barbería: el repositorio filtra por ella y la base no deja ver ni tocar el bono de otra |

La actualización condicionada y el agregado `PurchasedVoucher::hold()` deciden lo mismo y en el mismo orden (activo, vigente, con sesiones); una prueba lo verifica caso por caso. Los otros movimientos (`release`, `consume`) pasan por el agregado leído con `findForUpdate()`, que bloquea la fila. `tests/Feature/Vouchers/PurchasedVouchers/SimultaneousVoucherHoldsTest.php` lanza procesos PHP con conexión propia contra datos confirmados de verdad, como `SimultaneousNoticesTest`: con 1 sesión y 2 solicitudes se confirma una y la otra recibe `saldo-insuficiente`; con 10 solicitudes sobre 3 sesiones se confirman exactamente 3, el saldo queda en 0 y el registro suma 0. La prueba amplia del caso de uso y la que falla si se retira el control son el #133.

**El registro solo se agrega.** A `voucher_movements` el rol de la aplicación no tiene `UPDATE` ni `DELETE` (la migración los revoca después de los privilegios por defecto), y un disparador `BEFORE UPDATE OR DELETE` (`trg_voucher_movements_append_only`, función `fn_voucher_movements_append_only`, `SECURITY INVOKER` y `search_path` fijo) lo niega a cualquier otro rol, incluido el dueño de la tabla. `VoucherRecordIsAppendOnlyTest` prueba los dos con datos confirmados. Consecuencia: borrar una barbería con movimientos falla; el rastro del saldo no se borra. La función no se elimina con `migrate:fresh`, que solo borra tablas, por eso la migración usa `CREATE OR REPLACE` y su `down()` la elimina. Índices únicos parciales dan la idempotencia: una compra por bono, un `hold` por bono y reserva, y una salida (`release` o `consume`) por bono y reserva.

### Archivos de una barbería

Los archivos subidos (logo, fotos) se guardan separados por barbería (MT-05). El puerto `BarbershopFileStorage` deriva toda ruta del contexto (`barbershops/{barbershop_id}/...`), le pone un nombre generado por el servidor y rechaza con 404 cualquier ruta que salga de la carpeta de la barbería en curso (`..`, otra barbería, rutas absolutas, `\`, bytes nulos). El disco es el de `filesystems.media` (`public` por defecto, en `storage/app/public`; `config/filesystems.php` fija su `url` en `/api/v1/archivos`). Las columnas `barbershops.logo_path`, `barbershops.banner_path` y `services.image_path` guardan la ruta, nunca la dirección: el servidor puede cambiar sin tocar filas. Servir el archivo por HTTP es de `GET /api/v1/archivos/barbershops/{barberia}/{carpeta}/{archivo}` (#46); ver «Imágenes de la barbería» en [architecture.md](architecture.md).

## Reparto de responsabilidades

El dominio, en PHP, decide las reglas del negocio. PostgreSQL garantiza la integridad de los datos, el aislamiento entre barberías, la exclusión de traslapes y las consultas por conjuntos. Ningún caso de uso se duplica en PL/pgSQL.

Todo objeto de la base se usa desde `Infrastructure/Persistence`, detrás de un puerto. El dominio y los casos de uso no saben que existen.

### Procesos sin sesión: los avisos de las pasarelas (#65)

Un aviso de una pasarela no trae sesión ni barbería: trae la referencia del proveedor (el identificador del cobro). Se resuelve así, sin abrir ni debilitar ninguna política y sin un rol privilegiado:

1. **Encontrar el pago.** `DatabasePaymentLocator` llama a la función `locate_payment_of_notice(proveedor, referencia)`: de solo lectura, `SECURITY DEFINER`, con `search_path = pg_catalog, public` fijo, que solo responde `(barbershop_id, payment_id)` y que solo puede ejecutar el rol de la aplicación (se revoca de `PUBLIC`). Como `payments` fuerza su política incluso para el dueño de la tabla, la función no puede leerla directamente: recorre las barberías, fija la de cada una con `set_config(..., true)`, busca allí el pago y, al terminar, restaura el valor que tenía la conexión. Cuesta una búsqueda por índice por barbería, aceptable para este alcance; si crecieran las barberías, el siguiente paso sería una tabla de localización mantenida por un disparador.
2. **Fijar la barbería.** `RequestBarbershopScope` hace lo que el middleware `barbershop` hace con sesión: deja la barbería en los atributos de la solicitud y ejecuta el resto del procesamiento dentro de `BarbershopTransaction`. A partir de ahí, repositorios y políticas actúan como siempre; el aviso nunca puede tocar datos de otra barbería, y la barbería sale del pago, no del cuerpo del aviso.
3. **Verificar antes.** Nada se lee ni se localiza antes de verificar el origen (firma de ONVO, verificación de PayPal).

`tests/Feature/Tenancy/PaymentNoticeLocatorTest.php` prueba la función: encuentra el pago desde cualquier contexto, restaura el de la conexión, el rol de la aplicación sigue sin privilegios y la función no es ejecutable por `PUBLIC`.

### Procesos sin sesión: las tareas en cola de una barbería (#93)

La expiración de una reserva temporal, el listener que ofrece un espacio liberado y el vencimiento de una oferta corren en un worker, sin persona ni barbería en la ruta. Se resuelven como los avisos de las pasarelas, sin abrir ni debilitar ninguna política y sin un rol privilegiado:

1. **La barbería viaja en la carga.** La tarea (`ExpireTemporaryReservationJob`, `ExpireOfferJob`) o el evento (`SpaceReleased`) lleva el `barbershopId` que escribió quien la encoló, desde `BarbershopContext`, es decir, desde el contexto ya verificado de la petición o del proceso que la originó. Nunca sale de una petición ni de un encabezado.
2. **Fijar la barbería.** `BarbershopProcessScope` hace en el worker lo que el middleware `barbershop` hace con sesión: deja la barbería en los atributos de la solicitud, para que `BarbershopContext` la responda, y ejecuta el resto en `BarbershopTransaction`, así que repositorios y políticas actúan como siempre. Al terminar, también si falla, la olvida: un worker atiende muchas tareas seguidas y la siguiente no debe heredar la barbería de la anterior. Una tarea con la barbería de otra no encuentra la fila, que la política oculta (`ExpireTemporaryReservationJobTest`, `OfferHoldsSpaceTest`, `WaitlistOffersTenancyTest`).
3. **Después de confirmar.** Las tareas y el listener se encolan al terminar la transacción que las originó (`ShouldQueueAfterCommit`), para que un worker nunca busque una fila que todavía no existe.

`tests/Feature/Tenancy/BarbershopProcessScopeTest.php` prueba el alcance: dentro de él el contexto y las filas son las de la barbería de la tarea, fuera de él o tras un fallo el contexto no tiene ninguna.

### Procesos sin sesión: aceptar una invitación (#100)

Aceptar la invitación de un colaborador (RF-06) es una ruta pública, `POST /api/v1/invitaciones/aceptacion` (y la consulta previa, `.../consulta`): quien la llama todavía no tiene cuenta ni sesión, y la URL no lleva `{barberia}`. La barbería la dice el propio enlace, con la misma técnica de los avisos de las pasarelas, sin abrir ni debilitar ninguna política y sin un rol privilegiado:

1. **Encontrar la barbería.** `DatabaseInvitationLocator` llama a la función `locate_invitation_of_link(hash)`: de solo lectura, `SECURITY DEFINER`, con `search_path = pg_catalog, public` fijo, que solo responde el `barbershop_id` y que solo puede ejecutar el rol de la aplicación (se revoca de `PUBLIC`). Como `invitations` fuerza su política incluso para el dueño de la tabla, la función recorre las barberías, fija la de cada una con `set_config(..., true)`, busca el hash y, al terminar, restaura el valor que tenía la conexión. El enlace lleva un token de 256 bits y la función recibe su hash, así que no se puede adivinar ni enumerar. Advertencia: la función es la única lectura entre barberías de `invitations`; cualquier cambio que devuelva más que el identificador, acepte búsquedas parciales o amplíe quién la ejecuta abre datos de otras barberías y exige revisión.
2. **Fijar la barbería.** `ProcessBarbershopScope` (puerto `BarbershopScope` del módulo) usa `BarbershopProcessScope` de `Shared`, el mismo de las tareas en cola: deja la barbería en los atributos de la solicitud y ejecuta el resto en `BarbershopTransaction`. A partir de ahí repositorios y políticas actúan como siempre: la cuenta, el rol y el perfil se crean en esa barbería y en ninguna otra. La barbería sale del enlace, nunca del cuerpo, de la consulta ni de un encabezado.
3. **Gastar el enlace dentro de esa transacción.** `consume` hace `UPDATE ... SET used_at ... WHERE token_hash = ? AND used_at IS NULL AND expires_at > ahora RETURNING` en una sola sentencia, así que dos solicitudes con el mismo enlace no pueden ganar las dos; si algo falla después (contraseña débil, un rol ya asignado), la transacción deshace también el uso.

`tests/Feature/Tenancy/PublicRoutesTest.php` prueba las rutas y `tests/Feature/Catalog/Invitations/CollaboratorInvitationTest.php` la función (encuentra la barbería desde cualquier contexto y restaura el de la conexión) y el aislamiento entre barberías.

### Procesos sin sesión: la generación diaria de las cuotas del alquiler (#295)

`php artisan rent:generate-installments` recorre todas las barberías sin sesión, sin petición y sin que nadie abra una pantalla (RF-57). La decisión 20 pedía el «rol de mantenimiento» porque `barbershops` no tiene política de fila; **al construirlo resultó que no hace falta un tercer rol de base de datos**, y el mecanismo es el que ya existe:

1. **Listar las barberías.** `DatabaseRegisteredBarbershops` lee `barbershops` (sin política de fila, ver «Excepciones») con el rol de la aplicación: solo `id` y `created_at`, que es el día del mes en que vence cada cuota. Es la única lectura entre barberías del módulo.
2. **Fijar la barbería de cada una.** `ProcessBarbershopScope` (puerto `BarbershopScope` del módulo) usa `BarbershopProcessScope`, el mismo de las tareas en cola: fija la barbería en `app.barbershop_id` y abre su transacción. `rent_installments` conserva su política forzada y la tarea solo alcanza las filas de la barbería que está procesando; la barbería sale de la lista, nunca de una petición.
3. **Una transacción por barbería.** Si una falla, las demás se procesan igual; el comando lo informa y termina con código de error.

Leer **tablas con política de fila** a través de todas las barberías (contar las cuotas vencidas de todas para el listado del operador, RF-56) no se resuelve con esto: se resolvió en el #302 con funciones `SECURITY DEFINER` de solo lectura (ver «Lecturas del operador de plataforma: las barberías y su alquiler (#302)»).

La programación diaria (00:05, hora de Costa Rica) está declarada en `RentInstallmentsServiceProvider`. En producción solo corre cuando exista el planificador (#117); mientras tanto se ejecuta a mano y es idempotente.

### Procesos sin sesión: el bloqueo diario por alquiler vencido (#296)

`php artisan rent:block-overdue-barbershops` (RF-58) usa **exactamente el mecanismo de la generación de cuotas**, sin tercer rol de base de datos: lista las barberías con el rol de la aplicación (`DatabaseRegisteredBarbershops`, de `barbershops`, que no tiene política de fila) y procesa cada una dentro de `BarbershopProcessScope`, en su propia transacción. Dentro de ella cuenta los meses pendientes con `CountPendingRentMonths` (que lee `rent_installments` bajo su política forzada, así que solo alcanza esa barbería) y, si hay al menos uno, escribe `barbershops.blocked_at` y la entrada del registro técnico juntos.

- **El estado vive en `barbershops`, sin política de fila.** Escribir `blocked_at` no necesita fijar nada más que la barbería que se procesa. `DatabaseBarbershopBlockState` toma primero la fila con `SELECT ... FOR UPDATE` y escribe con un `UPDATE` condicional (`WHERE blocked_at IS NULL` para bloquear, `IS NOT NULL` para desbloquear): bloquear una barbería ya bloqueada no cambia ninguna fila y, por eso, no deja una segunda entrada.
- **Bloqueo contra pago.** El bloqueo y el desbloqueo toman el mismo candado de la fila de la barbería **antes** de contar los meses pendientes, y el desbloqueo vuelve a contarlos con el candado tomado. Así, si el pago del alquiler (RF-59) y la tarea diaria coinciden, se turnan y cada uno cuenta después de que el otro terminó: nunca queda bloqueada una barbería sin deuda.
- **Programación.** 00:10 de Costa Rica, cinco minutos después de la generación de cuotas (00:05), en `RentInstallmentsServiceProvider`. En producción solo corre cuando exista el planificador (#117).
- **Registro técnico sin sesión.** `audit_log.actor_user_id` admite nulos desde este issue: la entrada del bloqueo y la del desbloqueo llevan al sistema como autor (ver `audit_log` en [data-model.md](data-model.md)).

### Procesos sin sesión: el aviso del pago del alquiler (#307)

El aviso de la pasarela de un pago de alquiler llega por las mismas direcciones de los avisos (`/pagos/avisos/onvo` y `/pagos/avisos/paypal`), sin sesión ni barbería, y se resuelve con **el mismo mecanismo de los avisos de pagos** (ver arriba), sin tercer rol y sin tocar ninguna política:

1. **Encontrar el pago.** `ProcessGatewayNotice` busca primero en `payments` con `locate_payment_of_notice`; si no hay, `ProcessRentGatewayNotice` busca en `rent_payments` con `locate_rent_payment_of_notice(proveedor, referencia)`, que sigue la misma receta (solo lectura, `SECURITY DEFINER`, `search_path = pg_catalog, public` fijo, fija cada barbería con `set_config(..., true)` y la restaura, responde solo `(barbershop_id, rent_payment_id)`, `EXECUTE` solo para el rol de la aplicación). La referencia de un cobro la da la pasarela y es única, así que el aviso de un cobro de alquiler y el de una reserva nunca se confunden: cada uno solo aparece en su tabla.
2. **Fijar la barbería.** El mismo `RequestBarbershopScope`: una transacción con la barbería encontrada, bajo las políticas de siempre.
3. **Candados.** Se bloquea la fila del pago de alquiler, se registra el evento en `webhook_events` (la llave `(gateway, event_id)` convierte la repetición en una operación sin efecto; su `payment_id` guarda aquí el identificador del pago de alquiler) y, si la pasarela confirma el pago, `SettleRentInstallments` toma el candado de la fila de `barbershops` (`SELECT ... FOR UPDATE`, **el mismo que toma la tarea diaria de bloqueo**), marca las cuotas pagadas y llama a `UnblockBarbershopWithoutPendingRent`, que vuelve a contar los meses pendientes con el candado tomado. Todo en una sola transacción: o quedan pagadas las cuotas y desbloqueada la barbería, o ninguna de las dos cosas. Si la tarea de bloqueo gana el candado, el aviso espera, ve la barbería bloqueada y la desbloquea; si el aviso gana, la tarea cuenta 0 meses pendientes y no bloquea. `RentPaymentVersusBlockRaceTest` lo prueba con procesos y conexiones paralelas reales.

`tests/Feature/Payments/Rent/RentPaymentsSchemaTest.php` prueba las tablas y la función.

### Lecturas del operador de plataforma: las barberías y su alquiler (#302)

El operador no tiene barbería en contexto, pero RF-56 le pide ver todas las barberías, su dueño y sus meses pendientes. `barbershops`, `users` y `memberships` no tienen política de fila; `rent_installments` sí, forzada incluso para su dueño, y el rol de la aplicación no tiene `BYPASSRLS`. **No se cambió ninguna política ni se creó un rol**: se agregaron dos funciones de solo lectura (decisión en [ADR 0018](adr/0018-operator-reads-barbershops-through-read-only-functions.md)), con la migración `create_platform_read_functions`:

| Función | Devuelve | Cómo lee |
| --- | --- | --- |
| `list_barbershops_for_platform(barbershop uuid, status varchar, search varchar)` | `id`, `name`, `city`, `public_link`, `blocked`, `owner_name`, `owner_email`, `owner_phone`, por nombre | Una sentencia `sql` estable sobre `barbershops`, `memberships` y `users` (sin política de fila). Con `barbershop` nulo, todas. `status` es `active`, `blocked` o nulo; `search` busca en el nombre sin tildes ni mayúsculas. Del dueño elige el activo más antiguo (UP-05). **No lee el teléfono de la barbería** |
| `list_rent_installments_for_platform(barbershop uuid, unpaid_only boolean)` | `id`, `barbershop_id`, `amount`, `due_on`, `status` | `plpgsql`: recorre las barberías (todas o una), fija cada una con `set_config(..., true)` y lee sus cuotas, como `locate_invitation_of_link`; al terminar restaura el valor que tenía la conexión |

Las dos son `SECURITY DEFINER`, con `SET search_path = pg_catalog, pg_temp` y las tablas con `public.` explícito; `REVOKE ALL ... FROM PUBLIC` y `GRANT EXECUTE` solo al rol de la aplicación. La aplicación las llama una vez por lectura (`DatabasePlatformBarbershopReader` y, en `RentInstallments`, `DatabasePlatformRentReader`): el listado cuesta dos llamadas y el detalle dos, sin importar cuántas barberías haya. El contexto no se filtra: solo la de cuotas toca `app.barbershop_id`, con `set_config(..., true)` (local a la transacción), y restaura el valor previo al terminar; si falla, el cambio local se deshace con la transacción (probado con y sin contexto previo y con un fallo a medias; ver el ADR 0018). Advertencia: son lecturas entre barberías; cualquier cambio que devuelva más columnas, acepte otros filtros o amplíe quién las ejecuta abre datos de otras barberías y exige revisión. `PlatformBarbershopsTest` fija las columnas exactas, el `search_path`, la volatilidad y los permisos, y prueba que la política de `rent_installments` sigue igual para el dueño de una barbería y que la conexión conserva su barbería.

## Pendientes

1. **Tareas programadas que recorren todas las barberías.** Un barrido que atrape una tarea perdida de la cola (una expiración, una oferta o un recordatorio) recorre todas las barberías: no tiene persona ni barbería en la ruta ni una tarea que la traiga en su carga. Para él sigue pendiente decidir si hace falta un tercer rol de base de datos, de mantenimiento. **Los recordatorios (#95) no lo necesitan**: cada uno es una tarea con retraso que lleva su barbería, como las de arriba, y por eso el sistema no tiene hoy ese barrido y **una tarea perdida de la cola (la tabla `jobs` borrada, por ejemplo) hace que su recordatorio no salga**. Es un límite conocido y aceptado; ver «Avisos por correo y recordatorios» en [architecture.md](architecture.md). **Las cuotas del alquiler (#295) tampoco lo necesitan**: recorren las barberías porque `barbershops` no tiene política de fila (ver «Procesos sin sesión: la generación diaria de las cuotas del alquiler (#295)»).