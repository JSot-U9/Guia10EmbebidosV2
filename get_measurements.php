<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Zona horaria Perú
date_default_timezone_set("America/Lima");

$DEBUG_FILE = __DIR__ . "/debug_last_post.txt";
$DB_FILE = __DIR__ . "/measurements.json";

// Resultado por defecto
$devices = [];

// Primero intentamos leer debug_last_post.txt
if (file_exists($DEBUG_FILE)) {
    $raw = file_get_contents($DEBUG_FILE);
    $debug = json_decode($raw, true);

    if (is_array($debug)) {
        $now_ts = date("Y-m-d H:i:s");

        // Manejar WIFI
        if (isset($debug['wifi']) && is_array($debug['wifi'])) {
            foreach ($debug['wifi'] as $w) {
                // Normalizar campos
                $bssid = isset($w['bssid']) ? strtoupper($w['bssid']) : null;
                $ssid  = isset($w['ssid']) ? $w['ssid'] : "";
                $rssi  = isset($w['rssi']) ? intval($w['rssi']) : 0;
                $dist  = 0.0;
                if (isset($w['dist_m'])) $dist = floatval($w['dist_m']);
                elseif (isset($w['distance_m'])) $dist = floatval($w['distance_m']);

                $id = $bssid ?? uniqid("wifi_");

                $devices[] = [
                    "id" => $id,
                    "type" => "wifi",
                    "identifier" => $bssid ?? $id,
                    "name" => ($ssid !== "" ? $ssid : ($bssid ?? $id)),
                    "rssi" => $rssi,
                    "distance_m" => $dist,
                    "extra" => [
                        "channel" => $w['channel'] ?? null,
                        "enc" => $w['enc'] ?? null
                    ],
                    "timestamp" => $now_ts
                ];
            }
        }

        // Manejar BLE
        if (isset($debug['ble']) && is_array($debug['ble'])) {
            foreach ($debug['ble'] as $b) {
                $mac = isset($b['mac']) ? strtoupper($b['mac']) : null;
                $name = isset($b['name']) ? $b['name'] : "";
                $rssi = isset($b['rssi']) ? intval($b['rssi']) : 0;
                $dist = 0.0;
                if (isset($b['dist_m'])) $dist = floatval($b['dist_m']);
                elseif (isset($b['distance_m'])) $dist = floatval($b['distance_m']);

                $id = $mac ?? uniqid("ble_");

                // Si no hay nombre, usar abreviatura de MAC
                if ($name === "" && $mac !== null) {
                    $name = substr($mac, 0, 8);
                } elseif ($name === "") {
                    $name = $id;
                }

                $devices[] = [
                    "id" => $id,
                    "type" => "ble",
                    "identifier" => $mac ?? $id,
                    "name" => $name,
                    "rssi" => $rssi,
                    "distance_m" => $dist,
                    "extra" => [
                        "manufacturer_data" => $b['manufacturer_data'] ?? "",
                        "service_uuid" => $b['service_uuid'] ?? ""
                    ],
                    "timestamp" => $now_ts
                ];
            }
        }
    } // end is_array debug
}

// Si no existe debug_last_post o está vacío, como fallback podemos leer measurements.json
if (empty($devices) && file_exists($DB_FILE)) {
    $raw2 = file_get_contents($DB_FILE);
    $stored = json_decode($raw2, true);
    if (is_array($stored)) {
        foreach ($stored as $entry) {
            // cada entry es esperado con deviceMac, name, rssi, distance_m, timestamp
            $devices[] = [
                "id" => $entry['deviceMac'] ?? uniqid("m_"),
                "type" => "ble",
                "identifier" => $entry['deviceMac'] ?? "",
                "name" => $entry['name'] ?? "",
                "rssi" => isset($entry['rssi']) ? intval($entry['rssi']) : 0,
                "distance_m" => isset($entry['distance_m']) ? floatval($entry['distance_m']) : 0.0,
                "extra" => [],
                "timestamp" => $entry['timestamp'] ?? date("Y-m-d H:i:s")
            ];
        }
    }
}

// Ordenar por distance_m asc (los más cercanos primero)
usort($devices, function($a, $b){
    return ($a['distance_m'] ?? 0.0) <=> ($b['distance_m'] ?? 0.0);
});

echo json_encode($devices, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);