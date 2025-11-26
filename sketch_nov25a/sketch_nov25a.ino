/*
 * ESP32 - Escáner Wi-Fi + BLE + Envío a servidor Ubuntu (unificado)
 * Manteniendo constantes y escala de distancia (división por 10)
 */

#include <WiFi.h>
#include <HTTPClient.h>
#include <BLEDevice.h>
#include <BLEScan.h>
#include <BLEAdvertisedDevice.h>
#include <math.h>

///////////////////////
// CONFIGURACIÓN WIFI
///////////////////////
const char* WIFI_SSID     = "TransicionElemento";
const char* WIFI_PASSWORD = "1997AoLF0r3v4rk1nG*";

// ---- URL del servidor Ubuntu (coloca la IP y la carpeta esp32mac) ----
const char* SERVER_URL = "http://18.218.180.54/esp32mac/save_measurement.php";

// ---- ESCANEO BLE ----
const int SCAN_TIME = 5; // segundos por barrido
BLEScan* pBLEScan;

// ---- MODELO RSSI-DISTANCIA (calibrar en práctica) ----
const float RSSI_REF = -60.0f;        // RSSI promedio a 1 m (calibrar)
const float PATH_LOSS_EXPONENT = 2.2; // n (calibrar según entorno)

/* -------------------------------------------------------------------
   estimateDistanceFromRSSI:
   Calcula la distancia en metros a partir del RSSI medido (modelo logaritmico).
   ------------------------------------------------------------------- */
float estimateDistanceFromRSSI(int rssi) {
  float exponent = (RSSI_REF - (float)rssi) / (10.0f * PATH_LOSS_EXPONENT);
  float distance = pow(10.0f, exponent);
  return distance;
}

/* ---------------------------
   Conectar a la red WiFi
   --------------------------- */
void connectWiFi() {
  if (WiFi.status() == WL_CONNECTED) return;

  Serial.printf("Conectando a WiFi SSID: %s\n", WIFI_SSID);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  int attempts = 0;
  while (WiFi.status() != WL_CONNECTED && attempts < 30) {
    delay(500);
    Serial.print(".");
    attempts++;
  }
  Serial.println();
  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("WiFi conectado.");
    Serial.print("IP local: ");
    Serial.println(WiFi.localIP());
  } else {
    Serial.println("No se pudo conectar a WiFi (se intentará en loop).");
  }
}

/* ------------------------------------------
   Escaneo WiFi -> devuelve fragmento JSON
   formato: "\"wifi\":[{...},{...}]"
   ------------------------------------------ */
String scanWiFiJSON() {
  Serial.println("\n--- Escaneando WiFi ---");

  int n = WiFi.scanNetworks(false, true);
  Serial.printf("[WiFi] Redes encontradas: %d\n", n);

  String json = "\"wifi\":[";
  for (int i = 0; i < n; i++) {
    String ssid   = WiFi.SSID(i);
    int32_t rssi  = WiFi.RSSI(i);
    int32_t ch    = WiFi.channel(i);
    wifi_auth_mode_t enc = WiFi.encryptionType(i);
    String bssid  = WiFi.BSSIDstr(i);
    float dist    = estimateDistanceFromRSSI(rssi); // distancia sin escala

    Serial.printf("%2d) SSID:%s  RSSI:%d dBm  CH:%d  ENC:%d  BSSID:%s  DIST:%.2f m\n",
                  i + 1, ssid.c_str(), rssi, ch, (int)enc, bssid.c_str(), dist);

    json += "{";
    json += "\"ssid\":\""  + ssid + "\",";
    json += "\"bssid\":\"" + bssid + "\",";
    json += "\"rssi\":"    + String(rssi) + ",";
    json += "\"channel\":" + String(ch)   + ",";
    json += "\"enc\":"     + String((int)enc) + ",";
    json += "\"dist_m\":"  + String(dist, 2);
    json += "}";

    if (i < n - 1) json += ",";
  }
  json += "]";

  WiFi.scanDelete();
  return json;
}

/* ------------------------------------------
   Helper: convierte datos manufacturer (String) a HEX
   ------------------------------------------ */
String toHex(const String& data) {
  String out;
  char buf[4];
  for (size_t i = 0; i < data.length(); i++) {
    sprintf(buf, "%02X", (uint8_t)data[i]);
    out += buf;
  }
  return out;
}

/* ------------------------------------------
   Escaneo BLE -> devuelve fragmento JSON
   formato: "\"ble\":[{...},{...}]"
   - Lee Complete Local Name (active scan)
   - Si no hay nombre, usa MAC abreviada
   - Clasificación básica por patrones
   - **Aplica división por 10 a la distancia** (como en tu versión)
   ------------------------------------------ */
String scanBLEJSON(uint32_t seconds = SCAN_TIME) {
  Serial.println("\n--- Escaneando BLE (Complete Local Name) ---");

  // Escaneo activo para intentar leer nombres completos
  pBLEScan->setActiveScan(true);
  pBLEScan->setInterval(100);
  pBLEScan->setWindow(80);

  // start() bloquea durante 'seconds'
  pBLEScan->start(seconds, false);
  BLEScanResults* results = pBLEScan->getResults();
  int n = results->getCount();

  Serial.printf("[BLE] Dispositivos encontrados: %d\n", n);

  String json = "\"ble\":[";
  for (int i = 0; i < n; i++) {
    BLEAdvertisedDevice d = results->getDevice(i);

    String mac  = d.getAddress().toString().c_str();
    int rssi    = d.getRSSI();
    float dist_raw = estimateDistanceFromRSSI(rssi); // distancia sin escala

    // ---- aplicar la corrección que ya tenias: dividir por 10
    float dist = dist_raw / 10.0f;

    // ---- Nombre (Complete Local Name) ----
    String name = d.getName().c_str();

    // ---- Si no hay nombre, usar MAC abreviada (primeros 8 chars "AA:BB:CC") ----
    if (name.length() == 0) {
      name = mac.substring(0, 8);
    }

    // ---- Clasificación básica (minima) ----
    String tipo = "Desconocido";
    String lname = name;
    lname.toLowerCase();

    if (lname.indexOf("iphone") >= 0 || lname.indexOf("ipad") >= 0 || lname.indexOf("mac") >= 0) {
      tipo = "Apple Device";
    } else if (lname.indexOf("galaxy") >= 0 || lname.indexOf("samsung") >= 0) {
      tipo = "Smartphone Samsung";
    } else if (lname.indexOf("redmi") >= 0 || lname.indexOf("mi ") >= 0 || lname.indexOf("xiaomi") >= 0) {
      tipo = "Smartphone Xiaomi";
    } else if (lname.indexOf("lenovo") >= 0) {
      tipo = "Laptop Lenovo";
    } else if (lname.indexOf("jbl") >= 0) {
      tipo = "Audífonos JBL";
    } else if (lname.indexOf("band") >= 0 || lname.indexOf("watch") >= 0) {
      tipo = "Smartband/Watch";
    } else if (lname.indexOf("phone") >= 0) {
      tipo = "Smartphone";
    }

    // ---- Manufacturer data a HEX si existe ----
    String mdHex = "";
    if (d.haveManufacturerData()) {
      String md = d.getManufacturerData().c_str();
      mdHex = toHex(md);
    }

    // ---- Service UUID si existe ----
    String serviceUUID = "";
    if (d.haveServiceUUID()) {
      serviceUUID = d.getServiceUUID().toString().c_str();
    }

    // ---- Serial print resumen ----
    Serial.printf("%2d) NAME:%s  TYPE:%s  MAC:%s  RSSI:%d  DIST:%.2f m\n",
                  i + 1,
                  name.c_str(),
                  tipo.c_str(),
                  mac.c_str(),
                  rssi,
                  dist);

    // ---- JSON del dispositivo ----
    json += "{";
    json += "\"name\":\"" + name + "\",";
    json += "\"type\":\"" + tipo + "\",";
    json += "\"mac\":\"" + mac + "\",";
    json += "\"rssi\":" + String(rssi) + ",";
    json += "\"manufacturer_data\":\"" + mdHex + "\",";
    json += "\"service_uuid\":\"" + serviceUUID + "\",";
    json += "\"dist_m\":" + String(dist, 2);
    json += "}";

    if (i < n - 1) json += ",";
  }

  json += "]";
  pBLEScan->clearResults();
  return json;
}

/* ------------------------------------------
   Enviar JSON completo al servidor
   ------------------------------------------ */
void enviarAServidor(const String& jsonBody) {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[HTTP] No hay conexión WiFi. Reintentando conexión...");
    connectWiFi();
    if (WiFi.status() != WL_CONNECTED) {
      Serial.println("[HTTP] Sigue sin conexión. No se envía.");
      return;
    }
  }

  HTTPClient http;
  http.begin(SERVER_URL);
  http.addHeader("Content-Type", "application/json");

  Serial.println("\n[HTTP] Enviando JSON al servidor...");
  Serial.println(jsonBody);

  int httpCode = http.POST(jsonBody);
  if (httpCode > 0) {
    String respuesta = http.getString();
    Serial.printf("[HTTP] Código: %d, Respuesta: %s\n", httpCode, respuesta.c_str());
  } else {
    Serial.printf("[HTTP] Error en POST: %s\n", http.errorToString(httpCode).c_str());
  }
  http.end();
}

/* -----------------------
   SETUP
   ----------------------- */
void setup() {
  Serial.begin(115200);
  delay(200);
  Serial.println("\n=== ESP32 Escáner Wi-Fi + BLE -> Servidor Ubuntu ===");

  // Conectar a WiFi (internet)
  connectWiFi();

  // Inicializar BLE
  BLEDevice::init("ESP32_BLE_Scanner");
  pBLEScan = BLEDevice::getScan();

  // Primer barrido y envío inicial
  String wifiJson = scanWiFiJSON();
  String bleJson  = scanBLEJSON(SCAN_TIME);

  // Construir JSON completo
  String json = "{";
  json += "\"device_id\":\"esp32-scanner-1\",";
  json += "\"ts_ms\":" + String(millis()) + ",";
  json += wifiJson + ",";
  json += bleJson;
  json += "}";

  // Enviar a servidor
  enviarAServidor(json);
}

/* -----------------------
   LOOP: repetir cada 30 s
   ----------------------- */
void loop() {
  static unsigned long t0 = 0;
  if (millis() - t0 > 30000) {   // 30 000 ms = 30 s
    t0 = millis();

    String wifiJson = scanWiFiJSON();
    String bleJson  = scanBLEJSON(SCAN_TIME);

    String json = "{";
    json += "\"device_id\":\"esp32-scanner-1\",";
    json += "\"ts_ms\":" + String(millis()) + ",";
    json += wifiJson + ",";
    json += bleJson;
    json += "}";

    enviarAServidor(json);
  }
}
