/* Mi Presupuesto - lógica del cliente: interfaz, validaciones, cálculos en vivo y gráficas. */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var fmt = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
var simbolo = document.body.dataset.moneda || '$';
var money = function (n) { return (n < 0 ? '-' : '') + simbolo + fmt.format(Math.abs(n)); };
  var num = function (el) { var v = parseFloat(el && el.value); return isNaN(v) ? 0 : v; };

  /* ---------- Menú lateral en móvil ---------- */
  var sidebar = $('#sidebar'), backdrop = $('#backdrop'), menuBtn = $('#menuBtn');
  function toggleMenu(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('open', open);
    backdrop.classList.toggle('show', open);
  }
  if (menuBtn) menuBtn.addEventListener('click', function () { toggleMenu(!sidebar.classList.contains('open')); });
  if (backdrop) backdrop.addEventListener('click', function () { toggleMenu(false); });

  /* ---------- Alertas, confirmaciones, autosubmit, imprimir ---------- */
  $$('.alert-close').forEach(function (b) { b.addEventListener('click', function () { b.parentNode.remove(); }); });
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) { if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault(); });
  });
  var pf = $('#periodForm');
  if (pf) pf.querySelector('input[type=month]').addEventListener('change', function () { if (this.value) pf.submit(); });
  $$('[data-autosubmit]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  /* ---------- Frecuencia del salario ---------- */
  var frec = $('#frecuencia');
  if (frec) {
    var upd = function () {
      var q = frec.value === 'quincenal';
      $('#campoDia2').classList.toggle('hidden', !q);
      $('#campoDia2 input').required = q;
      $('#lblDia1').textContent = q ? '(1ª quincena)' : '';
    };
    frec.addEventListener('change', upd); upd();
  }

  /* ---------- Validación de formularios ---------- */
  function mensaje(el) {
    var v = el.validity;
    if (v.valueMissing) return 'Este campo es obligatorio.';
    if (v.typeMismatch && el.type === 'email') return 'Escribe un correo válido.';
    if (v.rangeUnderflow) return 'El valor mínimo es ' + el.min + '.';
    if (v.rangeOverflow) return 'El valor máximo es ' + el.max + '.';
    if (v.stepMismatch) return 'Usa como máximo 2 decimales.';
    if (v.badInput) return 'Escribe un número válido.';
    if (v.tooShort) return 'Debe tener al menos ' + el.minLength + ' caracteres.';
    if (v.patternMismatch) return 'Debe tener al menos 8 caracteres, con letras y números.';
    if (v.customError) return el.validationMessage;
    return 'Valor no válido.';
  }
  function limpiar(el) {
    el.classList.remove('invalid');
    var n = el.parentNode.querySelector('.field-error');
    if (n) n.remove();
  }
  function validarCampo(el) {
    limpiar(el);
    el.setCustomValidity('');
    if (el.dataset.match) {
      var otro = document.getElementById(el.dataset.match);
      if (otro && el.value !== otro.value) el.setCustomValidity('Las contraseñas no coinciden.');
    }
    if (el.type === 'date' && el.value) {
      var y = parseInt(el.value.slice(0, 4), 10);
      if (y < 2000 || y > 2100) el.setCustomValidity('La fecha debe estar entre los años 2000 y 2100.');
    }
    if (el.type === 'text' && el.required && el.value.trim() === '' && el.value !== '') el.setCustomValidity('Este campo es obligatorio.');
    if (el.checkValidity()) return true;
    el.classList.add('invalid');
    var s = document.createElement('span');
    s.className = 'field-error';
    s.textContent = mensaje(el);
    el.insertAdjacentElement('afterend', s);
    return false;
  }
  $$('form[data-validate]').forEach(function (f) {
    var campos = $$('input:not([type=hidden]), select, textarea', f);
    campos.forEach(function (el) {
      el.addEventListener('blur', function () { if (el.value !== '') validarCampo(el); });
      el.addEventListener('input', function () { if (el.classList.contains('invalid')) validarCampo(el); });
    });
    f.addEventListener('submit', function (ev) {
      var ok = true, primero = null;
      campos.forEach(function (el) {
        if (el.offsetParent === null && !el.required) return;
        if (!validarCampo(el)) { ok = false; primero = primero || el; }
      });
      if (!ok) { ev.preventDefault(); primero.focus(); }
    });
  });

  /* ---------- Cálculo en vivo: saldo total con intereses de una deuda ---------- */
  // Suma de las cuotas necesarias para liquidar un saldo (capital + intereses), mes a mes.
  function totalAmortizacion(s, c, t) {
    var r = t / 1200, total = 0, n = 0;
    if (s <= 0) return { total: 0, n: 0 };
    if (c <= 0 || (r > 0 && c <= s * r)) return null;
    while (n < 1200) {
      var i = Math.round(s * r * 100) / 100;
      n++;
      if (s + i <= c) return { total: total + s + i, n: n };
      total += c; s = s + i - c;
    }
    return null;
  }
  var fd = $('#formDeuda');
  if (fd) {
    var calcD = function () {
      var s = num($('[data-calc=saldo]', fd)), c = num($('[data-calc=cuota]', fd)), t = num($('[data-calc=tasa]', fd));
      var plazo = Math.floor(num($('[data-calc=plazo]', fd))), pag = Math.floor(num($('[data-calc=pagadas]', fd))), box = $('#calcDeuda');
      if (s <= 0 || c <= 0) { box.textContent = 'Completa saldo, cuota y tasa (y el plazo, si lo conoces) para calcular el total con intereses.'; return; }
      var am = totalAmortizacion(s, c, t);
      if (plazo > 0) {
        var rest = plazo - pag;
        if (rest <= 0) { box.innerHTML = '⚠ Las cuotas ya pagadas deben ser <b>menos</b> que el plazo total.'; return; }
        var total = c * rest, inte = total - s;
        box.innerHTML = 'Te quedan <b>' + rest + ' de ' + plazo + ' cuotas</b>.<br>' +
          'Saldo total con intereses: <b>' + money(total) + '</b> = capital ' + money(s) + ' + intereses <b>' + money(Math.max(0, inte)) + '</b>' +
          (inte < 0 ? '<br><span class="text-danger">⚠ Cuota × cuotas restantes es menor que el saldo capital. Revisa el saldo, la cuota o el plazo.</span>' : '') +
          (am && Math.abs(am.n - rest) > 1 ? '<br><small>Con la tasa de ' + t + ' %, la fórmula estima ' + am.n + ' cuotas. Se usará el plazo que escribiste.</small>' : '');
        return;
      }
      if (!am) { box.innerHTML = '⚠ <b>La cuota no cubre los intereses mensuales</b> (' + money(s * t / 1200) + '). La deuda nunca se liquidaría.'; return; }
      var anios = Math.floor(am.n / 12), meses = am.n % 12;
      box.innerHTML = '≈ <b>' + am.n + ' cuota(s)</b> (' + (anios ? anios + ' año(s) ' : '') + (meses ? meses + ' mes(es)' : '') + ') para liquidarla.<br>' +
        'Saldo total con intereses: <b>' + money(am.total) + '</b> = capital ' + money(s) + ' + intereses <b>' + money(am.total - s) + '</b>.' +
        '<br><small>Si tu banco indica otro número de cuotas, escribe el plazo para que el total coincida.</small>';
    };
    $$('[data-calc]', fd).forEach(function (i) { i.addEventListener('input', calcD); });
    calcD();
  }

  /* ---------- Cálculo en vivo: abono (cuota normal o abono a capital) ---------- */
  function cuotaAnualidad(s, r, n) {
    if (n <= 0) return s;
    if (r <= 0) return Math.round(s / n * 100) / 100;
    return Math.round(s * r / (1 - Math.pow(1 + r, -n)) * 100) / 100;
  }
  function cuotasNecesarias(s, r, c) {
    if (s <= 0.004) return 0;
    if (c <= 0 || (r > 0 && c <= s * r)) return null;
    var n = r > 0 ? -Math.log(1 - r * s / c) / Math.log(1 + r) : s / c;
    return Math.max(1, Math.ceil(Math.round(n * 1e6) / 1e6));
  }
  function tasaImplicita(s, n, c) {
    if (n <= 0 || s <= 0 || c * n <= s) return null;
    var lo = 0, hi = 1;
    for (var i = 0; i < 100; i++) {
      var mid = (lo + hi) / 2;
      if (s * mid / (1 - Math.pow(1 + mid, -n)) > c) hi = mid; else lo = mid;
    }
    return (lo + hi) / 2;
  }
  var fa = $('#formAbono');
  if (fa) {
    var sel = $('#abonoDeuda'), tipo = $('#abonoTipo'), mon = $('#abonoMonto'), inte = $('#abonoInteres'), boxA = $('#calcAbono');
    var sugerido = '';
    var calcA = function (sugerir) {
      var o = sel.options[sel.selectedIndex], capital = tipo.value !== 'cuota';
      $('#campoInteres').classList.toggle('hidden', capital);
      if (capital) inte.value = '';
      if (!o || !o.value) { boxA.textContent = ''; return; }
      var saldo = parseFloat(o.dataset.saldo), tasa = parseFloat(o.dataset.tasa), cuota = parseFloat(o.dataset.cuota);
      var total = o.dataset.total === '' ? null : parseFloat(o.dataset.total), plazo = o.dataset.plazo === '1';
      var rest = o.dataset.restantes === '' ? null : parseInt(o.dataset.restantes, 10);
      var est = Math.round(saldo * tasa / 1200 * 100) / 100;

      if (sugerir === true) {
        if (capital) { if (mon.value === sugerido) mon.value = ''; sugerido = ''; }
        else {
          if (!mon.value) { sugerido = Math.min(cuota, plazo && total !== null ? total : saldo + est).toFixed(2); mon.value = sugerido; }
          inte.value = est > 0 ? est.toFixed(2) : '';
        }
      }
      var m = num(mon);

      if (!capital) {
        var cap = Math.max(0, m - num(inte)), nuevo = Math.max(0, saldo - cap), nuevoTotal = null;
        if (plazo) nuevoTotal = total === null ? null : Math.max(0, total - m);
        else { var am0 = totalAmortizacion(nuevo, cuota, tasa); nuevoTotal = am0 ? am0.total : null; }
        boxA.innerHTML = 'Capital actual: <b>' + money(saldo) + '</b>' + (total !== null ? ' · Total con intereses: <b>' + money(total) + '</b>' : '') +
          '<br>Interés mensual estimado: ' + money(est) +
          '<br>Después del abono → capital: <b>' + money(nuevo) + '</b>' + (nuevoTotal !== null ? ' · total con intereses: <b>' + money(nuevoTotal) + '</b>' : '') +
          (num(inte) > m ? '<br><span class="text-danger">Los intereses no pueden superar el monto.</span>' : '') +
          ((plazo ? nuevoTotal === 0 : nuevo === 0) && m > 0 ? '<br>🎉 ¡Con este abono liquidas la deuda!' : '');
        return;
      }

      // Abono a capital: todo el monto reduce la deuda y se recalcula plazo o cuota
      if (m <= 0) { boxA.innerHTML = 'Escribe el monto del abono a capital. Todo el dinero se descuenta del saldo capital (' + money(saldo) + ').'; return; }
      if (m > saldo + 0.01) { boxA.innerHTML = '<span class="text-danger">El abono no puede ser mayor que el saldo capital (' + money(saldo) + ').</span>'; return; }
      var saldoDesp = Math.max(0, Math.round((saldo - m) * 100) / 100);
      if (saldoDesp <= 0.004) { boxA.innerHTML = '🎉 ¡Con este abono a capital liquidas la deuda!'; return; }
      if (rest === null) { boxA.innerHTML = '<span class="text-danger">La cuota actual no cubre los intereses: no se puede recalcular.</span>'; return; }
      var r = tasa / 1200;
      if (plazo) r = tasaImplicita(saldo, rest, cuota) || r;
      var cuotaD, nD;
      if (tipo.value === 'capital_plazo') { cuotaD = cuota; nD = Math.min(cuotasNecesarias(saldoDesp, r, cuota) || rest, rest); }
      else { nD = rest; cuotaD = Math.min(cuota, cuotaAnualidad(saldoDesp, r, nD)); }
      var totalD;
      if (plazo) totalD = cuotaD * nD;
      else { var am = totalAmortizacion(saldoDesp, cuotaD, tasa); totalD = am ? am.total : null; }
      var ahorro = (total !== null && totalD !== null) ? total - (m + totalD) : null;
      boxA.innerHTML = '<b>' + (tipo.value === 'capital_plazo' ? 'Reducir plazo' : 'Reducir cuota') + '</b>: el monto completo va a capital (sin intereses).' +
        '<table><tr><th></th><th>Antes</th><th>Después</th></tr>' +
        '<tr><td>Saldo capital</td><td>' + money(saldo) + '</td><td><b>' + money(saldoDesp) + '</b></td></tr>' +
        '<tr><td>Cuota mensual</td><td>' + money(cuota) + '</td><td><b>' + money(cuotaD) + '</b></td></tr>' +
        '<tr><td>Cuotas restantes</td><td>' + rest + '</td><td><b>' + nD + '</b></td></tr>' +
        (total !== null && totalD !== null ? '<tr><td>Total con intereses</td><td>' + money(total) + '</td><td><b>' + money(totalD) + '</b></td></tr>' : '') +
        '</table>' +
        (ahorro !== null && ahorro > 0 ? '<br>💰 Ahorras aproximadamente <b class="text-success">' + money(ahorro) + '</b> en intereses.' : '');
    };
    sel.addEventListener('change', function () { calcA(true); });
    tipo.addEventListener('change', function () { calcA(true); });
    mon.addEventListener('input', calcA); inte.addEventListener('input', calcA);
    calcA(!!sel.value);
  }

  /* ---------- Cálculo en vivo: límites del presupuesto ---------- */
  var fl = $('#formLimites');
  if (fl) {
    var ingreso = parseFloat(fl.dataset.ingreso) || 0, cuotas = parseFloat(fl.dataset.cuotas) || 0;
    var calcL = function () {
      var tot = 0;
      $$('input[name^="limite["]', fl).forEach(function (i) {
        var v = num(i), g = parseFloat(i.dataset.gastado) || 0, celda = i.closest('tr').querySelector('[data-restante]');
        tot += v;
        if (i.value === '') { celda.textContent = '—'; celda.className = 'num'; }
        else { celda.textContent = money(v - g); celda.className = 'num' + (v - g < 0 ? ' text-danger' : ''); }
      });
      $('#totLimites').textContent = money(tot);
      var libre = ingreso - tot - cuotas;
      $('#calcLimites').innerHTML = 'Ingreso esperado <b>' + money(ingreso) + '</b> − límites <b>' + money(tot) + '</b> − cuotas de deuda <b>' +
        money(cuotas) + '</b> = <b class="' + (libre < 0 ? 'text-danger' : 'text-success') + '">' + money(libre) + '</b> ' +
        (libre < 0 ? '⚠ Tu presupuesto planificado supera tus ingresos.' : 'sin asignar (ahorro potencial).');
    };
    fl.addEventListener('input', calcL); calcL();
  }

  /* ---------- Gráficas (canvas, sin librerías externas) ---------- */
  function css(v) { return getComputedStyle(document.documentElement).getPropertyValue(v).trim(); }
  function prepCanvas(cv) {
    var dpr = window.devicePixelRatio || 1, w = cv.parentNode.clientWidth, h;
    if (!cv.dataset.h) cv.dataset.h = cv.getAttribute('height');
    h = parseInt(cv.dataset.h, 10);
    cv.style.width = w + 'px'; cv.style.height = h + 'px';
    cv.width = w * dpr; cv.height = h * dpr;
    var ctx = cv.getContext('2d'); ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    return { ctx: ctx, w: w, h: h };
  }
  function tooltip(cv) {
    var t = cv.parentNode.querySelector('.chart-tip');
    if (!t) { t = document.createElement('div'); t.className = 'chart-tip'; cv.parentNode.appendChild(t); }
    return t;
  }
  function abreviar(n) { return n >= 1e6 ? (n / 1e6).toFixed(1) + 'M' : n >= 1e3 ? (n / 1e3).toFixed(n >= 1e4 ? 0 : 1) + 'k' : String(Math.round(n)); }

  function barras(cv, data) {
    var series = [
      { k: 'ingresos', n: 'Ingresos', c: '#22c55e' },
      { k: 'gastos', n: 'Gastos', c: '#ef4444' },
      { k: 'deudas', n: 'Pagos de deuda', c: '#f59e0b' }
    ];
    var hits = [];
    function draw() {
      var p = prepCanvas(cv), ctx = p.ctx, W = p.w, H = p.h, L = 48, R = 10, T = 30, B = 28;
      var max = 0;
      series.forEach(function (s) { data[s.k].forEach(function (v) { max = Math.max(max, v); }); });
      max = max <= 0 ? 100 : max * 1.1;
      var grid = css('--border'), muted = css('--muted');
      ctx.font = '11px system-ui, sans-serif';
      // leyenda
      var lx = L;
      series.forEach(function (s) {
        ctx.fillStyle = s.c; ctx.fillRect(lx, 8, 10, 10);
        ctx.fillStyle = muted; ctx.textBaseline = 'middle'; ctx.textAlign = 'left'; ctx.fillText(s.n, lx + 14, 13);
        lx += ctx.measureText(s.n).width + 30;
      });
      // ejes
      for (var i = 0; i <= 4; i++) {
        var y = T + (H - T - B) * (1 - i / 4);
        ctx.strokeStyle = grid; ctx.lineWidth = 1; ctx.beginPath(); ctx.moveTo(L, y); ctx.lineTo(W - R, y); ctx.stroke();
        ctx.fillStyle = muted; ctx.textAlign = 'right'; ctx.fillText(abreviar(max * i / 4), L - 6, y);
      }
      var n = data.labels.length, gw = (W - L - R) / n, bw = Math.min(22, gw * 0.8 / series.length);
      hits = [];
      data.labels.forEach(function (lab, j) {
        var x0 = L + gw * j + (gw - bw * series.length) / 2;
        series.forEach(function (s, k) {
          var v = data[s.k][j], h = (H - T - B) * v / max, x = x0 + k * bw, y = H - B - h;
          ctx.fillStyle = s.c;
          ctx.beginPath();
          if (ctx.roundRect) ctx.roundRect(x + 1, y, bw - 2, h, [4, 4, 0, 0]); else ctx.rect(x + 1, y, bw - 2, h);
          ctx.fill();
          hits.push({ x: x, y: y, w: bw, h: Math.max(h, 4), txt: lab + ' · ' + s.n + ': ' + money(v) });
        });
        ctx.fillStyle = muted; ctx.textAlign = 'center'; ctx.textBaseline = 'top'; ctx.fillText(lab, L + gw * j + gw / 2, H - B + 8);
      });
    }
    var tip = tooltip(cv);
    cv.addEventListener('mousemove', function (e) {
      var r = cv.getBoundingClientRect(), mx = e.clientX - r.left, my = e.clientY - r.top, hit = null;
      hits.forEach(function (h) { if (mx >= h.x && mx <= h.x + h.w && my >= h.y - 4 && my <= h.y + h.h) hit = h; });
      if (hit) { tip.textContent = hit.txt; tip.style.left = (hit.x + hit.w / 2) + 'px'; tip.style.top = hit.y + 'px'; tip.style.opacity = 1; }
      else tip.style.opacity = 0;
    });
    cv.addEventListener('mouseleave', function () { tip.style.opacity = 0; });
    draw();
    return draw;
  }

  function dona(cv, data) {
    var segs = [];
    function draw() {
      var p = prepCanvas(cv), ctx = p.ctx, W = p.w, H = p.h, total = 0;
      data.forEach(function (d) { total += d.value; });
      var legendW = W > 420 ? Math.min(200, W * 0.45) : 0;
      var cx = (W - legendW) / 2, cy = legendW ? H / 2 : H * 0.42, rad = Math.min(cx, cy) - 8, a = -Math.PI / 2;
      segs = [];
      data.forEach(function (d) {
        var ang = d.value / total * Math.PI * 2;
        ctx.beginPath(); ctx.moveTo(cx, cy); ctx.arc(cx, cy, rad, a, a + ang); ctx.closePath();
        ctx.fillStyle = d.color; ctx.fill();
        segs.push({ a0: a, a1: a + ang, d: d });
        a += ang;
      });
      ctx.beginPath(); ctx.arc(cx, cy, rad * 0.6, 0, Math.PI * 2); ctx.fillStyle = css('--surface'); ctx.fill();
      ctx.fillStyle = css('--muted'); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.font = '12px system-ui, sans-serif'; ctx.fillText('Total', cx, cy - 11);
      ctx.fillStyle = css('--text'); ctx.font = 'bold 15px system-ui, sans-serif'; ctx.fillText(money(total), cx, cy + 9);
      // leyenda
      ctx.font = '12px system-ui, sans-serif'; ctx.textAlign = 'left';
      var items = data.slice(0, legendW ? 9 : 4);
      items.forEach(function (d, i) {
        var x = legendW ? W - legendW : 10 + (i % 2) * (W / 2), y = legendW ? cy - items.length * 11 + i * 22 + 11 : H * 0.84 + Math.floor(i / 2) * 20;
        ctx.fillStyle = d.color; ctx.fillRect(x, y - 5, 10, 10);
        ctx.fillStyle = css('--text');
        var t = d.label.length > 18 ? d.label.slice(0, 17) + '…' : d.label;
        ctx.fillText(t + ' ' + Math.round(d.value / total * 100) + '%', x + 15, y);
      });
      cv._geo = { cx: cx, cy: cy, r: rad, total: total };
    }
    var tip = tooltip(cv);
    cv.addEventListener('mousemove', function (e) {
      var g = cv._geo, r = cv.getBoundingClientRect(), dx = e.clientX - r.left - g.cx, dy = e.clientY - r.top - g.cy, dist = Math.sqrt(dx * dx + dy * dy);
      var ang = Math.atan2(dy, dx); if (ang < -Math.PI / 2) ang += Math.PI * 2;
      var hit = null;
      if (dist <= g.r && dist >= g.r * 0.6) segs.forEach(function (s) { if (ang >= s.a0 && ang < s.a1) hit = s.d; });
      if (hit) { tip.textContent = hit.label + ': ' + money(hit.value) + ' (' + (hit.value / g.total * 100).toFixed(1) + '%)'; tip.style.left = (e.clientX - r.left) + 'px'; tip.style.top = (e.clientY - r.top) + 'px'; tip.style.opacity = 1; }
      else tip.style.opacity = 0;
    });
    cv.addEventListener('mouseleave', function () { tip.style.opacity = 0; });
    draw();
    return draw;
  }

  var redibujar = [];
  var cb = $('#chartBarras'), db = $('#dataBarras');
  if (cb && db) redibujar.push(barras(cb, JSON.parse(db.textContent)));
  var cd = $('#chartDona'), dd = $('#dataDona');
  if (cd && dd) redibujar.push(dona(cd, JSON.parse(dd.textContent)));
  var tmo;
  window.addEventListener('resize', function () { clearTimeout(tmo); tmo = setTimeout(function () { redibujar.forEach(function (f) { f(); }); }, 150); });
})();
