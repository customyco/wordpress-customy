const A = typeof edsData !== "undefined" ? edsData.api : "", N = typeof edsData !== "undefined" ? edsData.nonce : "", ADM = typeof edsData !== "undefined" ? edsData.adm : "";
const req = async (p, m = 'GET', b = null) => {
  let url = A + p;
  if (m === 'GET') url += (url.includes('?') ? '&' : '?') + 't=' + Date.now();
  const o = { method: m, headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': N } };
  if (b) o.body = JSON.stringify(b);
  const r = await fetch(url, o);
  const j = await r.json();
  if (!r.ok) {
    let msg = j.message || 'Error ' + r.status;
    const err = new Error(msg);
    if (j.data && Array.isArray(j.data.errors) && j.data.errors.length > 0) {
      const errDetails = j.data.errors.map(e => `${e.field || 'variable'}: ${e.message}`).join(' | ');
      err.message += ' -> ' + errDetails;
      err.details = j.data.errors;
    }
    throw err;
  }
  return j;
};
const e = s => String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const fd = s => s ? new Date(s).toLocaleDateString('es', { day: '2-digit', month: 'short', year: 'numeric' }) : '—';

const CAN_MANAGE = (typeof edsData !== 'undefined' && edsData.can_manage === '1');

let nt;
const notify = (msg, t = 'ok') => { const el = document.getElementById('eds-note'); el.textContent = msg; el.className = 'show n-' + (t === 'ok' ? 'ok' : 'err'); clearTimeout(nt); nt = setTimeout(() => el.classList.remove('show'), 4e3); };

const S = { view: CAN_MANAGE ? 'dashboard' : 'pages', step: 1, tpls: [], blks: [], pages: [], base: null, editPage: null, schema: {}, fv: {}, seo: {}, ab_test: {}, newBlock: { id: '', name: '', desc: '', cat: 'general', icon: '🧩', fields: [] } };

const TITLES = { dashboard: 'Dashboard', blocks: 'Componentes', templates: 'Templates', pages: 'Páginas', tracking: 'Tracking & Analytics', api: 'API Reference', rbac: 'Control de Acceso (RBAC)' };

const EDS = {
  nav(btn) {
    if (!btn) return;
    const requestedView = btn.dataset.v;
    if (!CAN_MANAGE && requestedView !== 'pages') {
      notify('ACCESO DENEGADO: Solo los creadores del Design System (Administradores) pueden modificar esta sección técnica.', 'err');
      return;
    }

    document.querySelectorAll('.nav-item').forEach(b => b.classList.remove('active')); btn.classList.add('active');
    S.view = requestedView; document.getElementById('eds-title').textContent = TITLES[S.view];
    window.history.replaceState(null, null, '#' + S.view);
    views[S.view]();
  },
  /* ──────── Drawer page editor ──────── */
  openEditor(editData = null) {
    S.editPage = editData; S.step = 1; S.base = null; S.fv = {}; S.schema = {}; S.seo = editData ? editData.seo || {} : {}; S.ab_test = editData ? editData.ab_test || {} : {};
    document.getElementById('dwr-title').textContent = editData ? 'Editar Página' : 'Nueva Página';
    EDS._openDrawer(); EDS.renderStep();
  },
  /* ──────── Drawer component creator ──────── */
  openBlockCreator() {
    S.newBlock = { id: '', name: '', desc: '', cat: 'general', icon: '🧩', fields: [] };
    document.getElementById('dwr-title').textContent = 'Crear Componente';
    EDS._openDrawer(); EDS.renderBlockCreator();
  },
  _openDrawer() { document.getElementById('eds-overlay').classList.add('open'); document.getElementById('eds-drawer').classList.add('open'); },
  close() { document.getElementById('eds-overlay').classList.remove('open'); document.getElementById('eds-drawer').classList.remove('open'); },

  /* ────── Editor steps ────── */
  renderStep() {
    const fn = S.step === 3 ? 'btn-p' : 'btn-p';
    document.getElementById('dwr-foot').innerHTML = `
      <button class="btn" id="btn-prev" onclick="EDS.prev()" style="${S.step === 1 ? 'visibility:hidden' : ''}">← Anterior</button>
      <div style="flex:1"></div>
      <button class="btn btn-p" id="btn-next" onclick="EDS.next()">${S.step === 3 ? (S.editPage ? '💾 Guardar' : '✨ Crear Página') : 'Siguiente →'}</button>`;
    const wrap = `<div class="step-side"><div class="si" id="si1"><div class="sn">1</div><span class="sl">Elegir base</span></div><div class="si" id="si2"><div class="sn">2</div><span class="sl">Variables</span></div><div class="si" id="si3"><div class="sn">3</div><span class="sl">Guardar</span></div></div><div class="sc" id="sc">`;

    let content = '';
    if (S.step === 1) content = EDS.buildStep1();
    else if (S.step === 2) content = EDS.buildStep2();
    else content = EDS.buildStep3();

    document.getElementById('dwr-body').innerHTML = wrap + content + '</div>';

    // Apply active/done classes AFTER inserting into DOM
    [1, 2, 3].forEach(i => {
      const el = document.getElementById('si' + i);
      if (el) el.className = 'si' + (i === S.step ? ' active' : i < S.step ? ' done' : '');
    });
  },
  buildStep1() {
    const tpls = (S.tpls || []).map(t => `<div class="pc${S.base && S.base.id === t.id ? ' sel' : ''}" onclick="EDS.pick('${e(t.id)}','tpl','${e(t.name)}')"><div class="pc-ico">🎨</div><div class="pc-name">${e(t.name)}</div><div class="pc-desc">${e(t.description || 'Template de página')}</div></div>`).join('');
    const blks = (S.blks || []).map(b => `<div class="pc${S.base && S.base.id === b.id ? ' sel' : ''}" onclick="EDS.pick('${e(b.id)}','blk','${e(b.name)}')"><div class="pc-ico">${e(b.icon || '🧩')}</div><div class="pc-name">${e(b.name)}</div><div class="pc-desc">${e(b.description || 'Componente')}</div></div>`).join('');
    return `<p style="font-weight:700;font-size:12px;color:var(--muted);margin-bottom:10px">TEMPLATES DE PÁGINA</p><div class="pgrid">${tpls || '<p style="color:#9CA3AF;font-size:12px">Sin templates aún.</p>'}</div><p style="font-weight:700;font-size:12px;color:var(--muted);margin:16px 0 10px">COMPONENTES / BLOQUES</p><div class="pgrid">${blks || '<p style="color:#9CA3AF;font-size:12px">Sin componentes aún.</p>'}</div>`;
  },
  buildStep2() {
    const schema = S.schema;
    const keys = Object.keys(schema);
    if (!keys.length) return '<p style="color:#9CA3AF;padding:16px">Este template no tiene variables configurables.</p>';

    // Separate group fields from flat fields
    const groupKeys = keys.filter(k => schema[k] && schema[k].type === 'group' && schema[k].children);
    const flatKeys = keys.filter(k => !(schema[k] && schema[k].type === 'group' && schema[k].children));

    let html = '';

    if (groupKeys.length > 0) {
      html += groupKeys.map(gk => {
        const g = schema[gk];
        const fields = Object.entries(g.children || {}).map(([k, d]) => EDS.buildField(k, d, gk + '.' + k)).join('');
        return `<div class="fsec" id="fs-${gk}"><div class="fsec-hdr" onclick="EDS.toggle('fs-${gk}')">${e(g.label || gk)}<span class="fchev">▾</span></div><div class="fsec-body">${fields}</div></div>`;
      }).join('');
    }

    if (flatKeys.length > 0) {
      const fields = flatKeys.map(k => EDS.buildField(k, schema[k], k)).join('');
      html += `<div class="fsec"><div class="fsec-hdr" onclick="EDS.toggle('fs-flat')">Variables Base<span class="fchev">▾</span></div><div class="fsec-body" id="fs-flat-b">${fields}</div></div>`;
    }

    html += `
    <div class="fsec">
      <div class="fsec-hdr" onclick="EDS.toggle('fs-seo')" style="background:var(--p-lite);color:var(--primary);border-radius:6px;margin-bottom:8px">
        <span>🤖 Top-Tier SEO & AI Optimization</span><span class="fchev">▾</span>
      </div>
      <div class="fsec-body coll" id="fs-seo">
        <div class="seo-preview" style="background:#fff;padding:12px 16px;border-radius:8px;border:1px solid var(--border);margin-bottom:16px;box-shadow:0 2px 4px rgba(0,0,0,0.02)">
           <div class="seo-url" style="font-size:12px;color:#202124;font-family:sans-serif;margin-bottom:4px;display:flex;align-items:center;gap:6px">
             <span style="background:#f1f3f4;border-radius:50%;width:24px;height:24px;display:inline-block"></span> https://tu-sitio.com <span style="color:#5f6368">› pagina...</span>
           </div>
           <div class="seo-title" id="seo-preview-title" style="font-size:20px;color:#1a0dab;font-family:sans-serif;cursor:pointer;line-height:1.3;margin-bottom:2px">${e(S.seo.title || S.editPage?.page_title || 'Título de tu página')}</div>
           <div class="seo-desc" id="seo-preview-desc" style="font-size:14px;color:#4d5156;font-family:sans-serif;line-height:1.5">${e(S.seo.description || 'Añade una descripción impactante para mejorar el CTR.')}</div>
        </div>
        
        <label class="f">
          <div style="display:flex;justify-content:space-between;margin-bottom:4px"><span class="lbl" style="margin:0">Meta Title (Google & AI)</span><span style="font-size:10px;color:#9CA3AF">Por defecto: Título de la página</span></div>
          <input type="text" class="inp" placeholder="Se usará el título de la página automáticamente" value="${e(S.seo.title || '')}" oninput="S.seo.title=this.value;document.getElementById('seo-preview-title').textContent=this.value||(S.editPage?.page_title || 'Título de tu página')">
        </label>
        <label class="f ff">
          <div style="display:flex;justify-content:space-between;margin-bottom:4px"><span class="lbl" style="margin:0">Meta Description</span><span style="font-size:10px;color:#9CA3AF">Por defecto: Extracto del contenido</span></div>
          <textarea class="inp inp-ta" placeholder="Se extraerán las primeras líneas del texto generado automáticamente..." style="min-height:80px" oninput="S.seo.description=this.value;document.getElementById('seo-preview-desc').textContent=this.value||'Añade una descripción impactante para mejorar el CTR.'">${e(S.seo.description || '')}</textarea>
        </label>
        <label class="f"><span class="lbl">Focus Keyword</span><input type="text" class="inp" value="${e(S.seo.keyword || '')}" oninput="S.seo.keyword=this.value"></label>
        <label class="f ff">
          <span class="lbl">Social Image URL (Open Graph)</span>
          <div class="cr">
            <input type="url" class="inp" id="seo-og-img" value="${e(S.seo.og_image || '')}" oninput="S.seo.og_image=this.value">
            <button type="button" class="btn btn-sm" onclick="EDS.media('seo-og-img')">📷 Medios</button>
          </div>
        </label>
        
        <div style="font-size:11px;color:#64748b;margin-top:12px;display:flex;gap:6px">
          <i>✨ Compatible de forma nativa con el motor de Google y exportable a Yoast/AIOSEO si los tienes instalados. Inyecta JSON-LD automático para IAs (ChatGPT / Perplexity).</i>
        </div>
      </div>
    </div>
    `;

    return html;
  },
  buildField(key, def, path) {
    if (!def || typeof def !== 'object') return '';
    const fid = 'fi_' + path.replace(/[.\-]/g, '_');
    const t = def.type;
    const acfBtn = t !== 'boolean' && t !== 'repeater' ? ` <button type="button" title="Conectar con Advanced Custom Fields (ACF)" onclick="EDS.insertACF('${path}', '${fid}')" style="background:#F3F4F6;border:1px solid #E5E7EB;cursor:pointer;font-size:10px;border-radius:4px;vertical-align:middle;padding:1px 4px;margin-left:6px;color:#6B7280;transition:all 0.2s" onmouseover="this.style.background='#FCE7F3';this.style.borderColor='#F9A8D4';this.style.color='#BE185D'" onmouseout="this.style.background='#F3F4F6';this.style.borderColor='#E5E7EB';this.style.color='#6B7280'" tabindex="-1">⚡ ACF</button>` : '';
    const lbl = e(def.label || key) + (def.required ? ' *' : '') + acfBtn;
    const val = EDS.getV(path) ?? def.default ?? '';
    if (t === 'boolean') return `<label class="f f-tog"><span class="lbl">${lbl}</span><label class="tog"><input type="checkbox" id="${fid}" data-path="${path}"${val ? ' checked' : ''}><span class="tog-sl"></span></label></label>`;
    if (t === 'color') return `<label class="f"><span class="lbl">${lbl}</span><div class="cr"><input type="color" class="csw" value="${e(val || def.default || '#7C3AED')}" oninput="document.getElementById('${fid}').value=this.value;EDS.setV('${path}',this.value)"><input type="text" class="inp" id="${fid}" data-path="${path}" value="${e(val || def.default || '')}" oninput="EDS.setV('${path}',this.value)"></div></label>`;
    if (t === 'textarea') return `<label class="f ff"><span class="lbl">${lbl}</span><textarea class="inp inp-ta" id="${fid}" data-path="${path}" oninput="EDS.setV('${path}',this.value)">${e(val)}</textarea></label>`;
    if (t === 'image') return `<label class="f ff"><span class="lbl">${lbl}</span><div class="cr"><input type="url" class="inp" id="${fid}" data-path="${path}" placeholder="https://..." value="${e(val)}" oninput="EDS.setV('${path}',this.value);EDS.ip('${fid}')"><button type="button" class="btn btn-sm" onclick="EDS.media('${fid}')">📷 Medios</button></div>${val ? `<img class="ip" id="${fid}_p" src="${e(val)}">` : `<img class="ip" id="${fid}_p" style="display:none">`}</label>`;
    if (t === 'repeater') return EDS.buildRep(key, def, path);
    const it = t === 'url' ? 'url' : 'text';
    return `<label class="f"><span class="lbl">${lbl}</span><input type="${it}" class="inp" id="${fid}" data-path="${path}" value="${e(val)}" placeholder="${e(def.default || '')}" oninput="EDS.setV('${path}',this.value)"></label>`;
  },
  buildRep(key, def, path) {
    const pid = 'ri_' + path.replace(/[.\-]/g, '_');
    const existingItems = EDS.getV(path) || [];
    const itemsHtml = existingItems.length ? EDS._repItemsHtml(path, def.item_schema || {}, existingItems) : '';
    return `<div class="rep-wrap" id="rw_${pid}"><div class="rep-hdr"><span class="lbl">${e(def.label || key)}</span><button type="button" class="btn btn-sm btn-p" onclick='EDS.addRI("${path}",${JSON.stringify(def.item_schema || {})})'>+ Agregar</button></div><div id="${pid}">${itemsHtml}</div></div>`;
  },
  _repItemsHtml(path, schema, items) {
    return items.map((item, i) => {
      const flds = Object.entries(schema).map(([k, fd]) => {
        const v = item[k] ?? ''; const fid = `rii_${path.replace(/[.\-]/g, '_')}_${i}_${k}`;
        if (fd.type === 'boolean') return `<label class="f f-tog"><span class="lbl">${e(fd.label || k)}</span><label class="tog"><input type="checkbox" id="${fid}"${v ? ' checked' : ''} onchange="EDS.setRI('${path}',${i},'${k}',this.checked)"><span class="tog-sl"></span></label></label>`;
        const ta = fd.type === 'textarea';
        return `<label class="f${ta ? ' ff' : ''}"><span class="lbl">${e(fd.label || k)}</span>${ta ? `<textarea class="inp inp-ta" id="${fid}" oninput="EDS.setRI('${path}',${i},'${k}',this.value)">${e(v)}</textarea>` : `<input type="text" class="inp" id="${fid}" value="${e(v)}" oninput="EDS.setRI('${path}',${i},'${k}',this.value)">`}</label>`;
      }).join('');
      return `<div class="rep-item"><div class="rep-item-hdr"><span>#${i + 1}</span><button type="button" class="btn btn-sm btn-danger" onclick='EDS.removeRI("${path}",${JSON.stringify(schema)},${i})'>✕</button></div><div class="rep-fields">${flds}</div></div>`;
    }).join('');
  },
  addRI(path, schema) { const items = EDS.getV(path) || []; const def = {}; Object.entries(schema).forEach(([k, v]) => { def[k] = v.default ?? ''; }); items.push(def); EDS.setV(path, items); EDS._refreshRep(path, schema, items); },
  removeRI(path, schema, idx) { const items = EDS.getV(path) || []; items.splice(idx, 1); EDS.setV(path, items); EDS._refreshRep(path, schema, items); },
  setRI(path, idx, key, val) { const items = EDS.getV(path) || []; if (!items[idx]) items[idx] = {}; items[idx][key] = val; EDS.setV(path, items); },
  _refreshRep(path, schema, items) { const pid = 'ri_' + path.replace(/[.\-]/g, '_'); const c = document.getElementById(pid); if (c) c.innerHTML = EDS._repItemsHtml(path, schema, items); },
  insertACF(path, fid) {
    const f = prompt('⚡ ENLACE DINÁMICO A ACF ⚡\\n\\nIngresa el "Name" exacto del campo de Advanced Custom Fields (sin espacios ni llaves).\\nEl sistema interceptará este valor y llamará a get_field() automáticamente.\\n\\nEjemplo: bajada_hero_principal');
    if (!f || !f.trim()) return;
    const val = `{{acf:${f.trim()}}}`;
    EDS.setV(path, val);
    const el = document.getElementById(fid);
    if (el) {
      el.value = val;
      el.dispatchEvent(new Event('input', { bubbles: true }));
    }
  },
  buildStep3() {
    const isEdit = !!S.editPage;
    let abHtml = '';

    if (!S.ab_test) S.ab_test = {};
    const abActive = S.ab_test.active ?? false;
    let variants = S.ab_test.variants || [];

    // Migration: if there's an old target_page_id but no variants array
    if (variants.length === 0 && S.ab_test.target_page_id) {
      variants.push({ target_page_id: S.ab_test.target_page_id, weight: S.ab_test.weight || 50 });
      S.ab_test.variants = variants;
    }

    const otherPages = (S.pages || []).filter(p => !S.editPage || p.page_id !== S.editPage.page_id);

    let totalVariantWeight = variants.reduce((sum, v) => sum + (parseInt(v.weight) || 0), 0);
    let originalWeight = Math.max(0, 100 - totalVariantWeight);

    let rowsHtml = variants.map((v, i) => {
      const opts = otherPages.map(p => `<option value="${p.page_id}" ${v.target_page_id == p.page_id ? 'selected' : ''}>${e(p.page_title)} (ID: ${p.page_id})</option>`).join('');
      return `
      <div style="display:flex;gap:10px;align-items:center;margin-bottom:8px;padding:8px;background:#fff;border:1px solid #E2E8F0;border-radius:6px">
        <div style="flex:1"><span style="font-size:10px;color:#64748B;display:block;margin-bottom:2px">Variante ${String.fromCharCode(66 + i)}</span>
          <select class="inp" style="padding:4px 8px;font-size:12px" onchange="EDS.updateABVariant(${i}, 'target_page_id', this.value)">
            <option value="">-- Seleccionar --</option>
            ${opts}
          </select>
        </div>
        <div style="width:80px"><span style="font-size:10px;color:#64748B;display:block;margin-bottom:2px">% Tráfico</span>
          <input type="number" class="inp" style="padding:4px 8px;font-size:12px" min="1" max="99" value="${v.weight}" onchange="EDS.updateABVariant(${i}, 'weight', this.value)">
        </div>
        <button class="btn btn-sm btn-danger" style="margin-top:14px" onclick="EDS.removeABVariant(${i})" title="Remover Variante">🗑️</button>
      </div>`;
    }).join('');

    abHtml = `
    <div style="margin-top:16px;padding:12px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <strong style="font-size:13px;color:#334155">⚖️ A/B Testing Multi-Variante</strong>
        <label class="tog"><input type="checkbox" id="pg-ab-on" ${abActive ? 'checked' : ''} onchange="S.ab_test.active=this.checked;EDS.renderStep()"><span class="tog-sl"></span></label>
      </div>
      <div id="ab-cfg" style="display:${abActive ? 'block' : 'none'}">
        <p style="font-size:11px;color:#64748b;margin-bottom:10px">Distribuye el tráfico entre múltiples versiones de esta página. El tráfico restante (${originalWeight}%) irá a la página Original.</p>
        <div style="margin-bottom:10px;padding:8px;background:#EFF6FF;border:1px solid #BFDBFE;border-radius:6px;font-size:12px;color:#1E3A8A;display:flex;justify-content:space-between">
          <span>Tráfico Página Original (A)</span>
          <strong>${originalWeight}%</strong>
        </div>
        ${rowsHtml}
        <button class="btn btn-sm" style="margin-top:4px" onclick="EDS.addABVariant()">+ Añadir Variante</button>
      </div>
    </div>
    `;

    return `<div style="border-bottom:1px solid var(--border);padding-bottom:14px;margin-bottom:14px"><p style="font-size:12px;color:var(--muted)">Base: <strong>${e(S.base?.name || '—')}</strong></p></div>
    ${isEdit ? '' : `<div class="f ff" style="margin-bottom:10px"><span class="lbl">Título de la página *</span><input type="text" class="inp" id="pg-t" placeholder="Mi Landing Page"></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
      <div class="f"><span class="lbl">Slug (URL)</span><input type="text" class="inp" id="pg-s" placeholder="auto-generado"></div>
      <div class="f"><span class="lbl">Estado</span><select class="inp" id="pg-st"><option value="draft">Borrador</option><option value="publish">Publicado</option><option value="private">Privado</option></select></div>
    </div>`}
    ${abHtml}
    <div style="margin-top:14px;background:#F0FDF4;border:1px solid #BBF7D0;border-radius:8px;padding:12px;font-size:12px;color:#166534">✅ ${isEdit ? 'Haz clic en "Guardar" para actualizar.' : 'Haz clic en "Crear Página" para generar con Elementor.'}</div>`;
  },
  async next() {
    const btn = document.getElementById('btn-next'); btn.disabled = true;
    try {
      if (S.step === 1) {
        if (!S.base) { notify('Elige una base', 'err'); return; }
        const ep = S.base.type === 'tpl' ? `/templates/${S.base.id}/schema` : `/blocks/${S.base.id}/schema`;
        const r = await req(ep);
        S.schema = r.variables ?? r.schema ?? {};
        if (S.editPage) {
          S.fv = JSON.parse(JSON.stringify(S.editPage.variables || {}));
        }
        S.step = 2;
      }
      else if (S.step === 2) { S.step = 3; }
      else if (S.step === 3) { await EDS.submit(); return; }
    } catch (ex) { notify(ex.message, 'err'); }
    finally { if (btn) btn.disabled = false; }
    EDS.renderStep();
  },
  prev() { if (S.step > 1) { S.step--; EDS.renderStep(); } },
  addABVariant() {
    if (!S.ab_test) S.ab_test = {};
    if (!S.ab_test.variants) S.ab_test.variants = [];
    S.ab_test.variants.push({ target_page_id: '', weight: 10 });
    EDS.renderStep();
  },
  removeABVariant(i) {
    if (S.ab_test && S.ab_test.variants) S.ab_test.variants.splice(i, 1);
    EDS.renderStep();
  },
  updateABVariant(i, key, val) {
    if (S.ab_test && S.ab_test.variants && S.ab_test.variants[i]) {
      S.ab_test.variants[i][key] = (key === 'target_page_id' ? parseInt(val || 0, 10) : parseInt(val || 0, 10));
    }
    EDS.renderStep();
  },
  async submit() {
    const btn = document.getElementById('btn-next'); btn.disabled = true; btn.textContent = '⏳...';
    try {
      const vars = S.ab_test?.variants || [];
      const reqPayload = {
        variables: S.fv,
        seo: S.seo,
        ab_test: {
          active: S.ab_test?.active || false,
          variants: vars.map(v => ({ target_page_id: parseInt(v.target_page_id || 0, 10), weight: parseInt(v.weight || 0, 10) }))
        }
      };

      if (S.editPage) {
        await req('/pages/' + S.editPage.page_id, 'PUT', reqPayload);
        notify('✅ Página actualizada.'); EDS.close(); views.pages();
      } else {
        const t = document.getElementById('pg-t')?.value || '';
        if (!t.trim()) { notify('El título es requerido', 'err'); return; }
        reqPayload.template_id = S.base.id;
        reqPayload.page_title = t;
        reqPayload.page_slug = document.getElementById('pg-s')?.value || '';
        reqPayload.status = document.getElementById('pg-st')?.value || 'draft';
        const r = await req('/pages', 'POST', reqPayload);
        notify('✅ Página creada! ID:' + r.page_id); EDS.close(); views.pages();
      }
    } catch (ex) {
      notify(ex.message, 'err');
      if (ex.details && ex.details.length > 0) {
        S.step = 2; EDS.renderStep();
        setTimeout(() => {
          let firstEl = null;
          ex.details.forEach(e => {
            const fid = 'fi_' + (e.field || '').replace(/[.\-]/g, '_');
            const el = document.getElementById(fid);
            if (el) {
              if (!firstEl) firstEl = el;
              el.style.borderColor = '#ef4444';
              el.style.backgroundColor = '#fef2f2';
              el.addEventListener('input', function _clear() {
                this.style.borderColor = ''; this.style.backgroundColor = '';
                this.removeEventListener('input', _clear);
              });

              // Expand parent section if collapsed
              const fsId = 'fs-' + e.field.split('.')[0];
              const fs = document.getElementById(fsId);
              if (fs && fs.classList.contains('coll')) fs.classList.remove('coll');
            }
          });
          if (firstEl) firstEl.focus();
        }, 50);
      }
    }
    finally { if (btn) { btn.disabled = false; btn.textContent = S.editPage ? '💾 Guardar' : '✨ Crear Página'; } }
  },
  pick(id, type, name) { S.base = { id, type, name }; document.querySelectorAll('.pc').forEach(c => c.classList.remove('sel')); event.currentTarget.classList.add('sel'); },
  toggle(id) { const el = document.getElementById(id); if (el) el.classList.toggle('coll'); },
  getV(path) { const keys = path.split('.'); let v = S.fv; for (const k of keys) v = v?.[k]; return v; },
  setV(path, val) { const keys = path.split('.'); let ref = S.fv; for (let i = 0; i < keys.length - 1; i++) { if (ref[keys[i]] == null || typeof ref[keys[i]] !== 'object') ref[keys[i]] = {}; ref = ref[keys[i]]; } ref[keys[keys.length - 1]] = val; },
  ip(fid) { const i = document.getElementById(fid), p = document.getElementById(fid + '_p'); if (!i || !p) return; if (i.value.startsWith('http') || i.value.startsWith('/')) { p.src = i.value; p.style.display = ''; } else p.style.display = 'none'; },
  media(fid) {
    if (wp && wp.media) {
      const frame = wp.media({ title: 'Selecciona una imagen', button: { text: 'Usar imagen' }, multiple: false, library: { type: 'image' } });
      frame.on('select', () => { const u = frame.state().get('selection').first().toJSON().url; document.getElementById(fid).value = u; document.getElementById(fid).dispatchEvent(new Event('input')); });
      frame.open();
    } else { notify('La galería WP no está disponible aquí', 'err'); }
  },

  /* ──────── Code Editors ──────── */
  async editTpl(id) {
    try { const d = await req('/templates/' + id); EDS.openCodeEditor(d, 'tpl'); } catch (e) { notify(e.message, 'err'); }
  },
  async editBlk(id) {
    try { const d = await req('/blocks/' + id); EDS.openCodeEditor(d, 'blk'); } catch (e) { notify(e.message, 'err'); }
  },
  openCodeEditor(d, type) {
    S.newBlock = { id: d.id, name: d.name, desc: d.description || '', cat: d.category || '', icon: d.icon || '🧩', content: d.content || '', content_mobile: d.content_mobile || '', ctype: d.content_type || 'html', fields: [], tpl_blocks: d.tpl_blocks || [] };
    if (d.schema) { Object.entries(d.schema).forEach(([k, v]) => { S.newBlock.fields.push({ key: k, label: v.label || k, type: v.type || 'text', default: v.default || '' }); }); }
    if (type === 'tpl' && (!S.newBlock.tpl_blocks || !S.newBlock.tpl_blocks.length)) {
      S.newBlock.tpl_blocks = [{ id: 'b_' + Date.now(), name: 'Bloque Importado', html: d.content || '' }];
    }
    document.getElementById('dwr-title').textContent = `Editar ${type === 'tpl' ? 'Template' : 'Componente'}: ${d.name}`;
    S.editType = type; EDS._openDrawer(); EDS.renderCodeEditor(); setTimeout(() => EDS.syncHTML(), 50);
  },
  openBlockCreator() {
    S.newBlock = { id: '', name: '', desc: '', cat: 'general', icon: '🧩', content: '<div style="background-color: #f3f4f6; padding: 40px; text-align: center; border-radius: 12px; font-family: sans-serif;">\n  <h2 style="color: #111; margin-bottom: 10px;">{{titulo}}</h2>\n  <p style="color: #666; margin: 0;">{{descripcion}}</p>\n</div>', content_mobile: '', ctype: 'html', fields: [{ key: 'titulo', label: 'Título', type: 'text', default: 'Hola Componente' }, { key: 'descripcion', label: 'Descripción', type: 'textarea', default: 'Modifica este texto desde las variables.' }] };
    document.getElementById('dwr-title').textContent = '✨ Crear Nuevo Componente';
    S.editType = 'blk'; EDS._openDrawer(); EDS.renderCodeEditor(); setTimeout(() => EDS.syncHTML(), 50);
  },
  openTemplateCreator() {
    S.newBlock = { id: '', name: '', desc: '', content: '', content_mobile: '', ctype: 'html', fields: [{ key: 'titulo_hero', label: 'Título del Hero', type: 'text', default: 'Bienvenido al sitio' }, { key: 'contenido_libre', label: 'Contenido Libre', type: 'textarea', default: '<p>Escribe tu contenido aquí.</p>' }], tpl_blocks: [{ id: 'b_' + Date.now(), name: 'Área Hero', html: '<div style="max-width: 1200px; margin: 0 auto; padding: 20px; font-family: sans-serif;">\n  <header style="background: #7C3AED; color: white; padding: 60px 40px; border-radius: 16px; margin-bottom: 20px;">\n    <h1 style="margin: 0; font-size: 3rem;">{{titulo_hero}}</h1>\n  </header>\n  <div style="background: white; padding: 40px; border-radius: 12px; min-height: 400px; box-shadow: 0 4px 6px rgba(0,0,0,0.05);">\n    {{contenido_libre}}\n  </div>\n</div>' }] };
    document.getElementById('dwr-title').textContent = '🎨 Crear Nuevo Template';
    S.editType = 'tpl'; EDS._openDrawer(); EDS.renderCodeEditor(); setTimeout(() => EDS.syncHTML(), 50);
  },
  renderTplBlocks() {
    if (!S.newBlock.tpl_blocks || !S.newBlock.tpl_blocks.length) return '';
    return S.newBlock.tpl_blocks.map((b, i) => `<div style="margin-bottom:12px;border:1px solid #333;border-radius:12px;overflow:hidden;background:#1E1E1E;" id="tpl-block-${i}">
            <div style="background:#2D2D2D;padding:8px 12px;display:flex;justify-content:space-between;align-items:center;color:#A3A3A3;font-size:12px">
                <span style="font-weight:600;color:#10B981">#${i + 1} - ${e(b.name)}</span>
                <div style="display:flex;gap:4px">
                    <button class="btn btn-sm" onclick="EDS.formatHTMLBlock(${i})" style="padding:2px 8px;font-size:11px;background:#374151;border:none;color:#10B981" title="Indentar / Formatear HTML">⇥ Format</button>
                    <button class="btn btn-sm" onclick="EDS.expandBlock(${i})" style="padding:2px 8px;font-size:11px;background:#374151;border:none;color:#A3A3A3" title="Expandir / Comprimir editor">⤢</button>
                    <button class="btn btn-sm" onclick="EDS.moveTplBlock(${i},-1)" style="padding:2px 6px" title="Subir">↑</button>
                    <button class="btn btn-sm" onclick="EDS.moveTplBlock(${i},1)" style="padding:2px 6px" title="Bajar">↓</button>
                    <div style="position:relative;display:inline-block;margin-left:8px">
                      <button class="btn btn-sm" onclick="EDS.toggleTokenDropdown(this)" style="padding:2px 8px;font-size:11px;background:#1E1B4B;border:1px solid #4338CA;color:#818CF8" title="Design Tokens">🎨 Tokens ▾</button>
                      <div class="eds-token-dropdown" style="display:none;position:absolute;top:100%;right:0;width:200px;background:#1E1B4B;border:1px solid #4338CA;border-radius:8px;padding:8px;margin-top:6px;box-shadow:0 10px 25px rgba(0,0,0,0.5);z-index:9999;text-align:left">
                          <div style="font-size:10px;text-transform:uppercase;color:#818CF8;font-weight:700;margin-bottom:6px;padding:0 4px">🎨 Colors</div>
                          ${S.tokens && S.tokens.colors && S.tokens.colors.length > 0 ? S.tokens.colors.map(c => {
      const vName = '--eds-color-' + c.name.trim().toLowerCase().replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-');
      return `<button onclick="EDS.insertDesignToken('color', '${vName}', 'tpl-ta-${i}')" style="display:flex;align-items:center;gap:8px;width:100%;text-align:left;background:transparent;border:none;color:#E0E7FF;padding:6px;border-radius:6px;cursor:pointer;font-size:11px" onmouseover="this.style.background='rgba(67, 56, 202, 0.4)'" onmouseout="this.style.background='transparent'"><span style="width:12px;height:12px;border-radius:3px;background:${e(c.value)};border:1px solid rgba(255,255,255,0.2)"></span> ${e(c.name)}</button>`;
    }).join('') : `<div style="padding:6px;font-size:10px;color:#6B7280">Sin colores.</div>`}
                      </div>
                    </div>
                    <button class="btn btn-sm btn-danger" onclick="EDS.delTplBlock(${i})" style="padding:2px 6px;margin-left:8px" title="Eliminar">🗑️</button>
                </div>
            </div>
            <textarea id="tpl-ta-${i}" class="code-area" style="border-radius:0;border:none;margin:0;min-height:200px;height:auto;font-size:12.5px;color:#e5e7eb;resize:vertical;line-height:1.55;tab-size:2;white-space:pre;font-family:ui-monospace,SFMono-Regular,monospace;padding:14px 16px" oninput="S.newBlock.tpl_blocks[${i}].html=this.value;EDS.syncHTML();EDS.autoGrow(this)">${e(b.html)}</textarea>
          </div>`).join('');
  },
  moveTplBlock(i, dir) {
    if (i + dir < 0 || i + dir >= S.newBlock.tpl_blocks.length) return;
    const temp = S.newBlock.tpl_blocks[i];
    S.newBlock.tpl_blocks[i] = S.newBlock.tpl_blocks[i + dir];
    S.newBlock.tpl_blocks[i + dir] = temp;
    EDS.renderCodeEditor(); EDS.syncHTML();
  },
  delTplBlock(i) { S.newBlock.tpl_blocks.splice(i, 1); EDS.renderCodeEditor(); EDS.syncHTML(); },
  addTplBlockHtml() { S.newBlock.tpl_blocks.push({ id: 'b_' + Date.now(), name: 'Sección HTML Libre', html: '<section>\n  \n</section>' }); EDS.renderCodeEditor(); EDS.syncHTML(); },
  showLibModal() { S._tplModalOpen = true; EDS.renderCodeEditor(); },
  async insertBlockToTpl(blkId, mode = 'shortcode') {
    try {
      const b = await req('/blocks/' + blkId);
      if (b) {
        let finalHtml = '';
        if (mode === 'html') {
          finalHtml = b.content || '';
        } else {
          finalHtml = `[eds_component id="${b.id}"]`;
        }

        S.newBlock.tpl_blocks.push({
          id: 'b_' + Date.now(),
          name: b.name + (mode === 'html' ? ' (HTML)' : ''),
          html: finalHtml,
          blkSchema: b.schema || {}   // ← carries variable definitions
        });
        S._tplModalOpen = false;
        EDS.renderCodeEditor();
        EDS.syncHTML();
        notify(mode === 'html' ? '✅ Componente insertado como HTML crudo' : '✅ Componente insertado como bloque dinámico');
      }
    } catch (e) { notify(e.message, 'err'); }
  },
  switchEditorTab(tab) {
    S._activeTab = tab || 'desktop';
    const bd = document.getElementById('btn-tab-desktop'), bm = document.getElementById('btn-tab-mobile');
    const td = document.getElementById('nb-code'), tm = document.getElementById('nb-code-mobile');
    if (!bd || !bm || !td || !tm) return;
    if (tab === 'desktop') {
      bd.style.background = '#4B5563'; bd.style.color = 'white';
      bm.style.background = 'transparent'; bm.style.color = '#9CA3AF';
      td.style.display = 'block'; tm.style.display = 'none';
    } else {
      bm.style.background = '#4B5563'; bm.style.color = 'white';
      bd.style.background = 'transparent'; bd.style.color = '#9CA3AF';
      tm.style.display = 'block'; td.style.display = 'none';
    }
  },
  configNewVariable(key) {
    const existingModal = document.getElementById('cvm-modal');
    if (existingModal) existingModal.remove();
    const modalHtml = `<div id="cvm-modal" style="position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:99999;display:flex;align-items:center;justify-content:center;">
             <div style="background:#fff;border-radius:12px;width:400px;padding:24px;box-shadow:0 25px 50px -12px rgba(0,0,0,0.25);animation:fadeIn 0.2s">
               <h3 style="margin-top:0;color:#1E1B4B;font-size:18px">✨ Nueva Variable Detectada</h3>
               <p style="color:#6B7280;font-size:13px;margin-bottom:16px">Configura rápidamente qué tipo de dato almacenará <strong>{{${e(key)}}}</strong></p>
               <div class="f" style="margin-bottom:10px"><label class="lbl">Etiqueta visible</label><input type="text" class="inp" id="cvm-lbl" value="${e(key.charAt(0).toUpperCase() + key.slice(1))}"></div>
               <div class="f" style="margin-bottom:10px"><label class="lbl">Tipo de Campo</label><select class="inp" id="cvm-typ"><option value="text">Texto Corto (text)</option><option value="textarea">Texto Largo (textarea)</option><option value="url">Enlace (url)</option><option value="image">Imagen (image)</option><option value="color">Color (color)</option><option value="boolean">Interruptor (boolean)</option></select></div>
               <div class="f" style="margin-bottom:20px"><label class="lbl">Valor por defecto</label><input type="text" class="inp" id="cvm-def" placeholder="Opcional"></div>
               <div style="display:flex;justify-content:flex-end;gap:10px"><button class="btn btn-p" onclick="EDS.saveConfigNewVariable('${e(key)}')">Guardar configuración</button></div>
             </div>
           </div>`;
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    setTimeout(() => document.getElementById('cvm-lbl')?.focus(), 50);
  },
  saveConfigNewVariable(key) {
    const ex = S.newBlock.fields.find(f => f.key === key);
    if (ex) {
      ex.label = document.getElementById('cvm-lbl').value;
      ex.type = document.getElementById('cvm-typ').value;
      ex.default = document.getElementById('cvm-def').value;
    }
    document.getElementById('cvm-modal')?.remove();
    document.getElementById('sb-rows').innerHTML = EDS.renderSchemaRows();
  },
  insertVarPrompt() {
    const k = prompt('Escribe el nombre de la variable (sin espacios ni llaves, ej: subtitulo_1):');
    if (!k) return;
    const kf = k.toLowerCase().replace(/[^a-z0-9_]/g, '');
    if (!kf) return;
    const tid = S._activeTab === 'mobile' ? 'nb-code-mobile' : 'nb-code';
    const ta = document.getElementById(tid);
    if (!ta) return;
    const s = ta.selectionStart, e = ta.selectionEnd;
    const v = ta.value;
    ta.value = v.substring(0, s) + '{{' + kf + '}}' + v.substring(e);

    if (S._activeTab === 'mobile') {
      S.newBlock.content_mobile = ta.value;
    } else {
      S.newBlock.content = ta.value;
    }

    // Trigger sync to properly render UI
    EDS.syncHTML();

    ta.focus();
    ta.selectionStart = ta.selectionEnd = s + kf.length + 4;
  },
  insertDesignToken(type, val, targetTextAreaId = null) {
    const tid = targetTextAreaId || (S._activeTab === 'mobile' ? 'nb-code-mobile' : 'nb-code');
    const ta = document.getElementById(tid);
    if (!ta) return;
    const s = ta.selectionStart, e = ta.selectionEnd;
    const v = ta.value;

    // Instead of raw var(...), we insert a full valid css snippet to make it easy to use inside inline styles.
    const insertion = type === 'color' ? 'color: var(' + val + ')' : 'font-family: var(' + val + ')';
    ta.value = v.substring(0, s) + insertion + v.substring(e);

    if (!targetTextAreaId) {
      if (S._activeTab === 'mobile') {
        S.newBlock.content_mobile = ta.value;
      } else {
        S.newBlock.content = ta.value;
      }
    } else {
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    }

    EDS.syncHTML();
    ta.focus();
    ta.selectionStart = ta.selectionEnd = s + insertion.length;

    // Close dropdown if open
    document.querySelectorAll('.eds-token-dropdown').forEach(d => d.style.display = 'none');
  },
  insertTypographyToken(baseVarName, targetTextAreaId = null) {
    const tid = targetTextAreaId || (S._activeTab === 'mobile' ? 'nb-code-mobile' : 'nb-code');
    const ta = document.getElementById(tid);
    if (!ta) return;
    const s = ta.selectionStart, e = ta.selectionEnd;
    const v = ta.value;

    const insertion = `font-family: var(${baseVarName}-font-family); font-weight: var(${baseVarName}-font-weight); font-size: var(${baseVarName}-font-size)`;
    ta.value = v.substring(0, s) + insertion + v.substring(e);

    if (!targetTextAreaId) {
      if (S._activeTab === 'mobile') {
        S.newBlock.content_mobile = ta.value;
      } else {
        S.newBlock.content = ta.value;
      }
    } else {
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    }

    EDS.syncHTML();
    ta.focus();
    ta.selectionStart = ta.selectionEnd = s + insertion.length;

    // Close dropdown if open
    document.querySelectorAll('.eds-token-dropdown').forEach(d => d.style.display = 'none');
  },
  toggleTokenDropdown(btn) {
    const dd = btn.nextElementSibling;
    if (dd && dd.classList.contains('eds-token-dropdown')) {
      dd.style.display = dd.style.display === 'none' ? 'block' : 'none';
    }
  },
  syncHTML() {
    try {
      let fullHTML = '';
      if (S.editType === 'tpl') {
        fullHTML = (S.newBlock.tpl_blocks || []).map(x => x.html || '').join('\n');
      } else {
        // Direct DOM fallback to prevent state desync
        const td = document.getElementById('nb-code');
        const tm = document.getElementById('nb-code-mobile');
        if (td) S.newBlock.content = td.value;
        if (tm) S.newBlock.content_mobile = tm.value;
        fullHTML = (S.newBlock.content || '') + '\n' + (S.newBlock.content_mobile || '');
      }

      const keys = [];
      S._varCounts = {};

      // Ultra-safe parsing avoiding Regex entirely
      let i = 0;
      while (i < fullHTML.length) {
        const start = fullHTML.indexOf('{{', i);
        if (start === -1) break;
        const end = fullHTML.indexOf('}}', start + 2);
        if (end === -1) break;

        const varName = fullHTML.substring(start + 2, end).trim();
        let isValid = varName.length > 0;
        for (let c = 0; c < varName.length && isValid; c++) {
          let code = varName.charCodeAt(c);
          if (!(code > 47 && code < 58) && !(code > 64 && code < 91) && !(code > 96 && code < 123) && code !== 95) {
            isValid = false;
          }
        }
        if (isValid) {
          if (!keys.includes(varName)) keys.push(varName);
          S._varCounts[varName] = (S._varCounts[varName] || 0) + 1;
        }
        i = end + 2;
      }

      if (!S.newBlock.fields) S.newBlock.fields = [];

      // Build a map of variables already defined by inserted components.
      // These are auto-imported without showing the "Nueva Variable" modal.
      const knownFromComponents = {};
      if (S.editType === 'tpl') {
        (S.newBlock.tpl_blocks || []).forEach(blk => {
          if (blk.blkSchema && typeof blk.blkSchema === 'object') {
            Object.entries(blk.blkSchema).forEach(([k, v]) => {
              if (!knownFromComponents[k]) {
                knownFromComponents[k] = v;
              }
              // CRITICAL FIX: The var doesn't appear as {{k}} in the Template HTML, 
              // it's hidden inside [eds_component]. We MUST force it into 'keys'
              if (!keys.includes(k)) {
                keys.push(k);
              }
            });
          }
        });
      }

      const nFields = [];
      const newAddedKeys = [];  // only truly-new vars (custom HTML) trigger modal

      keys.forEach(k => {
        const ex = S.newBlock.fields.find(f => f && f.key === k);
        if (ex) {
          // Already known — keep as-is
          nFields.push(ex);
        } else if (knownFromComponents[k]) {
          // Defined in a component schema — auto-import (no modal)
          const def = knownFromComponents[k];
          nFields.push({
            key: k,
            label: def.label || k.charAt(0).toUpperCase() + k.slice(1),
            type: def.type || 'text',
            default: def.default ?? ''
          });
        } else {
          // Truly new variable (custom HTML block) — prompt user
          nFields.push({ key: k, label: k.charAt(0).toUpperCase() + k.slice(1), type: 'text', default: '' });
          newAddedKeys.push(k);
        }
      });

      S.newBlock.fields = nFields;

      // ALWAYS force render to avoid DOM disconnect issues
      const sbRows = document.getElementById('sb-rows');
      if (sbRows) {
        sbRows.innerHTML = EDS.renderSchemaRows();
      }

      if (newAddedKeys.length > 0) {
        // Wait slightly to ensure DOM is ready before opening modal
        setTimeout(() => EDS.configNewVariable(newAddedKeys[0]), 50);
      }
    } catch (err) {
      console.error('[EDS] Error fatal en syncHTML:', err);
    }
  },
  renderCodeEditor() {
    const nb = S.newBlock;
    const isTpl = S.editType === 'tpl';
    document.getElementById('dwr-body').innerHTML = `<div class="cform" style="width:100%">
      
      <div class="cform-row">
        <div class="f"><label class="lbl">ID / Slug único (sin espacios) *</label><input class="inp" id="nb-id" ${nb.id ? 'readonly' : ''} placeholder="mi-slug-unico" value="${e(nb.id)}" oninput="this.value=this.value.toLowerCase().replace(/[^a-z0-9-]/g,'');S.newBlock.id=this.value"></div>
        <div class="f"><label class="lbl">Nombre visible *</label><input class="inp" id="nb-name" placeholder="Ej: Mi Bloque / Mi Template" value="${e(nb.name)}" oninput="S.newBlock.name=this.value; if(!document.getElementById('nb-id').readOnly) { const s=this.value.toLowerCase().normalize('NFD').replace(/[\\u0300-\\u036f]/g, '').replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, ''); document.getElementById('nb-id').value=s; S.newBlock.id=s; }"></div>
      </div>
      ${!isTpl ? `
      <div class="cform-row">
        <div class="f"><label class="lbl">Categoría (Agrupador visual)</label><input class="inp" id="nb-cat" placeholder="cta / contenido / hero..." value="${e(nb.cat)}" oninput="S.newBlock.cat=this.value.trim().toLowerCase()"></div>
        <div class="f"><label class="lbl">Icono (Emoji para destacar)</label><input class="inp" id="nb-ico" placeholder="🧩" value="${e(nb.icon)}" oninput="S.newBlock.icon=this.value"></div>
      </div>`: ''}
      <div class="f"><label class="lbl">Descripción opcional</label><textarea class="inp" style="min-height:40px" id="nb-desc" placeholder="Sirve para saber rápidamente qué hace..." oninput="S.newBlock.desc=this.value">${e(nb.desc)}</textarea></div>

      <div class="f ff" style="margin-top:14px;background:#1E1E1E;padding:${isTpl ? '12px' : '0'};border-radius:12px;overflow:${isTpl ? 'visible' : 'hidden'};box-shadow:0 10px 15px -3px rgba(0,0,0,0.1), 0 4px 6px -2px rgba(0,0,0,0.05); border: 1px solid #333; ${!isTpl ? 'resize: vertical; min-height: 380px; display: flex; flex-direction: column;' : ''}">
        ${isTpl ? `
          <div style="margin-bottom:12px;display:flex;justify-content:space-between;align-items:center">
            <span style="color:#10B981;font-weight:600;font-size:13px">🧩 Constructor de Templates</span>
            <div style="display:flex;gap:8px">
              <button class="btn btn-sm" style="background:#374151;border:none;color:#fff" onclick="EDS.addTplBlockHtml()">+ Añadir HTML</button>
              <button class="btn btn-sm btn-p" onclick="EDS.showLibModal()">📚 Añadir Componente</button>
            </div>
          </div>
          ${EDS.renderTplBlocks()}
        ` : `
        <div style="background:#2D2D2D;padding:12px 16px;color:#A3A3A3;font-size:12px;font-family:ui-monospace,SFMono-Regular,monospace;display:flex;justify-content:space-between;align-items:center;flex-shrink:0;">
            <div style="display:flex;gap:4px">
              <button class="btn btn-sm" id="btn-tab-desktop" onclick="EDS.switchEditorTab('desktop')" style="background:#4B5563;color:white;border:none">💻 Desktop HTML</button>
              <button class="btn btn-sm" id="btn-tab-mobile" onclick="EDS.switchEditorTab('mobile')" style="background:transparent;color:#9CA3AF;border:none">📱 Mobile HTML</button>
            </div>
            <div style="display:flex;gap:12px;align-items:center">
                
                <div style="position:relative">
                  <button class="btn btn-sm" onclick="EDS.toggleTokenDropdown(this)" style="background:#4B5563;color:white;border:none;padding:4px 10px;font-size:11px" title="Insertar Colors y Tipografías globales">🎨 Design Tokens ▾</button>
                  <div class="eds-token-dropdown" style="display:none;position:absolute;top:100%;right:0;width:240px;background:#1E1B4B;border:1px solid #4338CA;border-radius:8px;padding:8px;margin-top:6px;box-shadow:0 10px 25px rgba(0,0,0,0.5);z-index:9999;max-height:300px;overflow-y:auto">
                      <div style="font-size:10px;text-transform:uppercase;color:#818CF8;font-weight:700;margin-bottom:6px;padding:0 4px">🎨 Colors</div>
                      ${S.tokens && S.tokens.colors && S.tokens.colors.length > 0 ? S.tokens.colors.map(c => {
      let cleanName = c.name.trim().toLowerCase().replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-');
      if (!cleanName.startsWith('-')) cleanName = '-' + cleanName;
      const vName = '--eds-color' + cleanName;
      return `<button onclick="EDS.insertDesignToken('color', '${vName}')" style="display:flex;align-items:center;gap:8px;width:100%;text-align:left;background:transparent;border:none;color:#E0E7FF;padding:6px;border-radius:6px;cursor:pointer;font-size:11px" onmouseover="this.style.background='rgba(67, 56, 202, 0.4)'" onmouseout="this.style.background='transparent'"><span style="width:12px;height:12px;border-radius:3px;background:${e(c.value)};border:1px solid rgba(255,255,255,0.2)"></span> ${e(c.name)}</button>`;
    }).join('') : `<div style="padding:6px;font-size:10px;color:#6B7280;margin-bottom:8px">No hay colores.</div>`}
                      
                      <div style="font-size:10px;text-transform:uppercase;color:#818CF8;font-weight:700;margin-top:12px;margin-bottom:6px;padding:0 4px">🔤 Typography</div>
                      ${S.tokens && S.tokens.typography && S.tokens.typography.length > 0 ? S.tokens.typography.map(t => {
      let cleanName = (t.name || t.family).trim().toLowerCase().replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-');
      if (!cleanName.startsWith('-')) cleanName = '-' + cleanName;
      const vName = '--eds-typography' + cleanName;
      const sizeStr = t.size ? `, ${e(t.size)}` : '';
      return `<button onclick="EDS.insertTypographyToken('${vName}')" style="display:flex;flex-direction:column;gap:2px;width:100%;text-align:left;background:transparent;border:none;color:#E0E7FF;padding:6px;border-radius:6px;cursor:pointer;font-size:11px" onmouseover="this.style.background='rgba(67, 56, 202, 0.4)'" onmouseout="this.style.background='transparent'">
        <span style="font-weight:600">${e(t.name || t.family)}</span>
        <span style="color:#A5B4FC;font-size:9.5px">${e(t.family)} - ${e(t.weight)}${sizeStr}</span>
      </button>`;
    }).join('') : `<div style="padding:6px;font-size:10px;color:#6B7280">No hay tipografías.</div>`}
                  </div>
                </div>

                <button class="btn btn-sm" onclick="EDS.insertVarPrompt()" style="background:#4B5563;color:white;border:none;padding:4px 10px;font-size:11px" title="Insertar variable local de componente donde esté el cursor">+ Insertar Variable</button>
                <div style="font-size:12px;border-left:1px solid #4B5563;padding-left:12px"><span style="color:#10B981;font-weight:600">✨ {{llaves}}</span></div>
            </div>
        </div>
        <textarea id="nb-code" class="code-area" style="border-radius:0;margin:0;background:transparent;box-shadow:none;border:none;min-height:320px;height:auto;flex:1;width:100%;resize:vertical;padding:16px;font-size:12.5px;color:#e5e7eb;line-height:1.55;tab-size:2;white-space:pre;font-family:ui-monospace,SFMono-Regular,monospace" oninput="S.newBlock.content=this.value;EDS.syncHTML();EDS.autoGrow(this)" placeholder="<div>Tu HTML aquí...</div>">${e(nb.content)}</textarea>
        <textarea id="nb-code-mobile" class="code-area" style="border-radius:0;margin:0;background:transparent;box-shadow:none;border:none;height:100%;flex:1;width:100%;display:none;resize:none;padding:16px;font-size:13px;color:#e5e7eb" oninput="S.newBlock.content_mobile=this.value; EDS.syncHTML()" placeholder="<div class='m-only'>HTML exclusivo para mobile (opcional)...</div>">${e(nb.content_mobile || '')}</textarea>
        <!-- Poka yoke: forced to always be html mapping -->
        <input type="hidden" id="nb-ctype" value="html">
        `}
      </div>

      <div class="schema-builder" style="margin-top:10px;border-color:#D1FAE5;background:#F0FDF4;box-shadow:0 1px 2px rgba(0,0,0,0.05)">
        <div class="sb-hdr" style="background:transparent;color:#065F46;border-bottom:1px solid #D1FAE5;font-size:13px">
            <div>
                <strong>🪄 Variables Sincronizadas (Poka-yoke)</strong>
                <div style="font-size:11px;font-weight:400;margin-top:2px;opacity:0.8;color:#047857">Escribe <code>{{tu_variable}}</code> en el editor HTML y aparecerá aquí mágicamente.</div>
            </div>
        </div>
        <div id="sb-rows">${EDS.renderSchemaRows()}</div>
      </div>
      ${S._tplModalOpen ? `<div style="position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:10000;display:flex;align-items:center;justify-content:center"><div style="background:#F5F3FF;width:900px;max-height:85vh;overflow-y:auto;border-radius:12px;padding:24px;box-shadow:0 25px 50px -12px rgba(0,0,0,0.25)">
          <div style="display:flex;justify-content:space-between;margin-bottom:20px"><h3 style="font-size:18px;font-weight:700;color:#1E1B4B">📚 Insertar Componente</h3><button class="btn btn-sm" onclick="S._tplModalOpen=false;EDS.renderCodeEditor()">✕ Cerrar</button></div>
          <div class="g3">
            ${S.blks.map(b => `<div class="bcard">
              <div class="bcard-prev">${b.preview_url ? `<img src="${e(b.preview_url)}" style="width:100%;height:100%;object-fit:cover">` : `<span style="font-size:46px">${e(b.icon || '🧩')}</span>`}</div>
              <div class="bcard-body" style="background:white;padding:14px;"><div class="bcard-name">${e(b.name)}</div><div class="bcard-desc">${e(b.description || '')}</div></div>
              <div class="bcard-foot" style="background:#FAFAFA;display:flex;gap:8px">
                <button class="btn btn-sm btn-p" style="flex:1" onclick="EDS.insertBlockToTpl('${e(b.id)}', 'shortcode')" title="Insertar como shortcode dinámico">➕ Shortcode</button>
                <button class="btn btn-sm" style="flex:1;background:#4B5563;color:white;border:none" onclick="EDS.insertBlockToTpl('${e(b.id)}', 'html')" title="Insertar el código HTML crudo">➕ HTML Crudo</button>
              </div>
            </div>`).join('')}
          </div>
      </div></div>` : ''}
    </div>`;
    document.getElementById('dwr-foot').innerHTML = `<div style="flex:1"></div><button class="btn btn-p" id="btn-save-ci" onclick="EDS.saveCodeItem()" style="font-size:14px;padding:10px 24px;background:#111!important;border-color:#111!important">🚀 Compilar y Guardar</button>`;
    setTimeout(() => {
      // Auto-format all tpl blocks and grow textareas
      if (S.editType === 'tpl') {
        (S.newBlock.tpl_blocks || []).forEach((b, i) => {
          const ta = document.getElementById('tpl-ta-' + i);
          if (ta) {
            ta.value = EDS.prettyHTML(b.html || '');
            S.newBlock.tpl_blocks[i].html = ta.value;
            EDS.autoGrow(ta);
            // Tab key → 2 spaces indent
            ta.addEventListener('keydown', function (ev) {
              if (ev.key === 'Tab') {
                ev.preventDefault();
                const s = this.selectionStart, e = this.selectionEnd;
                this.value = this.value.substring(0, s) + '  ' + this.value.substring(e);
                this.selectionStart = this.selectionEnd = s + 2;
              }
            });
          }
        });
      } else {
        const ta = document.getElementById('nb-code');
        if (ta) {
          EDS.autoGrow(ta);
          ta.addEventListener('keydown', function (ev) {
            if (ev.key === 'Tab') {
              ev.preventDefault();
              const s = this.selectionStart, e = this.selectionEnd;
              this.value = this.value.substring(0, s) + '  ' + this.value.substring(e);
              this.selectionStart = this.selectionEnd = s + 2;
            }
          });
        }
      }
    }, 80);
  },
  renderTokens() {
    const b = document.getElementById('eds-body');
    if (!S.tokens.typography) S.tokens.typography = [];
    const colors = S.tokens.colors;
    const typography = S.tokens.typography;

    window._addTokenColor = () => {
      S.tokens.colors.push({ name: 'Nuevo Color', value: '#10B981' });
      EDS.renderTokens();
    };
    window._removeTokenColor = (idx) => {
      S.tokens.colors.splice(idx, 1);
      EDS.renderTokens();
    };

    window._addTokenTypography = () => {
      S.tokens.typography.push({ name: 'Nueva Tipografía', family: 'Montserrat', weight: '400', size: '16px' });
      EDS.renderTokens();
    };
    window._removeTokenTypography = (idx) => {
      S.tokens.typography.splice(idx, 1);
      EDS.renderTokens();
    };

    b.innerHTML = `
      <div class="topbar" style="margin-bottom:24px;border-bottom:1px solid #E5E7EB;padding-bottom:16px">
        <div>
          <h2 style="margin:0;font-size:22px">✨ Design System</h2>
          <p style="margin:4px 0 0;color:#6B7280;font-size:13px">Define Colors and Typography variables natively. These will be injected globally as CSS variables across all EDS pages.</p>
        </div>
        <button class="btn btn-p" onclick="EDS.saveTokens()">💾 Save Tokens</button>
      </div>

      <div class="eds-tokens-grid" style="display:flex;flex-direction:column;gap:32px">
        <!-- COLORS COLLECTION -->
        <div>
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
            <h3 style="margin:0;font-size:16px;display:flex;align-items:center;gap:8px;color:#111827"><span style="color:#10B981">🎨</span> Colors</h3>
            <button class="btn btn-sm" onclick="window._addTokenColor()" style="background:#374151;color:#fff;border:none">+ Add Color</button>
          </div>
          
          <div class="bcard" style="padding:0;overflow:hidden;border:1px solid #E5E7EB;border-radius:8px">
            <table style="width:100%;border-collapse:collapse;text-align:left">
              <thead>
                <tr style="background:#F9FAFB;border-bottom:1px solid #E5E7EB">
                  <th style="padding:12px 16px;font-weight:600;font-size:12px;color:#4B5563;width:50px"></th>
                  <th style="padding:12px 16px;font-weight:600;font-size:12px;color:#4B5563">Name</th>
                  <th style="padding:12px 16px;font-weight:600;font-size:12px;color:#4B5563;width:200px">Value (Hex/RGBA)</th>
                  <th style="padding:12px 16px;font-weight:600;font-size:12px;color:#4B5563;width:250px">CSS Variable Preview</th>
                  <th style="padding:12px 16px;width:50px"></th>
                </tr>
              </thead>
              <tbody>
                ${colors.length === 0 ? `<tr><td colspan="5" style="padding:24px;text-align:center;color:#6B7280;font-size:13px;background:#FFF">No colors defined yet. Add one to get started.</td></tr>` :
        colors.map((c, i) => {
          let cleanName = c.name.trim().toLowerCase().replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-');
          if (!cleanName.startsWith('-')) cleanName = '-' + cleanName;
          const cssVar = '--eds-color' + cleanName;
          return `
                  <tr style="border-bottom:1px solid #E5E7EB;background:#FFFFFF">
                    <td style="padding:12px 16px">
                      <div style="width:28px;height:28px;border-radius:6px;background:${e(c.value)};border:1px solid rgba(0,0,0,0.1);box-shadow:inset 0 2px 4px rgba(0,0,0,0.05)"></div>
                    </td>
                    <td style="padding:12px 16px">
                      <input class="inp" type="text" value="${e(c.name)}" placeholder="e.g. Brand Primary" oninput="S.tokens.colors[${i}].name=this.value; let cl=this.value.trim().toLowerCase().replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-'); if(!cl.startsWith('-')) cl = '-' + cl; this.closest('tr').querySelector('.css-prev').textContent='--eds-color'+cl;" style="background:transparent;border-color:transparent;padding-left:0;font-size:13px;font-weight:500;width:100%;color:#111827">
                    </td>
                    <td style="padding:12px 16px">
                      <div style="display:flex;align-items:center;gap:8px">
                        <input type="color" value="${e(c.value.length === 7 ? c.value : '#000000')}" oninput="this.nextElementSibling.value=this.value; S.tokens.colors[${i}].value=this.value; this.closest('tr').querySelector('div').style.background=this.value" style="width:24px;height:24px;padding:0;border:none;border-radius:4px;cursor:pointer;background:transparent">
                        <input class="inp" type="text" value="${e(c.value)}" oninput="S.tokens.colors[${i}].value=this.value; this.previousElementSibling.value=this.value.length === 7 ? this.value : '#000000'; this.closest('tr').querySelector('div').style.background=this.value" style="font-family:monospace;font-size:12px;background:#F9FAFB;color:#374151;border:1px solid #E5E7EB;width:120px">
                      </div>
                    </td>
                    <td style="padding:12px 16px">
                      <code class="css-prev" style="background:#ECFDF5;color:#059669;padding:4px 8px;border-radius:4px;font-size:11px;border:1px solid #A7F3D0">${e(cssVar)}</code>
                    </td>
                    <td style="padding:12px 16px;text-align:right">
                      <button class="btn btn-sm btn-danger" onclick="window._removeTokenColor(${i})" style="padding:4px 8px" title="Remove Color">✕</button>
                    </td>
                  </tr>
                `}).join('')}
              </tbody>
            </table>
          </div>
        </div>
        
        <!-- TYPOGRAPHY COLLECTION -->
        <div style="margin-top:24px">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
            <h3 style="margin:0;font-size:16px;display:flex;align-items:center;gap:8px;color:#111827"><span style="color:#6366f1">🔤</span> Typography</h3>
            <button class="btn btn-sm" onclick="window._addTokenTypography()" style="background:#374151;color:#fff;border:none">+ Add Typography</button>
          </div>
          
          <div class="bcard" style="padding:0;overflow:hidden;border:1px solid #E5E7EB;border-radius:8px">
            <table style="width:100%;border-collapse:collapse;text-align:left">
              <thead>
                <tr style="background:#F9FAFB;border-bottom:1px solid #E5E7EB">
                  <th style="padding:12px 16px;font-weight:600;font-size:12px;color:#4B5563">Name</th>
                  <th style="padding:12px 16px;font-weight:600;font-size:12px;color:#4B5563;width:200px">Font Family</th>
                  <th style="padding:12px 16px;font-weight:600;font-size:12px;color:#4B5563;width:130px">Font Weight</th>
                  <th style="padding:12px 16px;font-weight:600;font-size:12px;color:#4B5563;width:120px">Font Size</th>
                  <th style="padding:12px 16px;font-weight:600;font-size:12px;color:#4B5563;width:200px">CSS Inline Preview</th>
                  <th style="padding:12px 16px;width:50px"></th>
                </tr>
              </thead>
              <tbody>
                ${typography.length === 0 ? `<tr><td colspan="6" style="padding:24px;text-align:center;color:#6B7280;font-size:13px;background:#FFF">No typography items defined yet. Add one to get started.</td></tr>` :
        typography.map((t, i) => {
          let cleanName = (t.name || t.family).trim().toLowerCase().replace(/[^a-z0-9]/g, '-').replace(/-+/g, '-');
          if (!cleanName.startsWith('-')) cleanName = '-' + cleanName;
          const vName = '--eds-typography' + cleanName;
          return `
                  <tr style="border-bottom:1px solid #E5E7EB;background:#FFFFFF">
                    <td style="padding:12px 16px">
                      <input class="inp" type="text" value="${e(t.name || t.family)}" placeholder="e.g. Heading Font" oninput="S.tokens.typography[${i}].name=this.value" style="background:transparent;border-color:transparent;padding-left:0;font-size:13px;font-weight:500;width:100%;color:#111827">
                    </td>
                    <td style="padding:12px 16px">
                      <input class="inp" type="text" value="${e(t.family)}" placeholder="e.g. Montserrat" oninput="S.tokens.typography[${i}].family=this.value;" style="font-family:monospace;font-size:12px;background:#F9FAFB;color:#374151;border:1px solid #E5E7EB;width:100%">
                    </td>
                    <td style="padding:12px 16px">
                      <select class="inp" onchange="S.tokens.typography[${i}].weight=this.value;" style="font-family:monospace;font-size:12px;background:#F9FAFB;color:#374151;border:1px solid #E5E7EB;width:100%">
                        <option value="100" ${t.weight === '100' ? 'selected' : ''}>100 Thin</option>
                        <option value="300" ${t.weight === '300' ? 'selected' : ''}>300 Light</option>
                        <option value="400" ${t.weight === '400' ? 'selected' : ''}>400 Normal</option>
                        <option value="500" ${t.weight === '500' ? 'selected' : ''}>500 Medium</option>
                        <option value="600" ${t.weight === '600' ? 'selected' : ''}>600 Semibold</option>
                        <option value="700" ${t.weight === '700' ? 'selected' : ''}>700 Bold</option>
                        <option value="800" ${t.weight === '800' ? 'selected' : ''}>800 Extra</option>
                        <option value="900" ${t.weight === '900' ? 'selected' : ''}>900 Black</option>
                      </select>
                    </td>
                    <td style="padding:12px 16px">
                      <input class="inp" type="text" value="${e(t.size || '')}" placeholder="16px, 1.2rem..." oninput="S.tokens.typography[${i}].size=this.value;" style="font-family:monospace;font-size:12px;background:#F9FAFB;color:#374151;border:1px solid #E5E7EB;width:100%">
                    </td>
                    <td style="padding:12px 16px">
                      <div class="css-prev" style="background:#EEF2FF;color:#4F46E5;padding:4px 8px;border-radius:4px;font-size:10px;font-family:monospace;border:1px solid #C7D2FE">
                        font-family: var(${vName}-font-family);<br>
                        font-weight: var(${vName}-font-weight);<br>
                        font-size: var(${vName}-font-size)
                      </div>
                    </td>
                    <td style="padding:12px 16px;text-align:right">
                      <button class="btn btn-sm btn-danger" onclick="window._removeTokenTypography(${i})" style="padding:4px 8px" title="Remove Typography">✕</button>
                    </td>
                  </tr>
                `}).join('')}
              </tbody>
            </table>
          </div>
        </div>
        
      </div>
    `;
  },
  renderSchemaRows() {
    try {
      if (!S.newBlock.fields || !S.newBlock.fields.length) {
        const td = document.getElementById('nb-code');
        const hLen = S.newBlock.content ? S.newBlock.content.length : '0';
        const vLen = td ? td.value.length : 'null';
        const dbg = `DEBUG [td:${!!td}, tLen:${vLen}, cLen:${hLen}]`;
        return `<div style="padding:30px;text-align:center;color:#065F46;font-size:14px"><div style="font-size:42px;margin-bottom:12px;opacity:0.8">🪄</div>Escribe <strong>{{tu_variable}}</strong> en el HTML para generar un campo.<br><br><span style="font-size:11px;color:#EF4444;font-family:monospace">${dbg}</span></div>`;
      }

      return S.newBlock.fields.map((f, i) => {
        const count = (S._varCounts && S._varCounts[f.key]) || 1;
        let inOther = false;
        if (S.blks && Array.isArray(S.blks)) {
          inOther = S.blks.some(b => b && b.id !== S.newBlock.id && b.schema && typeof b.schema === 'object' && f.key in b.schema);
        }

        const isWarn = count > 1 || inOther;
        let warns = [];
        if (count > 1) warns.push(`Usada ${count} veces aquí`);
        if (inOther) warns.push(`Usada en otro(s) comp.`);

        const duplicateStyle = isWarn ? 'border-color:#EAB308;background:#FEFCE8;' : 'border-bottom-color:#E5E7EB;';
        const duplicateBadge = isWarn ? `<span style="position:absolute;right:10px;top:-10px;background:#EAB308;color:#422006;font-size:10px;padding:2px 6px;border-radius:10px;font-weight:bold;z-index:2;box-shadow:0 2px 4px rgba(0,0,0,0.1)">⚠️ ${e(warns.join(' | '))}</span>` : '';

        return `<div class="sb-row" style="background:#fff;border-bottom:1px solid;row-gap:8px;padding:8px 14px;grid-template-columns:1.3fr 1.3fr auto 1.3fr;position:relative;${duplicateStyle}">
          ${duplicateBadge}
          <div style="position:relative">
            <span style="position:absolute;left:10px;top:7px;color:#A78BFA;font-family:monospace;font-weight:700">{{</span>
            <input class="inp" style="padding-left:32px;font-family:monospace;border-color:#10B981;color:#10B981;font-weight:600;background:#ECFDF5;font-size:12px;height:34px;padding-right:24px;" value="${e(f.key)}" readonly title="Modifica en el HTML">
            ${S.editType === 'blk' ? `<button onclick="EDS.renameVariable('${e(f.key)}')" title="Refactorizar / Migrar Variable" style="position:absolute;right:6px;top:7px;background:white;border:1px solid #10B981;color:#10B981;border-radius:4px;cursor:pointer;padding:2px 4px;font-size:10px" onmouseover="this.style.background='#10B981';this.style.color='white'" onmouseout="this.style.background='white';this.style.color='#10B981'">♻️</button>` : ''}
          </div>
          <input class="inp" style="font-size:13px;height:34px" value="${e(f.label)}" placeholder="Etiqueta visible (Ej: Título)" title="Nombre que verá el usuario" oninput="S.newBlock.fields[${i}].label=this.value">
          <select class="inp" style="max-width:130px;font-size:13px;height:34px" onchange="S.newBlock.fields[${i}].type=this.value">
            ${['text', 'textarea', 'url', 'color', 'image', 'boolean', 'repeater'].map(t => `<option value="${t}"${f.type === t ? ' selected' : ''}>${t}</option>`).join('')}
          </select>
          <input class="inp" style="font-size:13px;height:34px" value="${e(f.default)}" placeholder="Valor por defecto" oninput="S.newBlock.fields[${i}].default=this.value">
        </div>`;
      }).join('');
    } catch (err) {
      console.error("[EDS] Error en renderSchemaRows:", err);
      return `<div style="padding:20px;color:red;font-weight:bold">¡Error renderizando variables! Revise la consola.</div>`;
    }
  },
  addField() { S.newBlock.fields.push({ key: '', label: '', type: 'text', default: '' }); document.getElementById('sb-rows').innerHTML = EDS.renderSchemaRows(); },
  removeField(i) { S.newBlock.fields.splice(i, 1); document.getElementById('sb-rows').innerHTML = EDS.renderSchemaRows(); },
  async renameVariable(oldKey) {
    if (!S.newBlock || !S.newBlock.id) {
      notify('Debes guardar el bloque primero para usar la migración.', 'err');
      return;
    }
    const newKey = prompt(`♻️ MIGRACIÓN TOPOLÓGICA DE VARIABLE ♻️\n\nComponente: ${S.newBlock.name}\nVariable actual a buscar en todas las páginas: {{${oldKey}}}\n\nEscribe el NUEVO NOMBRE de la variable (sin llaves ni espacios):`);
    if (!newKey || newKey.trim() === '') return;

    let cleanNewKey = newKey.toLowerCase().replace(/[^a-z0-9_]/g, '');
    if (cleanNewKey === oldKey) {
      notify('El nuevo nombre es igual al anterior.', 'err');
      return;
    }

    if (!confirm(`⚠️ ATENCIÓN: Esta acción buscará y modificará esta variable en TODAS LAS PÁGINAS que usen este bloque.\n\nCambiarás: ${oldKey} -> ${cleanNewKey}\n\n¿Deseas continuar?`)) return;

    try {
      notify('🚀 Iniciando Migración Topológica en la BD...', 'info');
      const res = await req(`/blocks/${S.newBlock.id}/rename-variable`, 'POST', {
        old_key: oldKey,
        new_key: cleanNewKey
      });
      if (res.message) notify(res.message + ` (Páginas actualizadas: ${res.pages_updated})`);

      // Update local content HTML regex replace
      const ta = document.getElementById(S._activeTab === 'mobile' ? 'nb-code-mobile' : 'nb-code');
      if (ta) {
        const regex = new RegExp(`{{${oldKey}}}`, 'g');
        ta.value = ta.value.replace(regex, `{{${cleanNewKey}}}`);
        ta.dispatchEvent(new Event('input', { bubbles: true }));
      }

      EDS.syncHTML();
      EDS.saveCodeItem(); // auto-save block
    } catch (err) {
      notify('Error en la migración: ' + err.message, 'err');
    }
  },
  async saveCodeItem() {
    const nb = S.newBlock;
    const id = document.getElementById('nb-id')?.value || nb.id;
    const name = document.getElementById('nb-name')?.value || nb.name;
    if (!id.trim() || !name.trim()) { notify('ID / Slug y Nombre son obligatorios', 'err'); return; }

    // Build schema & poke-yoke keys
    const schema = {};
    nb.fields.forEach(f => {
      let k = f.key.trim().toLowerCase().replace(/[^a-z0-9_]/g, '');
      if (k) schema[k] = { type: f.type, label: f.label || k, default: f.default };
    });

    const isTpl = S.editType === 'tpl';
    let content = '';
    const ctype = 'html';
    const tpl_blocks = isTpl ? (S.newBlock.tpl_blocks || []) : [];

    if (isTpl) {
      content = tpl_blocks.map(b => b.html).join('\n\n');
    } else {
      content = document.getElementById('nb-code')?.value || '';
    }

    if (!content.trim() && isTpl) {
      notify('El template no tiene contenido o bloques.', 'err'); return;
    }

    const btn = document.getElementById('btn-save-ci'); btn.disabled = true; btn.textContent = '⏳ Compilando...';
    try {
      nb.id = id; nb.name = name; nb.desc = document.getElementById('nb-desc')?.value || nb.desc;
      if (S.editType === 'blk') {
        nb.cat = document.getElementById('nb-cat')?.value || 'general'; nb.icon = document.getElementById('nb-ico')?.value || '🧩';
        const r = await req('/blocks' + (nb.id ? '/' + nb.id : ''), 'POST', { id, name: nb.name, description: nb.desc, category: nb.cat, icon: nb.icon, schema, content, content_mobile: nb.content_mobile || '', content_type: ctype });
        console.log('[EDS] Propagation debug:', r.propagation_debug);
        let msg = '✅ ¡Componente compilado con éxito!';
        if (r && r.pages_updated > 0) {
          msg += ` 🔄 ${r.pages_updated} página(s) actualizada(s) automáticamente.`;
        } else if (r && r.propagation_debug) {
          msg += ' ⚠️ 0 páginas actualizadas. Abre la consola del navegador (F12) para ver el debug.';
        }
        notify(msg); views.blocks();
      } else {
        await req('/templates' + (nb.id ? '/' + nb.id : ''), 'POST', { id, name: nb.name, description: nb.desc, schema, content, content_type: ctype, tpl_blocks });
        notify('✅ ¡Template compilado con éxito!'); views.templates();
      }
      EDS.close();
    } catch (ex) { notify(ex.message, 'err'); }
    finally { if (btn) { btn.disabled = false; btn.textContent = '🚀 Compilar y Guardar'; } }
  },

  editPage: async (id) => {
    try { const data = await req('/pages/' + id); EDS.openEditor(data); try { const r = await req('/templates/' + data.template_id + '/schema'); S.schema = r.variables ?? r.schema ?? {}; } catch (ex) { } S.fv = JSON.parse(JSON.stringify(data.variables || {})); S.seo = JSON.parse(JSON.stringify(data.seo || {})); S.step = 2; EDS.renderStep(); }
    catch (ex) { notify(ex.message, 'err'); }
  },

  /* ──────── HTML Editor utilities ──────── */
  autoGrow(el) {
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = Math.max(el.scrollHeight, 200) + 'px';
  },
  _initAutoGrow() {
    document.querySelectorAll('.code-area').forEach(ta => EDS.autoGrow(ta));
  },
  formatHTMLBlock(idx) {
    const ta = document.getElementById('tpl-ta-' + idx);
    if (!ta) return;
    try {
      const formatted = EDS.prettyHTML(ta.value);
      ta.value = formatted;
      S.newBlock.tpl_blocks[idx].html = formatted;
      EDS.autoGrow(ta);
      EDS.syncHTML();
    } catch (err) { console.warn('[EDS] format error', err); }
  },
  prettyHTML(html) {
    const voids = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr']);
    // Normalize whitespace between tags
    let s = html.replace(/\r\n?/g, '\n').replace(/>[\t ]*/g, '>').replace(/[\t ]*</g, '<');
    const tokens = s.split(/(?=<)|(?<=>)/);
    let indent = 0, out = [];
    for (let tok of tokens) {
      tok = tok.trim();
      if (!tok) continue;
      const isClose = /^<\//.test(tok);
      const isSelfClose = /\/>$/.test(tok) || (() => { const m = tok.match(/^<([a-zA-Z][a-zA-Z0-9]*)/); return m && voids.has(m[1].toLowerCase()); })();
      const isOpen = /^<[^/!]/.test(tok) && !isSelfClose;
      if (isClose) indent = Math.max(0, indent - 1);
      out.push('  '.repeat(indent) + tok);
      if (isOpen) indent++;
    }
    return out.join('\n');
  },
  expandBlock(idx) {
    const ta = document.getElementById('tpl-ta-' + idx);
    if (!ta) return;
    const isExpanded = ta.dataset.expanded === '1';
    if (isExpanded) {
      ta.style.height = 'auto';
      EDS.autoGrow(ta);
      ta.dataset.expanded = '0';
    } else {
      ta.style.height = Math.max(window.innerHeight * 0.55, 480) + 'px';
      ta.dataset.expanded = '1';
      ta.scrollTop = 0;
    }
  },
  /* ──────── Import / Export ──────── */
  async exportItem(type, id) {
    try {
      const data = await req('/' + type + '/' + id + '/export');
      const jsonString = JSON.stringify(data, null, 2);
      const blob = new Blob([jsonString], { type: 'application/json' });
      const filename = `eds-${type}-${id}-${new Date().toISOString().split('T')[0]}.json`;
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = filename;
      a.click();
      URL.revokeObjectURL(url);
    } catch (err) {
      notify(err.message, 'err');
    }
  },
  openImportModal(type) {
    const labels = { blocks: 'Componente', templates: 'Template', pages: 'Página' };
    document.getElementById('dwr-title').textContent = 'Importar ' + labels[type];
    document.getElementById('dwr-body').innerHTML = `
      <div style="padding: 24px 20px; text-align: center; border: 2px dashed #94A3B8; border-radius: 16px; margin-bottom: 24px; background: #F8FAFC; transition: all 0.2s ease" id="drop-area">
        <div style="font-size:48px; margin-bottom: 12px; filter: drop-shadow(0 4px 6px rgba(0,0,0,0.1))">📦</div>
        <h3 style="margin: 0 0 8px; font-size: 18px; color: #1E293B; font-weight: 600">Importar Archivo JSON</h3>
        <p style="color: #64748B; font-size: 14px; margin-bottom: 20px; line-height: 1.5">Arrastra y suelta aquí el paquete exportado de ${labels[type].toLowerCase()} EDS, o búscalo en tus carpetas locales.</p>
        <input type="file" id="import-file" accept=".json" style="display:none">
        <button class="btn btn-p" onclick="document.getElementById('import-file').click()" style="padding: 10px 24px; border-radius: 8px">🔍 Explorar Archivos</button>
      </div>

      <div id="import-config" style="display: none; padding: 20px; background: #FFF; border: 1px solid #E2E8F0; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.03)">
        <div style="display: flex; gap: 12px; margin-bottom: 16px; align-items: center">
          <span style="font-size: 24px">🏷️</span>
          <div>
            <div style="font-weight: 600; color: #0F172A; font-size: 14px">Renombrar elemento importado</div>
            <div style="font-size: 13px; color: #64748B">Cambia el identificador si deseas importarlo como una copia o usar una variante. Déjalo en blanco para mantener su nombre de origen.</div>
          </div>
        </div>
        <input type="text" id="import-rename" placeholder="Ej. Copia Principal" style="width: 100%; border: 1px solid #CBD5E1; padding: 12px 16px; border-radius: 8px; font-size: 14px; color: #1E293B; outline: none; transition: border-color 0.2s" onfocus="this.style.borderColor='#3B82F6'" onblur="this.style.borderColor='#CBD5E1'">
      </div>
    `;
    document.getElementById('dwr-foot').innerHTML = `
      <div style="flex:1"></div>
      <button class="btn" onclick="EDS.close()">Cancelar</button>
      <button class="btn btn-p" id="btn-import-submit" style="opacity:0.4; pointer-events:none; padding: 8px 24px; border-radius: 8px; font-weight: 600" onclick="EDS.submitImport('${type}')">☁️ Importar Ahora</button>
    `;

    EDS._openDrawer();

    const fi = document.getElementById('import-file');
    const da = document.getElementById('drop-area');
    const btn = document.getElementById('btn-import-submit');
    const configPanel = document.getElementById('import-config');
    const renameInput = document.getElementById('import-rename');

    const handleFile = async (file) => {
      if (!file || file.type !== 'application/json' && !file.name.endsWith('.json')) {
        notify('❌ Solo se admiten archivos .json', 'err');
        return;
      }

      try {
        const text = await file.text();
        const json = JSON.parse(text);

        // Give a preview of what they are importing
        const itemName = (json.data && json.data.name) ? json.data.name : file.name;

        S._importFile = file;
        S._importJsonCache = json; // Cache the parsed JSON so we don't parse it again

        da.style.borderColor = '#10B981';
        da.style.background = '#ECFDF5';
        da.innerHTML = `<div style="font-size:48px; margin-bottom: 12px">✨</div><h3 style="margin:0 0 4px; color:#065F46; font-size: 18px">Paquete Verificado</h3><div style="color: #047857; font-size: 14px; font-weight: 500">${e(file.name)}</div>`;

        configPanel.style.display = 'block';
        renameInput.placeholder = `Nombre original: ${itemName}`;

        btn.style.opacity = '1';
        btn.style.pointerEvents = 'auto';
        btn.style.background = 'linear-gradient(135deg, #10B981, #059669)';
        btn.style.borderColor = 'transparent';
        btn.style.boxShadow = '0 4px 12px rgba(16, 185, 129, 0.3)';
      } catch (e) {
        notify('❌ Archivo JSON corrupto o inválido', 'err');
      }
    };

    fi.onchange = e => handleFile(e.target.files[0]);
    da.ondragover = e => { e.preventDefault(); da.style.borderColor = '#3B82F6'; da.style.background = '#EFF6FF'; };
    da.ondragleave = e => { e.preventDefault(); da.style.borderColor = '#94A3B8'; da.style.background = '#F8FAFC'; };
    da.ondrop = e => { e.preventDefault(); handleFile(e.dataTransfer.files[0]); };
  },
  async submitImport(type) {
    if (!S._importJsonCache) return;
    const btn = document.getElementById('btn-import-submit');
    const newName = document.getElementById('import-rename').value.trim();

    btn.disabled = true;
    btn.innerHTML = '<span class="spin" style="margin-right: 8px"></span> Procesando...';

    try {
      let json = S._importJsonCache;

      // Override name if the user supplied one
      if (newName && json.data) {
        json.data.name = newName;
        // Optionally override ID to force a duplicate rather than overwriting
        // json.data.id = json.data.id + '_' + Date.now();
      }

      const r = await req('/' + type + '/import', 'POST', json);
      notify('✅ Importación exitosa.');
      EDS.close();
      S._importFile = null;
      S._importJsonCache = null;
      views[type]();
    } catch (ex) {
      notify(ex.message, 'err');
    } finally {
      if (btn) { btn.disabled = false; btn.textContent = '☁️ Importar'; }
    }
  },

  /* ──────── Revisions ──────── */
  async showRevisions(type, id, itemName) {
    // Inject the modal HTML if it doesn't exist yet
    if (!document.getElementById('eds-rev-modal')) {
      const html = `
        <div id="eds-rev-modal">
            <div class="rev-container">
              <div class="rev-hdr">
                <h2 id="rev-title">Historial</h2>
                <button class="btn" onclick="document.getElementById('eds-rev-modal').classList.remove('open')">✕ Cerrar</button>
              </div>
              <div class="rev-split">
                <div class="rev-list" id="rev-list-body"></div>
                <div class="rev-diff" id="rev-diff-body"></div>
              </div>
            </div>
        </div>`;
      document.body.insertAdjacentHTML('beforeend', html);
    }

    const modal = document.getElementById('eds-rev-modal');
    document.getElementById('rev-title').textContent = 'Historial: ' + itemName;
    document.getElementById('rev-list-body').innerHTML = '<div style="padding:40px;text-align:center"><span class="spin"></span> Cargando...</div>';
    document.getElementById('rev-diff-body').innerHTML = `
      <div class="diff-welcome">
        <span style="font-size:48px">🔍</span>
        <h3>Inspecciona los cambios</h3>
        <p>Selecciona una versión de la izquierda para analizar qué se modificó respecto al estado actual.</p>
      </div>`;
    modal.classList.add('open');

    // Store state in EDS for the diff calculations later
    EDS._currentRevCtx = { type, id, itemName, revs: [] };

    try {
      // First try to grab the CURRENT state to compare against
      let currentData = null;
      try {
        const itemRes = await req(`/ ${type}/${id}`);
        currentData = itemRes[type === 'blocks' ? 'block' : (type === 'pages' ? 'page' : 'template')];
      } catch (e) { console.warn("Could not fetch current state for diffs", e); }
      EDS._currentRevCtx.currentData = currentData;

      const res = await req(`/${type}/${id}/revisions`);
      const revs = res.revisions || [];
      EDS._currentRevCtx.revs = revs;

      if (!revs.length) {
        document.getElementById('rev-list-body').innerHTML = `
          <div style="padding:40px;text-align:center;color:#64748B">
            <div style="font-size:32px;margin-bottom:12px">🕐</div>
            <h4>Sin Historial</h4>
            <div style="font-size:13px;margin-top:4px">Aún no hay puntos de restauración guardados.</div>
          </div>`;
        return;
      }

      // Render Timeline
      let listHtml = '';
      revs.forEach((r, i) => {
        const title = `Restauración #${revs.length - i}`;
        listHtml += `
          <div class="rev-node" id="rev-node-${r.rev_id}" onclick="EDS.selectRevision('${r.rev_id}')">
            <div class="rev-date">${title} • ${r.date}</div>
            <div class="rev-hash">${r.hash}</div>
          </div>
        `;
      });
      document.getElementById('rev-list-body').innerHTML = listHtml;

    } catch (ex) {
      document.getElementById('rev-list-body').innerHTML = `<div style="padding:30px;color:red">Error: ${ex.message}</div>`;
    }
  },

  async selectRevision(revId) {
    // Update active state in UI
    document.querySelectorAll('.rev-node').forEach(n => n.classList.remove('active'));
    document.getElementById(`rev-node-${revId}`).classList.add('active');

    const diffBody = document.getElementById('rev-diff-body');
    diffBody.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:100%"><span class="spin"></span> Analizando...</div>';

    const { type, id, currentData } = EDS._currentRevCtx;

    try {
      // Fetch the full payload of this specific revision to compare
      // Assuming a GET /eds/v1/[type]/[id]/revisions/[revId] endpoint exists, or we use a fallback if not implemented natively in REST yet
      // We know there's a get_revision method in PHP, let's fetch it via a standard REST call
      // Wait, there is no GET /revisions/{rev} endpoint currently registered. The user only registered the POST restore endpoint.
      // Let's implement calculateSemanticDiff defensively if we can't get the full payload.
      // Actually, looking at the previous PHP logic, we only have `GET /revisions` which returns the list, and `POST /revisions/{rev}/restore`.
      // I need to add that endpoint to the PHP files or simulate it. 
      // For now, I will use a placeholder diff if the endpoint fails, but I will write the JS assuming I'll add the endpoint next.
      const revData = await req(`/${type}/${id}/revisions/${revId}`);

      const oldState = revData.data || revData; // Unwrap revision payload
      const diffStr = EDS.calculateSemanticDiff(currentData || {}, oldState || {});

      diffBody.innerHTML = `
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px">
          <h2>Análisis de Versión</h2>
          <span style="font-family:monospace;background:#F1F5F9;padding:6px 12px;border-radius:8px;font-size:12px;color:#475569">
            Hash: ${revId.split('-')[1]}
          </span>
        </div>
        ${diffStr}
        <div class="rev-action-bar">
           <button class="btn btn-p" onclick="EDS.restoreRevision('${type}', '${id}', '${revId}')">
             ↩️ Revertir Código a esta Versión
           </button>
        </div>
      `;

    } catch (ex) {
      diffBody.innerHTML = `<div style="color:red">Error cargando payload: ${ex.message}.<br><br><b>Nota:</b> Asegúrate de que el endpoint GET esté registrado en el controlador.</div>
         <div class="rev-action-bar mt-4">
           <button class="btn btn-p" onclick="EDS.restoreRevision('${type}', '${id}', '${revId}')">
             ↩️ Forzar Restauración Incondicional
           </button>
        </div>`;
    }
  },

  generateGitDiff(oldData, newData) {
    const oldStr = JSON.stringify(oldData, null, 2) || '';
    const newStr = JSON.stringify(newData, null, 2) || '';

    if (oldStr === newStr) {
      return '<div style="padding: 24px; text-align: center; color: #64748B; font-family: monospace;">No hay diferencias en la estructura o contenido.</div>';
    }

    const oldLines = oldStr.split('\n');
    const newLines = newStr.split('\n');

    // Prevent blocking on massive files by capping DP size
    if (oldLines.length * newLines.length > 25000000) {
      return '<div style="padding:16px; font-family: monospace; color: #d97706;">⚠️ Diff omitido: archivo demasiado grande para el navegador, pero existen diferencias estructurales.</div>';
    }

    const dp = Array(oldLines.length + 1);
    for (let i = 0; i <= oldLines.length; i++) {
      dp[i] = new Int32Array(newLines.length + 1);
    }

    for (let i = 1; i <= oldLines.length; i++) {
      for (let j = 1; j <= newLines.length; j++) {
        if (oldLines[i - 1] === newLines[j - 1]) {
          dp[i][j] = dp[i - 1][j - 1] + 1;
        } else {
          dp[i][j] = Math.max(dp[i - 1][j], dp[i][j - 1]);
        }
      }
    }

    let i = oldLines.length;
    let j = newLines.length;
    const diff = [];

    while (i > 0 || j > 0) {
      if (i > 0 && j > 0 && oldLines[i - 1] === newLines[j - 1]) {
        diff.unshift({ type: 'equal', oldLn: i, newLn: j, value: oldLines[i - 1] });
        i--; j--;
      } else if (j > 0 && (i === 0 || dp[i][j - 1] >= dp[i - 1][j])) {
        diff.unshift({ type: 'added', oldLn: '', newLn: j, value: newLines[j - 1] });
        j--;
      } else if (i > 0 && (j === 0 || dp[i][j - 1] < dp[i - 1][j])) {
        diff.unshift({ type: 'removed', oldLn: i, newLn: '', value: oldLines[i - 1] });
        i--;
      }
    }

    // Syntax Highlighting for JSON
    const highlightJSON = (str) => {
      return str.replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/(".*?"):/g, '<span style="color:#7ee787">$1</span>:')
        .replace(/: (".*?")/g, ': <span style="color:#a5d6ff">$1</span>')
        .replace(/: (true|false|null)/g, ': <span style="color:#ff7b72">$1</span>')
        .replace(/: (-?\d+\.?\d*)/g, ': <span style="color:#79c0ff">$1</span>');
    };

    let html = `
    <style>
      .vscode-diff-container {
        background-color: #0d1117;
        color: #c9d1d9;
        font-family: ui-monospace, SFMono-Regular, "SF Mono", Menlo, Consolas, "Liberation Mono", monospace;
        font-size: 13px;
        line-height: 1.5;
        border-radius: 8px;
        border: 1px solid #30363d;
        overflow-x: auto;
        max-height: 55vh;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
      }
      .vscode-diff-container .diff-row {
        display: flex;
        width: 100%;
        min-width: max-content;
        border-bottom: 1px solid #161b22;
      }
      .vscode-diff-container .ln {
        width: 48px;
        min-width: 48px;
        padding: 0 10px 0 0;
        text-align: right;
        color: #6e7681;
        user-select: none;
        box-sizing: border-box;
      }
      .vscode-diff-container .ln-old { background: #0d1117; }
      .vscode-diff-container .ln-new { border-right: 1px solid #30363d; background: #0d1117; }
      .vscode-diff-container .diff-content {
        flex: 1;
        padding: 0 16px 0 16px;
        white-space: pre;
      }
      .vscode-diff-container .added { background-color: rgba(46, 160, 67, 0.15); }
      .vscode-diff-container .added .diff-content { background-color: rgba(46, 160, 67, 0.15); }
      .vscode-diff-container .removed { background-color: rgba(248, 81, 73, 0.15); }
      .vscode-diff-container .removed .diff-content { background-color: rgba(248, 81, 73, 0.15); }
    </style>
    <div class="vscode-diff-container">
    `;

    diff.forEach(line => {
      const h = highlightJSON(line.value);
      if (line.type === 'added') {
        html += `<div class="diff-row added"><div class="ln ln-old"></div><div class="ln ln-new">${line.newLn}</div><div class="diff-content"><span style="color:#56d364;user-select:none;margin-right:8px">+</span>${h}</div></div>`;
      } else if (line.type === 'removed') {
        html += `<div class="diff-row removed"><div class="ln ln-old">${line.oldLn}</div><div class="ln ln-new"></div><div class="diff-content"><span style="color:#f85149;user-select:none;margin-right:8px">-</span>${h}</div></div>`;
      } else {
        html += `<div class="diff-row"><div class="ln ln-old">${line.oldLn}</div><div class="ln ln-new">${line.newLn}</div><div class="diff-content"><span style="color:transparent;user-select:none;margin-right:8px"> </span>${h}</div></div>`;
      }
    });

    // Close the container
    html += '</div>';

    return html;
  },

  calculateSemanticDiff(cur, old) {
    let html = '<div>';

    // Show Github style diff (Old = Revision, New = Current state)
    // Additions (green) show what was added in current state since the old revision.
    // Removals (red) show what was removed in current state that used to exist in the old revision.
    html += this.generateGitDiff(old, cur);

    // Modern clean legend (VS Code / GitHub style)
    html += `
      <div style="background:#0d1117;border:1px solid #30363d;padding:16px;border-radius:8px;display:flex;gap:12px;align-items:flex-start;margin-top:24px;color:#c9d1d9;">
        <span style="font-size:20px">ℹ️</span>
        <div>
          <div style="font-size:14px;font-weight:600;color:#c9d1d9;margin-bottom:6px">Información de Diferencias</div>
          <div style="font-size:13px;color:#8b949e;line-height:1.6">
            Líneas resaltadas en <span style="background-color: rgba(46, 160, 67, 0.15); color: #3fb950; font-family: monospace; padding: 2px 6px; border-radius: 4px; border: 1px solid rgba(46,160,67,0.4);">verde (+ additions)</span> indican propiedades que se añadirán al estado actual.
            <br>
            Líneas resaltadas en <span style="background-color: rgba(248, 81, 73, 0.15); color: #ff7b72; font-family: monospace; padding: 2px 6px; border-radius: 4px; border: 1px solid rgba(248,81,73,0.4);">rojo (- deletions)</span> indican las propiedades antiguas que se sobreescribirán.
          </div>
        </div>
      </div>
    `;

    html += '</div>';
    return html;
  },

  async restoreRevision(type, id, revId) {
    if (!confirm('¿CONFIRMAR RESTAURACIÓN CRÍTICA?\n\nEste punto de la historia reemplazará la versión activa. Se guardará un snapshot del estado actual automáticamente.')) return;

    try {
      await req(`/${type}/${id}/revisions/${revId}/restore`, 'POST');
      notify('✅ Restauración completada y verificada.');

      const modal = document.getElementById('eds-rev-modal');
      if (modal) modal.classList.remove('open');

      if (views[type]) views[type]();
    } catch (ex) {
      notify(ex.message, 'err');
    }
  }
};

/* ──────── VIEWS ──────── */
const views = {
  async dashboard() {
    const b = document.getElementById('eds-body'); b.innerHTML = '<div class="loading"><span class="spin"></span> Cargando...</div>';
    document.getElementById('eds-top-actions').innerHTML = `<button class="btn btn-p" onclick="EDS.openEditor()">+ Nueva Página</button>`;
    try {
      const [tp, pg, bl] = await Promise.allSettled([req('/templates'), req('/pages'), req('/blocks')]);
      S.tpls = tp.value?.templates || []; S.pages = pg.value?.pages || []; S.blks = bl.value?.blocks || [];
      const tc = S.tpls.length, pc = S.pages.length, bc = S.blks.length;
      b.innerHTML = `
      <div class="stats-row">
        <div class="stat"><div class="stat-ico" style="background:#EDE9FE">📄</div><div><div class="stat-val">${pc}</div><div class="stat-lbl">Páginas</div></div></div>
        <div class="stat"><div class="stat-ico" style="background:#D1FAE5">🎨</div><div><div class="stat-val">${tc}</div><div class="stat-lbl">Templates</div></div></div>
        <div class="stat"><div class="stat-ico" style="background:#DBEAFE">🧩</div><div><div class="stat-val">${bc}</div><div class="stat-lbl">Componentes</div></div></div>
        <div class="stat"><div class="stat-ico" style="background:#FEF3C7">⚡</div><div><div class="stat-val">v<?= $ver ?></div><div class="stat-lbl">Activo</div></div></div>
      </div>
      <div class="qas">
        <div class="qa" onclick="EDS.openEditor()"><div class="qa-ico">✨</div><div class="qa-title">Nueva Página</div><div class="qa-desc">Desde template o componente</div></div>
        <div class="qa" onclick="EDS.openBlockCreator()"><div class="qa-ico">🧩</div><div class="qa-title">Crear Componente</div><div class="qa-desc">Define un nuevo bloque</div></div>
        <div class="qa" onclick="document.querySelector('[data-v=pages]').click()"><div class="qa-ico">📄</div><div class="qa-title">Mis Páginas</div><div class="qa-desc">Gestiona páginas creadas</div></div>
      </div>
      ${S.pages.length ? `<div class="sec-hdr"><div><h2>Recientes</h2></div><button class="btn" onclick="document.querySelector('[data-v=pages]').click()">Ver todas →</button></div>
      <div class="tbl-wrap"><table><thead><tr><th>Página</th><th>Template</th><th>Estado</th><th>Fecha</th></tr></thead><tbody>
      ${S.pages.slice(0, 5).map(p => `<tr><td><strong>${e(p.page_title || '#' + p.page_id)}</strong></td><td><span class="badge bp">${e(p.template_id)}</span></td><td><span class="st st-${e(p.status)}">${e(p.status)}</span></td><td style="color:#9CA3AF;font-size:11px">${fd(p.created_at)}</td></tr>`).join('')}
      </tbody></table></div>`: ''}`;
    } catch (ex) { b.innerHTML = `<div class="loading" style="color:#EF4444">Error: ${e(ex.message)}</div>`; }
  },
  async blocks() {
    const b = document.getElementById('eds-body'); b.innerHTML = '<div class="loading"><span class="spin"></span></div>';
    document.getElementById('eds-top-actions').innerHTML = `<button class="btn" style="color:var(--muted);border-color:transparent" onclick="EDS.openImportModal('blocks')">☁️ Importar</button> <button class="btn" onclick="EDS.openEditor()">+ Nueva Página</button> <button class="btn btn-p" onclick="EDS.openBlockCreator()">+ Crear Componente</button>`;
    try {
      const d = await req('/blocks'); S.blks = d.blocks || [];
      const cats = d.categories || [];
      let cf = `<button class="cat-btn on" onclick="EDS.fc('',this)">Todos (${S.blks.length})</button>`;
      cats.forEach(c => { const n = S.blks.filter(x => x.category === c).length; cf += `<button class="cat-btn" onclick="EDS.fc('${e(c)}',this)">${e(c)} (${n})</button>`; });

      const rcards = (arr) => arr.map(bk => `<div class="bcard"><div class="bcard-prev">${bk.preview_url ? `<img src="${e(bk.preview_url)}" style="width:100%;height:100%;object-fit:cover">` : `<span style="font-size:46px">${e(bk.icon || '🧩')}</span>`}</div><div class="bcard-body"><div class="bcard-name">${e(bk.name)}</div><div class="bcard-desc">${e(bk.description || '')}</div></div><div class="bcard-foot" style="flex-wrap:wrap;justify-content:space-between"><span class="badge bp">${bk.variable_count || 0} vars</span><div style="display:flex;gap:5px"><button class="btn btn-sm" onclick="EDS.exportItem('blocks','${e(bk.id)}')" title="Exportar JSON">☁️</button><button class="btn btn-sm" onclick="EDS.showRevisions('blocks','${e(bk.id)}', '${e(bk.name)}')" title="Historial y Restauraciones">⏳</button><button class="btn btn-sm" onclick="EDS.editBlk('${e(bk.id)}')">✏️</button><button class="btn btn-sm btn-danger" onclick="EDS.delBlk('${e(bk.id)}')">🗑</button></div></div></div>`).join('');

      b.innerHTML = `<div class="sec-hdr"><div><h2>Componentes</h2><p>${S.blks.length} bloques disponibles</p></div></div>
      <div class="filter-bar">${cf}</div>
      <div class="g3" id="blk-grid">${rcards(S.blks)}</div>`;
    } catch (ex) { b.innerHTML = `<div class="loading" style="color:#EF4444">${e(ex.message)}</div>`; }
  },
  async templates() {
    const b = document.getElementById('eds-body'); b.innerHTML = '<div class="loading"><span class="spin"></span></div>';
    document.getElementById('eds-top-actions').innerHTML = `<button class="btn" style="color:var(--muted);border-color:transparent" onclick="EDS.openImportModal('templates')">☁️ Importar</button> <button class="btn" onclick="EDS.openEditor()">+ Nueva Página</button> <button class="btn btn-p" onclick="EDS.openTemplateCreator()">+ Crear Template</button>`;
    try {
      const d = await req('/templates'); S.tpls = d.templates || [];
      if (!S.tpls.length) { b.innerHTML = `<div class="empty"><div class="empty-ico">📭</div><h3>Sin templates</h3><button class="btn btn-p" onclick="EDS.openTemplateCreator()">+ Crear Template</button></div>`; return; }
      b.innerHTML = `<div class="sec-hdr"><div><h2>Templates</h2><p>${S.tpls.length} disponibles</p></div></div>
      <div class="g3">${S.tpls.map(t => `<div class="bcard">
        <div class="bcard-prev">${t.preview_url ? `<img src="${e(t.preview_url)}" style="width:100%;height:100%;object-fit:cover">` : '<span style="font-size:46px">🎨</span>'}</div>
        <div class="bcard-body"><div class="bcard-name">${e(t.name)}</div><div class="bcard-desc">${e(t.description || '')}</div></div>
        <div class="bcard-foot" style="flex-wrap:wrap">
          <span class="badge bp">${t.variable_count || 0} vars</span>
          <div style="display:flex;gap:5px">
            <button class="btn btn-sm" title="Exportar JSON" onclick="EDS.exportItem('templates','${e(t.id)}')">☁️</button>
            <button class="btn btn-sm" onclick="EDS.showRevisions('templates', '${e(t.id)}', '${e(t.name)}')" title="Historial y Restauraciones">⏳</button>
            <button class="btn btn-sm" onclick="EDS.editTpl('${e(t.id)}')">✏️</button>
            <button class="btn btn-sm btn-p" onclick="EDS.quickCreate('${e(t.id)}','tpl','${e(t.name)}')">Usar →</button>
          </div>
        </div>
      </div>`).join('')}</div>`;
    } catch (ex) { b.innerHTML = `<div class="loading" style="color:#EF4444">${e(ex.message)}</div>`; }
  },
  async pages() {
    const b = document.getElementById('eds-body'); b.innerHTML = '<div class="loading"><span class="spin"></span></div>';
    document.getElementById('eds-top-actions').innerHTML = `<button class="btn" style="color:var(--muted);border-color:transparent" onclick="EDS.openImportModal('pages')">☁️ Importar</button> <button class="btn btn-p" onclick="EDS.openEditor()">+ Nueva Página</button>`;
    try {
      const [pd, td, bd] = await Promise.allSettled([req('/pages'), req('/templates'), req('/blocks')]);
      S.pages = pd.value?.pages || []; S.tpls = td.value?.templates || []; S.blks = bd.value?.blocks || [];
      if (!S.pages.length) { b.innerHTML = `<div class="sec-hdr"><div><h2>Páginas</h2></div></div><div class="empty"><div class="empty-ico">🚀</div><h3>¡Empieza!</h3><p>Crea tu primera página.</p><button class="btn btn-p" onclick="EDS.openEditor()">+ Nueva Página</button></div>`; return; }
      b.innerHTML = `<div class="sec-hdr"><div><h2>Páginas <span class="badge bp" style="font-size:12px;vertical-align:middle">${S.pages.length}</span></h2></div></div>
      <div class="tbl-wrap"><table><thead><tr><th>Página</th><th>Base</th><th>Estado</th><th>Creada</th><th>Acciones</th></tr></thead>
      <tbody>${S.pages.map(p => `<tr>
        <td><div style="font-weight:600;font-size:13px">${e(p.page_title || '#' + p.page_id)} ${p.ab_test && p.ab_test.active ? `<span class="badge bp" style="background:#FEF3C7;color:#D97706;border-color:#FDE68A;margin-left:6px;font-size:9px" title="${p.ab_test.variants ? p.ab_test.variants.length : 1} variaciones activas">⚖️ A/B Test</span>` : ''}</div>
            <a href="${e(p.page_url || '#')}" target="_blank" style="font-size:11px;color:var(--p)">↗ Ver</a></td>
        <td><span class="badge bp">${e(p.template_id)}</span></td>
        <td><span class="st st-${e(p.status)}">${e(p.status)}</span></td>
        <td style="color:#9CA3AF;font-size:11px">${fd(p.created_at)}</td>
        <td><div class="td-a" style="display:flex;gap:2px">
          ${p.status === 'publish'
          ? `<button class="btn btn-sm" onclick="draftP(${p.page_id})" title="Pasar a borrador" style="color:#6B7280">📝</button>`
          : `<button class="btn btn-sm" onclick="pubP(${p.page_id})" title="Publicar página" style="color:#10B981">🌐</button>`
        }
          <button class="btn btn-sm" onclick="EDS.exportItem('pages',${p.page_id})" title="Exportar a JSON">☁️</button>
          <button class="btn btn-sm" onclick="EDS.showRevisions('pages', ${p.page_id}, '${e(p.page_title)}')" title="Ver Historial de Cambios">⏳</button>
          <button class="btn btn-sm" onclick="EDS.editPage(${p.page_id})" title="Editar variables de la página">✏️</button>
          <a class="btn btn-sm" href="${ADM}post.php?post=${p.page_id}&action=elementor" target="_blank" title="Editar con Elementor">⚡</a>
          <button class="btn btn-sm" onclick="dupP(${p.page_id})" title="Duplicar página">📋</button>
          <button class="btn btn-sm btn-danger" onclick="delP(${p.page_id})" title="Eliminar permanentemente">🗑️</button>
        </div></td>
      </tr>`).join('')}</tbody></table></div>`;
    } catch (ex) { b.innerHTML = `<div class="loading" style="color:#EF4444">${e(ex.message)}</div>`; }
  },
  async tracking() {
    const b = document.getElementById('eds-body');
    b.innerHTML = '<div class="loading"><span class="spin"></span> Cargando...</div>';
    document.getElementById('eds-top-actions').innerHTML = '';
    try {
      const cfg = await req('/settings/tracking');
      S.trackingCfg = cfg;
      const prov = cfg.providers || {};
      const evts = cfg.events || {};
      const tog = (id, checked) => `<label style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer"><input type="checkbox" id="${id}" ${checked ? 'checked' : ''} style="display:none" onchange="S.trackingCfg${id.replace('trk-', '.')}"><span style="position:absolute;inset:0;background:${checked ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span><span style="position:absolute;top:3px;left:${checked ? '23px' : '3px'};width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span></label>`;

      b.innerHTML = `
      <div class="sec-hdr"><div><h2>Tracking & Analytics</h2><p>Configura scripts de seguimiento y eventos para tus páginas.</p></div></div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:24px">
        <!-- GTM -->
        <div class="bcard" style="padding:20px">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
            <div style="display:flex;align-items:center;gap:10px"><span style="font-size:28px">🏷️</span><div><div style="font-weight:700;font-size:15px">Google Tag Manager</div><div style="font-size:11px;color:#9CA3AF">Contenedor GTM para todos los tags</div></div></div>
            <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer"><input type="checkbox" id="trk-gtm-on" ${prov.gtm?.enabled ? 'checked' : ''} onchange="(function(t){S.trackingCfg.providers.gtm.enabled=t.checked;t.parentElement.nextElementSibling&&(t.parentElement.nextElementSibling.style.opacity=t.checked?1:.4);t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none"><span style="position:absolute;inset:0;background:${prov.gtm?.enabled ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span><span style="position:absolute;top:3px;left:${prov.gtm?.enabled ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span></label>
          </div>
          <div style="opacity:${prov.gtm?.enabled ? 1 : .4};transition:.3s">
            <label style="font-size:12px;color:#9CA3AF;font-weight:500">Container ID</label>
            <input class="inp" placeholder="GTM-XXXXXXX" value="${e(prov.gtm?.container_id || '')}" oninput="S.trackingCfg.providers.gtm.container_id=this.value" style="margin-top:4px">
          </div>
        </div>

        <!-- Meta Pixel -->
        <div class="bcard" style="padding:20px">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
            <div style="display:flex;align-items:center;gap:10px"><span style="font-size:28px">📘</span><div><div style="font-weight:700;font-size:15px">Meta Pixel</div><div style="font-size:11px;color:#9CA3AF">Facebook / Instagram tracking</div></div></div>
            <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer"><input type="checkbox" id="trk-meta-on" ${prov.meta_pixel?.enabled ? 'checked' : ''} onchange="(function(t){S.trackingCfg.providers.meta_pixel.enabled=t.checked;t.parentElement.nextElementSibling&&(t.parentElement.nextElementSibling.style.opacity=t.checked?1:.4);t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none"><span style="position:absolute;inset:0;background:${prov.meta_pixel?.enabled ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span><span style="position:absolute;top:3px;left:${prov.meta_pixel?.enabled ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span></label>
          </div>
          <div style="opacity:${prov.meta_pixel?.enabled ? 1 : .4};transition:.3s">
            <label style="font-size:12px;color:#9CA3AF;font-weight:500">Pixel ID</label>
            <input class="inp" placeholder="123456789012345" value="${e(prov.meta_pixel?.pixel_id || '')}" oninput="S.trackingCfg.providers.meta_pixel.pixel_id=this.value" style="margin-top:4px">
          </div>
        </div>

        <!-- Segment -->
        <div class="bcard" style="padding:20px">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
            <div style="display:flex;align-items:center;gap:10px"><span style="font-size:28px">📈</span><div><div style="font-weight:700;font-size:15px">Segment</div><div style="font-size:11px;color:#9CA3AF">Customer data platform</div></div></div>
            <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer"><input type="checkbox" id="trk-seg-on" ${prov.segment?.enabled ? 'checked' : ''} onchange="(function(t){S.trackingCfg.providers.segment.enabled=t.checked;t.parentElement.nextElementSibling&&(t.parentElement.nextElementSibling.style.opacity=t.checked?1:.4);t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none"><span style="position:absolute;inset:0;background:${prov.segment?.enabled ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span><span style="position:absolute;top:3px;left:${prov.segment?.enabled ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span></label>
          </div>
          <div style="opacity:${prov.segment?.enabled ? 1 : .4};transition:.3s">
            <label style="font-size:12px;color:#9CA3AF;font-weight:500">Write Key</label>
            <input class="inp" placeholder="abc123def456..." value="${e(prov.segment?.write_key || '')}" oninput="S.trackingCfg.providers.segment.write_key=this.value" style="margin-top:4px">
          </div>
        </div>

        <!-- Custom Script -->
        <div class="bcard" style="padding:20px">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
            <div style="display:flex;align-items:center;gap:10px"><span style="font-size:28px">⚙️</span><div><div style="font-weight:700;font-size:15px">Script Personalizado</div><div style="font-size:11px;color:#9CA3AF">Cualquier &lt;script&gt; adicional</div></div></div>
            <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer"><input type="checkbox" id="trk-custom-on" ${prov.custom?.enabled ? 'checked' : ''} onchange="(function(t){S.trackingCfg.providers.custom.enabled=t.checked;t.parentElement.nextElementSibling&&(t.parentElement.nextElementSibling.style.opacity=t.checked?1:.4);t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none"><span style="position:absolute;inset:0;background:${prov.custom?.enabled ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span><span style="position:absolute;top:3px;left:${prov.custom?.enabled ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span></label>
          </div>
          <div style="opacity:${prov.custom?.enabled ? 1 : .4};transition:.3s">
            <label style="font-size:12px;color:#9CA3AF;font-weight:500">Código del script</label>
            <textarea class="inp" rows="4" placeholder="<script>\n  // Tu código aquí\n</script>" oninput="S.trackingCfg.providers.custom.script=this.value" style="margin-top:4px;font-family:ui-monospace,monospace;font-size:12px">${e(prov.custom?.script || '')}</textarea>
          </div>
        </div>
      </div>

      <!-- Events -->
      <div class="sec-hdr" style="margin-top:8px"><div><h2>Eventos Automáticos</h2><p>Eventos que se disparan automáticamente en cada página generada.</p></div></div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:24px">
        ${[{ k: 'page_view', ico: '👁️', t: 'Page View', d: 'Se dispara al cargar la página. Envía URL y título.' },
        { k: 'button_click', ico: '👆', t: 'Button Click', d: 'Rastrea clics en todos los enlaces y botones con texto y URL.' },
        { k: 'scroll_depth', ico: '📜', t: 'Scroll Depth', d: 'Se dispara a 25%, 50%, 75% y 100% de scroll.' },
        { k: 'form_submit', ico: '📝', t: 'Form Submit', d: 'Rastrea envíos de formularios con acción e ID.' }].map(ev => `
          <div class="bcard" style="padding:16px;display:flex;align-items:center;gap:14px">
            <span style="font-size:24px">${ev.ico}</span>
            <div style="flex:1">
              <div style="font-weight:600;font-size:14px">${ev.t}</div>
              <div style="font-size:11px;color:#9CA3AF">${ev.d}</div>
            </div>
            <label style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer;flex-shrink:0"><input type="checkbox" ${evts[ev.k] ? 'checked' : ''} onchange="(function(t){S.trackingCfg.events['${ev.k}']=t.checked;t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none"><span style="position:absolute;inset:0;background:${evts[ev.k] ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span><span style="position:absolute;top:3px;left:${evts[ev.k] ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span></label>
          </div>`).join('')}
      </div>

      <div style="display:flex;justify-content:flex-end;gap:10px;padding:12px 0">
        <button class="btn btn-p" onclick="EDS.saveTracking()" style="padding:12px 32px;font-size:14px;font-weight:600">💾 Guardar Configuración</button>
      </div>`;
    } catch (ex) { b.innerHTML = `<div class="loading" style="color:#EF4444">${e(ex.message)}</div>`; }
  },
  async tokens() {
    const b = document.getElementById('eds-body');
    b.innerHTML = '<div class="loading"><span class="spin"></span> Cargando...</div>';
    document.getElementById('eds-top-actions').innerHTML = '';

    try {
      const cfg = await req('/settings/tokens');
      S.tokens = {
        colors: cfg.colors || [],
        typography: cfg.typography || []
      };

      EDS.renderTokens();
    } catch (ex) {
      if (ex.message.includes('No route')) {
        // Backend not implemented yet, fallback to empty
        S.tokens = { colors: [], typography: [] };
        EDS.renderTokens();
      } else {
        b.innerHTML = `<div class="loading" style="color:#EF4444">${e(ex.message)}</div>`;
      }
    }
  },
  async sync() {
    const b = document.getElementById('eds-body');
    b.innerHTML = '<div class="loading"><span class="spin"></span> Cargando...</div>';
    document.getElementById('eds-top-actions').innerHTML = '';
    try {
      const cfg = await req('/settings/sync');
      S.syncCfg = { environments: cfg.environments || [] };
      EDS.renderSync();
    } catch (ex) {
      if (ex.message.includes('No route')) {
        S.syncCfg = { environments: [] };
        EDS.renderSync();
      } else {
        b.innerHTML = `<div class="loading" style="color:#EF4444">${e(ex.message)}</div>`;
      }
    }
  },
  api() {
    const b = document.getElementById('eds-body');
    document.getElementById('eds-top-actions').innerHTML = '';
    const base = A;
    const nonce = N;

    const _cmds = [
      {
        cat: 'Templates', items: [
          {
            title: 'Listar templates', method: 'GET', desc: 'Obtener todos los templates.',
            path: '/templates', body: null
          },
          {
            title: 'Obtener template', method: 'GET', desc: 'Detalle de un template.',
            path: '/templates/{template_id}', body: null
          },
          {
            title: 'Schema de template', method: 'GET', desc: 'Variables editables.',
            path: '/templates/{template_id}/schema', body: null
          },
          {
            title: 'Exportar template', method: 'POST', desc: 'Exportar a JSON.',
            path: '/templates/{template_id}/export', body: null
          },
          {
            title: 'Importar template', method: 'POST', desc: 'Importar desde JSON.',
            path: '/templates/import', body: '{ "json_string": "{...}" }'
          },
          {
            title: 'Listar revisiones', method: 'GET', desc: 'Historial de un template.',
            path: '/templates/{template_id}/revisions', body: null
          },
          {
            title: 'Obtener revisión', method: 'GET', desc: 'Detalle de revisión.',
            path: '/templates/{template_id}/revisions/{rev_id}', body: null
          },
          {
            title: 'Restaurar revisión', method: 'POST', desc: 'Revertir a versión.',
            path: '/templates/{template_id}/revisions/{rev_id}/restore', body: null
          }
        ]
      },
      {
        cat: 'Páginas', items: [
          {
            title: 'Listar páginas', method: 'GET', desc: 'Todas las páginas EDS.',
            path: '/pages', body: null
          },
          {
            title: 'Crear página', method: 'POST', desc: 'Nueva página desde template.',
            path: '/pages', body: '{\n    "template_id": "mi-template",\n    "title": "Mi Página",\n    "slug": "mi-pagina",\n    "status": "draft",\n    "variables": { "titulo": "Hola Mundo" }\n  }'
          },
          {
            title: 'Actualizar página', method: 'PUT', desc: 'Cambiar variables.',
            path: '/pages/{page_id}', body: '{ "variables": { "titulo": "Nuevo Título" } }'
          },
          {
            title: 'Duplicar página', method: 'POST', desc: 'Clonar una página.',
            path: '/pages/{page_id}/duplicate', body: '{}'
          },
          {
            title: 'Eliminar página', method: 'DELETE', desc: 'Borrar permanentemente.',
            path: '/pages/{page_id}', body: null
          },
          {
            title: 'Exportar página', method: 'POST', desc: 'Exportar a JSON.',
            path: '/pages/{page_id}/export', body: null
          },
          {
            title: 'Importar página', method: 'POST', desc: 'Importar desde JSON.',
            path: '/pages/import', body: '{ "json_string": "{...}" }'
          },
          {
            title: 'Listar revisiones', method: 'GET', desc: 'Historial de una página.',
            path: '/pages/{page_id}/revisions', body: null
          },
          {
            title: 'Obtener revisión', method: 'GET', desc: 'Detalle de revisión.',
            path: '/pages/{page_id}/revisions/{rev_id}', body: null
          },
          {
            title: 'Restaurar revisión', method: 'POST', desc: 'Revertir a versión.',
            path: '/pages/{page_id}/revisions/{rev_id}/restore', body: null
          }
        ]
      },
      {
        cat: 'Componentes', items: [
          {
            title: 'Listar componentes', method: 'GET', desc: 'Todos los bloques.',
            path: '/blocks', body: null
          },
          {
            title: 'Obtener componente', method: 'GET', desc: 'Detalle de un bloque.',
            path: '/blocks/{block_id}', body: null
          },
          {
            title: 'Guardar componente', method: 'POST', desc: 'Crear o actualizar.',
            path: '/blocks/{block_id}', body: '{\n    "name": "Mi Componente",\n    "content": "<div>HTML aquí</div>",\n    "category": "hero"\n  }'
          },
          {
            title: 'Schema de componente', method: 'GET', desc: 'Variables editables.',
            path: '/blocks/{block_id}/schema', body: null
          },
          {
            title: 'Exportar componente', method: 'POST', desc: 'Exportar a JSON.',
            path: '/blocks/{block_id}/export', body: null
          },
          {
            title: 'Importar componente', method: 'POST', desc: 'Importar desde JSON.',
            path: '/blocks/import', body: '{ "json_string": "{...}" }'
          },
          {
            title: 'Listar revisiones', method: 'GET', desc: 'Historial de un bloque.',
            path: '/blocks/{block_id}/revisions', body: null
          },
          {
            title: 'Obtener revisión', method: 'GET', desc: 'Detalle de revisión.',
            path: '/blocks/{block_id}/revisions/{rev_id}', body: null
          },
          {
            title: 'Restaurar revisión', method: 'POST', desc: 'Revertir a versión.',
            path: '/blocks/{block_id}/revisions/{rev_id}/restore', body: null
          }
        ]
      },
      {
        cat: 'Configuración', items: [
          {
            title: 'Obtener tracking', method: 'GET', desc: 'Config de analytics.',
            path: '/settings/tracking', body: null
          },
          {
            title: 'Guardar tracking', method: 'PUT', desc: 'Actualizar analytics.',
            path: '/settings/tracking', body: '{ "providers": { "gtm": { "enabled": true, "container_id": "GTM-XXXX" } }, "events": { "page_view": true } }'
          },
          {
            title: 'Obtener diseño', method: 'GET', desc: 'Tokens globales.',
            path: '/settings/tokens', body: null
          },
          {
            title: 'Guardar diseño', method: 'PUT', desc: 'Actualizar tokens.',
            path: '/settings/tokens', body: '{ "colors": [], "typography": [] }'
          },
          {
            title: 'Generar API Key', method: 'POST', desc: 'Crear llave de automatización.',
            path: '/apikey', body: null
          },
          {
            title: 'Buscar usuarios (Admin)', method: 'GET', desc: 'Buscar usuarios de WP de forma nativa. Requiere permisos de administrador.',
            path: '/users/search?search=admin', body: null
          },
          {
            title: 'Obtener Config. RBAC', method: 'GET', desc: 'Permisos del plugin por red.',
            path: '/settings/rbac', body: null
          },
          {
            title: 'Guardar Config. RBAC', method: 'PUT', desc: 'Asignar permisos a roles de WP y usuarios.',
            path: '/settings/rbac', body: '{ "roles": [{ "id": "editor", "capabilities": {"eds_manage_templates": true} }], "users": [] }'
          }
        ]
      }
    ];

    const mc = m => ({ GET: '#10B981', POST: '#3B82F6', PUT: '#F59E0B', DELETE: '#EF4444' }[m] || '#6B7280');

    window._renderApiCmds = (authBlock) => {
      const el = document.getElementById('eds-api-cmd-list');
      if (!el) return;
      el.innerHTML = _cmds.map(cat => `
        <div style="margin-bottom:20px">
          <h3 style="color:#fff;font-size:15px;margin:0 0 10px;padding-bottom:6px;border-bottom:1px solid #333">${cat.cat}</h3>
          <div style="display:flex;flex-direction:column;gap:10px">
          ${cat.items.map(cmd => {
        const m = cmd.method;
        let curl = `curl -s ${m !== 'GET' ? `-X ${m} ` : ''}'${base}${cmd.path}' \\\n  ${authBlock}`;
        if (cmd.body) curl += ` \\\n  -H 'Content-Type: application/json' \\\n  -d '${cmd.body}'`;

        return `
            <div class="bcard" style="padding:14px 18px">
              <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
                <span style="background:${mc(m)}22;color:${mc(m)};padding:3px 10px;border-radius:6px;font-size:11px;font-weight:700;font-family:monospace">${m}</span>
                <span style="font-weight:600;font-size:14px;color:#fff">${cmd.title}</span>
                <span style="font-size:11px;color:#9CA3AF;flex:1">${cmd.desc}</span>
                <button class="btn btn-sm" onclick="navigator.clipboard.writeText(this.closest('.bcard').querySelector('pre').innerText);this.textContent='✅';setTimeout(()=>this.textContent='📋',1500)" style="background:#374151;border:none;color:#fff;font-size:12px">📋</button>
              </div>
              <pre style="background:#0d1117;color:#c9d1d9;padding:12px 16px;border-radius:8px;font-size:12px;line-height:1.6;overflow-x:auto;margin:0;white-space:pre-wrap;word-break:break-all;font-family:ui-monospace,SFMono-Regular,monospace">${e(curl)}</pre>
            </div>`;
      }).join('')}
          </div>
        </div>`).join('');
    };

    window._genApiKey = async (btn) => {
      btn.textContent = 'Generando...';
      btn.disabled = true;
      try {
        const res = await req('/apikey', 'POST');
        document.getElementById('eds-api-key-note').innerHTML = `
          <span style="color:#10B981;font-weight:600">✅ Custom API Key Generada</span>
          <div style="color:#9CA3AF;font-size:12px;margin-top:4px">
            Se ha generado una API Key personalizada y guardada globalmente para asegurar el acceso.<br>
            Cópiala en tus llamadas a la API usando el header <code style="background:#374151;padding:2px 6px;border-radius:4px;color:#10B981">X-EDS-API-KEY: ${res.api_key}</code>.<br>
            Los comandos cURL de abajo han sido actualizados con tu nueva llave.
          </div>
        `;
        window._renderApiCmds(`-H 'X-EDS-API-KEY: ${res.api_key}'`);
        notify('API Key generada. Los cURLs han sido actualizados.', 'ok');
      } catch (ex) {
        btn.textContent = '❌ Error';
        notify(ex.message, 'err');
        setTimeout(() => { btn.textContent = '🔑 Generar API Key Externa'; btn.disabled = false; }, 2000);
      }
    };

    b.innerHTML = `
    <div class="sec-hdr"><div><h2>API Reference</h2><p>Documentación interactiva de la API Headless de EDS.</p></div></div>
    <div style="background:#1a1a2e;border:1px solid #333;border-radius:12px;padding:16px 20px;margin-bottom:20px;display:flex;align-items:center;gap:12px">
      <span style="font-size:22px">🌐</span>
      <div style="flex:1" id="eds-api-key-note">
        <div style="color:#F59E0B;font-weight:600;font-size:13px">Modo Local (Navegador)</div>
        <div style="color:#9CA3AF;font-size:12px;margin-top:2px">
          Por defecto, estos cURLs usan tu <code style="background:#374151;padding:2px 6px;border-radius:4px;color:#10B981">X-WP-Nonce</code> que <strong>solo funciona en esta sesión</strong>.<br>
          Si quieres automatizar (scripts, CI/CD, Postman), genera una clave externa para actualizar todos los cURLs ahora mismo.
        </div>
      </div>
      <div>
        <button class="btn btn-p" onclick="window._genApiKey(this)">🔑 Generar API Key Externa</button>
      </div>
    </div>
    <div id="eds-api-cmd-list"></div>
    `;

    // Initial render with Nonce
    setTimeout(() => window._renderApiCmds(`-H 'X-WP-Nonce: ${nonce}'`), 10);
  },
  async rbac() {
    const b = document.getElementById('eds-body');
    b.innerHTML = '<div class="loading"><span class="spin"></span> Cargando...</div>';
    document.getElementById('eds-top-actions').innerHTML = '';

    try {
      const cfg = await req('/settings/rbac');
      S.rbacCfg = cfg;
      if (!S.rbacCfg.users) S.rbacCfg.users = [];
      views.renderRbacView();
    } catch (ex) {
      b.innerHTML = `<div class="loading" style="color:#EF4444">${e(ex.message)}</div>`;
    }
  },

  renderRbacView() {
    const b = document.getElementById('eds-body');
    const roles = S.rbacCfg.roles || [];
    const users = S.rbacCfg.users || [];

    b.innerHTML = `
      <div class="sec-hdr"><div><h2>Control de Acceso (RBAC)</h2><p>Gestiona los permisos y capacidades nativas del plugin por rol de usuario.</p></div></div>
      <div class="bcard" style="padding:0;overflow:hidden;border:1px solid #E5E7EB;border-radius:8px">
        <table style="width:100%;border-collapse:collapse;text-align:left">
          <thead>
            <tr style="background:#F9FAFB;border-bottom:1px solid #E5E7EB">
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563">Rol</th>
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563;text-align:center">Manage Options<br><span style="font-size:10px;font-weight:normal;color:#9CA3AF">Ajustes Globales</span></th>
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563;text-align:center">Manage Templates<br><span style="font-size:10px;font-weight:normal;color:#9CA3AF">Componentes / Templates</span></th>
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563;text-align:center">Create Pages<br><span style="font-size:10px;font-weight:normal;color:#9CA3AF">Generador de Páginas</span></th>
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563;text-align:center">Manage Pages<br><span style="font-size:10px;font-weight:normal;color:#9CA3AF">Administrar Páginas</span></th>
            </tr>
          </thead>
          <tbody>
            ${roles.map((r, i) => {
      const isAdmin = r.id === 'administrator';
      const caps = r.capabilities || {};
      const mOpt = caps.eds_manage_options;
      const mTpl = caps.eds_manage_templates;
      const cPg = caps.eds_create_pages;
      const mPg = caps.eds_manage_pages;

      return `
              <tr style="border-bottom:1px solid #E5E7EB;background:#FFFFFF">
                <td style="padding:12px 16px;font-weight:500;color:#111827">${e(r.name)} <span style="font-size:11px;color:#6B7280;margin-left:4px">(${e(r.id)})</span></td>
                
                <td style="padding:12px 16px;text-align:center">
                  <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:${isAdmin ? 'not-allowed' : 'pointer'}" title="${isAdmin ? 'El administrador siempre tiene este permiso by-design' : ''}">
                    <input type="checkbox" ${mOpt ? 'checked' : ''} ${isAdmin ? 'disabled' : ''} onchange="(function(t){S.rbacCfg.roles[${i}].capabilities.eds_manage_options=t.checked;t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none">
                    <span style="position:absolute;inset:0;background:${mOpt ? '#10B981' : '#374151'};border-radius:12px;transition:.3s;${isAdmin ? 'opacity:0.5' : ''}"></span>
                    <span style="position:absolute;top:3px;left:${mOpt ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span>
                  </label>
                </td>
                
                <td style="padding:12px 16px;text-align:center">
                  <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer">
                    <input type="checkbox" ${mTpl ? 'checked' : ''} onchange="(function(t){S.rbacCfg.roles[${i}].capabilities.eds_manage_templates=t.checked;t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none">
                    <span style="position:absolute;inset:0;background:${mTpl ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span>
                    <span style="position:absolute;top:3px;left:${mTpl ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span>
                  </label>
                </td>
                
                <td style="padding:12px 16px;text-align:center">
                  <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer">
                    <input type="checkbox" ${cPg ? 'checked' : ''} onchange="(function(t){S.rbacCfg.roles[${i}].capabilities.eds_create_pages=t.checked;t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none">
                    <span style="position:absolute;inset:0;background:${cPg ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span>
                    <span style="position:absolute;top:3px;left:${cPg ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span>
                  </label>
                </td>

                <td style="padding:12px 16px;text-align:center">
                  <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer">
                    <input type="checkbox" ${mPg ? 'checked' : ''} onchange="(function(t){S.rbacCfg.roles[${i}].capabilities.eds_manage_pages=t.checked;t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none">
                    <span style="position:absolute;inset:0;background:${mPg ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span>
                    <span style="position:absolute;top:3px;left:${mPg ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span>
                  </label>
                </td>
              </tr>
              `;
    }).join('')}
          </tbody>
        </table>
      </div>
      <div class="sec-hdr" style="margin-top:40px;padding-top:20px;border-top:1px solid #E5E7EB">
        <div>
          <h2>Usuarios con Permisos Específicos</h2>
          <p>Sobreescribe los permisos otorgados por roles asignando permisos individualmente a usuarios concretos.</p>
        </div>
      </div>

      <div style="margin-bottom:20px;display:flex;gap:10px;align-items:center" class="src-usr-wrap">
         <div style="position:relative;flex:1;max-width:400px">
           <input type="text" id="eds-rbac-usr-src" class="inp" placeholder="Buscar usuario por nombre, email o username..." onkeyup="EDS.searchRbacUsers(this.value)" autocomplete="off">
           <div id="eds-rbac-usr-res" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #E5E7EB;border-top:none;border-radius:0 0 8px 8px;box-shadow:0 4px 6px -1px rgba(0,0,0,0.1);z-index:10;max-height:200px;overflow-y:auto"></div>
         </div>
      </div>

      ${users.length === 0 ? `<div style="padding:30px;text-align:center;background:#f9fafb;border-radius:8px;border:1px dashed #d1d5db;color:#6b7280;font-size:14px">No hay usuarios con permisos específicos configurados aún. Busca uno arriba para comenzar.</div>` : `
      <div class="bcard" style="padding:0;overflow:hidden;border:1px solid #E5E7EB;border-radius:8px">
        <table style="width:100%;border-collapse:collapse;text-align:left">
          <thead>
            <tr style="background:#F9FAFB;border-bottom:1px solid #E5E7EB">
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563">Usuario</th>
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563;text-align:center">Manage Options</th>
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563;text-align:center">Manage Templates</th>
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563;text-align:center">Create Pages</th>
              <th style="padding:12px 16px;font-weight:600;font-size:13px;color:#4B5563;text-align:center">Manage Pages</th>
              <th style="padding:12px 16px;width:50px"></th>
            </tr>
          </thead>
          <tbody>
            ${users.map((u, i) => {
      const caps = u.capabilities || {};
      const mOpt = caps.eds_manage_options;
      const mTpl = caps.eds_manage_templates;
      const cPg = caps.eds_create_pages;
      const mPg = caps.eds_manage_pages;

      return `
              <tr style="border-bottom:1px solid #E5E7EB;background:#FFFFFF">
                <td style="padding:12px 16px;font-weight:500;color:#111827">
                  <div style="display:flex;align-items:center;gap:10px">
                    <div style="width:32px;height:32px;background:#E5E7EB;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:bold;color:#6B7280">${e(u.name ? u.name.charAt(0).toUpperCase() : '?')}</div>
                    <div>
                        <div style="line-height:1">${e(u.name)}</div>
                        <div style="font-size:11px;color:#6B7280;margin-top:2px">${e(u.email)}</div>
                    </div>
                  </div>
                </td>
                
                <td style="padding:12px 16px;text-align:center">
                  <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer">
                    <input type="checkbox" ${mOpt ? 'checked' : ''} onchange="(function(t){S.rbacCfg.users[${i}].capabilities.eds_manage_options=t.checked;t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none">
                    <span style="position:absolute;inset:0;background:${mOpt ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span>
                    <span style="position:absolute;top:3px;left:${mOpt ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span>
                  </label>
                </td>
                
                <td style="padding:12px 16px;text-align:center">
                  <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer">
                    <input type="checkbox" ${mTpl ? 'checked' : ''} onchange="(function(t){S.rbacCfg.users[${i}].capabilities.eds_manage_templates=t.checked;t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none">
                    <span style="position:absolute;inset:0;background:${mTpl ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span>
                    <span style="position:absolute;top:3px;left:${mTpl ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span>
                  </label>
                </td>
                
                <td style="padding:12px 16px;text-align:center">
                  <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer">
                    <input type="checkbox" ${cPg ? 'checked' : ''} onchange="(function(t){S.rbacCfg.users[${i}].capabilities.eds_create_pages=t.checked;t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none">
                    <span style="position:absolute;inset:0;background:${cPg ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span>
                    <span style="position:absolute;top:3px;left:${cPg ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span>
                  </label>
                </td>

                <td style="padding:12px 16px;text-align:center">
                  <label class="trk-toggle" style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer">
                    <input type="checkbox" ${mPg ? 'checked' : ''} onchange="(function(t){S.rbacCfg.users[${i}].capabilities.eds_manage_pages=t.checked;t.nextElementSibling.style.background=t.checked?'#10B981':'#374151';t.nextElementSibling.nextElementSibling.style.left=t.checked?'23px':'3px'})(this)" style="display:none">
                    <span style="position:absolute;inset:0;background:${mPg ? '#10B981' : '#374151'};border-radius:12px;transition:.3s"></span>
                    <span style="position:absolute;top:3px;left:${mPg ? '23' : '3'}px;width:18px;height:18px;background:#fff;border-radius:50%;transition:.3s"></span>
                  </label>
                </td>

                <td style="padding:12px 16px;text-align:center">
                    <button class="btn btn-sm btn-danger" onclick="EDS.removeRbacUser(${i})" title="Remover de la lista">✕</button>
                </td>
              </tr>
              `;
    }).join('')}
          </tbody>
        </table>
      </div>
      `}
      
      <div style="display:flex;justify-content:flex-end;gap:10px;padding:24px 0;margin-top:12px">
        <button class="btn btn-p" onclick="EDS.saveRbac()" style="padding:12px 32px;font-size:14px;font-weight:600">💾 Guardar Permisos (Roles y Usuarios)</button>
      </div>
      `;

    // Assign click-outside to close search results
    document.addEventListener('click', (ev) => {
      const r = document.getElementById('eds-rbac-usr-res');
      if (r && !ev.target.closest('.src-usr-wrap')) r.style.display = 'none';
    });
  }
};

EDS.fc = (cat, btn) => { document.querySelectorAll('.cat-btn').forEach(b => b.classList.remove('on')); btn.classList.add('on'); const l = cat ? S.blks.filter(b => b.category === cat) : S.blks; document.getElementById('blk-grid').innerHTML = rcards(l); };
EDS.quickCreate = (id, type, name) => { S.base = { id, type, name }; EDS.openEditor(); S.step = 1; EDS.renderStep(); setTimeout(() => { document.querySelectorAll('.pc').forEach(c => { if (c.querySelector('.pc-name')?.textContent === name) c.classList.add('sel'); }); }, 80); };
EDS.saveTracking = async () => { try { await req('/settings/tracking', 'PUT', S.trackingCfg); notify('✅ Configuración de tracking guardada.'); } catch (ex) { notify(ex.message, 'err'); } };
EDS.saveTokens = async () => { try { const btn = document.querySelector('button[onclick="EDS.saveTokens()"]'); if (btn) { btn.textContent = '⏳ Guardando...'; btn.disabled = true; } await req('/settings/tokens', 'PUT', S.tokens); notify('✨ Design Tokens guardados con éxito.'); if (btn) { btn.textContent = '💾 Save Tokens'; btn.disabled = false; } } catch (ex) { notify(ex.message, 'err'); } };
EDS.saveRbac = async () => { try { const btn = document.querySelector('button[onclick="EDS.saveRbac()"]'); if (btn) { btn.textContent = '⏳ Guardando...'; btn.disabled = true; } await req('/settings/rbac', 'PUT', S.rbacCfg); notify('✅ Permisos de acceso (RBAC) guardados.'); if (btn) { btn.textContent = '💾 Guardar Permisos (Roles y Usuarios)'; btn.disabled = false; } } catch (ex) { notify(ex.message, 'err'); } };

let rtd;
EDS.searchRbacUsers = (q) => {
  clearTimeout(rtd);
  const r = document.getElementById('eds-rbac-usr-res');
  if (q.trim().length < 2) { r.style.display = 'none'; return; }

  rtd = setTimeout(async () => {
    try {
      r.innerHTML = '<div style="padding:10px;text-align:center;color:#6B7280;font-size:12px">Buscando...</div>';
      r.style.display = 'block';
      const users = await req('/users/search?search=' + encodeURIComponent(q));

      if (!users || users.length === 0) {
        r.innerHTML = '<div style="padding:10px;text-align:center;color:#6B7280;font-size:12px">No se encontraron usuarios</div>';
        return;
      }

      r.innerHTML = users.map(u => `
              <div style="padding:10px 12px;border-bottom:1px solid #f3f4f6;cursor:pointer;display:flex;align-items:center;justify-content:space-between" onmouseover="this.style.background='#f9fafb'" onmouseout="this.style.background=''" onclick="EDS.addRbacUser(${u.id}, '${e(u.display_name).replace(/'/g, "\\'")}', '${e(u.user_email).replace(/'/g, "\\'")}')">
                  <div>
                      <div style="font-weight:500;font-size:13px;color:#111827">${e(u.display_name)}</div>
                      <div style="font-size:11px;color:#6B7280">${e(u.user_email)}</div>
                  </div>
                  <button class="btn btn-sm btn-p" style="padding:4px 8px;font-size:11px">+ Añadir</button>
              </div>
            `).join('');

    } catch (ex) {
      r.innerHTML = `<div style="padding:10px;text-align:center;color:#EF4444;font-size:12px">${e(ex.message)}</div>`;
    }
  }, 400);
};

EDS.addRbacUser = (id, name, email) => {
  const exists = S.rbacCfg.users.find(u => u.id == id);
  if (exists) { notify('Este usuario ya está en la lista de permisos específicos.', 'err'); return; }

  S.rbacCfg.users.push({
    id: parseInt(id),
    name: name,
    email: email,
    capabilities: { eds_manage_options: false, eds_manage_templates: false, eds_create_pages: false, eds_manage_pages: false }
  });

  views.renderRbacView();
  notify('Usuario añadido a la lista. No olvides Guardar Cambios.', 'ok');
};

EDS.removeRbacUser = (idx) => {
  S.rbacCfg.users.splice(idx, 1);
  views.renderRbacView();
};

EDS.renderSync = () => {
  const b = document.getElementById('eds-body');
  const envs = S.syncCfg.environments || [];

  let html = `
          <div class="sec-hdr"> <div><h2>Entornos Remotos (Cloud Sync)</h2><p>Sincroniza tus Componentes y Templates hacia múltiples instalaciones de WordPress con EDS activo.</p></div></div>
  <div style="margin-bottom:20px"><button class="btn btn-p" onclick="EDS.addEnv()">+ Añadir Entorno Remoto</button></div>
  <div style="display:flex;flex-direction:column;gap:12px;">`;

  if (envs.length === 0) {
    html += `<div style="padding:40px;text-align:center;background:#f9fafb;border-radius:8px;border:1px dashed #d1d5db;color:#6b7280;font-size:14px">No hay entornos remotos configurados. Añade uno para empezar a sincronizar.</div>`;
  } else {
    envs.forEach((env, i) => {
      html += `
      <div class="bcard" style="padding:16px;display:flex;gap:16px;align-items:flex-start">
        <div style="font-size:24px;margin-top:2px">🌐</div>
        <div style="flex:1;display:grid;grid-template-columns:1fr 1fr;gap:16px">
           <div>
             <label style="font-size:12px;color:#9CA3AF;font-weight:500;display:block;margin-bottom:4px">Nombre del Entorno</label>
             <input class="inp" placeholder="Ej: Producción, Staging..." value="${e(env.name || '')}" oninput="S.syncCfg.environments[${i}].name=this.value">
           </div>
           <div>
             <label style="font-size:12px;color:#9CA3AF;font-weight:500;display:block;margin-bottom:4px">URL de la API (Endpoint)</label>
             <input class="inp" placeholder="https://mi-sitio.com/wp-json/eds/v1" value="${e(env.url || '')}" oninput="S.syncCfg.environments[${i}].url=this.value">
           </div>
           <div style="grid-column: 1 / -1">
             <label style="font-size:12px;color:#9CA3AF;font-weight:500;display:block;margin-bottom:4px">Application Password (Auth Token)</label>
             <input class="inp" type="password" placeholder="xxxx xxxx xxxx xxxx" value="${e(env.token || '')}" oninput="S.syncCfg.environments[${i}].token=this.value">
           </div>
        </div>
        <button class="btn btn-danger btn-sm" onclick="EDS.removeEnv(${i})" title="Eliminar entorno">✕</button>
      </div>`;
    });
  }

  html += `
  </div>
  <div style="display:flex;justify-content:flex-end;gap:10px;padding:24px 0">
    <button class="btn btn-p" onclick="EDS.saveSync()" style="padding:12px 32px;font-size:14px;font-weight:600">💾 Guardar Configuración</button>
  </div>`;
  b.innerHTML = html;
};
EDS.addEnv = () => {
  if (!S.syncCfg) S.syncCfg = { environments: [] };
  S.syncCfg.environments.push({ name: '', url: '', token: '' });
  EDS.renderSync();
};
EDS.removeEnv = (i) => {
  if (confirm('¿Seguro que quieres eliminar este entorno remoto?')) {
    S.syncCfg.environments.splice(i, 1);
    EDS.renderSync();
  }
};
EDS.saveSync = async () => {
  try {
    const btn = document.querySelector('button[onclick="EDS.saveSync()"]');
    if (btn) { btn.textContent = '⏳ Guardando...'; btn.disabled = true; }

    // Clean up empty ones
    S.syncCfg.environments = S.syncCfg.environments.filter(env => env.name && env.url && env.token);

    await req('/settings/sync', 'PUT', S.syncCfg);
    notify('✅ Configuración de entornos guardada.');
    EDS.renderSync();
  } catch (ex) {
    notify(ex.message, 'err');
  }
};

const rcards = (blks) => !blks.length ? `<div class="empty"><div class="empty-ico">📭</div><h3>Sin componentes</h3><button class="btn btn-p" onclick="EDS.openBlockCreator()">+ Crear uno</button></div>` : blks.map(b => `
          <div class="bcard">
    <div class="bcard-prev">${b.preview_url ? `<img src="${e(b.preview_url)}" style="width:100%;height:100%;object-fit:cover">` : `<span style="font-size:46px">${e(b.icon || '🧩')}</span>`}</div>
    <div class="bcard-body"><div class="bcard-name">${e(b.name)}</div><div class="bcard-desc">${e(b.description || '')}</div></div>
    <div class="bcard-foot" style="flex-wrap:wrap">
      <span class="badge bp">${e(b.category)}</span>
      <div style="display:flex;gap:5px">
        <button class="btn btn-sm" onclick="EDS.showRevisions('blocks','${e(b.id)}', '${e(b.name)}')" title="Historial y Restauraciones">⏳</button>
        <button class="btn btn-sm" onclick="EDS.editBlk('${e(b.id)}')">✏️</button>
        <button class="btn btn-sm btn-p" onclick="EDS.quickCreate('${e(b.id)}','blk','${e(b.name)}')">Usar →</button>
        <button class="btn btn-sm btn-danger" onclick="delB('${e(b.id)}')">🗑️</button>
      </div>
    </div>
  </div>`).join('');

const dupP = async (id) => { try { const r = await req('/pages/' + id + '/duplicate', 'POST', {}); notify('✅ Duplicada! ID:' + r.page_id); views.pages(); } catch (ex) { notify(ex.message, 'err'); } };
const delP = async (id) => { if (!confirm('¿Eliminar permanentemente esta página? Esta acción no se puede deshacer.')) return; try { await req('/pages/' + id, 'DELETE'); notify('Eliminada permanentemente.'); views.pages(); } catch (ex) { notify(ex.message, 'err'); } };
const pubP = async (id) => { try { await req('/pages/' + id, 'PUT', { status: 'publish' }); notify('✅ Página publicada.'); views.pages(); } catch (ex) { notify(ex.message, 'err'); } };
const draftP = async (id) => { try { await req('/pages/' + id, 'PUT', { status: 'draft' }); notify('Página pasada a borrador.'); views.pages(); } catch (ex) { notify(ex.message, 'err'); } };
const delB = async (id) => { if (!confirm(`¿Eliminar componente '${id}' ? Las páginas que ya lo usan no se verán afectadas.`)) return; try { await req('/blocks/' + id, 'DELETE'); notify('Componente eliminado.'); const bd = await req('/blocks'); S.blks = bd.blocks || []; EDS.fc('', document.querySelector('.cat-btn')); } catch (ex) { notify(ex.message, 'err'); } };

// Preload data and init
(async () => {
  const [td, bd] = await Promise.allSettled([req('/templates'), req('/blocks')]);
  S.tpls = td.value?.templates || []; S.blks = bd.value?.blocks || [];
  const h = window.location.hash.replace('#', '');
  const v = TITLES[h] ? h : 'dashboard';
  const b = document.querySelector(`[data-v="${v}"]`);
  if (b) EDS.nav(b); else views.dashboard();
})();