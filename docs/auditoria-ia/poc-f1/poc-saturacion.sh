#!/usr/bin/env bash
# PoC: un proveedor de IA lento ocupa los 4 procesos de la API. Ejecutar desde cualquier carpeta.
# Requiere: el entorno levantado con  docker compose -f docker-compose.yml -f ../auditoria-ia/compose.auditoria.yml up -d  y la base sembrada.
REPO="/c/Users/usuario/Documents/proyecto-webII"
API="http://localhost:8000/api/v1"
FAKE_IN_DOCKER='docker compose exec -T api php -r'
cd "$REPO" || exit 1
WORK="$(mktemp -d)"
now() { date +%s.%N; }
fake() { docker compose exec -T api php -r "echo file_get_contents('http://fake-gemini:9000$1');"; echo; }

# 3. sesión de caja del seeder (el token no se imprime completo)
TOKEN=$(curl -s -m 20 -X POST $API/tokens -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"correo":"caja@teresita.test","contrasena":"password","dispositivo":"poc"}' | sed -E 's/.*"token":"([^"]+)".*/\1/')
echo "token de caja@teresita.test obtenido: ${TOKEN:0:6}…(oculto)"

post() { # imprime: código tiempo_total
  curl -s -o "$WORK/post.$1.body" -m 60 -w '%{http_code} %{time_total}' -X POST $API/ventas/borrador-ia \
    -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -H 'Accept: application/json' \
    -d '{"texto":"1 leche"}'
}
health() { curl -s -o /dev/null -m 60 -w '%{http_code} %{time_total}' $API/health; }

echo; echo "################ MEDICIÓN A: proveedor RÁPIDO ################"
fake /__reset >/dev/null; fake /__mode/fast
for i in 1 2 3; do echo "A health #$i  (código, segundos): $(health)"; done
for i in 1 2 3; do echo "A POST borrador-ia #$i (código, segundos): $(post a$i)"; done
echo "cuerpo de la última respuesta: $(head -c 400 "$WORK/post.a3.body")"
echo "proveedor falso, conteo: $(fake /__stats | head -c 300)"

echo; echo "################ MEDICIÓN B: proveedor LENTO (20 s por llamada) ################"
fake /__reset >/dev/null; fake /__mode/slow
T0=$(now)
off() { awk -v a="$1" -v b="$T0" 'BEGIN{printf "%.1f", a-b}'; }
: > "$WORK/health.log"; : > "$WORK/post.log"; : > "$WORK/login.log"; : > "$WORK/pg.log"

for i in 1 2 3 4 5; do
  ( s=$(now); r=$(post b$i); echo "t+$(off $s)s -> POST #$i terminó tras $(echo "$r" | cut -d' ' -f2)s, código $(echo "$r" | cut -d' ' -f1)" >> "$WORK/post.log" ) &
done
echo "t+0.0s: lanzadas 5 peticiones simultáneas a POST /ventas/borrador-ia"

pg() { docker compose exec -T db psql -U postgres -d minisuper -Atc "select pid, state, round(extract(epoch from now()-xact_start)::numeric,1) as transaccion_abierta_s, round(extract(epoch from now()-state_change)::numeric,1) as en_este_estado_s, left(replace(query,E'\n',' '),60) from pg_stat_activity where datname='minisuper' and usename='minisuper_app' and pid<>pg_backend_pid() and state<>'idle' order by xact_start"; }

for sec in $(seq 0 29); do
  ( s=$(now); r=$(health); echo "t+$(off $s)s  GET health -> código $(echo $r | cut -d' ' -f1), $(echo $r | cut -d' ' -f2)s" >> "$WORK/health.log" ) &
  case $sec in 3|12) ( s=$(now); r=$(curl -s -o /dev/null -m 60 -w '%{http_code} %{time_total}' -X POST $API/tokens -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"correo":"caja@teresita.test","contrasena":"password","dispositivo":"poc-b"}'); echo "t+$(off $s)s  POST tokens (login) -> código $(echo $r | cut -d' ' -f1), $(echo $r | cut -d' ' -f2)s" >> "$WORK/login.log" ) & ;; esac
  case $sec in 3|8|13|18) ( s=$(now); echo "== pg_stat_activity en t+$(off $s)s ==" >> "$WORK/pg.log"; pg >> "$WORK/pg.log" 2>&1 ) & ;; esac
  sleep 1
done
wait
echo; echo "--- GET /health, una por segundo (el tiempo es lo que tardó en responder) ---"; sort -t+ -k2 -n "$WORK/health.log"
echo; echo "--- POST /tokens (login) durante la carga ---"; sort "$WORK/login.log"
echo; echo "--- POST /ventas/borrador-ia (5 simultáneas) ---"; sort "$WORK/post.log"
echo; echo "--- pg_stat_activity (pid | estado | s con la transacción abierta | s en el estado | consulta) ---"; cat "$WORK/pg.log"
echo; echo "--- proveedor falso, conteo ---"; fake /__stats | head -c 900; echo
echo "--- hecho; modo del proveedor falso vuelto a rápido ---"; fake /__mode/fast
rm -rf "$WORK"
