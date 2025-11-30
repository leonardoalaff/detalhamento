<?php
// index.php
// Sistema simples para detalhista de estruturas metálicas:
// - area de lembretes (salva em data/reminders.json via AJAX -> PHP)
// - conversor polegadas <-> mm
// - tabela de materiais (busca + adicionar localStorage)
// - simbologias de solda e usinagem (SVG + explicações)
// - calculadora rápida de área de perfil retangular (útil para cortes/plano)
// - exportar lembretes em CSV
//
// Requisitos: PHP 7+, pasta data/ com permissão de escrita (opcional — será criada).
// ------------------------------------------------------------

header('Content-Type: text/html; charset=utf-8');

function ensure_data_folder() {
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    $file = $dir . '/reminders.json';
    if (!file_exists($file)) {
        file_put_contents($file, json_encode([]));
    }
}

if (php_sapi_name() !== 'cli') {
    // Apenas quando acessado via web, tratamos chamadas AJAX a /index.php?action=...
    if (isset($_GET['action'])) {
        $action = $_GET['action'];
        ensure_data_folder();
        $file = __DIR__ . '/data/reminders.json';
        // For JSON responses
        header('Content-Type: application/json; charset=utf-8');

        if ($action === 'list_reminders') {
            $data = json_decode(file_get_contents($file), true) ?: [];
            echo json_encode(['ok' => true, 'reminders' => $data]);
            exit;
        }

        if ($action === 'add_reminder') {
            $payload = json_decode(file_get_contents('php://input'), true);
            if (!$payload || !isset($payload['text'])) {
                echo json_encode(['ok' => false, 'msg' => 'Payload inválido']);
                exit;
            }
            $data = json_decode(file_get_contents($file), true) ?: [];
            $id = time() . rand(100,999);
            $item = [
                'id' => $id,
                'text' => substr(trim($payload['text']),0,1000),
                'due' => isset($payload['due']) ? $payload['due'] : null,
                'created_at' => date('c'),
                'important' => !empty($payload['important']) ? true : false
            ];
            $data[] = $item;
            file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            echo json_encode(['ok' => true, 'item' => $item]);
            exit;
        }

        if ($action === 'delete_reminder') {
            $payload = json_decode(file_get_contents('php://input'), true);
            if (!$payload || !isset($payload['id'])) {
                echo json_encode(['ok' => false, 'msg' => 'ID necessário']);
                exit;
            }
            $data = json_decode(file_get_contents($file), true) ?: [];
            $new = array_values(array_filter($data, function($it) use ($payload) { return $it['id'] !== $payload['id']; }));
            file_put_contents($file, json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'export_csv') {
            // Retorna CSV com reminders
            $data = json_decode(file_get_contents($file), true) ?: [];
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="reminders.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id','text','due','created_at','important']);
            foreach ($data as $r) {
                fputcsv($out, [$r['id'],$r['text'],$r['due'],$r['created_at'],$r['important'] ? '1' : '0']);
            }
            fclose($out);
            exit;
        }

        // Ação desconhecida
        echo json_encode(['ok' => false, 'msg' => 'Ação desconhecida']);
        exit;
    }
}

// Se chegou até aqui, exibe o HTML/JS/CSS da aplicação.
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width,initial-scale=1" />
<title>Ferramentas — Detalhista de Estruturas Metálicas</title>
<style>
    :root{
        --accent:#0b5d5d;
        --muted:#666;
        --surface:#f7f9fa;
    }
    body{font-family:Inter, "Segoe UI", Roboto, Arial; margin:0; background:var(--surface); color:#111;}
    header{background:linear-gradient(90deg,#0b5d5d22,#0b5d5d08); padding:16px 20px; display:flex; align-items:center; gap:12px;box-shadow:0 1px 0 rgba(0,0,0,0.06)}
    h1{margin:0;font-size:18px;color:var(--accent)}
    .container{max-width:1100px;margin:20px auto;padding:18px;background:white;border-radius:10px;box-shadow:0 6px 20px rgba(11,93,93,0.06)}
    .grid{display:grid;grid-template-columns:1fr 360px;gap:18px}
    .card{padding:12px;border-radius:8px;background:#fff;border:1px solid #eee}
    .tool{margin-bottom:12px}
    label{display:block;font-size:13px;color:var(--muted); margin-bottom:6px}
    input[type=text], input[type=number], input[type=date], select, textarea{width:100%;padding:8px;border-radius:6px;border:1px solid #ddd}
    button{background:var(--accent);color:white;padding:8px 12px;border-radius:6px;border:0;cursor:pointer}
    small{color:var(--muted)}
    .rem-list{max-height:320px;overflow:auto;margin-top:8px}
    .rem-item{padding:8px;border-radius:6px;border:1px solid #eee;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center}
    .flex{display:flex;gap:8px;align-items:center}
    .muted{color:var(--muted);font-size:13px}
    table{width:100%;border-collapse:collapse}
    th,td{padding:8px;border-bottom:1px solid #f0f0f0;text-align:left;font-size:14px}
    .symbol{display:flex;align-items:center;gap:8px}
    .pill{display:inline-block;padding:4px 8px;border-radius:999px;background:#f1f7f7;color:var(--accent);font-weight:600;font-size:12px}
    .search{display:flex;gap:8px}
    @media (max-width:980px){.grid{grid-template-columns:1fr;}}
</style>
</head>
<body>
<header>
    <svg width="36" height="36" viewBox="0 0 24 24" fill="none" style="flex-shrink:0">
        <rect x="2" y="2" width="20" height="20" rx="5" fill="#0b5d5d"/>
        <path d="M7 13h10M7 9h6" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/>
    </svg>
    <div>
        <h1>Kit do Detalhista — ferramentas rápidas</h1>
        <div class="muted">Conversor, lembretes, tabela de materiais e simbologias</div>
    </div>

    <h4>Meus símbolos de solda</h4>
<div id="customWeldSymbols" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px"></div>

<h4 style="margin-top:12px">Meus símbolos de usinagem</h4>
<div id="customMachSymbols" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px"></div>

<div class="tool" style="margin-top:15px">
    <label>Calculadora de peso de material</label>
    <select id="matType">
        <option value="7850">Aço carbono (7.85 g/cm³)</option>
        <option value="7800">Aço estrutural</option>
        <option value="2700">Alumínio</option>
        <option value="8900">Cobre</option>
        <option value="4500">Titânio</option>
    </select>
    <div style="display:flex;gap:6px;margin-top:6px">
        <input id="pesoL" type="number" placeholder="comprimento (mm)">
        <input id="pesoA" type="number" placeholder="largura (mm)">
        <input id="pesoE" type="number" placeholder="espessura (mm)">
        <button id="calcPeso">Calcular (kg)</button>
    </div>
    <div id="pesoResult" class="muted" style="margin-top:8px"></div>
</div>


</header>

<div class="container">


    <div class="grid">
        <main>
            <section class="card">
                <h2 style="margin:0 0 8px 0">Conversores e calculadoras rápidas</h2>
                <div class="tool">
                    <label>Conversor: polegadas ↔ milímetros</label>
                    <div style="display:flex;gap:8px">
                        <input id="inch" type="number" placeholder="polegadas" step="any" />
                        <input id="mm" type="number" placeholder="milímetros" step="any" />
                        <button id="swapConv">↔</button>
                    </div>
                    <small class="muted">Digite em um campo e o outro atualiza automaticamente. 1 in = 25.4 mm</small>
                </div>

                <div class="tool">
                    <label>Calculadora de área de seção retangular (útil para chapa)</label>
                    <div style="display:flex;gap:8px">
                        <input id="calcWidth" type="number" placeholder="largura (mm)" />
                        <input id="calcHeight" type="number" placeholder="altura (mm)" />
                        <button id="calcArea">Calcular mm²</button>
                    </div>
                    <div id="areaResult" style="margin-top:8px" class="muted"></div>
                </div>

                <hr>

                <h3 style="margin-top:12px">Tabela de materiais</h3>
                <div class="tool search">
                    <input id="matSearch" placeholder="Pesquisar (ex: S275, Aço, Inox)"/>
                    <button id="addMatBtn">Adicionar material (local)</button>
                </div>
                <div style="margin-top:8px;max-height:260px;overflow:auto">
                    <table id="materialsTable">
                        <thead><tr><th>Material</th><th>Designação</th><th>Aplicação / Observações</th></tr></thead>
                        <tbody>
                            <!-- rows inseridas por JS -->
                        </tbody>
                    </table>
                </div>

            </section>

            <section class="card" style="margin-top:14px">
                <h2 style="margin:0 0 8px 0">Simbologias — Solda & Usinagem</h2>
                <p class="muted">Tabelas com os símbolos mais usados; copie/baixe o SVG se precisar inserir em desenhos.</p>

                <h4>Simbologia de solda (comum)</h4>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-top:8px">
                    <div class="card">
                        <div class="symbol">
                            <!-- Fillet weld SVG -->
                            <svg width="64" height="40" viewBox="0 0 120 40" xmlns="http://www.w3.org/2000/svg">
                                <path d="M10 30 L110 30" stroke="#333" stroke-width="2" fill="none"/>
                                <path d="M60 30 L60 10 L100 10" stroke="#333" stroke-width="2" fill="none" stroke-dasharray="4 4"/>
                                <path d="M60 30 L60 18 Q70 14 80 18 L80 30 Z" fill="#0b5d5d22" stroke="#0b5d5d"/>
                            </svg>
                            <div>
                                <div style="font-weight:700">Fillet (Gota / Cantoneira)</div>
                                <small class="muted">Símbolo para solda de filete. Indica tamanho (ex: 6 mm) no desenho.</small>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="symbol">
                            <!-- Groove weld -->
                            <svg width="64" height="40" viewBox="0 0 120 40">
                                <path d="M10 30 L110 30" stroke="#333" stroke-width="2"/>
                                <path d="M40 30 C50 10,70 10,80 30" stroke="#0b5d5d" stroke-width="2" fill="none"/>
                            </svg>
                            <div>
                                <div style="font-weight:700">Groove (ranhura)</div>
                                <small class="muted">Solda em ranhura — especificar folga, preparação de arestas e penetração.</small>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="symbol">
                            <svg width="64" height="40" viewBox="0 0 120 40">
                                <path d="M10 10 L10 30 L110 30 L110 10 Z" stroke="#333" fill="#fff"/>
                                <circle cx="60" cy="20" r="6" stroke="#0b5d5d" fill="#0b5d5d22"/>
                            </svg>
                            <div>
                                <div style="font-weight:700">Plug/Slot</div>
                                <small class="muted">Utilizado para soldas por preenchimento em furos ou ranhuras.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <h4 style="margin-top:12px">Simbologia de usinagem / acabamento</h4>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-top:8px">
                    <div class="card">
                        <div style="display:flex;gap:8px;align-items:center">
                            <svg width="64" height="40" viewBox="0 0 120 40">
                                <path d="M20 10 L80 10" stroke="#333" stroke-width="2"/>
                                <path d="M50 10 L50 30" stroke="#333" stroke-width="2"/>
                                <path d="M40 30 L60 30" stroke="#333" stroke-width="2"/>
                            </svg>
                            <div>
                                <div style="font-weight:700">Símbolo de rugosidade</div>
                                <small class="muted">Indica acabamento superficial; ex: Ra 3.2 μm.</small>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div style="display:flex;gap:8px;align-items:center">
                            <svg width="64" height="40" viewBox="0 0 120 40">
                                <rect x="30" y="12" width="60" height="16" rx="2" stroke="#333" fill="#f3f7f7"/>
                                <path d="M40 12 L40 6 L80 6 L80 12" stroke="#333"/>
                            </svg>
                            <div>
                                <div style="font-weight:700">Tolerância geométrica</div>
                                <small class="muted">Ex.: posição, concentricidade — indicar caixa de quadro de tolerância.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <p class="muted" style="margin-top:10px">Observação: essas são representações simples para consulta rápida. Sempre verifique normas como ISO 2553 (soldagem) e normas locais para usinagem.</p>


                <!-- CONTROLE DE SIMBOLOGIAS -->
<div style="margin-top:15px">
    <button id="addSymbolBtn">➕ Adicionar nova simbologia</button>
</div>

            </section>

            <section class="card" style="margin-top:14px">
                <h2 style="margin:0 0 8px 0">Ideias adicionais úteis (já implementadas: parte)</h2>
                <ul>
                    <li>Gerador rápido de lista de corte (poderia aceitar CSV e calcular perdas).</li>
                    <li>Tabelas de pesos de perfis (você pode pedir para eu adicionar seu perfil mais usado).</li>
                    <li>Checklist de montagem — modelo editável localmente.</li>
                </ul>
                <small class="muted">Quer que eu implemente alguma dessas agora (p.ex. tabela de pesos de perfis) ? Peça direto que eu adiciono ao site.</small>
            </section>
        </main>

        <aside>
            <section class="card">
                <h3 style="margin:0 0 8px 0">Lembretes</h3>
                <form id="remForm">
                    <label>Nova nota / lembrete</label>
                    <input id="remText" type="text" placeholder="Ex: Conferir união A-B com solda fillet 6mm" required />
                    <div style="display:flex;gap:6px;margin-top:8px">
                        <input id="remDue" type="date" />
                        <label style="display:flex;align-items:center;gap:6px"><input id="remImp" type="checkbox" /> <small>Importante</small></label>
                    </div>
                    <div style="margin-top:8px;display:flex;gap:8px">
                        <button type="submit">Salvar</button>
                        <button type="button" id="exportBtn">Exportar CSV</button>
                    </div>
                </form>

                <div class="rem-list" id="remList">
                    <!-- carregado por JS -->
                </div>
                <small class="muted">Lembretes são salvos no servidor (data/reminders.json). Se o servidor não permitir escrita, o app irá usar localStorage localmente.</small>
            </section>

            <section class="card" style="margin-top:12px">
                <h3 style="margin:0 0 8px 0">Atalhos rápidos</h3>
                <div style="display:flex;flex-direction:column;gap:8px">
                    <button id="clearLocal">Limpar materiais locais</button>
                    <button id="importSample">Restaurar materiais padrão</button>
                </div>
            </section>

        </aside>
    </div>
</div>

<script>
/* ---------- Conversor polegadas <-> mm ---------- */
const inchInput = document.getElementById('inch');
const mmInput = document.getElementById('mm');
const swapBtn = document.getElementById('swapConv');
let lastChanged = null;

function toMM(inch){ return Number(inch) * 25.4; }
function toInch(mm){ return Number(mm) / 25.4; }

inchInput.addEventListener('input', e=>{
    lastChanged = 'inch';
    const v = e.target.value;
    if (v === '') { mmInput.value = ''; return; }
    mmInput.value = roundIfNeeded(toMM(v));
});
mmInput.addEventListener('input', e=>{
    lastChanged = 'mm';
    const v = e.target.value;
    if (v === '') { inchInput.value = ''; return; }
    inchInput.value = roundIfNeeded(toInch(v));
});
swapBtn.addEventListener('click', ()=>{
    const a = inchInput.value;
    inchInput.value = mmInput.value;
    mmInput.value = a;
});

function roundIfNeeded(n){
    if (!isFinite(n)) return '';
    // se for inteiro, mostra sem casas; se decimal longa, mostra 4 casas
    return Math.abs(n - Math.round(n)) < 1e-9 ? String(Math.round(n)) : Number(n).toFixed(4).replace(/\.?0+$/,'');
}

/* ---------- Calculadora de área ---------- */
document.getElementById('calcArea').addEventListener('click', ()=>{
    const w = Number(document.getElementById('calcWidth').value) || 0;
    const h = Number(document.getElementById('calcHeight').value) || 0;
    const area = w * h;
    document.getElementById('areaResult').textContent = `${area.toLocaleString('pt-BR')} mm² — (${(area/1000000).toFixed(4)} m²)`;
});

/* ---------- Materiais (tabela + busca + localStorage) ---------- */
const defaultMaterials = [
    {name:'Aço Carbono S275', code:'S275', note:'Estrutural - comum em perfis I, U, L'},
    {name:'Aço Carbono S355', code:'S355', note:'Mais resistente que S275, usado onde há maior solicitação'},
    {name:'Aço Inox AISI 304', code:'304', note:'Resistente à corrosão, uso em ambientes menos agressivos'},
    {name:'Aço Inox AISI 316', code:'316', note:'Melhor resistência à corrosão (ambientes marinhos)'},
    {name:'CHAPA ASTM A36', code:'A36', note:'Chapas gerais para fabricação'}
];

function getMaterials(){
    const key = 'materials_local_v1';
    try {
        const raw = localStorage.getItem(key);
        if (raw) return JSON.parse(raw);
    } catch(e){}
    localStorage.setItem(key, JSON.stringify(defaultMaterials));
    return defaultMaterials.slice();
}

function saveMaterials(arr){
    localStorage.setItem('materials_local_v1', JSON.stringify(arr));
}

function renderMaterials(filter=''){
    const tbody = document.querySelector('#materialsTable tbody');
    tbody.innerHTML = '';
    const mats = getMaterials().filter(m => {
        if (!filter) return true;
        const s = (m.name + ' ' + (m.code||'') + ' ' + (m.note||'')).toLowerCase();
        return s.includes(filter.toLowerCase());
    });
    if (mats.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" class="muted">Nenhum material encontrado</td></tr>';
        return;
    }
    for (const m of mats) {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td><strong>${escapeHtml(m.name)}</strong></td><td>${escapeHtml(m.code||'')}</td><td>${escapeHtml(m.note||'')}</td>`;
        tbody.appendChild(tr);
    }
}
document.getElementById('matSearch').addEventListener('input', e=> renderMaterials(e.target.value));
document.getElementById('addMatBtn').addEventListener('click', ()=>{
    const name = prompt('Nome do material (ex: Aço carbono S420):');
    if (!name) return;
    const code = prompt('Código/Designação (opcional):','');
    const note = prompt('Observação / aplicação (opcional):','');
    const arr = getMaterials();
    arr.unshift({name:name, code:code, note:note});
    saveMaterials(arr);
    renderMaterials(document.getElementById('matSearch').value);
});
document.getElementById('importSample').addEventListener('click', ()=>{
    if (!confirm('Restaurar materiais padrão? Isso substituirá os materiais locais.')) return;
    saveMaterials(defaultMaterials.slice());
    renderMaterials();
});
document.getElementById('clearLocal').addEventListener('click', ()=>{
    if (!confirm('Limpar materiais locais (localStorage)?')) return;
    localStorage.removeItem('materials_local_v1');
    renderMaterials();
});
function escapeHtml(s){ return (s+'').replace(/[&<>"']/g, c=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
renderMaterials();

/* ---------- Lembretes: AJAX para PHP (file JSON) com fallback para localStorage ---------- */
const remForm = document.getElementById('remForm');
const remList = document.getElementById('remList');
const remText = document.getElementById('remText');
const remDue = document.getElementById('remDue');
const remImp = document.getElementById('remImp');
const exportBtn = document.getElementById('exportBtn');

const serverAvailable = true; // tentaremos usar API PHP; se der erro, fallback pra localStorage

async function listReminders(){
    // tenta servidor
    try {
        const res = await fetch('?action=list_reminders');
        if (!res.ok) throw new Error('sem resposta do servidor');
        const j = await res.json();
        if (j.ok){
            renderReminders(j.reminders);
            return;
        }
    } catch(e){
        // fallback localStorage
        const arr = JSON.parse(localStorage.getItem('reminders_local_v1') || '[]');
        renderReminders(arr);
    }
}

function renderReminders(arr){
    remList.innerHTML = '';
    if (!arr.length) {
        remList.innerHTML = '<div class="muted">Nenhum lembrete</div>';
        return;
    }
    // ordenar por due (se houver) e criado
    arr.sort((a,b)=>{
        const da = a.due||a.created_at||'';
        const db = b.due||b.created_at||'';
        if (da < db) return -1; if (da>db) return 1; return 0;
    });
    for (const r of arr){
        const d = document.createElement('div');
        d.className = 'rem-item';
        const left = document.createElement('div');
        left.style.minWidth='0';
        left.innerHTML = `<div style="font-weight:600">${escapeHtml(r.text)}</div>
                          <div class="muted" style="font-size:13px">${r.due ? 'Prazo: '+r.due : ''} ${r.important ? '<span class="pill">IMPORTANTE</span>' : ''}</div>`;
        const right = document.createElement('div');
        right.className = 'flex';
        const del = document.createElement('button');
        del.textContent = 'Excluir';
        del.style.background='#c43';
        del.addEventListener('click', ()=> deleteReminder(r.id));
        right.appendChild(del);
        d.appendChild(left);
        d.appendChild(right);
        remList.appendChild(d);
    }
}

remForm.addEventListener('submit', async (ev)=>{
    ev.preventDefault();
    const text = remText.value.trim();
    if (!text) return alert('Digite o texto do lembrete');
    const due = remDue.value || null;
    const imp = remImp.checked ? 1 : 0;
    // tenta salvar no servidor
    try {
        const res = await fetch('?action=add_reminder', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({text, due, important: imp})});
        const j = await res.json();
        if (j.ok){
            remText.value=''; remDue.value=''; remImp.checked=false;
            listReminders();
            return;
        } else {
            throw new Error('erro servidor');
        }
    } catch(e){
        // fallback localStorage
        const arr = JSON.parse(localStorage.getItem('reminders_local_v1')||'[]');
        const id = Date.now() + Math.floor(Math.random()*900);
        arr.push({id: String(id), text, due, important: !!imp, created_at: new Date().toISOString()});
        localStorage.setItem('reminders_local_v1', JSON.stringify(arr));
        remText.value=''; remDue.value=''; remImp.checked=false;
        listReminders();
    }
});

async function deleteReminder(id){
    if (!confirm('Excluir lembrete?')) return;
    try {
        const res = await fetch('?action=delete_reminder', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({id})});
        const j = await res.json();
        if (j.ok){ listReminders(); return; }
        throw new Error('erro servidor');
    } catch(e){
        // fallback local
        const arr = JSON.parse(localStorage.getItem('reminders_local_v1')||'[]').filter(x=> x.id !== id);
        localStorage.setItem('reminders_local_v1', JSON.stringify(arr));
        listReminders();
    }
}

exportBtn.addEventListener('click', ()=>{
    // tenta baixar do servidor
    // se não, gera CSV local
    fetch('?action=export_csv').then(r=>{
        if (r.ok){
            // navegador baixará o CSV automaticamente por causa do header no PHP
            window.location.href = '?action=export_csv';
        } else {
            throw new Error('sem export');
        }
    }).catch(e => {
        // CSV local
        const arr = JSON.parse(localStorage.getItem('reminders_local_v1')||'[]');
        if (!arr.length) return alert('Nenhum lembrete para exportar');
        const headers = ['id','text','due','created_at','important'];
        const lines = [headers.join(',')].concat(arr.map(r => [r.id, `"${(r.text||'').replace(/"/g,'""')}"`, r.due||'', r.created_at||'', r.important ? '1' : '0'].join(',')));
        const blob = new Blob([lines.join('\n')], {type:'text/csv;charset=utf-8;'});
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a'); a.href=url; a.download = 'reminders_local.csv'; a.click(); URL.revokeObjectURL(url);
    });
});

// inicializa lista
listReminders();


/* --------- SISTEMA DE SIMBOLOGIA — adicionar/remover --------- */
let customSymbols = JSON.parse(localStorage.getItem("symbols_v1") || "[]");

function renderSymbols(){
    const containerWeld = document.querySelector("#customWeldSymbols");
    const containerMach = document.querySelector("#customMachSymbols");
    if(!containerWeld || !containerMach) return;

    containerWeld.innerHTML = "";
    containerMach.innerHTML = "";
    
    customSymbols.forEach((s,i)=>{
        const div = document.createElement("div");
        div.className="card";
        div.innerHTML = `
            <div class="symbol">
                <div style="width:60px;height:40px;border:1px solid #777;background:#eef">${s.svg}</div>
                <div>
                    <b>${s.name}</b><br>
                    <small class="muted">${s.desc}</small>
                </div>
            </div>
            <button style="margin-top:6px;background:#a00" onclick="removeSymbol(${i})">Excluir</button>
        `;
        s.type==="weld" ? containerWeld.appendChild(div) : containerMach.appendChild(div);
    });
}

function removeSymbol(i){
    customSymbols.splice(i,1);
    localStorage.setItem("symbols_v1",JSON.stringify(customSymbols));
    renderSymbols();
}

document.getElementById("calcPeso").onclick=()=>{
    const d = Number(document.getElementById("matType").value);
    const L = Number(pesoL.value)/10; // mm→cm
    const A = Number(pesoA.value)/10;
    const E = Number(pesoE.value)/10;
    
    const volume = L*A*E; // cm³
    const peso = (volume*d)/1000; // g→kg
    pesoResult.textContent = `Peso estimado: ${peso.toFixed(3)} kg`;
};


document.getElementById("addSymbolBtn").onclick=()=>{
    const type = prompt("Tipo: solda ou usinagem? (digite 'solda' ou 'usinagem')");
    if(!type) return;
    const name = prompt("Nome do símbolo:");
    if(!name) return;
    const desc = prompt("Descrição simples:");
    const svg = prompt("Cole o código SVG (apenas conteúdo interno):");

    customSymbols.unshift({type:type==="solda"?"weld":"mach",name,desc,svg});
    localStorage.setItem("symbols_v1",JSON.stringify(customSymbols));
    renderSymbols();
};

renderSymbols();


</script>
</body>
</html>
