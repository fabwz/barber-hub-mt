# ADR 0018: El operador lee las barberías y su alquiler con funciones de solo lectura de la base de datos

Estado: aceptada.
Fecha: 2 de diciembre de 2026.

## Contexto

RF-56 y PL-03 piden que el operador de plataforma vea todas las barberías con su estado, su dueño y sus meses pendientes de alquiler, y nada más de su operación. El operador no tiene membresía ni barbería en contexto (ADR 0014). `barbershops`, `users` y `memberships` no tienen política de fila, pero `rent_installments` sí, forzada incluso para su dueño, y el rol de la aplicación no es dueño, superusuario ni tiene `BYPASSRLS` (ADR 0005 y 0006). El `database.md` dejó este caso pendiente entre tres caminos: recorrer las barberías con su alcance, una función `SECURITY DEFINER` de solo lectura o un rol de mantenimiento.

## Decisión

**Dos funciones de solo lectura `SECURITY DEFINER`, las únicas que leen entre barberías para el operador.** Las mismas garantías de `locate_invitation_of_link`, con un `search_path` más estricto:

- `list_barbershops_for_platform(barbershop, status, search)`: una fila por barbería con nombre, ciudad, enlace, si está bloqueada (`blocked_at`) y nombre, correo y teléfono de su dueño. Aplica el filtro de estado y la búsqueda por nombre (sin tildes ni mayúsculas, como el directorio) dentro de la misma consulta. **No lee el teléfono de la barbería**, ni servicios, reservas, pagos, bonos, clientes ni colaboradores: lo que no lee no puede devolverlo, y una prueba fija las columnas exactas de la función.
- `list_rent_installments_for_platform(barbershop, unpaid_only)`: las cuotas (identificador, barbería, monto, vencimiento y estado) de todas las barberías o de una. Como `rent_installments` fuerza su política, la función fija la barbería de cada una con `set_config(..., true)` y restaura el valor anterior, igual que las funciones de invitaciones y de avisos. **No se cambia la política de ninguna tabla.**

Ambas fijan `SET search_path = pg_catalog, pg_temp` y nombran sus tablas con `public.`, se revocan de `PUBLIC` y solo las ejecuta el rol de la aplicación. La aplicación hace **una llamada por lectura**: dos para el listado (barberías y cuotas sin pagar) y dos para el detalle, sin importar cuántas barberías haya. El recorrido por barbería ocurre dentro de la función (una lectura de cuotas por barbería, por índice) porque, sin cambiar la política, no hay otra forma de que el rol dueño de la tabla la lea.

**El contexto no se filtra.** `list_rent_installments_for_platform` es la única función nueva que toca `app.barbershop_id` (`list_barbershops_for_platform` es una sentencia `sql` que no lo toca). Lo fija solo con `set_config('app.barbershop_id', ..., true)`, es decir, **local a la transacción**, y al terminar guarda de nuevo el valor que tenía al entrar (`v_previous`). Si falla a medias, no hace falta que restaure nada: un cambio local de configuración se deshace con la (sub)transacción que se aborta, así que la conexión no queda con una barbería fijada. `PlatformBarbershopsTest` lo demuestra con la conexión del dueño dentro de una transacción que se revierte: sin contexto previo, con el contexto vacío y con el de otra barbería, el valor de `current_setting('app.barbershop_id', true)` es el mismo antes y después; con una columna renombrada que hace fallar la lectura de cuotas después de fijar la barbería, el valor previo vuelve tras deshacer el punto de guardado; y una conexión sin barbería sigue sin ver filas de `rent_installments` ni de `reservations` después de llamarla. Un detalle de PostgreSQL: en una conexión donde la configuración nunca se había fijado, `current_setting(..., true)` devuelve `null` antes y puede devolver un texto vacío después, porque el nombre queda definido; la política lee ambos como «sin barbería» (`NULLIF(..., '')`), y la prueba lo acepta explícitamente.

**Los meses pendientes salen de la misma regla.** `CountPendingRentMonths` lee bajo la política de **una** barbería; llamarlo por cada barbería sería el bucle que se quiere evitar. Se agregan dos casos de uso hermanos en `RentInstallments` (`CountPendingRentMonthsOfAllBarbershops` y `GetRentOfBarbershop`), que aplican el mismo servicio de dominio `PendingRentMonths` a las cuotas que devuelve la función. «Vencida» sigue siendo el vencimiento anterior a hoy en hora de Costa Rica: la cuota que vence hoy no cuenta. La regla no se repite en SQL. Esto matiza el ADR 0015, que preveía reutilizar `CountPendingRentMonths` con la barbería ya fijada.

**Rutas.** `GET /api/v1/plataforma/barberias` y `GET /api/v1/plataforma/barberias/{inquilino}`, con `auth:sanctum` y `platform.operator`. El detalle usa `{inquilino}` (la barbería como inquilino de la plataforma) y no `{barberia}`: `{barberia}` significa «la barbería en la que actúa la sesión» y activa el middleware de barbería; el operador no actúa dentro de una. Sin paginación: son pocas barberías.

**Más de un dueño (UP-05).** Se muestra uno solo: el dueño **activo** que se unió primero (`memberships.created_at`, luego `id`); si ninguno está activo, el más antiguo; si no hay ninguno, `dueno: null`. Hoy ninguna ruta crea un segundo dueño, así que es una regla de respaldo y no cambia lo que el operador ve.

## Alternativas descartadas

- **Un tercer rol de base de datos de mantenimiento (decisión 20).** Un rol más con `BYPASSRLS` amplía el daño de una cuenta comprometida a todas las tablas; la función solo alcanza lo que PL-03 permite.
- **Recorrer las barberías desde PHP con `BarbershopProcessScope`.** Son una transacción y consultas por barbería en cada petición del listado.
- **Cambiar la política de `rent_installments` para admitir al operador.** Abre una tabla operativa a una condición de la cuenta y toca el aislamiento que protege a todas las barberías.
- **Una vista o una tabla de resumen mantenida por disparadores.** Duplica un dato que se cuenta, contra PL-05.

## Consecuencias

- Cualquier campo nuevo para el operador exige cambiar la función y su prueba de columnas: no se agrega por descuido. La advertencia de `database.md` sobre las funciones de lectura entre barberías vale para estas dos.
- El costo del recorrido interno crece con el número de barberías; para este alcance es aceptable y, si creciera, el paso siguiente sería una tabla de resumen mantenida por la aplicación.
- La pantalla del operador (lámina 47, «Barberías», y 48, «Detalle») es del issue web del operador.
