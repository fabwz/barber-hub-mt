#!/usr/bin/env bash
# Umbral: cuántos POST lentos simultáneos hacen falta para bloquear GET /health. Requiere el mismo entorno que poc-saturacion.sh.
REPO="/c/Users/usuario/Documents/proyecto-webII"; API="http://localhost:8000/api/v1"; cd "$REPO" || exit 1
fake() { docker compose exec -T api php -r "echo file_get_contents('http://fake-gemini:9000$1');"; echo; }
TOKEN=$(curl -s -m 20 -X POST $API/tokens -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"correo":"caja@teresita.test","contrasena":"password","dispositivo":"poc-umbral"}' | sed -E 's/.*"token":"([^"]+)".*/\1/')
for N in 3 4; do
  echo "=== $N POST lentos simultáneos ==="; fake /__reset >/dev/null; fake /__mode/slow >/dev/null
  for i in $(seq 1 $N); do curl -s -o /dev/null -m 60 -X POST $API/ventas/borrador-ia -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"texto":"1 leche"}' & done
  sleep 2
  echo "health a los 2 s: $(curl -s -o /dev/null -m 60 -w 'código %{http_code}, %{time_total}s' $API/health)"
  echo "login a los ~3 s: $(curl -s -o /dev/null -m 60 -w 'código %{http_code}, %{time_total}s' -X POST $API/tokens -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"correo":"caja@teresita.test","contrasena":"password","dispositivo":"poc-umbral"}')"
  wait
done
fake /__mode/fast >/dev/null; echo "(modo del proveedor falso vuelto a rápido)"
