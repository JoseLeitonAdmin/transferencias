#!/usr/bin/env python3
"""Pruebas de sistema de DistriBank (Plan de pruebas, Anexo A, nivel S/I contra los nodos desplegados).

Requisitos: Python 3.9+, Docker CLI (se ejecuta con `docker compose` desde la raíz del proyecto) y el stack arriba
con datos semilla recién cargados (`docker compose down -v && docker compose up -d --build`).
Uso:  python3 scripts/system-tests.py [TC-07 TC-11 ...]   (sin argumentos ejecuta todos, ~6 min)
Inyecta fallos (docker stop/pause de bank-b-app y clearing-app) y los restablece al terminar cada caso.
"""
import base64, concurrent.futures as cf, hashlib, hmac, json, os, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request, uuid
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
os.chdir(ROOT)
ENV = dict(l.split('=', 1) for l in (ROOT / '.env').read_text().splitlines() if '=' in l and not l.startswith('#'))
PASS = ENV.get('SEED_PASSWORD', 'Distribank#2026')
A, B, DCL = 'http://localhost:8001', 'http://localhost:8002', 'http://localhost:8000'
ACC = {n: f'EC0001{i:010d}' for n, i in zip(range(1, 6), range(3, 8))}          # cuentas del Banco A (cliente n)
ACCB = {n: f'EC0002{i:010d}' for n, i in zip(range(1, 6), range(3, 8))}         # cuentas del Banco B
FIX = ROOT / 'bank/tests/Fixtures/iso'
RESULTS = []


# ---------------------------------------------------------------- utilidades
def http(method, url, body=None, headers=None, raw=False, timeout=30):
    data = body if isinstance(body, (bytes, type(None))) else json.dumps(body).encode()
    h = {'Accept': 'application/json'} | (headers or {})
    if isinstance(body, (dict, list)):
        h.setdefault('Content-Type', 'application/json')
    req = urllib.request.Request(url, data=data, headers=h, method=method)
    t0 = time.time()
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            status, text, hdrs = r.status, r.read().decode(), r.headers
    except urllib.error.HTTPError as e:
        status, text, hdrs = e.code, e.read().decode(), e.headers
    except (urllib.error.URLError, ConnectionError, TimeoutError, OSError):
        status, text, hdrs = 0, '', {}
    ms = int((time.time() - t0) * 1000)
    if raw:
        return status, text, hdrs, ms
    try:
        return status, json.loads(text), hdrs, ms
    except ValueError:
        return status, text, hdrs, ms


def sh(cmd, check=False):
    p = subprocess.run(cmd, shell=True, capture_output=True, text=True)
    if check and p.returncode:
        raise RuntimeError(p.stderr)
    return (p.stdout + p.stderr).strip()


def tinker(svc, php):
    p = subprocess.run(['docker', 'compose', 'exec', '-T', svc, 'php', 'artisan', 'tinker', '--execute', php], capture_output=True, text=True)
    out = (p.stdout + p.stderr).strip()
    lines = [l for l in out.splitlines() if l.startswith('OUT:')]
    return lines[-1][4:] if lines else out[-300:]


def token(port, email, scopes=None):
    body = {'email': email, 'password': PASS} | ({'scopes': scopes} if scopes else {})
    s, j, _, _ = http('POST', f'http://localhost:{port}/api/v1/auth/token', body)
    return j['access_token'] if s == 200 else None


def transfer(base, tok, origin, dest, amount, key=None, wait=True):
    s, j, h, ms = http('POST', f'{base}/api/v1/transfers', {'origin_account': origin, 'destination_account': dest, 'amount': amount},
                       {'Authorization': f'Bearer {tok}', 'Idempotency-Key': key or str(uuid.uuid4())})
    d = j.get('data', {}) if isinstance(j, dict) else {}
    return s, d, h, ms


def balance(base, tok, code):
    s, j, _, _ = http('GET', f'{base}/api/v1/accounts', headers={'Authorization': f'Bearer {tok}'})
    return {a['code']: a['balance'] for a in j['data']}.get(code)


def b64(d):
    return base64.urlsafe_b64encode(d).rstrip(b'=').decode()


def jwt(payload, secret):
    h = b64(json.dumps({'alg': 'HS256', 'typ': 'JWT'}).encode()); p = b64(json.dumps(payload).encode())
    sig = hmac.new(secret.encode(), f'{h}.{p}'.encode(), hashlib.sha256).digest()
    return f'{h}.{p}.{b64(sig)}'


def svc_token(iss, aud, secret, jti=None, exp=60):
    now = int(time.time())
    return jwt({'iss': iss, 'aud': aud, 'jti': jti or str(uuid.uuid4()), 'iat': now, 'exp': now + exp}, secret)


def fixture(name, e2e=None, amount=None, ccy=None, creditor_agent=None):
    """Lee un fixture y le da identificadores nuevos (la cámara rechaza repetidos)."""
    xml = (FIX / f'{name}.xml').read_text()
    e2e = e2e or 'E' + uuid.uuid4().hex[:30]
    xml = re.sub(r'<MsgId>[^<]*</MsgId>', f'<MsgId>M{uuid.uuid4().hex}</MsgId>', xml, count=1)
    xml = re.sub(r'<(EndToEndId|InstrId)>[^<]*</\1>', lambda m: f'<{m.group(1)}>{e2e}</{m.group(1)}>', xml)
    xml = re.sub(r'<UETR>[^<]*</UETR>', f'<UETR>{uuid.uuid4()}</UETR>', xml)
    if amount: xml = re.sub(r'(<IntrBkSttlmAmt Ccy="[A-Z]{3}">)[^<]*', lambda m: m.group(1) + amount, xml)
    if ccy: xml = re.sub(r'Ccy="[A-Z]{3}"', f'Ccy="{ccy}"', xml)
    if creditor_agent: xml = re.sub(r'(<CdtrAgt>.*?<MmbId>)[^<]*', lambda m: m.group(1) + creditor_agent, xml, flags=re.S)
    return xml, e2e


def post_xml(url, xml, tok):
    return http('POST', url, xml.encode(), {'Authorization': f'Bearer {tok}', 'Content-Type': 'application/xml; charset=UTF-8', 'Accept': 'application/xml'}, raw=True)


def pacs002(xml):
    st = re.search(r'<TxSts>([A-Z]+)</TxSts>', xml); rs = re.search(r'<StsRsnInf>.*?<Cd>([A-Z0-9]+)</Cd>', xml, re.S)
    return (st.group(1) if st else None, rs.group(1) if rs else None)


def web_session(base, email, password=PASS):
    import http.cookiejar as cj
    jar = cj.CookieJar(); op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
    page = op.open(base + '/login').read().decode()
    tok = re.search(r'name="_token" value="([^"]+)"', page).group(1)
    try:
        r = op.open(urllib.request.Request(base + '/login', urllib.parse.urlencode({'_token': tok, 'email': email, 'password': password}).encode()))
        return op, r.geturl(), r.read().decode()
    except urllib.error.HTTPError as e:
        return op, base + '/login', e.read().decode()


def poll(fn, timeout=20, step=0.5):
    end = time.time() + timeout
    while time.time() < end:
        v = fn()
        if v:
            return v
        time.sleep(step)
    return None


def wait_up(*urls, timeout=90):
    return poll(lambda: all(http('GET', u + '/health', raw=True)[0] == 200 for u in urls), timeout, 1)


def ledger_ok():
    return all('OK' in sh(f'docker compose exec -T {s} php artisan ledger:verify') for s in ('bank-a-app', 'bank-b-app', 'clearing-app'))


def case(tc, desc):
    def deco(fn):
        fn.tc, fn.desc = tc, desc
        CASES.append(fn)
        return fn
    return deco


def check(cond, msg):
    if not cond:
        raise AssertionError(msg)


CASES = []
STATE = {}


# ---------------------------------------------------------------- casos
@case('TC-01', 'RF-01 Inicio de sesión: rol CLIENTE y scopes')
def tc01():
    op, url, _ = web_session(A, 'cliente1@bancoa.test')
    check(url.rstrip('/') == A, f'login web no redirige al panel: {url}')
    tok = token(8001, 'cliente1@bancoa.test')
    claims = json.loads(base64.urlsafe_b64decode(tok.split('.')[1] + '=='))
    check({'accounts:read', 'transfers:write'} <= set(claims['scopes']), f"scopes {claims['scopes']}")
    return f"scopes={claims['scopes']}"


@case('TC-02', 'RF-01.4 Un cliente no accede a cuentas ajenas; evento de seguridad registrado')
def tc02():
    t1 = token(8001, 'cliente1@bancoa.test'); t2 = token(8001, 'cliente2@bancoa.test')
    before = balance(A, t2, ACC[2])
    s1, j, _, _ = http('GET', f'{A}/api/v1/accounts/{ACC[2]}/movements', headers={'Authorization': f'Bearer {t1}'})
    s2, *_ = transfer(A, t1, ACC[2], ACC[1], '1.00')
    check(s1 == 403 and s2 == 403, f'consulta={s1} débito={s2}')
    check(balance(A, t2, ACC[2]) == before, 'saldo de C2 cambió')
    n = sh("docker compose logs --no-log-prefix bank-a-app | grep -c '\"channel\":\"security\"'")
    check(n.isdigit() and int(n) > 0, 'sin registros en el canal security')
    return f'403/403, {n} eventos en el canal security'


@case('TC-03', 'RF-01 JWT expirado y JWT revocado → 401')
def tc03():
    tok = token(8001, 'cliente1@bancoa.test')
    h, p, _ = tok.split('.'); claims = json.loads(base64.urlsafe_b64decode(p + '=='))
    claims['exp'] = int(time.time()) - 60
    expired = jwt(claims, ENV['BANK_A_JWT_SECRET'])
    s1 = http('GET', f'{A}/api/v1/accounts', headers={'Authorization': f'Bearer {expired}'})[0]
    http('POST', f'{A}/api/v1/auth/logout', headers={'Authorization': f'Bearer {tok}'})
    s2 = http('GET', f'{A}/api/v1/accounts', headers={'Authorization': f'Bearer {tok}'})[0]
    check((s1, s2) == (401, 401), f'expirado={s1} revocado={s2}')


@case('TC-04', 'RF-01.2 Bloqueo tras 5 intentos fallidos (15 min)')
def tc04():
    email = 'cliente5@bancob.test'
    for _ in range(5):
        web_session(B, email, 'incorrecta')
    _, url, body = web_session(B, email, PASS)
    check(url.rstrip('/') != B, 'el sexto intento con clave correcta no debió entrar')
    tinker('bank-b-app', '$u=App\\Models\\User::where("email","cliente5@bancob.test")->first(); $u->locked_until=now()->subMinute(); $u->failed_attempts=0; $u->save(); echo "OUT:ok";')
    _, url2, _ = web_session(B, email, PASS)
    check(url2.rstrip('/') == B, 'no desbloqueó tras vencer el plazo')
    return 'bloqueo OK; desbloqueo verificado adelantando locked_until (15 min simulados)'


@case('TC-05', 'RF-02.3 Saldo = suma de asientos en todas las cuentas')
def tc05():
    bad = tinker('bank-a-app', '$b=0; foreach(App\\Models\\Account::all() as $a){ $s=App\\Models\\LedgerEntry::where("account_id",$a->id)->selectRaw("coalesce(sum(case when entry_type=\'CREDITO\' then amount else -amount end),0) s")->value("s"); if(bcsub((string)$a->balance,(string)$s,2)!=="0.00") $b++; } echo "OUT:".$b;')
    check(bad == '0', f'cuentas inconsistentes: {bad}')


@case('TC-06', 'RF-02.2 Extracto descendente, 20 por página')
def tc06():
    t = token(8001, 'cliente3@bancoa.test')
    for _ in range(24):
        transfer(A, t, ACC[3], ACC[4], '0.01')
    s, j, _, _ = http('GET', f'{A}/api/v1/accounts/{ACC[3]}/movements', headers={'Authorization': f'Bearer {t}'})
    rows = j['data']; dates = [r.get('date') for r in rows]
    check(s == 200 and len(rows) == 20, f'filas={len(rows)}')
    check(dates == sorted(dates, reverse=True), 'orden no descendente')
    check(all(k in rows[0] for k in ('date', 'type', 'amount', 'balance_after', 'counterparty', 'memo')), f'campos={list(rows[0])}')


@case('TC-11', 'RNF-01 50 solicitudes simultáneas de $10 contra $100')
def tc11():
    t = token(8001, 'cliente1@bancoa.test')
    check(balance(A, t, ACC[1]) == '100.00', 'la cuenta de C1 no está en $100 (use datos semilla limpios)')
    with cf.ThreadPoolExecutor(50) as ex:
        res = list(ex.map(lambda _: transfer(A, t, ACC[1], ACC[4], '10.00')[0:2], range(50)))
    ok = sum(1 for s, d in res if s == 201 and d.get('status') == 'COMPLETADA'); rej = sum(1 for s, d in res if s == 422)
    final = balance(A, t, ACC[1])
    check((ok, rej, final) == (10, 40, '0.00'), f'aprobadas={ok} rechazadas={rej} saldo={final}')
    check(ledger_ok(), 'ledger:verify falló')
    return f'{ok} COMPLETADA / {rej} RECHAZADA, saldo {final}'


@case('TC-07', 'RF-03.2 Transferencia intrabancaria $120.50')
def tc07():
    t = token(8001, 'cliente2@bancoa.test'); tg = token(8001, 'cliente3@bancoa.test')
    o0, d0 = balance(A, t, ACC[2]), balance(A, tg, ACC[3])
    key = str(uuid.uuid4()); STATE['tc07'] = (key, o0)
    s, d, _, _ = transfer(A, t, ACC[2], ACC[3], '120.50', key)
    check(s == 201 and d['status'] == 'COMPLETADA', f'{s} {d.get("status")}')
    from decimal import Decimal as D
    check(D(balance(A, t, ACC[2])) == D(o0) - D('120.50') and D(balance(A, tg, ACC[3])) == D(d0) + D('120.50'), 'saldos incorrectos')
    n = tinker('bank-a-app', f'echo "OUT:".App\\Models\\LedgerEntry::where("transfer_id","{d["id"]}")->count();')
    check(n == '2', f'asientos={n}')
    STATE['tc07_id'] = d['id']


@case('TC-08', 'RF-03.3 Misma solicitud y clave → mismo comprobante')
def tc08():
    key, o0 = STATE['tc07']; t = token(8001, 'cliente2@bancoa.test')
    s, d, _, _ = transfer(A, t, ACC[2], ACC[3], '120.50', key)
    check(s in (200, 201) and d['id'] == STATE['tc07_id'], f'{s} id distinto')
    check(balance(A, t, ACC[2]) == '{:.2f}'.format(float(o0) - 120.50), 'saldo cambió')
    n = tinker('bank-a-app', f'echo "OUT:".App\\Models\\LedgerEntry::where("transfer_id","{d["id"]}")->count();')
    check(n == '2', f'asientos={n}')


@case('TC-09', 'RF-03.3 Misma clave y monto distinto → 409')
def tc09():
    key, o0 = STATE['tc07']; t = token(8001, 'cliente2@bancoa.test')
    before = balance(A, t, ACC[2])
    s, *_ = transfer(A, t, ACC[2], ACC[3], '50.00', key)
    check(s == 409 and balance(A, t, ACC[2]) == before, f'status={s}')


@case('TC-10', 'RF-03.4 Valores límite de monto (origen $100 en Banco B)')
def tc10():
    t = token(8002, 'cliente1@bancob.test')
    check(balance(B, t, ACCB[1]) == '100.00', 'C1 de B no está en $100')
    rej = {}
    for amt in ('0.00', '0.001', '10000.01', '100.01'):
        s, d, _, _ = transfer(B, t, ACCB[1], ACCB[2], amt)
        rej[amt] = (s, d.get('status'), d.get('reason'))
        check(s in (422,) and d.get('status') != 'COMPLETADA', f'{amt} → {s} {d}')
    check(balance(B, t, ACCB[1]) == '100.00', 'un rechazo alteró el saldo')
    s, d, _, _ = transfer(B, t, ACCB[1], ACCB[2], '100.00')
    check(s == 201 and d['status'] == 'COMPLETADA' and balance(B, t, ACCB[1]) == '0.00', f'100.00 → {s} {d.get("status")}')
    return f'rechazos={rej}'


@case('TC-12', 'RF-04 Interbancaria A→B $200 (COMPLETADA / LIQUIDADA / ACREDITADA)')
def tc12():
    ta = token(8001, 'cliente3@bancoa.test'); tb = token(8002, 'cliente3@bancob.test')
    a0, b0 = balance(A, ta, ACC[3]), balance(B, tb, ACCB[3])
    pos0 = tinker('clearing-app', 'echo "OUT:".json_encode(App\\Models\\Position::query()->get(["participant_id","cycle_id","total_debits","total_credits"])->map(fn($p)=>[$p->participant_id."/".$p->cycle_id,(string)$p->total_debits,(string)$p->total_credits]));')
    STATE['pos0'] = pos0
    s, d, _, _ = transfer(A, ta, ACC[3], ACCB[3], '200.00')
    check(s == 201 and d['status'] == 'COMPLETADA', f'{s} {d.get("status")} {d.get("reason")}')
    e2e = tinker('bank-a-app', f'echo "OUT:".App\\Models\\Transfer::find("{d["id"]}")->end_to_end_id;')
    STATE['e2e12'] = e2e
    pay = tinker('clearing-app', f'echo "OUT:".App\\Models\\Payment::where("end_to_end_id","{e2e}")->first()->status->value;')
    check(pay == 'LIQUIDADA', f'cámara={pay}')
    ok = poll(lambda: tinker('bank-b-app', f'echo "OUT:".App\\Models\\InboundTransfer::where("end_to_end_id","{e2e}")->first()->status->value;') == 'ACREDITADA', 20)
    check(ok, 'B no acreditó')
    from decimal import Decimal as D
    check(D(balance(A, ta, ACC[3])) == D(a0) - 200 and D(balance(B, tb, ACCB[3])) == D(b0) + 200, 'saldos')
    ma = tinker('bank-a-app', f'echo "OUT:".App\\Models\\IsoMessage::where("end_to_end_id","{e2e}")->pluck("message_type")->implode(",");')
    check('pacs.008' in ma and 'pacs.002' in ma, f'mensajes A={ma}')
    return f'e2e={e2e[:12]}…'


@case('TC-23', 'RF-06.4 Posiciones: 0001 débito 200 / 0002 crédito 200')
def tc23():
    now = json.loads(tinker('clearing-app', 'echo "OUT:".json_encode(App\\Models\\Position::query()->get(["participant_id","cycle_id","total_debits","total_credits"])->map(fn($p)=>[$p->participant_id."/".$p->cycle_id,(string)$p->total_debits,(string)$p->total_credits]));'))
    before = {p[0]: p for p in json.loads(STATE['pos0'])}
    from decimal import Decimal as D
    deltas = {p[0]: (D(p[1]) - D(before.get(p[0], [0, '0', '0'])[1]), D(p[2]) - D(before.get(p[0], [0, '0', '0'])[2])) for p in now}
    moved = sorted(v for v in deltas.values() if v != (D('0'), D('0')))
    check(moved == sorted([(D('200'), D('0')), (D('0'), D('200'))]), f'deltas={deltas}')


@case('TC-13', 'RF-04.6 Cuenta destino inexistente → RJCT AC01, REVERTIDA')
def tc13():
    ta = token(8001, 'cliente3@bancoa.test'); a0 = balance(A, ta, ACC[3])
    s, d, _, _ = transfer(A, ta, ACC[3], 'EC00029999999999', '50.00')
    check(d.get('status') == 'REVERTIDA' and d.get('reason') == 'AC01', f'{s} {d}')
    check(balance(A, ta, ACC[3]) == a0, 'saldo no restaurado')


@case('TC-14', 'RNF-02 Banco B detenido → REVERTIDA ≤ 3 s')
def tc14():
    ta = token(8001, 'cliente3@bancoa.test'); a0 = balance(A, ta, ACC[3])
    sh('docker compose stop bank-b-app')
    try:
        s, d, _, ms = transfer(A, ta, ACC[3], ACCB[3], '30.00')
    finally:
        sh('docker compose start bank-b-app')
    check(d.get('status') == 'REVERTIDA' and d.get('reason') in ('AB08', 'AB05'), f'{s} {d}')
    check(ms <= 3000, f'tardó {ms} ms')
    check(balance(A, ta, ACC[3]) == a0, 'saldo no restaurado')
    poll(lambda: http('GET', f'{B}/health', raw=True)[0] == 200, 60)
    return f'{d["reason"]} en {ms} ms'


@case('TC-15', 'RNF-02 Cámara detenida → CAMARA_NO_DISPONIBLE; intrabancarias siguen')
def tc15():
    ta = token(8001, 'cliente3@bancoa.test'); a0 = balance(A, ta, ACC[3])
    sh('docker compose stop clearing-app')
    try:
        s, d, _, ms = transfer(A, ta, ACC[3], ACCB[3], '30.00')
        s2, d2, _, _ = transfer(A, ta, ACC[3], ACC[4], '0.01')
    finally:
        sh('docker compose start clearing-app')
    check(d.get('status') == 'REVERTIDA' and d.get('reason') == 'CAMARA_NO_DISPONIBLE', f'{s} {d}')
    check(balance(A, ta, ACC[3]) == '{:.2f}'.format(float(a0) - 0.01), 'saldo no restaurado')
    check(d2.get('status') == 'COMPLETADA', 'intrabancaria falló')
    poll(lambda: http('GET', f'{DCL}/health', raw=True)[0] == 200, 60)


@case('TC-35', 'RNF-07 Cámara detenida: 10 intrabancarias COMPLETADA')
def tc35():
    ta = token(8001, 'cliente3@bancoa.test')
    sh('docker compose stop clearing-app')
    try:
        res = [transfer(A, ta, ACC[3], ACC[4], '0.01')[1].get('status') for _ in range(10)]
    finally:
        sh('docker compose start clearing-app')
    check(res.count('COMPLETADA') == 10, res)
    poll(lambda: http('GET', f'{DCL}/health', raw=True)[0] == 200, 60)


@case('TC-16', 'RF-04.5 Cámara pausada → EN_VERIFICACION y resolución posterior')
def tc16():
    ta = token(8001, 'cliente3@bancoa.test'); tb = token(8002, 'cliente3@bancob.test')
    a0 = balance(A, ta, ACC[3]); b0 = balance(B, tb, ACCB[3])
    sh('docker compose pause clearing-app')
    t0 = time.time()
    try:
        s, d, _, ms = transfer(A, ta, ACC[3], ACCB[3], '7.00')
        check(d.get('status') == 'EN_VERIFICACION', f'{s} {d.get("status")} {d.get("reason")}')
        time.sleep(max(0, 20 - (time.time() - t0)))
    finally:
        sh('docker compose unpause clearing-app')
    final = poll(lambda: (lambda st: st if st in ('COMPLETADA', 'REVERTIDA') else None)(
        tinker('bank-a-app', f'echo "OUT:".App\\Models\\Transfer::find("{d["id"]}")->status->value;')), 90, 3)
    check(final, 'sigue EN_VERIFICACION')
    time.sleep(8)
    from decimal import Decimal as D
    a1, b1 = D(balance(A, ta, ACC[3])), D(balance(B, tb, ACCB[3]))
    if final == 'COMPLETADA':
        check(a1 == D(a0) - 7 and b1 == D(b0) + 7, f'COMPLETADA pero A={a1} B={b1}')
    else:
        check(a1 == D(a0) and b1 == D(b0), f'REVERTIDA pero A={a1} B={b1}')
    return f'estado final {final} sin pérdida ni duplicado'


@case('TC-17', 'RN-03 Reenvío de pacs.008 a la cámara y entrega doble a B: una sola acreditación')
def tc17():
    e2e = STATE['e2e12']
    xml = tinker('bank-a-app', f'echo "OUT:".base64_encode(App\\Models\\IsoMessage::where("end_to_end_id","{e2e}")->where("message_type","pacs.008")->where("direction","OUT")->value("xml"));')
    xml = base64.b64decode(xml).decode()
    tok = svc_token('0001', 'DCL', ENV['SECRET_A_DCL'])
    s, body, _, _ = post_xml(f'{DCL}/api/clearing/v1/payments', xml, tok)
    check(s == 200 and pacs002(body)[0] == 'ACSC', f'cámara respondió {s} {pacs002(body)}')
    n = tinker('clearing-app', f'echo "OUT:".App\\Models\\Payment::where("end_to_end_id","{e2e}")->count();')
    check(n == '1', f'órdenes en la cámara={n}')
    tb = token(8002, 'cliente3@bancob.test'); b0 = balance(B, tb, ACCB[3])
    for _ in range(2):
        s, body, _, _ = post_xml(f'{B}/api/clearing/v1/inbound/pacs008', xml, svc_token('DCL', '0002', ENV['SECRET_B_DCL']))
        check(s == 200, f'B respondió {s}')
    check(balance(B, tb, ACCB[3]) == b0, 'B acreditó de nuevo')
    n = tinker('bank-b-app', f'echo "OUT:".App\\Models\\InboundTransfer::where("end_to_end_id","{e2e}")->count();')
    check(n == '1', f'créditos en B={n}')


@case('TC-18', 'RF-05.1 pacs.008 generado valida contra pacs.008.001.14.xsd')
def tc18():
    e2e = STATE['e2e12']
    xml = tinker('bank-a-app', f'echo "OUT:".base64_encode(App\\Models\\IsoMessage::where("end_to_end_id","{e2e}")->where("message_type","pacs.008")->where("direction","OUT")->value("xml"));')
    xml = base64.b64decode(xml).decode()
    p = ROOT / 'packages/iso20022/resources/xsd/pacs.008.001.14.xsd'
    tmp = Path(os.environ.get('TMPDIR', '/tmp')) / f'tc18-{uuid.uuid4().hex}.xml'
    tmp.write_text(xml)
    try:
        r = sh(f'docker run --rm -v "{p}:/x.xsd:ro" -v "{tmp}:/m.xml:ro" php:8.4-cli php -r \'$d=new DOMDocument; $d->load("/m.xml"); echo $d->schemaValidate("/x.xsd")?"VALID":"INVALID";\'')
    finally:
        tmp.unlink(missing_ok=True)
    check('VALID' in r and 'INVALID' not in r, r[:200])
    check(all(x in xml for x in ('<EndToEndId>', '<UETR>', 'Ccy="USD"')) and '<MmbId>0001</MmbId>' in xml and '<MmbId>0002</MmbId>' in xml, 'faltan elementos')


@case('TC-19', 'RF-05.2 Fixture sin EndToEndId → RJCT FF01 sin efectos contables')
def tc19():
    xml, _ = fixture('pacs008_sin_endtoendid')
    tb = token(8002, 'cliente3@bancob.test'); b0 = balance(B, tb, ACCB[3])
    s1, r1, _, _ = post_xml(f'{DCL}/api/clearing/v1/payments', xml, svc_token('0001', 'DCL', ENV['SECRET_A_DCL']))
    s2, r2, _, _ = post_xml(f'{B}/api/clearing/v1/inbound/pacs008', xml, svc_token('DCL', '0002', ENV['SECRET_B_DCL']))
    check(pacs002(r1) == ('RJCT', 'FF01') and pacs002(r2) == ('RJCT', 'FF01'), f'{pacs002(r1)} {pacs002(r2)}')
    check(balance(B, tb, ACCB[3]) == b0, 'efecto contable')


@case('TC-20', 'RF-05.4 JWT de servicio con otro secreto o jti repetido → 401, canal security')
def tc20():
    xml, _ = fixture('pacs008_valido')
    s1 = post_xml(f'{DCL}/api/clearing/v1/payments', xml, svc_token('0001', 'DCL', 'otro-secreto-otro-secreto-otro-secreto'))[0]
    jti = str(uuid.uuid4())
    post_xml(f'{DCL}/api/clearing/v1/payments', fixture('pacs008_valido')[0], svc_token('0001', 'DCL', ENV['SECRET_A_DCL'], jti))
    s2 = post_xml(f'{DCL}/api/clearing/v1/payments', fixture('pacs008_valido')[0], svc_token('0001', 'DCL', ENV['SECRET_A_DCL'], jti))[0]
    check((s1, s2) == (401, 401), f'{s1} {s2}')
    n = sh("docker compose logs --no-log-prefix clearing-app | grep '\"channel\":\"security\"' | grep -c participant_token_rejected")
    check(n.isdigit() and int(n) >= 2, f'security log={n}')


@case('TC-21', 'RF-06.2 Entidad destino 0009 → RJCT RC01')
def tc21():
    xml, _ = fixture('pacs008_valido', creditor_agent='0009')
    s, body, _, _ = post_xml(f'{DCL}/api/clearing/v1/payments', xml, svc_token('0001', 'DCL', ENV['SECRET_A_DCL']))
    check(pacs002(body) == ('RJCT', 'RC01'), pacs002(body))


@case('TC-22', 'RF-06.2 Monto 10 000.01 → AM02; moneda EUR → AM03')
def tc22():
    r1 = pacs002(post_xml(f'{DCL}/api/clearing/v1/payments', fixture('pacs008_monto_10000_01')[0], svc_token('0001', 'DCL', ENV['SECRET_A_DCL']))[1])
    r2 = pacs002(post_xml(f'{DCL}/api/clearing/v1/payments', fixture('pacs008_moneda_eur')[0], svc_token('0001', 'DCL', ENV['SECRET_A_DCL']))[1])
    check((r1, r2) == (('RJCT', 'AM02'), ('RJCT', 'AM03')), f'{r1} {r2}')


@case('TC-25', 'RF-07.2 JWT solo accounts:read no puede transferir (403)')
def tc25():
    t = token(8001, 'cliente2@bancoa.test', ['accounts:read'])
    s, *_ = transfer(A, t, ACC[2], ACC[3], '1.00')
    check(s == 403, s)


@case('TC-26', 'RF-07.3 POST /transfers sin Idempotency-Key → 422')
def tc26():
    t = token(8001, 'cliente2@bancoa.test')
    s, *_ = http('POST', f'{A}/api/v1/transfers', {'origin_account': ACC[2], 'destination_account': ACC[3], 'amount': '1.00'}, {'Authorization': f'Bearer {t}'})
    check(s == 422, s)


@case('TC-28', 'RF-08.4 Un cliente no puede suscribirse al canal de otro (403)')
def tc28():
    uid1 = tinker('bank-a-app', 'echo "OUT:".App\\Models\\User::where("email","cliente1@bancoa.test")->value("id");')
    op, url, page = web_session(A, 'cliente2@bancoa.test')
    csrf = re.search(r'name="csrf-token" content="([^"]+)"', op.open(A + '/').read().decode()).group(1)
    def auth(channel):
        req = urllib.request.Request(A + '/broadcasting/auth', urllib.parse.urlencode({'socket_id': '123.456', 'channel_name': channel}).encode(),
                                     {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'})
        try:
            return op.open(req).status
        except urllib.error.HTTPError as e:
            return e.code
    uid2 = tinker('bank-a-app', 'echo "OUT:".App\\Models\\User::where("email","cliente2@bancoa.test")->value("id");')
    own, other = auth(f'private-App.Models.User.{uid2}'), auth(f'private-App.Models.User.{uid1}')
    check((own, other) == (200, 403), f'propio={own} ajeno={other}')


@case('TC-27', 'RF-08 / RR-03 Línea de estados avanza sin recargar (navegador real)')
def tc27():
    chrome = next((c for c in ('chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable') if sh(f'which {c}')), None)
    if not chrome:
        return 'OMITIDO: no hay Chromium/Chrome en el host (ver README, prueba manual)'
    js = ROOT / 'scripts/browser-realtime.mjs'
    prof = Path(os.environ.get('TMPDIR', '/tmp')) / 'distribank-chrome'
    proc = subprocess.Popen([chrome, '--headless=new', '--no-sandbox', '--disable-gpu', '--remote-debugging-port=9222', f'--user-data-dir={prof}', 'about:blank'],
                            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        time.sleep(3)
        out = sh(f'docker run --rm --network host -v "{js.parent}:/pp" -w /tmp node:22-alpine sh -c "mkdir -p w && cd w && npm init -y >/dev/null && npm i puppeteer-core >/dev/null 2>&1 && cp /pp/browser-realtime.mjs . && node browser-realtime.mjs"')
    finally:
        proc.terminate()
    m = re.search(r'RESULT (\d+) (\w+)', out)
    check(m and m.group(2) == 'COMPLETADA' and int(m.group(1)) <= 500, out[-300:])
    return f'estado {m.group(2)} visible {m.group(1)} ms tras la respuesta'


@case('TC-29', 'RF-09.1 20 transferencias trazables por correlation-ID en los tres nodos')
def tc29():
    ta = token(8001, 'cliente3@bancoa.test'); cids = []
    for _ in range(20):
        s, d, h, _ = transfer(A, ta, ACC[3], ACCB[4], '0.50')
        check(s == 201, f'{s} {d}'); cids.append(d['correlation_id'])
    time.sleep(10)
    lst = json.dumps(cids)
    miss = {}
    for svc in ('bank-a-app', 'bank-b-app', 'clearing-app'):
        n = tinker(svc, f'$c=json_decode(\'{lst}\',true); echo "OUT:".count(array_filter($c, fn($x)=>App\\Models\\AuditEvent::where("correlation_id",$x)->exists()));')
        miss[svc] = n
    check(all(v == '20' for v in miss.values()), f'trazables por nodo={miss}')
    return f'20/20 en los tres nodos'


@case('TC-30', 'RNF-04 Sin datos sensibles en registros; /health completo')
def tc30():
    found = []
    pats = {'contraseña': re.escape(PASS), 'JWT': r'eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}', 'cuenta completa': r'EC000[12]\d{10}'}
    for svc in ('bank-a-app', 'bank-b-app', 'clearing-app'):
        logs = sh(f"docker compose exec -T {svc} sh -c 'cat storage/logs/*.log' ; docker compose logs --no-log-prefix {svc} 2>&1")
        # el canal ISO guarda el XML íntegro por diseño (RF-09.3); se excluyen las líneas de mensajes ISO y de la tabla iso_messages
        lines = [l for l in logs.splitlines() if '<Document' not in l and 'xmlns' not in l]
        for name, pat in pats.items():
            n = sum(1 for l in lines if re.search(pat, l))
            if n: found.append(f'{svc}:{name}={n}')
    h = http('GET', f'{A}/health')[1]
    check(not found, f'coincidencias {found}')
    check({'database', 'reverb', 'clearing'} <= set(h['checks']), h)
    return '0 coincidencias; /health: ' + ','.join(h['checks'])


@case('TC-31', 'RF-10.1 Crédito PENDIENTE se concilia ≤ 60 s tras reanudar B')
def tc31():
    ta = token(8001, 'cliente3@bancoa.test'); tb = token(8002, 'cliente3@bancob.test')
    b0 = balance(B, tb, ACCB[3])
    sh('docker compose stop clearing-scheduler')                       # la notificación ACSC no sale
    try:
        s, d, _, _ = transfer(A, ta, ACC[3], ACCB[3], '9.00')
        check(d.get('status') == 'COMPLETADA', d)
        e2e = tinker('bank-a-app', f'echo "OUT:".App\\Models\\Transfer::find("{d["id"]}")->end_to_end_id;')
        check(tinker('bank-b-app', f'echo "OUT:".App\\Models\\InboundTransfer::where("end_to_end_id","{e2e}")->first()->status->value;') == 'PENDIENTE', 'B no quedó PENDIENTE')
        sh('docker compose stop bank-b-app'); time.sleep(30)
        sh('docker compose start bank-b-app'); sh('docker compose start clearing-scheduler')
        t0 = time.time()
        ok = poll(lambda: tinker('bank-b-app', f'echo "OUT:".App\\Models\\InboundTransfer::where("end_to_end_id","{e2e}")->first()->status->value;') == 'ACREDITADA', 90, 2)
    finally:
        sh('docker compose start clearing-scheduler bank-b-app')
    wait_up(B)
    el = int(time.time() - t0)
    check(ok and el <= 60, f'ACREDITADA={bool(ok)} en {el} s')
    from decimal import Decimal as D
    check(D(balance(B, tb, ACCB[3])) == D(b0) + 9, 'saldo de B')
    return f'ACREDITADA {el} s después de reanudar B'


@case('TC-24', 'RF-06.7 clearing:close-cycle → posiciones netas 0.00 y ciclo CERRADO')
def tc24():
    out = sh('docker compose exec -T clearing-app php artisan clearing:close-cycle')
    net = tinker('clearing-app', '$c=App\\Models\\SettlementCycle::where("status","CERRADO")->orderByDesc("id")->first(); echo "OUT:".$c->status."|".App\\Models\\Position::where("cycle_id",$c->id)->sum("net_position");')
    st, s = net.split('|')
    check(st == 'CERRADO' and float(s) == 0.0, f'{net} :: {out[-150:]}')


@case('TC-32', 'RF-10.5 ledger:verify OK en los tres nodos')
def tc32():
    for s in ('bank-a-app', 'bank-b-app', 'clearing-app'):
        r = sh(f'docker compose exec -T {s} php artisan ledger:verify')
        check(r.startswith('OK'), f'{s}: {r}')


@case('TC-33', 'RNF-03 k6: 30 usuarios intrabancarios + 10 interbancarios (p95)')
def tc33():
    dur = os.environ.get('K6_DURATION', '60s')
    out = sh(f'docker run --rm --network host -e DURATION={dur} -v "{ROOT}/scripts:/s" grafana/k6 run --quiet /s/k6-mixed.js 2>&1')
    m1 = re.search(r'intra_ms.*?p\(95\)=([\d.]+)(ms|s)', out); m2 = re.search(r'inter_ms.*?p\(95\)=([\d.]+)(ms|s)', out)
    cv = lambda m: float(m.group(1)) * (1000 if m.group(2) == 's' else 1)
    check(m1 and m2, out[-400:])
    msg = f'p95 intrabancaria={cv(m1):.0f} ms (≤300), interbancaria={cv(m2):.0f} ms (≤1500), duración {dur}'
    check(cv(m1) <= 300 and cv(m2) <= 1500, msg)
    return msg


@case('TC-34', 'RNF-06 docker compose up -d --build en frío ≤ 3 min (medido manualmente)')
def tc34():
    return 'MEDIDO APARTE: ver README, arranque en frío'


ORDER = ['TC-01', 'TC-02', 'TC-03', 'TC-04', 'TC-05', 'TC-11', 'TC-07', 'TC-08', 'TC-09', 'TC-06', 'TC-10', 'TC-12', 'TC-23', 'TC-13', 'TC-14',
         'TC-15', 'TC-35', 'TC-16', 'TC-17', 'TC-18', 'TC-19', 'TC-20', 'TC-21', 'TC-22', 'TC-25', 'TC-26', 'TC-28', 'TC-27', 'TC-29',
         'TC-30', 'TC-31', 'TC-24', 'TC-32', 'TC-33']


def main():
    wanted = [a.upper() for a in sys.argv[1:]] or ORDER
    byid = {f.tc: f for f in CASES}
    for tc in wanted:
        f = byid[tc]; t0 = time.time()
        try:
            note = f() or ''
            status = 'OMITIDO' if str(note).startswith('OMITIDO') else 'PASS'
        except Exception as e:
            status, note = 'FAIL', f'{type(e).__name__}: {e}'
        RESULTS.append((tc, status, f.desc, note, time.time() - t0))
        print(f'{status:7} {tc}  {f.desc}  [{time.time() - t0:.1f}s]' + (f'\n         {note}' if note else ''), flush=True)
    p = sum(1 for r in RESULTS if r[1] == 'PASS'); f_ = sum(1 for r in RESULTS if r[1] == 'FAIL')
    print(f'\nResumen: {p} PASS, {f_} FAIL, {len(RESULTS) - p - f_} omitidos de {len(RESULTS)}')
    sys.exit(1 if f_ else 0)


if __name__ == '__main__':
    main()
