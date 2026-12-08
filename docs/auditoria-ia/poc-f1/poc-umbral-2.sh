#!/usr/bin/env bash
# Umbral con 3, 4, 5 y 6 POST lentos simultáneos (proveedor falso concurrente). Espera entre rondas para respetar throttle:20,1.
REPO="/c/Users/usuario/Documents/proyecto-webII"; API="http://localhost:8000/api/v1"; cd "$REPO" || exit 1
fake() { docker compose exec -T api php -r "echo file_get_contents('http://fake-gemini:9000$1');"; echo; }
TOKEN=$(curl -s -m 20 -X POST $API/tokens -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"correo":"caja@teresita.test","contrasena":"password","dispositivo":"poc-umbral-2"}' | sed -E 's/.*"token":"([^"]+)".*/\1/')
for N in 3 4 5 6; do
  echo "=== $N POST lentos simultáneos ==="; fake /__reset >/dev/null; fake /__mode/slow >/dev/null
  for i in $(seq 1 $N); do ( curl -s -o /dev/null -m 60 -w "   POST #$i: código %{http_code}, %{time_total}s\n" -X POST $API/ventas/borrador-ia -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"texto":"1 leche"}' ) & done
  sleep 2
  echo "health a los 2 s: $(curl -s -o /dev/null -m 60 -w 'código %{http_code}, %{time_total}s' $API/health)"
  echo "login a los ~3 s: $(curl -s -o /dev/null -m 60 -w 'código %{http_code}, %{time_total}s' -X POST $API/tokens -H 'Content-Type: application/json' -H 'Accept: application/json' -d '{"correo":"caja@teresita.test","contrasena":"password","dispositivo":"poc-umbral-2"}')"
  wait
  docker compose exec -T api php -r '$s=json_decode(file_get_contents("http://fake-gemini:9000/__stats"),true); $t0=$s["log"][0]["t_inicio"]; $o=[]; foreach($s["log"] as $l) $o[]=sprintf("%.1f",$l["t_inicio"]-$t0); echo "   proveedor falso: iniciadas={$s["started"]}, inicios (s): ".implode(" ",$o)."\n";'
  [ $N -lt 6 ] && sleep 45
done
fake /__mode/fast >/dev/null; echo "(modo del proveedor falso vuelto a rápido)"
