<?php date_default_timezone_set("America/Lima"); ?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard BLE+WiFi — ESP32 + AWS</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
<style>
    :root{
        --bg: #0f1724; /* deep navy background for page edges */
        --card: #ffffff;
        --muted: #6b7280;
        --accent: #2563eb; /* azul principal */
        --accent-2: #991128; /* acento secundario */
        --glass: rgba(255,255,255,0.06);
        --radius: 12px;
    }
    *{box-sizing:border-box}
    html,body{height:100%}
    body { font-family: 'Inter', system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial; margin: 0; background: linear-gradient(180deg,#eef1f5 0%, #f8fafc 60%); color: #0f1724; }

    header{
        background: linear-gradient(90deg, rgba(37,99,235,0.95), rgba(124,58,237,0.95));
        color: #fff; padding:18px 28px; display:flex; gap:16px; align-items:center; justify-content:space-between; box-shadow: 0 6px 20px rgba(2,6,23,0.18);
        border-bottom-left-radius: 18px; border-bottom-right-radius: 18px;
    }
    .brand{display:flex; gap:12px; align-items:center}
    .logo{width:46px; height:46px; background:rgba(255,255,255,0.08); border-radius:10px; display:flex; align-items:center; justify-content:center}
    .logo svg{width:28px; height:28px}
    header h1{font-size:18px;margin:0;font-weight:700;letter-spacing:0.2px}
    .sub{font-size:13px; opacity:0.9}

    .authors{font-size:13px; text-align:right; opacity:0.95}
    .authors strong{display:block}

    .container{max-width:1200px;margin:28px auto;padding:0 20px}

    /* layout */
    .grid{display:grid; grid-template-columns: 1fr 360px; gap:18px; align-items:start}
    @media (max-width:980px){.grid{grid-template-columns: 1fr;}}

    .card{background:var(--card); padding:18px; border-radius:var(--radius); box-shadow:0 8px 30px rgba(15,23,36,0.06);}
    .card h2{margin:0 0 8px; font-size:18px; display:flex; align-items:center; gap:12px}

    /* controls */
    .controls{display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin:12px 0 16px}
    .status{font-size:14px; color:var(--muted)}
    .filter, .search { padding:10px 12px; border-radius:10px; border:1px solid rgba(15,23,36,0.06); background:transparent; font-size:14px }
    .btn{padding:10px 14px;border-radius:10px;border:none;cursor:pointer;background:var(--accent);color:#fff;font-weight:600;box-shadow:0 6px 18px rgba(37,99,235,0.18)}

    /* cards small */
    .stats{display:flex; gap:12px}
    .stat{flex:1; background:linear-gradient(180deg, rgba(255,255,255,0.98), rgba(250,250,250,0.98)); padding:12px; border-radius:12px; display:flex; align-items:center; gap:12px}
    .stat .num{font-weight:700; font-size:18px}
    .stat .label{font-size:12px; color:var(--muted)}

    /* table */
    .table-wrap{overflow:auto;border-radius:10px}
    table{width:100%; border-collapse:collapse; min-width:760px}
    thead th{position:sticky; top:0; z-index:1; background:linear-gradient(90deg, #0b74ff, #6d28d9); color:white; text-align:left; padding:12px 14px; font-size:13px}
    tbody td{padding:12px 14px; border-bottom:1px solid #f1f5f9; vertical-align:middle}
    tbody tr:hover{background:linear-gradient(90deg, rgba(37,99,235,0.03), rgba(124,58,237,0.02))}

    .tag{display:inline-flex; align-items:center; gap:8px; padding:6px 10px; border-radius:999px; font-size:13px; font-weight:600}
    .tag-wifi{background:rgba(14,165,233,0.12); color:#0369a1}
    .tag-ble{background:rgba(124,58,237,0.12); color:#5b21b6}

    .muted{color:var(--muted); font-size:13px}

    footer{max-width:1200px;margin:18px auto;text-align:center;color:#6b7280;padding:20px 12px}

    /* small helpers */
    .right{text-align:right}
    .tiny{font-size:12px;color:var(--muted)}

    /* empty */
    .empty{padding:36px;text-align:center;color:var(--muted)}

    /* subtle animations */
    .pulse{animation:pulse 1.6s ease-in-out infinite}
    @keyframes pulse{0%{opacity:1}50%{opacity:0.65}100%{opacity:1}}

</style>
</head>
<body>

<header>
    <div class="brand">
        <div class="logo" aria-hidden="true">
            <!-- simple ESP-like icon -->
            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <rect x="3" y="6" width="18" height="12" rx="3" fill="white" opacity="0.14"/>
                <path d="M7 9h10M7 12h10M7 15h6" stroke="white" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <div>
            <h1>Dashboard BLE + WiFi</h1>
            <div class="sub">ESP32 — Escaneo en tiempo real • Conectado a AWS</div>
        </div>
    </div>

    <div class="authors">
        <strong>Julio César Sotelo Quispe</strong>
        <strong>Manuel Eduardo Quispe Condori</strong>
        <div class="tiny">Universidad Nacional San Antonio Abad del Cusco</div>
    </div>
</header>

<div class="container">
    <div class="grid">
        <!-- main column -->
        <div>
            <div class="card">
                <h2>Dispositivos y Redes Detectadas</h2>

                <div class="controls">
                    <div class="status" id="status">Cargando...</div>
                    <label>
                        <select id="filterType" class="filter">
                            <option value="all">Todos</option>
                            <option value="wifi">Sólo WiFi</option>
                            <option value="ble">Sólo BLE</option>
                        </select>
                    </label>
                    <input id="search" class="search" placeholder="Buscar por MAC / SSID / Nombre" />
                    <button class="btn" onclick="loadData()">Refrescar</button>
                </div>

                <div class="table-wrap card" style="padding:0;">
                    <table aria-live="polite">
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th>Identificador (MAC / BSSID)</th>
                                <th>Nombre / SSID</th>
                                <th>RSSI</th>
                                <th>Distancia</th>
                                <th>Hora (Perú)</th>
                            </tr>
                        </thead>
                        <tbody id="tbody">
                            <tr class="empty"><td colspan="6">Cargando datos…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- side column -->
        <aside>
            <div class="card">
                <h2>Resumen</h2>
                <div class="stats" style="margin-top:12px">
                    <div class="stat">
                        <div>
                            <div class="num" id="countTotal">—</div>
                            <div class="label tiny">Total detectados</div>
                        </div>
                        <div style="margin-left:auto" class="tiny">ahora</div>
                    </div>
                    <div class="stat">
                        <div>
                            <div class="num" id="countWiFi">—</div>
                            <div class="label tiny">WiFi</div>
                        </div>
                        <div style="margin-left:auto" class="tiny">redes</div>
                    </div>
                </div>
                <div style="height:12px"></div>
                <div class="stats">
                    <div class="stat">
                        <div>
                            <div class="num" id="countBLE">—</div>
                            <div class="label tiny">BLE</div>
                        </div>
                        <div style="margin-left:auto" class="tiny">periféricos</div>
                    </div>
                    <div class="stat">
                        <div>
                            <div class="num" id="lastUpdate">—</div>
                            <div class="label tiny">Última actualización</div>
                        </div>
                        <div style="margin-left:auto" class="tiny">local</div>
                    </div>
                </div>
            </div>

            <div class="card" style="margin-top:12px">
                <h2>Notas</h2>
                <div class="tiny" style="margin-top:8px;line-height:1.4">
                    • Los dispositivos WiFi detectados incluyen SSID y BSSID cuando estén disponibles.<br>
                    • RSSI y distancia son estimaciones. Use con precaución en aplicaciones críticas.<br>
                    • Actualización cada 2 segundos (configurable).
                </div>
            </div>
        </aside>
    </div>
</div>

<footer>
    Proyecto IoT – ESP32 BLE/WiFi Scanner — Julio &amp; Manuel
</footer>

<script>
async function loadData() {
    try {
        const res = await fetch("get_measurements.php");
        const statusEl = document.getElementById("status");
        statusEl.textContent = 'Actualizando…';
        if (!res.ok) {
            statusEl.textContent = "Error al obtener datos: " + res.status;
            return;
        }
        const data = await res.json();
        const tbody = document.getElementById("tbody");
        tbody.innerHTML = "";

        const filter = document.getElementById("filterType").value;
        const q = document.getElementById("search").value.trim().toLowerCase();

        let count = 0, cw=0, cb=0;
        for (const d of data) {
            if (filter !== 'all' && d.type !== filter) continue;

            const id = (d.identifier || d.id || "").toString();
            const name = (d.name || d.ssid || "").toString();
            // search
            if (q) {
                const hay = (id + ' ' + name + ' ' + (d.type||'')).toLowerCase();
                if (!hay.includes(q)) continue;
            }

            count++;
            if (d.type === 'wifi') cw++; else if (d.type === 'ble') cb++;

            const tr = document.createElement("tr");

            const typeHtml = (d.type === "wifi")
                ? '<span class="tag tag-wifi">WiFi</span>'
                : '<span class="tag tag-ble">BLE</span>';

            const rssi = (d.rssi !== undefined) ? d.rssi + " dBm" : "";
            const dist = (d.distance_m !== undefined) ? parseFloat(d.distance_m).toFixed(2) + " m" : "";
            const ts = d.timestamp || '';

            tr.innerHTML = `
                <td>${typeHtml}</td>
                <td><div style="font-family:monospace">${id}</div></td>
                <td><div>${name}</div></td>
                <td class="muted">${rssi}</td>
                <td class="muted">${dist}</td>
                <td class="tiny">${ts}</td>
            `;
            tbody.appendChild(tr);
        }

        if (count === 0) {
            tbody.innerHTML = '<tr class="empty"><td colspan="6">No se encontraron dispositivos con los filtros aplicados.</td></tr>';
        }

        document.getElementById('countTotal').textContent = count;
        document.getElementById('countWiFi').textContent = cw;
        document.getElementById('countBLE').textContent = cb;
        document.getElementById('lastUpdate').textContent = new Date().toLocaleTimeString('es-PE');

        statusEl.textContent = `Última actualización: ${new Date().toLocaleTimeString('es-PE')} — filas: ${count}`;
    } catch (err) {
        console.error(err);
        document.getElementById("status").textContent = "Error cargando datos";
    }
}

document.getElementById("filterType").addEventListener("change", loadData);
document.getElementById("search").addEventListener("input", function(){ setTimeout(loadData, 200); });
setInterval(loadData, 2000);
window.onload = loadData;
</script>

</body>
</html>
