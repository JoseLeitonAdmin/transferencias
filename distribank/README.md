# DistriBank

Sistema bancario distribuido: Banco A, Banco B y la cámara de compensación
DistriClear. Tres nodos Laravel 13 independientes, cada uno con su PostgreSQL 16. Los bancos solo hablan con la
cámara (ISO 20022 pacs.008.001.14 / pacs.002.001.16).

## Requisitos

Solo **Docker** con Compose v2 (no hace falta PHP, Composer ni Node en el equipo).

- **Linux:** Docker Engine + plugin compose.
- **Windows 10/11:** Docker Desktop con backend WSL2. Ejecute los comandos en **PowerShell** (o en una terminal WSL).
  Si clona con Git, los archivos `.sh` se fuerzan a LF (`.gitattributes`) para que el entrypoint funcione en el contenedor.

## Primer arranque

1. Generar el `.env` con secretos aleatorios (usa Docker, igual en ambos sistemas; no sobrescribe un `.env` existente).

   Linux / macOS / WSL:

       docker run --rm -v "$PWD":/w php:8.4-cli php /w/scripts/setup-env.php

   Windows (PowerShell):

       docker run --rm -v "${PWD}:/w" php:8.4-cli php /w/scripts/setup-env.php

   Alternativa manual: copiar `.env.example` a `.env` y completar los valores vacíos.

2. Construir y levantar los 11 contenedores (la primera vez tarda varios minutos):

       docker compose up -d --build
       docker compose ps

Las migraciones y los datos de prueba se ejecutan solos al iniciar cada nodo. Para detener: `docker compose down`
(agregue `-v` para borrar también las bases de datos).

| Nodo | Web / API | Reverb (WebSocket) |
|---|---|---|
| Banco A (0001) | http://localhost:8001 | ws://localhost:8081 |
| Banco B (0002) | http://localhost:8002 | ws://localhost:8082 |
| Cámara DistriClear | http://localhost:8000 | — |

## Usuarios de prueba (contraseña `Distribank#2026`)

- Clientes: `cliente1@bancoa.test` … `cliente5@bancoa.test` y los equivalentes `@bancob.test` (saldos 100 / 500 / 1000 / 0 / cuenta bloqueada 250).
- Auditor: `auditor@bancoa.test`, `auditor@bancob.test`.
- Operador de la cámara: `operador@districlear.test`.
- Cuentas: `EC0001…` (A) y `EC0002…` (B); ej. cliente3 de A = `EC00010000000005`.

## Comandos de uso diario

Los servicios se llaman `bank-a-app`, `bank-b-app` y `clearing-app`.

Tinker en **Linux** (usuario 1000 y HOME de escritura para psysh):

    docker compose exec -u "1000:1000" -e XDG_CONFIG_HOME=/tmp bank-a-app php artisan tinker

Tinker en **Windows** (Docker Desktop no necesita `-u` ni `-e`):

    docker compose exec  bank-a-app php artisan tinker

Igual en ambos sistemas:

    docker compose exec bank-a-app php artisan ledger:verify      # también bank-b-app y clearing-app
    docker compose exec clearing-app php artisan clearing:close-cycle
    docker compose logs -f bank-a-app

## Recorrido manual en el navegador (5 minutos)

1. Abra http://localhost:8001 (Banco A) e inicie sesión con `cliente3@bancoa.test` / `Distribank#2026`. Verá su cuenta `EC00010000000005`.
2. En otra pestaña abra http://localhost:8002 (Banco B) con `cliente3@bancob.test`, cuenta `EC00020000000005`.
3. En el Banco A elija **Transferir**: origen su cuenta, destino `EC00020000000005`, monto `25.00`. Verá la línea de
   estados avanzar en vivo hasta **COMPLETADA** (sin recargar) y, en la pestaña del Banco B, el aviso y el nuevo saldo.
4. Pruebe un destino inexistente (`EC00029999999999`) → **REVERTIDA** (AC01) con el saldo restaurado; un monto de `10000.01` → rechazado.
5. Panel de la cámara: http://localhost:8000 con `operador@districlear.test` (órdenes, posiciones y estado de los bancos).
6. Auditoría: `auditor@bancoa.test` → enlace **Auditoría** (eventos con correlation-ID).
7. Falla controlada: `docker compose stop bank-b-app` y repita la transferencia a B → **REVERTIDA** (AB08) en menos de 3 s; luego `docker compose start bank-b-app`.

## Pruebas y calidad

Las pruebas borran tablas: usan la base `testing` y el `TestCase` aborta si se apunta a otra. Ejecútelas **en `bank-a-app`**
(las pruebas asumen el código de entidad 0001) y `clearing-app`:

    docker compose exec -e DB_DATABASE=testing -e LOG_CHANNEL=null bank-a-app php artisan test
    docker compose exec -e DB_DATABASE=testing -e LOG_CHANNEL=null clearing-app php artisan test

(En PowerShell es el mismo comando: las variables se pasan con `-e`.) Análisis estático y estilo:

    docker compose exec bank-a-app vendor/bin/phpstan analyse      # nivel 6
    docker compose exec bank-a-app vendor/bin/pint --test

### Pruebas de sistema del Plan de Pruebas (TC-01 … TC-35)

`scripts/system-tests.py` ejecuta los casos de sistema del Anexo A del Plan de Pruebas contra los nodos levantados.
Necesita Python 3.9+ y el CLI de Docker en el equipo; para TC-27 (navegador) además Chromium o Chrome (si no hay, se omite).
Debe correrse sobre datos recién sembrados (`docker compose down -v && docker compose up -d --build`):

    python3 scripts/system-tests.py              # todos (~6 min, 34 casos; TC-34 es el arranque en frío de arriba); también: python3 scripts/system-tests.py TC-11 TC-14

Inyecta fallos con `docker stop/pause` y los revierte al terminar cada caso. Los fixtures ISO del plan están en
`bank/tests/Fixtures/iso/` y `clearing/tests/Fixtures/iso/`.

### Carga (k6, TC-33 / RNF-03)

    docker run --rm --network host -v "$PWD/scripts:/s" grafana/k6 run /s/k6-mixed.js          # Linux: 30 usuarios intrabancarios + 10 interbancarios
    docker run --rm -e BASE_URL=http://host.docker.internal:8001 -v "${PWD}/scripts:/s" grafana/k6 run /s/k6-mixed.js   # Windows (PowerShell)

Variables: `DURATION` (por defecto `60s`; el plan pide `5m`), `THINK` (segundos de reflexión por usuario, por defecto 1),
`ONLY=intra|inter`. Resultado en la máquina de desarrollo (8 núcleos, k6 en la misma máquina) sobre una pila recién creada:
p95 intrabancaria ≈ 215 ms (≤ 300) e interbancaria ≈ 590 ms (≤ 1 500), 0 % de errores. **Es sensible a la máquina y al estado
de los datos**: con la base ya llena de transferencias de pruebas anteriores, o con otros procesos pesados en el equipo, el p95
subió a 0.4–1.6 s en otras corridas, porque las transferencias compiten por el bloqueo `SELECT … FOR UPDATE` de las mismas
cuentas semilla. Para medir, use una pila recién creada. El ledger siempre queda cuadrado (`ledger:verify`).
`scripts/k6-transfers.js` es la variante de 30 usuarios sin pausas sobre 3 cuentas.

## Probar la API (ejemplo)

Linux / macOS / WSL (bash):

    TOKEN=$(curl -s -X POST localhost:8001/api/v1/auth/token -H 'Content-Type: application/json' \
      -d '{"email":"cliente3@bancoa.test","password":"Distribank#2026"}' | python3 -c 'import sys,json;print(json.load(sys.stdin)["access_token"])')
    curl -s localhost:8001/api/v1/accounts -H "Authorization: Bearer $TOKEN"

Windows (PowerShell):

    $r = Invoke-RestMethod -Method Post http://localhost:8001/api/v1/auth/token -ContentType 'application/json' `
      -Body '{"email":"cliente3@bancoa.test","password":"Distribank#2026"}'
    Invoke-RestMethod http://localhost:8001/api/v1/accounts -Headers @{Authorization="Bearer $($r.access_token)"}

Transferencia (requiere `Idempotency-Key`):

    $h = @{Authorization="Bearer $($r.access_token)"; 'Idempotency-Key'=[guid]::NewGuid().ToString()}
    Invoke-RestMethod -Method Post http://localhost:8001/api/v1/transfers -Headers $h -ContentType 'application/json' `
      -Body '{"origin_account":"EC00010000000005","destination_account":"EC00020000000003","amount":"10.00"}'

## Problemas frecuentes

- **Puerto ocupado** (8000/8001/8002/8081/8082): cambie el puerto publicado en `docker-compose.yml`.
- **Windows: contenedor reiniciándose con `exec format error` / `\r`**: el archivo tiene finales de línea CRLF; el Dockerfile ya los corrige al construir, reconstruya con `docker compose build --no-cache`.
- **Windows: lentitud**: clone el proyecto dentro del sistema de archivos de WSL (`\\wsl$`), no en `C:\`.

## Registros

Cada nodo escribe JSON a la salida estándar (`docker compose logs bank-a-app`) con el campo `channel` (`app`, `security`, `audit`, `iso`) y el
`correlation_id`; `audit` e `iso` además van a `storage/logs/` dentro del contenedor.

## API (Banco)

`POST /api/v1/auth/token`, `GET /api/v1/accounts`, `POST /api/v1/transfers` (cabecera `Idempotency-Key` obligatoria),
`GET /api/v1/transfers/{id}`. Cámara: `POST /api/clearing/v1/payments`, `GET …/payments/{endToEndId}`.

