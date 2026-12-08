# BarberHub

Plataforma web multi-inquilino de reservas y cobro para barberías. Proyecto integrador del curso ISW-621 Programación en Ambiente Web II (UTN, Sede San Carlos).

## Requisitos, instalación y ejecución

| Herramienta | Versión | Para qué |
| --- | --- | --- |
| PHP | 8.4, con las extensiones `intl` y `pdo_pgsql` | API |
| Composer | 2 | Dependencias de la API |
| PostgreSQL | 18 | Base de datos |
| Node.js | 26 (`barberhub-web/.nvmrc`) | Cliente web |
| npm | El que incluye Node.js | Dependencias del cliente |

Cada proyecto tiene su propio README con el detalle:

- **API:** [`barberhub-api/README.md`](barberhub-api/README.md): roles y bases (`database/roles.sql`), migraciones, ejecución, pruebas y todas las variables de entorno.
- **Cliente web:** [`barberhub-web/README.md`](barberhub-web/README.md): instalación, scripts y su variable de entorno.

Resumen para levantar el proyecto (los valores de `.env` se completan según cada README; nunca se versionan):

```sh
# API (en una terminal)
cd barberhub-api
composer install
cp .env.example .env
php artisan key:generate
# Una vez: psql -U postgres -v "owner_password=..." -v "app_password=..." -f database/roles.sql
php artisan migrate --database=pgsql_admin
php artisan db:seed
php artisan serve

# Cliente web (en otra terminal)
cd barberhub-web
npm ci
cp .env.example .env
npm run dev
```

Pruebas y comprobaciones: `composer lint`, `composer analyse` y `php artisan test` en `barberhub-api`; `npm run lint`, `npm run format:check`, `npm run type-check`, `npm run test` y `npm run build` en `barberhub-web`. `composer test` puede agotar los 300 s que Composer concede a un script; `php artisan test` corre la misma suite completa sin ese límite.

## Documentación: `context/`, `docs/` y `.claude/`

- **`context/`:** qué debe hacer el sistema (requisitos y reglas de negocio). Es la fuente de verdad funcional: los issues la citan por identificador (por ejemplo RF-10 o MT-03) y solo cambia por decisión del dueño del proyecto.
- **`docs/`:** cómo está construido el sistema (arquitectura, base de datos, modelo de datos, lenguaje ubicuo y decisiones). Evoluciona con el código y se completa en M02 (#21 a #26). Incluye el informe de la Investigación 1, `docs/investigacion-1.md`.
- **`.claude/`:** instrucciones y configuración del asistente de código.

**Mantenimiento:** si algo cambia, se corrige primero el archivo y después lo que dependa de él. Los identificadores no se reutilizan.

## Módulos del sistema

Dónde está cada parte del código y qué decisiones se tomaron. El detalle de los contextos está en [`docs/context-map.md`](docs/context-map.md); el de las capas, los puertos y los eventos, en [`docs/architecture.md`](docs/architecture.md); las decisiones, en [`docs/adr/`](docs/adr/).

### API: contextos, módulos y capas hexagonales

La API (`barberhub-api/src`) se organiza en ocho contextos (RD-05), y cada módulo tiene tres capas, con las dependencias siempre hacia adentro ([ADR 0001](docs/adr/0001-hexagonal-architecture-with-ddd.md) y [ADR 0002](docs/adr/0002-modules-grouped-by-bounded-context.md)):

```
src/<Contexto>/<Módulo>/
├── Domain/          reglas del negocio en PHP puro (entidades, objetos de valor y los puertos que el dominio necesita)
├── Application/     un caso de uso por clase, con un único método execute; DTO y los puertos propios del caso de uso (`Application/Contracts`)
└── Infrastructure/  controladores, Form Requests y recursos de la API, modelos Eloquent y repositorios, adaptadores
```

Eloquent vive solo en `Infrastructure/Persistence` ([ADR 0003](docs/adr/0003-eloquent-only-in-infrastructure.md)); cada módulo tiene su service provider y su `routes.php`. Los contextos se hablan por puertos o por eventos de dominio, nunca importando el dominio del otro. Los módulos `Payments/Income`, `Notifications/LiveUpdates` y `Vouchers/Shared` no tienen alguna de las tres capas porque no la necesitan. La suite `Architecture` verifica estas reglas.

| Contexto | Módulo (`src/…`) | Qué hace | Decisiones | Requisitos |
| --- | --- | --- | --- | --- |
| Identity | `Identity/Users` | Cuentas, inicio de sesión, cambio y recuperación de contraseña, datos y preferencias de avisos, y la cuenta del operador de plataforma. | [0014](docs/adr/0014-platform-operator-as-account-flag.md) | RF-40, RF-41, RF-45, RF-47, RF-55 |
| Identity | `Identity/Memberships` | El rol de cada persona en cada barbería (cliente, colaborador o dueño). | [0010](docs/adr/0010-customer-membership-created-on-first-use.md), [0005](docs/adr/0005-tenancy-through-a-port-and-row-level-security.md) | — |
| Catalog | `Catalog/Barbershops` | Alta, datos y perfil público de la barbería, enlace público, directorio, imágenes, cobro y la lectura del operador; decide qué permite una barbería bloqueada. | [0011](docs/adr/0011-opt-in-barbershop-directory.md), [0017](docs/adr/0017-barbershop-registered-by-the-platform-operator.md), [0018](docs/adr/0018-operator-reads-barbershops-through-read-only-functions.md), [0019](docs/adr/0019-blocked-barbershop-access-declared-per-route.md) | RF-01, RF-02, RF-46, RF-54, RF-56 |
| Catalog | `Catalog/Services` | Catálogo de servicios con duración y precio. | — | RF-03, RF-46 |
| Catalog | `Catalog/OpeningHours` | Horario semanal de la barbería. | — | — |
| Catalog | `Catalog/Closures` | Cierres de la barbería por fecha. | — | — |
| Catalog | `Catalog/Collaborators` | Colaboradores, sus servicios habilitados, turnos y pausas. | — | RF-05 |
| Catalog | `Catalog/Invitations` | Invitación de colaboradores por correo y aceptación de la invitación. | — | RF-06 |
| Catalog | `Catalog/Absences` | Ausencias y bloqueos de agenda de un colaborador. | — | RF-07 |
| Catalog | `Catalog/RentInstallments` | Cuotas mensuales del alquiler de la plataforma y el bloqueo automático por cuota vencida. | [0015](docs/adr/0015-monthly-rent-installments.md), [0016](docs/adr/0016-rent-block-state-and-system-author.md) | RF-57, RF-58, RF-59 |
| Availability | `Availability/Slots` | Calcula los espacios libres a partir de horarios, pausas, cierres, bloqueos y reservas. | — | RF-10 |
| Reservations | `Reservations/Reservations` | Crear, reprogramar, cancelar y cerrar reservas, con su historial y su vencimiento; incluye la propuesta de reserva con IA. | — | RF-12, RF-15, RF-17, RF-18, RF-37 |
| Reservations | `Reservations/AssistedClients` | Clientes asistidos del dueño: personas sin cuenta a cuyo nombre se reserva. | — | RF-12 |
| Payments | `Payments/Payments` | Cobro de reservas y bonos con ONVO Pay y PayPal detrás de un puerto, avisos de las pasarelas, reembolsos y pago del alquiler. | [0020](docs/adr/0020-rent-payment-and-platform-gateway.md) | RF-20, RF-22, RF-27, RF-59 |
| Payments | `Payments/Income` | Reporte de ingresos del dueño. | — | RF-25 |
| Vouchers | `Vouchers/VoucherDefinitions` | Definición, edición y retiro de bonos por el dueño. | — | RF-26 |
| Vouchers | `Vouchers/PurchasedVouchers` | Bonos comprados: activación al confirmarse el pago, saldo y vigencia. | — | RF-27, RF-29 |
| Vouchers | `Vouchers/Shared` | Objetos de valor que comparten la definición y el bono comprado. | — | — |
| Waitlist | `Waitlist/Entries` | Anotarse en la lista de espera, listar las filas propias y salir. | — | RF-30 |
| Waitlist | `Waitlist/Offers` | Ofrece el espacio liberado a la primera persona compatible; el cliente acepta o rechaza; la oferta vence. | — | RF-31, RF-32 |
| Notifications | `Notifications/Notices` | Avisos por correo (confirmación, oferta, cancelación, reprogramación, invitación y restablecimiento de contraseña) y recordatorios. | — | RF-33, RF-34 |
| Notifications | `Notifications/LiveUpdates` | Agenda y ofertas en vivo por WebSocket con Reverb. | [0012](docs/adr/0012-live-agenda-with-reverb.md) | RF-35, RF-36 |
| Compartido | `Shared` | Objetos de valor comunes, reloj, multi-inquilino, errores RFC 9457 y registro técnico. | Transversales: [0004](docs/adr/0004-uuid-v7-identifiers.md), [0005](docs/adr/0005-tenancy-through-a-port-and-row-level-security.md), [0006](docs/adr/0006-postgresql-with-two-databases-and-two-roles.md), [0007](docs/adr/0007-language-convention.md), [0008](docs/adr/0008-user-messages-from-translation-files.md) y [0009](docs/adr/0009-integrity-rules-in-postgresql.md) | — |
| Compartido | `Shared/Monitoring` | Panel de monitoreo propio en `/monitoreo`, con errores, tiempos, colas y la ruta de salud. | [0013](docs/adr/0013-own-monitoring-panel.md) | RNF-04, RNF-15 |

Los permisos de cada operación están en [`docs/permissions.md`](docs/permissions.md), y las tablas de cada módulo, en [`docs/data-model.md`](docs/data-model.md).

### Cliente web

El cliente (`barberhub-web/src`) separa `api` (cliente HTTP único y tipos generados), `stores` (Pinia), `composables` (lógica con estado), `components`, `views` y `router`. Las pantallas por rol salen de `src/router/index.ts`; la guía visual es [`barberhub-web/DESIGN.md`](barberhub-web/DESIGN.md).

| Rol | Rutas | Vistas principales |
| --- | --- | --- |
| Sin sesión | `/ingresar`, `/registro`, `/olvide-mi-contrasena`, `/restablecer-contrasena`, `/aceptar-invitacion`, `/terminos`, `/privacidad` | `LoginView`, `RegisterView`, `ForgotPasswordView`, `ResetPasswordView`, `AcceptInvitationView`, `TermsView`, `PrivacyView` |
| Cliente | `/barberias`, `/b/:enlace` y sus subrutas (`pago`, `reserva/:reserva/confirmada`, `bonos`, `mis-reservas`, `lista-de-espera`), `/pago/retorno` | `DirectoryView`, `ShopView`, `PaymentView`, `BookingConfirmedView`, `VouchersView`, `VoucherPurchaseView`, `MyBookingsView`, `BookingDetailView`, `WaitlistView`, `PaymentReturnView` |
| Cualquier persona con sesión | `/negocios`, `/cuenta/*`, `/cambiar-contrasena` | `ShopSelectView`, `AccountView` (datos, seguridad, avisos y apariencia), `PasswordChangeView` |
| Colaborador y dueño | `/barberias/:barberia/agenda`, `/bloqueada` | `StaffAgendaView`, `StaffBlockedView` |
| Dueño | `/barberias/:barberia/` `reserva-asistida`, `servicios`, `equipo`, `bonos`, `ingresos`, `configuracion`, `alquiler` | `AssistedBookingView`, `StaffServicesView`, `StaffTeamView`, `StaffVouchersView`, `StaffIncomeView`, `StaffSettingsView`, `StaffRentView` |
| Operador de plataforma | `/plataforma/barberias`, `/plataforma/barberias/nueva`, `/plataforma/barberias/:inquilino` | `PlatformShopsView`, `PlatformShopFormView`, `PlatformShopDetailView` |

## Flujo de trabajo

- **Ramas:** una por issue, con el formato `<número>-<título-en-minúsculas-con-guiones>`. Ejemplo: `15-inicializar-el-repositorio-con-barberhub-api-barberhub-web-y-el-flujo-de-trabajo`.
- **Commits:** convencionales y en inglés, `<type>(<scope>): <description>`, con el pie `Refs: #n`. Ejemplo: `docs(readme): document the workflow` con el pie `Refs: #15`.
- **Pull requests:** uno por issue, con el título del issue y `Closes #n` en la descripción. Se integra con merge commit.
- **`main`:** está protegida; no admite cambios directos y exige pull request.

## Datos de demostración

`php artisan db:seed` (en `barberhub-api`) carga tres barberías ficticias, cada una con su dueño, su catálogo de servicios, su horario semanal y su personal con turnos, pausas y servicios habilitados. Es idempotente: se puede ejecutar varias veces y deja las mismas filas, sin duplicar nada. Todos los nombres, correos (dominio `.test`) y teléfonos son inventados (CL-08, RNF-23, RL-04). Los precios son enteros en colones con el IVA de 13 % incluido.

| Barbería | Enlace público | Pasarela | Dueño | Correo |
| --- | --- | --- | --- | --- |
| Barbería Pura Navaja | `pura-navaja` | ONVO Pay | Mauricio Solano | `mauricio@puranavaja.test` |
| Fade Lab | `fade-lab` | PayPal | Sofía Araya | `sofia@fadelab.test` |
| Barbería Don Chepe | `don-chepe` | Ninguna | José Alvarado | `chepe@donchepe.test` |

Todas las cuentas (dueños y colaboradores) usan la contraseña `Demo#Barber2026`, que cumple la política SE-07. Las cuentas de los colaboradores no piden cambiar la contraseña (`must_change_password` en falso), para usarlas sin trámites. La cuenta de Sofía Araya (`sofia@fadelab.test`) tiene dos roles, para ver el selector de barbería (UP-07, UP-08): **dueña** de Fade Lab y **colaboradora** de Barbería Pura Navaja, y `GET /api/v1/mis-barberias` devuelve las dos. Por ejemplo, `GET /api/v1/enlaces/pura-navaja` abre la primera barbería sin necesidad de ingresar.

### Barbería Pura Navaja

Horario: lunes a viernes de 9:00 a 19:00 y sábado de 8:00 a 17:00; domingo cerrado.

| Servicio | Duración | Precio (IVA incluido) |
| --- | --- | --- |
| Corte clásico | 30 min | ₡7 000 |
| Degradado | 45 min | ₡9 000 |
| Corte infantil | 30 min | ₡5 500 |
| Barba | 30 min | ₡5 000 |
| Corte + barba | 60 min | ₡12 500 |
| Perfilado de cejas | 15 min | ₡2 500 |
| Tratamiento capilar | 45 min | ₡10 000 |

| Colaborador | Correo | Turnos | Pausas | Sin el servicio |
| --- | --- | --- | --- | --- |
| Mauricio Solano (dueño, con perfil de colaborador) | `mauricio@puranavaja.test` | lunes a viernes 9:00-19:00; sábado 8:00-14:00 | martes 12:00-13:00 | Perfilado de cejas, Tratamiento capilar |
| Daniela Vargas | `daniela@puranavaja.test` | martes a viernes 10:00-19:00; sábado 8:00-17:00 | martes a viernes 13:00-14:00; sábado 12:00-12:30 | ninguno |
| Kevin Mora | `kevin@puranavaja.test` | lunes a viernes 9:00-17:00; sábado 9:00-15:00 | lunes a viernes 12:30-13:15; sábado 11:00-11:30 | Corte infantil |
| Esteban Quirós | `esteban@puranavaja.test` | lunes, miércoles y viernes 11:00-19:00; sábado 8:00-17:00 | lunes, miércoles y viernes 15:00-15:30; sábado 12:00-13:00 | Degradado, Corte + barba |
| Sofía Araya (dueña de Fade Lab) | `sofia@fadelab.test` | lunes, miércoles y viernes 9:00-15:00; sábado 8:00-12:00 | lunes, miércoles y viernes 12:00-12:30 | Corte infantil, Tratamiento capilar |

### Fade Lab

Horario: martes a sábado de 10:00 a 20:00 y domingo de 9:00 a 14:00; lunes cerrado.

| Servicio | Duración | Precio (IVA incluido) |
| --- | --- | --- |
| Degradado | 45 min | ₡11 000 |
| Corte de tijera | 40 min | ₡9 500 |
| Diseño de líneas | 20 min | ₡3 000 |
| Barba con toalla caliente | 30 min | ₡7 000 |
| Coloración | 90 min | ₡25 000 |
| Corte + degradado de barba | 60 min | ₡15 000 |

| Colaborador | Correo | Turnos | Pausas |
| --- | --- | --- | --- |
| Valeria Campos | `valeria@fadelab.test` | martes a sábado 10:00-20:00; domingo 9:00-14:00 | martes a sábado 14:00-15:00 |
| Andrés Rojas | `andres@fadelab.test` | miércoles a sábado 12:00-20:00; domingo 9:00-13:00 | miércoles a sábado 16:00-16:30 |

### Barbería Don Chepe

Horario: lunes a viernes de 7:00 a 17:00 y sábado de 7:00 a 12:00; domingo cerrado.

| Servicio | Duración | Precio (IVA incluido) |
| --- | --- | --- |
| Corte tradicional | 30 min | ₡4 500 |
| Corte para niño | 30 min | ₡3 500 |
| Afeitado clásico | 30 min | ₡4 000 |
| Corte + afeitado | 60 min | ₡7 500 |
| Cejas y orejas | 10 min | ₡1 500 |

| Colaborador | Correo | Turnos | Pausas |
| --- | --- | --- | --- |
| Ronny Vargas | `ronny@donchepe.test` | lunes a viernes 7:00-17:00; sábado 7:00-12:00 | lunes a viernes 11:30-12:30 |
| Luis Chaves | `luis@donchepe.test` | lunes a viernes 8:00-16:00 | lunes a viernes 12:00-12:45 |

> **Advertencia:** los datos de demostración son solo para desarrollo local. El sembrador se niega a ejecutarse en producción, porque sus cuentas comparten una contraseña conocida. Nunca se siembra en producción.

## Cobro con dos pasarelas

El sistema cobra una reserva, por el monto total o como depósito, con **ONVO Pay** y con **PayPal**, siempre en sus ambientes de pruebas: no se procesa dinero real. El resto del sistema no sabe cuál pasarela se usa. Los controladores trabajan con medios de pago genéricos (`tarjeta` y `sinpe_movil`) y cada proveedor vive detrás del puerto `PaymentGateway`, en su propio adaptador. La comparación de proveedores y la recomendación están en [`docs/investigacion-1.md`](docs/investigacion-1.md).

### Requisitos para probarlo

- Una cuenta de **ONVO Pay**, con sus llaves de prueba (`onvo_test_secret_key_…` y `onvo_test_publishable_key_…`), que se copian desde su panel.
- Una cuenta de **PayPal Developer**, con una aplicación *sandbox* (que entrega un *Client ID* y un *Secret*) y la cuenta compradora de pruebas de tipo *Personal*.
- PHP con certificados raíz. En Windows hay que descargar `https://curl.se/ca/cacert.pem` y apuntar a ese archivo con `curl.cainfo` y `openssl.cafile` en el `php.ini`; sin eso toda llamada HTTPS a un proveedor falla y la API responde 503.

### Variables de entorno

Se copia `.env.example` a `.env` y se completan los valores. El `.env` real no se versiona. Una llave `onvo_live_…` o la URL de producción de PayPal se rechazan al construir el adaptador.

| Variable | Para qué sirve | ¿Secreta? |
| --- | --- | --- |
| `PAYMENTS_DEFAULT_GATEWAY` | Pasarela por defecto (`onvo` o `paypal`) para barberías que no eligieron una. | No |
| `RENT_PAYMENT_GATEWAY` | Pasarela con que la plataforma cobra el alquiler (`onvo` o `paypal`); usa las credenciales de prueba `ONVO_*` y `PAYPAL_*`. | No |
| `ONVO_SECRET_KEY` | Llave secreta de pruebas de ONVO. | **Sí** |
| `ONVO_BASE_URL` | URL base de la API. Por defecto `https://api.onvopay.com/v1`. | No |
| `ONVO_RETURN_URL` | Dirección de retorno tras una autenticación 3DS. | No |
| `ONVO_SINPE_DESTINATION` | Número SINPE Móvil de ONVO al que se transfiere. Por defecto `+506 70196686`. | No |
| `PAYPAL_CLIENT_ID` y `PAYPAL_CLIENT_SECRET` | Credenciales de la aplicación *sandbox*. | **Sí** |
| `PAYPAL_BASE_URL` | URL base de la API. Por defecto `https://api-m.sandbox.paypal.com`. | No |
| `PAYPAL_RETURN_URL` y `PAYPAL_CANCEL_URL` | Adónde vuelve la persona tras aprobar o cancelar. Con el cliente web apuntan a su ruta `/pago/retorno` (por ejemplo, `http://localhost:5173/pago/retorno` y `http://localhost:5173/pago/retorno?cancelado=1`). Sin cliente, por ejemplo con Postman, sirve `http://127.0.0.1:8000/api/v1/pagos/retorno`, que solo responde un mensaje. | No |
| `PAYPAL_CRC_PER_USD` | Tipo de cambio (colones por dólar) con el que PayPal cobra en USD. Por defecto 500. | No |
| `ONVO_WEBHOOK_SECRET` | Secreto de firma (`whsec_…`) del *webhook* registrado en ONVO. Sin él, el aviso de ONVO se rechaza con 503. | **Sí** |
| `PAYPAL_WEBHOOK_ID` | Identificador del *webhook* registrado en PayPal. Sin él, el aviso de PayPal se rechaza con 503. | No |

La tabla completa de variables de la API (con ejemplos) está en el [README de la API](barberhub-api/README.md#variables-de-entorno).

La llave pública de ONVO (`onvo_test_publishable_key_…`) no es una variable de la API: el servidor nunca la lee. La usa quien crea el método de pago de la tarjeta (el navegador, o Postman). En el cliente web se define en `barberhub-web/.env` con `VITE_ONVO_PUBLISHABLE_KEY` (y `VITE_ONVO_API_URL`, por defecto `https://api.onvopay.com/v1`); el cliente solo acepta llaves que empiezan por `onvo_test_` y, con otra, no llama a ONVO y muestra un error de configuración.

### Avisos de las pasarelas (webhooks)

Cada pasarela avisa del resultado de un pago a una dirección pública de la API. El aviso solo es un disparador: el sistema verifica su origen, lo aplica una sola vez, consulta el estado real del pago a la pasarela y, si quedó aprobado, confirma la reserva; si falló, la reserva sigue temporal. La redirección del navegador no confirma nada.

| Pasarela | Dirección que se registra | Dónde se registra | Qué se copia al `.env` |
| --- | --- | --- | --- |
| ONVO Pay | `POST {URL pública}/api/v1/pagos/avisos/onvo` | Panel de ONVO, *Developers*, *Webhooks*. Eventos: `payment_intent.succeeded`, `payment_intent.failed` y `payment_intent.canceled`. | El secreto de firma del *webhook* en `ONVO_WEBHOOK_SECRET`. |
| PayPal | `POST {URL pública}/api/v1/pagos/avisos/paypal` | Panel de PayPal Developer, la aplicación *sandbox*, *Webhooks*. Eventos: `CHECKOUT.ORDER.APPROVED`, `PAYMENT.CAPTURE.COMPLETED`, `PAYMENT.CAPTURE.DECLINED` y `PAYMENT.CAPTURE.DENIED`. | El identificador del *webhook* en `PAYPAL_WEBHOOK_ID`. |

- **Requieren una dirección pública.** Las pasarelas no llegan a `localhost`: para probar en una máquina local hay que exponer la API con un túnel (por ejemplo, ngrok o Cloudflare Tunnel) y registrar esa dirección. ONVO exige HTTPS en el puerto 443 y un nombre de dominio.
- Sin la variable de su pasarela, el endpoint responde 503 y no acepta nada. Una firma ausente o inválida responde 401 y no cambia ningún estado.
- ONVO firma cada entrega con `X-Onvo-Signature` y la API la verifica con el cuerpo tal como llegó y una ventana de cinco minutos; PayPal verifica la firma con su propio servicio (`verify-webhook-signature`), con las mismas credenciales que ya usa el adaptador.
- Un aviso repetido, de un pago desconocido o de un evento que el sistema no usa responde 200. Si la pasarela no responde cuando la API le consulta el pago, la API responde 503 y la pasarela lo reintenta.

### Cambiar de pasarela

Cada barbería tiene su pasarela. El dueño la cambia con una petición, sin tocar código:

```http
PATCH /api/v1/barberias/{barberia}/administracion/cobro
{ "pasarela": "paypal" }
```

El valor es `onvo` o `paypal`. La política de cobro vive en el mismo recurso: `modalidad` (`sin_pago`, `deposito` o `total`), `porcentaje_deposito` y `plazo_cancelacion_horas`. Con los datos de demostración, Pura Navaja cobra un depósito del 30 % con ONVO y Fade Lab cobra el total con PayPal. Cambiar la pasarela no afecta a un cobro que ya se inició.

### Flujo de cobro

```mermaid
sequenceDiagram
    participant C as Cliente
    participant A as API de BarberHub
    participant G as Puerto PaymentGateway
    participant P as Proveedor ONVO o PayPal
    C->>A: POST /reservas (queda temporal y vence a los 10 min)
    C->>A: POST /reservas/{reserva}/pagos con el metodo
    Note over A: COMUN. El servidor calcula el monto (total o deposito) con el precio de la reserva
    A->>G: charge()
    Note over G,P: CAMBIA. Formato del monto, moneda y llamadas de cada proveedor
    G->>P: ONVO crea y confirma el cobro, PayPal crea la orden
    P-->>G: resultado o accion siguiente
    A-->>C: 201 con el pago (con PayPal, el enlace de aprobacion)
    Note over C,P: Solo con PayPal. La persona aprueba en el sitio de PayPal
    C->>A: GET /pagos/{pago}
    A->>G: status()
    G->>P: consulta el estado real (PayPal ademas captura si esta aprobada)
    Note over A: COMUN. En una sola transaccion, pago aprobado y reserva confirmada
    A-->>C: 200 con el estado del pago
```

Lo que es común a las dos pasarelas:

- **Monto:** lo calcula siempre el servidor con el precio de la reserva. Un campo `monto` enviado por el cliente se ignora.
- **Estado:** nunca se confía en el navegador, siempre se consulta al proveedor, tanto cuando el cliente pide el estado del pago (`GET /pagos/{pago}`) como cuando la pasarela avisa por webhook (ver «Avisos de las pasarelas»); el aviso solo dispara esa consulta.
- **Idempotencia:** hay un solo pago activo por reserva, así que pulsar «pagar» dos veces devuelve el mismo pago.
- **Medios de pago:** cada pasarela declara los que admite. Pedir `sinpe_movil` con PayPal responde 422 sin romper nada.
- **Tres desenlaces:** aprobado, rechazado y error de comunicación. En el último, el pago queda `failed` o `pending` y la reserva no se pierde.

Lo que cambia por proveedor:

- **Monto y moneda:** ONVO recibe la unidad mínima de la moneda (₡5.000 se envía como `500000`). PayPal recibe un texto decimal en dólares (`"10.00"`). La conversión vive dentro de cada adaptador.
- **Reembolso:** está implementado en ONVO (`POST /api/v1/barberias/{barberia}/pagos/{pago}/reembolsos`, solo el dueño). En PayPal no se implementó: el mismo endpoint responde 409 `conflicto` y no llama a PayPal. Se haría con `POST /v2/payments/captures/{captura}/refund`, y se omitió porque el enunciado solo pide documentarlo.

### Ejecutar el flujo

Con la API en marcha (`php artisan serve`, dentro de `barberhub-api`), los datos de demostración sembrados y la barbería configurada con la pasarela que se quiere probar. Cada reserva con cobro vence a los 10 minutos, así que conviene crearla justo antes de pagar. 

**ONVO, tarjeta.** El número de la tarjeta nunca pasa por nuestro servidor:

1. Se reserva un espacio, que queda temporal.
2. Se crea el método de pago directamente en ONVO con la llave pública: `POST https://api.onvopay.com/v1/payment-methods`, con `Authorization: Bearer <llave pública de ONVO>` y el cuerpo `{"type":"card","card":{"number":"4242424242424242","expMonth":12,"expYear":2030,"cvv":"123","holderName":"Cliente Prueba"},"billing":{"name":"Cliente Prueba","email":"cliente@example.com","address":{"country":"CR"}}}`. La respuesta trae un `id`.
3. Se paga con `POST /api/v1/barberias/{barberia}/reservas/{reserva}/pagos` y el cuerpo `{"metodo":"tarjeta","token":"<id del paso 2>"}`.
4. Se consulta el resultado con `GET /api/v1/barberias/{barberia}/pagos/{pago}`: la reserva queda confirmada.

**ONVO, SINPE Móvil.** Se paga con el cuerpo `{"metodo":"sinpe_movil","telefono":"+50688888888","identificacion":"01-1393-1919","tipo_identificacion":"0"}`. El pago queda pendiente, con las instrucciones de la transferencia. A los 15 segundos, el número de prueba «transfiere» y la consulta del estado devuelve el pago aprobado.

**PayPal, tarjeta.** Se paga con el cuerpo `{"metodo":"tarjeta"}` y la respuesta trae el enlace de aprobación. Se abre en el navegador, se inicia sesión con la cuenta compradora de pruebas y se aprueba. Al consultar el estado, el servidor captura el cobro y la reserva queda confirmada.

Datos de prueba de ONVO, tomados de [su documentación](https://docs.onvopay.com/en/payments/testing):

| Caso | Dato |
| --- | --- |
| Tarjeta aprobada | `4242 4242 4242 4242` |
| Tarjeta rechazada | `4000 0000 0000 0002` |
| Error del procesador | `4000 0000 0000 0119` |
| SINPE Móvil aprobado | `+50688888888`, con identificación `01-1393-1919` (tipo `0`). Pasa a aprobado a los 15 segundos |
| SINPE Móvil sin transferencia | `+50688889521`. Queda pendiente indefinidamente |

### Cobro desde el cliente web

El cliente web (`barberhub-web`, issue #83) sigue este mismo flujo en `/b/:enlace/pago/:reserva`:

- **Resumen:** muestra `monto_a_pagar` y `saldo_en_local` tal como los entrega la API (nunca los calcula) y la cuenta regresiva hasta `vence_en`. Los métodos salen de `pasarela` y `metodos_de_pago` de la reserva: con ONVO, tarjeta y SINPE Móvil; con PayPal, una sola ficha, «PayPal».
- **Tarjeta con ONVO:** el navegador crea el método de pago en ONVO con la llave pública y a la API solo envía `{"metodo":"tarjeta","token":"<id>"}`. El número, el vencimiento y el CVV no se guardan ni se registran, y se borran en cuanto ONVO devuelve el identificador.
- **SINPE Móvil:** se piden teléfono (`1234-5678`, se envía como `+506…`), tipo de identificación e identificación. Con la respuesta del pago se muestran el número de destino y el monto exacto, cada uno con su botón «Copiar». Mientras el pago está pendiente, el cliente consulta `GET /pagos/{pago}` cada 3 segundos hasta un estado final o hasta que venza la reserva, y la persona puede pulsar «Verificar ahora».
- **PayPal:** con la respuesta del pago (`accion_siguiente` de tipo `redireccion`) guarda `{enlace, reserva, pago, metodo}` en `sessionStorage` (clave `barberhub.payment`) y redirige a PayPal. Al volver a `/pago/retorno`, el cliente lee eso, consulta el estado una vez (que captura la orden aprobada) y sigue consultando si aún está pendiente. `?cancelado=1` muestra que el pago se canceló y permite elegir otro método.
- **Doble clic:** el botón se bloquea mientras hay una solicitud en curso y, si la reserva ya tiene un pago `pendiente` o `aprobado`, la API devuelve ese pago con 200 en lugar de cobrar otra vez.
- **Rechazo:** con una tarjeta rechazada el formulario vuelve con el mensaje «Su tarjeta ha sido rechazada. Por favor, pruebe con otra tarjeta o pague con SINPE Móvil.»; con SINPE o PayPal se muestra el motivo y «Elegir otro método».
- **Editar la reserva:** «Editar reserva» y «Cambiar servicio u hora» cancelan la reserva temporal (`POST /reservas/{reserva}/cancelacion`, RF-16) para liberar el espacio. No se ofrecen si ya hay un pago en proceso.
- **Reserva confirmada:** con el pago aprobado, el cliente llega a `/b/:enlace/reserva/:reserva/confirmada` (`BookingConfirmedView`). Los pagos rechazados y las reservas vencidas se muestran en la misma pantalla de pago.

### Pruebas automatizadas

`composer test` cubre los tres desenlaces en las dos pasarelas con `Http::fake()` y `Http::preventStrayRequests()`, de modo que ninguna prueba puede llamar a un proveedor real. Se ejecutan, junto con Pint y Larastan, en la integración continua de cada pull request.

### Alcance

Esta entrega no incluye pagos en producción ni dinero real, suscripciones, pagos divididos ni factura electrónica. Tilopay y GreenPay solo se analizan en el informe, sin integrarlos.

## Integración continua

El flujo `.github/workflows/ci.yml` se ejecuta en cada pull request y en cada push a `main`. Cancela las ejecuciones obsoletas de la misma rama y corre ocho trabajos independientes y en paralelo, cuatro de la API y cuatro del cliente web:

| Trabajo | Qué verifica |
| --- | --- |
| `lint` | `composer validate --strict` y Pint (`composer lint`). |
| `analyse` | Larastan (`composer analyse`). |
| `test` | Levanta PostgreSQL 18, crea los roles y las bases con `database/roles.sql` y ejecuta `php artisan test` (suites `Unit`, `Architecture` y `Feature`, incluidas las pruebas de concurrencia). |
| `secrets` | gitleaks sobre todo el historial; falla si encuentra una credencial. |
| `web-lint` | `npm ci`, ESLint (`npm run lint`) y Prettier (`npm run format:check`) en `barberhub-web`. |
| `web-types` | `npm run type-check` (`vue-tsc`); regenera los tipos de la API (`npm run types`) y falla si `src/api/schema.d.ts` quedó desactualizado. |
| `web-test` | Vitest (`npm run test`). |
| `web-build` | Compilación de producción (`npm run build`). |

Las contraseñas del trabajo `test` son valores inventados para la base efímera de cada ejecución; no son secretos reales. gitleaks se descarga en una versión fija y se verifica con su suma SHA-256. Si algún día marca un valor ficticio a propósito, se agrega una excepción mínima, por archivo y por valor, en un `.gitleaks.toml`, con un comentario que explique por qué es ficticio; nunca se excluyen carpetas ni reglas enteras.

### Bloquear la integración con la CI en rojo

Que un pull request con la CI en rojo no se pueda integrar es una regla de GitHub, no código. Pasos (requieren permisos de administrador del repositorio):

1. Abre el repositorio en GitHub y ve a **Settings > Rules > Rulesets**.
2. Abre la regla que protege `main` (o crea una con **New ruleset > New branch ruleset** y como destino la rama `main`), con **Enforcement status** en **Active**.
3. Activa **Require status checks to pass**.
4. Con **Add checks**, agrega los ocho trabajos: `lint`, `analyse`, `test`, `secrets`, `web-lint`, `web-types`, `web-test` y `web-build`. Si no aparecen en la lista, primero debe haberse ejecutado el flujo al menos una vez en un pull request.
5. Opcional: activa **Require branches to be up to date before merging**.
6. Guarda con **Create** o **Save changes**.

Cómo comprobar que funciona:

1. Crea una rama de prueba con un error evidente, por ejemplo un archivo PHP con una línea mal indentada, y abre un pull request hacia `main`.
2. Espera a que el trabajo `lint` termine en rojo.
3. Comprueba que el botón **Merge pull request** está desactivado y que la sección de verificaciones dice que faltan los checks requeridos.
4. Corrige el error y haz push: cuando los ocho trabajos queden en verde, el botón se activa.
5. Cierra el pull request de prueba y borra la rama.

## Uso de inteligencia artificial

Este proyecto se construyó con asistencia de IA, y este apartado declara qué se generó y qué se verificó (RNF-26).

### Qué herramienta hizo qué

- **Claude (chat), como arquitecto:** diseño, decisiones técnicas, redacción de los prompts de cada issue y revisión de cada entrega.
- **Claude Code:** genera código, pruebas y documentación en el repositorio, con una rama y un pull request por issue. Sus instrucciones están en `.claude/CLAUDE.md`. Claude Code no ejecuta los comandos de git que modifican algo ni los de GitHub: los commits y los merges los realiza el autor. La asistencia de IA se declara en esta sección, no en los commits.
- **Claude Design:** diseño de la interfaz. El diseño de la interfaz parte del artefacto de Claude Design (BarberHub v7); `DESIGN.md` lo documenta y se mantiene alineado con él.

### Qué verifica el autor

- Revisa cada entrega contra los criterios de aceptación del issue.
- Hace los commits y los merges.
- Ejecuta pruebas manuales en el navegador y con Postman.
- Exige la CI en verde: Pint, Larastan, PHPUnit y Vitest (además de ESLint, Prettier, `vue-tsc`, la compilación y el análisis de secretos).

### La IA como función del producto

La reserva con IA (RF-37) convierte una frase libre en una propuesta de reserva que el cliente confirma; la IA no crea reservas (IA-03).

- El proveedor externo (Google Gemini) está detrás de un puerto: el dominio no lo conoce y en las pruebas se simula.
- La salida es estructurada y se valida contra el catálogo y la disponibilidad reales de la barbería; lo que no existe se descarta (IA-02).
- Al proveedor solo se envían la frase, la fecha, la zona horaria y los nombres de los servicios y colaboradores activos; nunca el correo ni el teléfono del cliente (IA-06).
- La respuesta del proveedor tiene un límite de 10 s y un circuito de corte; si falla, el resto del sistema sigue funcionando y se ofrece la reserva manual (IA-05).
