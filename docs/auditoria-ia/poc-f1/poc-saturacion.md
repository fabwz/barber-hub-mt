# PoC: proveedor de IA lento y saturación de la API

Hipótesis: si el proveedor de IA responde lento, `POST /ventas/borrador-ia` ocupa los 4 procesos de la API y bloquea las demás rutas (salud, login), porque `ScopeRequestToNegocio` mantiene una transacción abierta durante toda la llamada.

**Resultado: la parte observable se confirma** (con 5 peticiones simultáneas, `GET /health` y el login esperan hasta ~17 s y hay 5 sesiones "idle in transaction"). Dos precisiones con evidencia más abajo: el umbral medido fue 5 peticiones, no 4, y esta PoC no separa si lo que satura los procesos es la espera HTTP o la transacción.

Todo corrió en mi copia local, tag `v-avance2`, contra un proveedor **falso** (ninguna petición salió a internet). No se modificó ningún archivo rastreado (`git status`: solo `api/tests/Feature/Auditoria/`, sin rastrear).

## Archivos (todos en `../auditoria-ia/`, fuera del repo)

| Archivo | Para qué |
|---|---|
| `fake_gemini.php` | Proveedor falso. Modos `fast` (JSON válido), `slow` (espera 20 s), `429`. Cuenta llamadas en `/__stats`; el modo se cambia con `/__mode/<modo>`. |
| `compose.auditoria.yml` | Compose adicional: servicio `fake-gemini` (misma imagen de la API, que trae PHP; se monta la carpeta en solo lectura) y `GEMINI_BASE_URL=http://fake-gemini:9000` + `GEMINI_API_KEY=clave-falsa-poc` en la API. Misma red por defecto. |
| `poc-saturacion.sh` | Mediciones A y B. Salida cruda en `poc-salida.txt`. |
| `poc-umbral.sh` | Medición C (umbral). Salida cruda en `poc-umbral-salida.txt`. |

## Comandos exactos

```bash
cd /c/Users/usuario/Documents/proyecto-webII
docker compose -f docker-compose.yml -f ../auditoria-ia/compose.auditoria.yml up -d
docker compose exec -T api php artisan db:seed --force          # base de desarrollo (autorizado en este encargo)
curl -s -X POST localhost:8000/api/v1/tokens -H 'Content-Type: application/json' \
  -d '{"correo":"caja@teresita.test","contrasena":"password","dispositivo":"poc"}'   # token de caja (abilities: ["caja"]); el script lo guarda en memoria y no lo imprime completo
bash ../auditoria-ia/poc-saturacion.sh | tee ../auditoria-ia/poc-salida.txt
bash ../auditoria-ia/poc-umbral.sh     | tee ../auditoria-ia/poc-umbral-salida.txt
# al terminar:
docker compose -f docker-compose.yml up -d
docker rm -f proyecto-webii-fake-gemini-1                        # contenedor huérfano que dejó el compose adicional
```

Verificación previa: dentro de la API `GEMINI_BASE_URL=http://fake-gemini:9000` y `GEMINI_API_KEY=clave-falsa-poc`; el proveedor falso registró la clave falsa en cada llamada recibida.

## Medición A: proveedor rápido (base)

```
A health #1  (código, segundos): 200 0.099425
A health #2                    : 200 0.062971
A health #3                    : 200 0.071601
A POST borrador-ia #1          : 200 0.593121   (primera, arranque en frío)
A POST borrador-ia #2          : 200 0.114127
A POST borrador-ia #3          : 200 0.090453
```

Con el proveedor rápido, `GET /health` responde en 0,06–0,10 s y `POST /ventas/borrador-ia` en 0,09–0,11 s (0,59 s la primera); el proveedor falso contó 3 llamadas, 3 terminadas.

## Medición B: proveedor lento (20 s), 5 POST simultáneos con el mismo token

Se lanzaron 5 `POST /ventas/borrador-ia` a la vez (t+0 s) y, mientras corrían, una `GET /health` por segundo, dos logins (`POST /tokens`) y 4 consultas a `pg_stat_activity`.

`GET /health` (tiempo que tardó en responder; todas devolvieron 200):

```
t+0.3s 16.81s   t+5.7s 12.05s   t+11.0s 8.69s   t+16.2s 4.71s   t+21.9s 0.09s
t+1.4s 15.79s   t+6.8s 11.57s   t+12.0s 7.69s   t+17.4s 3.00s   t+23.0s 0.09s
t+2.5s 15.35s   t+7.8s 10.76s   t+13.1s 6.59s   t+18.6s 1.55s   t+24.1s 0.09s
t+3.6s 14.17s   t+8.9s  9.35s   t+14.1s 5.51s   t+19.7s 0.70s   (hasta t+31.5s: 0.08–0.17s)
t+4.7s 13.54s   t+9.9s  8.08s   t+15.2s 5.11s   t+20.9s 0.31s
```

Login (`POST /tokens`, 201 en ambos): lanzado en t+3.6 s tardó 14,06 s; lanzado en t+13.1 s tardó 7,10 s.

Las 5 peticiones `POST /ventas/borrador-ia`: las 5 terminaron entre 16,85 y 17,08 s después de iniciarse, **todas con 503**.

`pg_stat_activity` (rol `minisuper_app`, estado distinto de `idle`; columnas: pid | estado | s con la transacción abierta | s en el estado | consulta):

```
== t+3.6s ==                         == t+8.9s ==                         == t+14.1s ==
135|idle in transaction|3.8|3.8      135|idle in transaction|8.9|8.8      135|idle in transaction|14.1|14.1
136|idle in transaction|3.8|3.8      136|idle in transaction|8.9|8.8      136|idle in transaction|14.1|14.1
137|idle in transaction|3.8|3.8      137|idle in transaction|8.8|8.8      137|idle in transaction|14.1|14.1
138|idle in transaction|3.7|3.7      138|idle in transaction|8.8|8.8      138|idle in transaction|14.1|14.0
139|idle in transaction|3.7|3.7      139|idle in transaction|8.7|8.7      139|idle in transaction|14.0|14.0
(última consulta de cada sesión: select * from "ampliaciones_limite" where "revertida_at" is …)
== t+19.7s ==  (sin filas)
```

Proveedor falso: 10 llamadas iniciadas (2 por cada petición: la segunda unos 8,5 s después de la primera), 0 terminadas cuando se leyó el conteo; el cliente HTTP de la API se había rendido antes de los 20 s del modo lento.

Resultado: mientras 5 `POST /ventas/borrador-ia` esperaban al proveedor, `GET /health` y el login quedaron en espera hasta ~17 s (la espera baja 1 s por cada segundo que pasa, es decir, todas esperaban a que se liberaran los procesos) y volvieron a ~0,09 s en cuanto terminaron los POST; durante toda la espera hubo 5 sesiones "idle in transaction" cuya transacción llevaba abierta exactamente lo mismo que la petición.

## Medición C: umbral (3 y 4 POST lentos)

```
=== 3 POST lentos simultáneos ===   health a los 2 s: código 200, 0.0657s   login: 201, 0.2913s
=== 4 POST lentos simultáneos ===   health a los 2 s: código 200, 0.0673s   login: 201, 0.2788s
```

Resultado: con 3 y con 4 POST lentos simultáneos `GET /health` y el login no se bloquean; con 5 sí (B). El servidor aceptó 5 peticiones concurrentes aunque `PHP_CLI_SERVER_WORKERS=4` (5 llamadas al proveedor iniciadas en 120 ms y 5 sesiones de Postgres); no investigué por qué, solo registro que la capacidad observada fue 5.

## Qué demuestra y qué no

- **Demostrado:** con proveedor lento, N peticiones a `/ventas/borrador-ia` (N = 5 en esta instalación) dejan sin atender `/health` y `/tokens` mientras duran; cada una tarda ~16,9 s en terminar (dos intentos de ~8 s más 0,5 s de espera) y acaba en 503; cada una mantiene una conexión de base de datos en "idle in transaction" durante toda la espera.
- **Evidencia del código:** `ScopeRequestToNegocio::handle` devuelve `$this->transaction->run(..., fn () => $next($request))`, y `NegocioTransaction::run` es un `DB::transaction(...)` que envuelve esa llamada completa; las sesiones observadas coinciden con eso.
- **No separado por esta PoC:** que los procesos se bloqueen se explica ya por la espera HTTP síncrona dentro de la petición; la transacción añade la conexión retenida, pero no hice una variante sin transacción para medir el efecto de una sola de las dos causas.
- **Modo 429:** el servidor falso lo soporta (`/__mode/429`) pero no se midió; no era parte de las mediciones pedidas.
- **Condiciones:** `php artisan serve` con 4 procesos en Docker Desktop (Windows), clientes `curl` desde el host (añaden algo de latencia de red local), `throttle:20,1` respetado (≈ 10 POST en el minuto de las mediciones).

## Estado final

`docker compose -f docker-compose.yml up -d` recreó la API con su configuración original (dentro del contenedor ya no hay `GEMINI_BASE_URL` ni la clave falsa) y se eliminó el contenedor `fake-gemini`. `GET /api/v1/health` responde 200. La base de desarrollo `minisuper` quedó sembrada, y con los tokens de sesión creados por las pruebas.

---

# Aclaración (segunda ronda)

Resultados nuevos guardados junto a los anteriores, sin borrar nada: `poc-salida-2.txt` (A+B repetidas, con los inicios de las 10 llamadas), `poc-umbral-salida-2.txt` (umbral con 3, 4, 5 y 6), scripts `poc-saturacion-2.sh` y `poc-umbral-2.sh`. Mismo entorno que antes (compose adicional con el proveedor falso, base sembrada); al terminar se volvió a `docker compose -f docker-compose.yml up -d` y se eliminó el contenedor `fake-gemini`.

## 1. ¿Era el servidor falso de un solo proceso? ¿Serializó las 10 llamadas?

No era de un solo proceso. Dentro de su contenedor `PHP_CLI_SERVER_WORKERS=12` y hay 13 procesos `php -S` (el maestro y 12 workers). La API, con `PHP_CLI_SERVER_WORKERS=4`, tiene 5 procesos `php -S` (el maestro y 4 workers).

Las 10 llamadas de la medición B no se serializaron: en la medición original 5 arrancaron en ~120 ms y, en la repetición, las 10 arrancaron en dos tandas de 5 (`t+0.00…0.04 s` y `t+8.50…8.54 s`, es decir, el reintento de cada petición 8,5 s después).

Un hecho que sí encontré en el falso, probando 6 y 12 llamadas lentas en paralelo directas (sin la API): arrancaron todas menos una, y esa una arrancó 20 s después, cuando otra terminó (6 llamadas → 40,1 s en total; 12 llamadas → inicios `0 ×11, 20`). Es decir, una petición puede quedar esperando detrás de otra aunque haya workers sin usar. No investigué por qué. Puede haber afectado a alguna llamada en las rondas con 5 y 6 peticiones (ver punto 3), pero no a la medición B, donde las 10 arrancaron a tiempo.

## 2. Un solo POST lento, sin otra carga (proveedor lento de 20 s)

```
corrida 1: HTTP 503, 17.40 s   llamadas al proveedor: 2, iniciadas en t+0.00 s y t+8.53 s
corrida 2: HTTP 503, 16.66 s   llamadas al proveedor: 2, iniciadas en t+0.00 s y t+8.50 s
corrida 3: HTTP 503, 16.65 s   llamadas al proveedor: 2, iniciadas en t+0.00 s y t+8.50 s
```

Un solo `POST /ventas/borrador-ia` tarda entre 16,65 y 17,40 s, no 12 s, y termina en 503. El valor de `TOTAL_BUDGET_SECONDS` en el código es 12; no concluyo la causa de la diferencia.

## 3. Repetición de B y C con el falso concurrente

Como el falso ya era concurrente, la medición B no tenía que cambiar y no cambió:

| | B original | B repetida |
|---|---|---|
| `GET /health` primera sonda (t+0,3 s) | 16,81 s | 17,33 s |
| `GET /health` vuelve a ~0,1 s | t+21,9 s | t+22,1 s |
| login lanzado en t+3 s / t+13 s | 14,06 s / 7,10 s | 15,42 s / 7,63 s |
| 5 POST (todas 503) | 16,85–17,08 s | 16,71–16,88 s |
| sesiones "idle in transaction" | 5 (3,8 s, 8,9 s, 14,1 s abiertas) | 5 (3,5 s, 8,8 s, 14,1 s abiertas) |

Umbral (`poc-umbral-salida-2.txt`; `health` a los 2 s y login a los ~3 s con N POST lentos simultáneos):

| N POST | health a los 2 s | login a los ~3 s | duración de los POST | llamadas al proveedor (inicios, s) |
|---|---|---|---|---|
| 3 | 0,07 s | 0,30 s | 16,68–16,70 s | 6 (`0 0 0 8.5 8.5 8.5`) |
| 4 | 0,12 s | 0,47 s | 17,00–17,04 s | 8 (`0 ×4, 8.5 ×4`) |
| 5 | **14,96 s** | 0,35 s | 16,90–16,97 s | 9 (`0 ×5, 8.5 ×4`) |
| 6 | **31,60 s** | 0,44 s | 16,92–16,99 s (5 POST) y **33,52 s** (1 POST) | 11 (`0 ×5, 8.5, 8.5, 16.6, 25.1, 28.5, 28.5`) |

Qué cambió respecto a la primera ronda: nada en 3, 4 y 5 en cuanto a `health` (con 3 y 4 no se bloquea; con 5 sí), y se añade 6. Hechos nuevos:

- Con 5 POST el login de esta ronda **no** se bloqueó (0,35 s), mientras que en B (también 5 POST) sí (7–15 s). Con 6 POST tampoco (0,44 s) aunque `health` esperó 31,6 s. No sé explicar la diferencia entre `health` y login en esas rondas.
- Con 6 POST, una de las peticiones tardó 33,5 s (el doble que las demás) y el proveedor falso registró inicios tardíos (16,6, 25,1 y 28,5 s). Con 5 POST el falso registró 9 inicios, no 10. No concluyo si es el efecto de espera del punto 1, de la API o de ambos.
- Las rondas de 3 a 6 se espaciaron 45 s para respetar `throttle:20,1`; no hubo 429.

## 4. Una sola petición que pasa de ~12 s

Con el falso concurrente un solo POST sigue tardando 16,65–17,40 s (punto 2). Informo la medición; no concluyo la causa.

## Qué cambia en las conclusiones anteriores

- Se mantiene: con 5 o más POST lentos simultáneos `GET /health` espera hasta ~17 s (hasta ~32 s con 6), y hay una sesión "idle in transaction" por petición mientras dura la espera.
- Se corrige/matiza: el login no siempre se bloquea cuando `health` sí (rondas de 5 y 6 de esta segunda ronda).
- Sigue sin separarse espera HTTP y transacción como causa de la saturación.
