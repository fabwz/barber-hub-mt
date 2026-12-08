# barberhub-web

Cliente web de BarberHub: Vue 3, TypeScript, Vite, Vue Router, Pinia y Tailwind CSS 4.

El cliente cubre los recorridos de cada rol: el cliente final (directorio, reserva, pago, bonos, lista de espera, reserva con IA y sus reservas), el dueño y el colaborador de una barbería (agenda, equipo, catálogo, ajustes, bonos e invitaciones) y el operador de plataforma (barberías y alquiler). Consume la API por un único cliente HTTP tipado y sigue la guía visual de [DESIGN.md](DESIGN.md).

## Requisitos

- Node.js 26 (LTS), fijado en `.nvmrc` y en `engines` de `package.json`.
- npm (incluido con Node.js).

## Instalación

```sh
npm ci
cp .env.example .env
```

## Scripts

| Script                 | Qué hace                             |
| ---------------------- | ------------------------------------ |
| `npm run dev`          | Servidor de desarrollo de Vite.      |
| `npm run build`        | Compila para producción en `dist/`.  |
| `npm run preview`      | Sirve la compilación local.          |
| `npm run lint`         | ESLint.                              |
| `npm run format:check` | Verifica el formato con Prettier.    |
| `npm run type-check`   | Verifica los tipos con `vue-tsc`.    |
| `npm run test`         | Pruebas con Vitest y Vue Test Utils. |
| `npm run types`        | Genera los tipos de la API.          |

## Variables de entorno

Se define en `.env` (copia de `.env.example`). Nunca se escriben secretos en el repositorio.

| Variable                    | Valor de ejemplo             | Uso                                                                                                                                        |
| --------------------------- | ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| `VITE_API_URL`              | `http://127.0.0.1:8000`      | Destino del proxy de desarrollo hacia la API.                                                                                              |
| `VITE_ONVO_PUBLISHABLE_KEY` | _(vacía)_                    | Llave pública de pruebas de ONVO Pay (`onvo_test_…`). Con otra llave el cliente no llama a ONVO y muestra un error de configuración.       |
| `VITE_ONVO_API_URL`         | `https://api.onvopay.com/v1` | Dirección base de la API de ONVO, a la que el navegador envía los datos de la tarjeta.                                                     |
| `VITE_REVERB_APP_KEY`       | _(vacía)_                    | Llave pública de la aplicación Reverb: es `REVERB_APP_KEY` de la API. Con ella o con el servidor vacíos, la agenda funciona sin «En vivo». |
| `VITE_REVERB_HOST`          | `localhost`                  | Servidor WebSocket de Reverb al que se conecta el navegador (`REVERB_HOST` de la API).                                                     |
| `VITE_REVERB_PORT`          | `8080`                       | Puerto del servidor (`REVERB_PORT` de la API). Si se omite, el cliente usa 443 con `https` y 80 con `http`.                                |
| `VITE_REVERB_SCHEME`        | `http`                       | `http` o `https` (`REVERB_SCHEME` de la API). Si se omite, el cliente usa `https`.                                                         |

Ninguna de estas variables es secreta: todo lo que empieza por `VITE_` se incrusta en el código que descarga el navegador, así que nunca se guarda ahí una llave secreta, un token ni una contraseña (SE-02). La llave de ONVO es la pública de pruebas, y las de Reverb son sus datos públicos de conexión: el secreto de Reverb (`REVERB_APP_SECRET`) vive solo en la API y nunca se escribe en el cliente.

## Tipos de la API

Los tipos de la API no se escriben a mano: se generan con `openapi-typescript` desde el contrato de la API.

```sh
npm run types
```

- **Origen:** `../barberhub-api/openapi/v1.json`. **Destino:** `src/api/schema.d.ts`, que se versiona, lleva el comentario «Archivo generado, no editar» y está excluido de ESLint y Prettier.
- **Cuándo regenerarlos:** cada vez que cambia `openapi/v1.json` (la API se regenera con `composer openapi`). Se hace un commit con el contrato nuevo y los tipos nuevos. La CI vuelve a generarlos y falla si `schema.d.ts` difiere de lo versionado.
- **Barbería bloqueada (RF-59):** el cliente HTTP avisa de todo 409 `barberia-bloqueada` (`setBarbershopBlockedHandler`) y `src/router/blocked.ts` lleva a cada rol a su pantalla: el dueño a «Alquiler» (`/barberias/:barberia/alquiler`), el colaborador al aviso (`/barberias/:barberia/bloqueada`) y el cliente a `/b/:enlace/no-disponible`. Ver «Barbería bloqueada y alquiler» en [DESIGN.md](DESIGN.md).
- **Cliente:** `src/api/client.ts` usa `openapi-fetch` con la dirección base `/api/v1` (las rutas del contrato son relativas a su `servers.url`). Todo error llega como `ApiError` (`src/api/errors.ts`). La tienda de sesión registrará el token con `setTokenProvider` y el cierre de sesión ante un 401 con `setUnauthorizedHandler`.
- **Proxy de desarrollo:** el cliente llama a `/api/v1` en su propio origen y el servidor de Vite reenvía `/api` a `VITE_API_URL` (`vite.config.ts`), de modo que en desarrollo el navegador no necesita CORS. La API no cambia: cuando el cliente se sirva desde otro origen, habrá que configurar CORS en la API (pendiente).

## Estructura de `src/`

```
src/
├── assets/
│   ├── fonts/     Manrope 400 y 500 (woff2, latin)
│   ├── images/
│   └── styles/    main.css: Tailwind, tokens (@theme) y estilos base
├── api/           schema.d.ts (generado), client.ts, errors.ts, index.ts
├── components/
├── composables/   funciones use…
├── router/
├── stores/        tiendas Pinia useXStore
├── views/         vistas terminadas en View
├── __tests__/
├── App.vue
└── main.ts
```

El alias `@` apunta a `src/`.

## Diseño

La guía visual (tokens, componentes, estados y accesibilidad) es [DESIGN.md](DESIGN.md). Los tokens de color, tipografía y radios viven una sola vez, en el bloque `@theme` de `src/assets/styles/main.css`.

## Licencia de la fuente

La tipografía Manrope se sirve desde `src/assets/fonts/` (copiada del paquete `@fontsource/manrope`, que no queda como dependencia). Manrope se distribuye bajo la licencia SIL Open Font License 1.1 (OFL).
