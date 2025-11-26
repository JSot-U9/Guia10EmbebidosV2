<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Zona horaria Perú
date_default_timezone_set("America/Lima");

// Rutas
$DB_FILE = __DIR__ . "/measurements.json";
$DEBUG_FILE = __DIR__ . "/debug_last_post.txt";

// Asegurar que el archivo existe y tiene un objeto JSON válido
if (!file_exists($DB_FILE)) {
    file_put_contents($DB_FILE, json_encode(new stdClass(), JSON_PRETTY_PRINT));
}

// Leer RAW JSON del ESP32
$raw = file_get_contents("php://input");
file_put_contents($DEBUG_FILE, $raw); // guardar debug siempre

$input = json_decode($raw, true);
if ($input === null) {
    // JSON inválido: responder y salir (pero no romper measurements.json)
    http_response_code(400);
    echo json_encode(["error" => "JSON inválido", "raw" => $raw]);
    exit;
}

// Abrir measurements.json con bloqueo exclusivo (safe write)
$fp = fopen($DB_FILE, "c+");
if ($fp === false) {
    http_response_code(500);
    echo json_encode(["error" => "No se pudo abrir measurements.json"]);
    exit;
}

if (!flock($fp, LOCK_EX)) {
    fclose($fp);
    http_response_code(500);
    echo json_encode(["error" => "No se pudo bloquear measurements.json"]);
    exit;
}

// Leer contenido actual
rewind($fp);
$current = stream_get_contents($fp);
$data = json_decode($current, true);
if (!is_array($data)) $data = []; // reparar si está corrupto

$updated = []; // macs actualizadas

// --- Caso 1: POST contiene un array 'ble' (escaneo completo) ---
if (isset($input['ble']) && is_array($input['ble'])) {
    foreach ($input['ble'] as $dev) {
        // extraer campos con tolerancia a nombre diferente
        $mac = isset($dev['mac']) ? $dev['mac'] : (isset($dev['deviceMac']) ? $dev['deviceMac'] : null);
        if (!$mac) continue; // saltar si no hay MAC

        $name = $dev['name'] ?? ($dev['local_name'] ?? "(sin nombre)");
        $rssi = isset($dev['rssi']) ? intval($dev['rssi']) : 0;
        // dist puede venir como dist_m o distance_m
        $distance = 0;
        if (isset($dev['dist_m'])) $distance = floatval($dev['dist_m']);
        elseif (isset($dev['distance_m'])) $distance = floatval($dev['distance_m']);

        $time = date("Y-m-d H:i:s");

        // Normalizar MAC a mayúsculas
        $mac_key = strtoupper($mac);

        $data[$mac_key] = [
            "deviceMac" => $mac_key,
            "name" => $name,
            "rssi" => $rssi,
            "distance_m" => $distance,
            "timestamp" => $time
        ];
        $updated[] = $mac_key;
    }
}
// --- Caso 2: POST contiene un único dispositivo (compatibilidad atrás) ---
elseif (isset($input['deviceMac']) || isset($input['mac'])) {
    $mac = $input['deviceMac'] ?? $input['mac'];
    $mac_key = strtoupper($mac);
    $name = $input['name'] ?? "(sin nombre)";
    $rssi = isset($input['rssi']) ? intval($input['rssi']) : 0;
    $distance = 0;
    if (isset($input['distance_m'])) $distance = floatval($input['distance_m']);
    elseif (isset($input['dist_m'])) $distance = floatval($input['dist_m']);

    $time = date("Y-m-d H:i:s");

    $data[$mac_key] = [
        "deviceMac" => $mac_key,
        "name" => $name,
        "rssi" => $rssi,
        "distance_m" => $distance,
        "timestamp" => $time
    ];
    $updated[] = $mac_key;
}
// --- Caso 3: Si el POST trae 'wifi' o no trae dispositivos BLE, también podemos
// guardar un resumen por device_id (opcional) - aquí lo ignoramos salvo por debug.

// Escribir de nuevo el archivo de forma segura
rewind($fp);
ftruncate($fp, 0);
fwrite($fp, json_encode($data, JSON_PRETTY_PRINT));
fflush($fp);
flock($fp, LOCK_UN);
fclose($fp);

// Responder con la lista de actualizados
echo json_encode([
    "status" => "OK",
    "updated_count" => count($updated),
    "updated_macs" => $updated
]);
?>