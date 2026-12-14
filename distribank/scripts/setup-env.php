<?php
// Genera .env con secretos aleatorios a partir de .env.example (no sobrescribe uno existente).
// Se ejecuta con Docker, igual en Linux y Windows (no requiere PHP instalado).
$root = dirname(__DIR__);
if (file_exists("$root/.env")) { echo ".env ya existe; no se modifica.\n"; exit(0); }
$out = [];
foreach (preg_split('/\R/', file_get_contents("$root/.env.example")) as $line) {
    if (preg_match('/^(APP_KEY_\w+)=$/', $line, $m)) { $line = $m[1].'=base64:'.base64_encode(random_bytes(32)); }
    elseif (preg_match('/^((?:\w+_JWT_SECRET)|SECRET_\w+|REVERB_\w+_APP_SECRET)=$/', $line, $m)) { $line = $m[1].'='.bin2hex(random_bytes(32)); }
    elseif (preg_match('/^(REVERB_\w+_APP_KEY)=$/', $line, $m)) { $line = $m[1].'='.bin2hex(random_bytes(10)); }
    elseif (str_starts_with($line, 'DB_PASSWORD=')) { $line = 'DB_PASSWORD='.bin2hex(random_bytes(12)); }
    $out[] = $line;
}
file_put_contents("$root/.env", implode("\n", $out));
echo ".env generado.\n";
