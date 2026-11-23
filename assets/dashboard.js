const DATA = window.SHAMGRCO_DATA;
const SGC = window.SGC;

/** Translate dashboard chrome. Placeholders: {name} → vars.name */
function t(key, vars){
  const bag = (SGC && SGC.i18n) || {};
  let s = Object.prototype.hasOwnProperty.call(bag, key) ? bag[key] : key;
  if (vars && typeof vars === "object"){
    for (const k of Object.keys(vars)) s = String(s).split("{" + k + "}").join(String(vars[k] == null ? "" : vars[k]));
  }
  return s;
}
/**
 * ISO 639-1 language → ISO 3166-1 alpha-2 for SVG flags.
 * Flags are bundled under assets/flags/4x3/ (no remote CDN; WP.org guideline).
 * Most langs match their country code; overrides cover mismatches (en→gb, uk→ua, …).
 */
const LANG_TO_CC = {
  en: "gb", zh: "cn", ja: "jp", ko: "kr", uk: "ua",
  nb: "no", nn: "no", he: "il", iw: "il", yi: "il",
  cs: "cz", el: "gr", da: "dk", sv: "se",
  ar: "sa", hi: "in", vi: "vn", fa: "ir", ur: "pk",
  bn: "bd", ta: "in", te: "in", ml: "in", kn: "in", mr: "in", gu: "in", pa: "in",
  sq: "al", hy: "am", ka: "ge", az: "az", be: "by", kk: "kz", uz: "uz",
  ms: "my", id: "id", tl: "ph", fil: "ph", sw: "ke", am: "et",
  eu: "es", ca: "es", gl: "es", cy: "gb", ga: "ie", gd: "gb",
  sr: "rs", bs: "ba", mk: "mk", mt: "mt", is: "is", fo: "fo",
  af: "za", zu: "za", xh: "za",
};
const FLAG_BASE = (SGC && SGC.flagBase) ? String(SGC.flagBase) : "";
const FLAG_SVG = (cc) => FLAG_BASE ? (FLAG_BASE + cc + ".svg") : "";
function langCode(code){
  return String(code || "").toLowerCase().replace(/[^a-z]/g, "").slice(0, 2);
}
function langCountry(code){
  const c = langCode(code);
  if (!c) return "";
  const cc = LANG_TO_CC[c] || c;
  return /^[a-z]{2}$/.test(cc) ? cc : "";
}
/** Local SVG flag + uppercase code for pills/chips/filter buttons. */
function langBadgeInner(code){
  const c = langCode(code);
  const lab = (c || String(code || "").toUpperCase()).toUpperCase() || "?";
  const cc = langCountry(c);
  const src = cc ? FLAG_SVG(esc(cc)) : "";
  const flag = src
    ? `<img class="lang-flag" src="${src}" width="14" height="10" alt="" loading="lazy" decoding="async" aria-hidden="true" onerror="this.remove()">`
    : "";
  return flag + esc(lab);
}
/** GSC country dimension is ISO 3166-1 alpha-3 (ita, usa). Map to alpha-2 for assets/flags. */
const ALPHA3_TO_CC = {
  ita: "it", usa: "us", gbr: "gb", deu: "de", fra: "fr", esp: "es", nld: "nl", bel: "be",
  che: "ch", aut: "at", irl: "ie", pol: "pl", cze: "cz", svk: "sk", hun: "hu", rou: "ro",
  bgr: "bg", hrv: "hr", svn: "si", grc: "gr", swe: "se", nor: "no", dnk: "dk", fin: "fi",
  isl: "is", est: "ee", lva: "lv", ltu: "lt", ukr: "ua", rus: "ru", tur: "tr", isr: "il",
  sau: "sa", are: "ae", egy: "eg", ind: "in", pak: "pk", bgd: "bd", chn: "cn", jpn: "jp",
  kor: "kr", twn: "tw", hkg: "hk", sgp: "sg", mys: "my", idn: "id", tha: "th", vnm: "vn",
  phl: "ph", aus: "au", nzl: "nz", can: "ca", mex: "mx", bra: "br", arg: "ar", chl: "cl",
  col: "co", zaf: "za", ken: "ke", nga: "ng", eth: "et", alb: "al", arm: "am", geo: "ge",
  aze: "az", blr: "by", kaz: "kz", uzb: "uz", srb: "rs", bih: "ba", mkd: "mk", mlt: "mt",
  fro: "fo", irn: "ir", cyp: "cy", prt: "pt",
};
/** Country badge for GSC countries table (alpha-3 or alpha-2). Unknown/zzz → code only. */
function countryBadgeInner(code){
  const raw = String(code || "").trim().toLowerCase().replace(/[^a-z]/g, "");
  if (!raw || raw === "zzz") return esc(String(code || "").toUpperCase() || "?");
  let cc = "";
  let lab = raw.toUpperCase();
  if (raw.length === 3) {
    cc = ALPHA3_TO_CC[raw] || "";
    lab = (cc || raw).toUpperCase();
  } else if (raw.length === 2) {
    cc = raw;
    lab = raw.toUpperCase();
  }
  const src = cc ? FLAG_SVG(esc(cc)) : "";
  const flag = src
    ? `<img class="lang-flag" src="${src}" width="14" height="10" alt="" loading="lazy" decoding="async" aria-hidden="true" onerror="this.remove()">`
    : "";
  return flag + esc(lab);
}
/** Hub URL row note: impressions, optional clicks, crawl date. */
function hubsUrlNote(u, ins){
  const date = ins && ins.lastCrawl ? String(ins.lastCrawl).slice(5, 10) : "?";
  const n = fmt(u && u.i);
  if (u && u.c) return t("hubsImprClicksCrawl", {n, c: fmt(u.c), date});
  return t("hubsImprCrawl", {n, date});
}
function applyDataI18nAttrs(root){
  (root || document).querySelectorAll("[data-i18n-title]").forEach(el => { el.title = t(el.getAttribute("data-i18n-title")); });
  (root || document).querySelectorAll("[data-i18n-aria-label]").forEach(el => { el.setAttribute("aria-label", t(el.getAttribute("data-i18n-aria-label"))); });
  (root || document).querySelectorAll("[data-i18n-placeholder]").forEach(el => { el.placeholder = t(el.getAttribute("data-i18n-placeholder")); });
}

Chart.defaults.font.family = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
const $ = (s, r = document) => r.querySelector(s);
const esc = s => String(s ?? "").replace(/[&<>"]/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]));
const cssv = n => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
const store = {get(k, d){try{const v = localStorage.getItem("sgc:" + k); return v == null ? d : JSON.parse(v)}catch(e){return d}}, set(k, v){try{localStorage.setItem("sgc:" + k, JSON.stringify(v))}catch(e){}}};

/* ---------- prefs (theme + CSV + number format): DB option in WP, localStorage in the standalone build ---------- */
const PREFS = Object.assign({theme: "light", csv_delim: ";", num_format: "eu"}, (SGC && SGC.prefs) || {});
if (!(SGC && SGC.prefs)){ PREFS.theme = store.get("theme", PREFS.theme); PREFS.csv_delim = store.get("csv_delim", PREFS.csv_delim); PREFS.num_format = store.get("num_format", PREFS.num_format); }
if (PREFS.num_format !== "us" && PREFS.num_format !== "eu") PREFS.num_format = "eu";
function savePref(k, v){ PREFS[k] = v; store.set(k, v); if (SGC) SGCpost("shamgrco_save_pref", {[k]: v}); }
/** Locale for number display: eu = 1.234,5 · us = 1,234.5 */
const numLocale = () => PREFS.num_format === "us" ? "en-US" : "de-DE";
const fmt = (n, decimals) => {
  if (n == null || n === "") return "–";
  const x = Number(n);
  if (!Number.isFinite(x)) return "–";
  if (decimals != null) return x.toLocaleString(numLocale(), { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
  if (Number.isInteger(x)) return x.toLocaleString(numLocale());
  return x.toLocaleString(numLocale(), { maximumFractionDigits: 2 });
};
/** Currency display for Sales / revenue KPIs. Falls back to fmt + code suffix. */
const fmtMoney = (n, currency) => {
  if (n == null || n === "") return "–";
  const x = Number(n);
  if (!Number.isFinite(x)) return "–";
  const code = String(currency || "").trim().toUpperCase();
  if (code.length === 3) {
    try {
      return x.toLocaleString(numLocale(), { style: "currency", currency: code, maximumFractionDigits: 2 });
    } catch (e) { /* invalid currency code */ }
  }
  return code ? `${fmt(x, 2)} ${code}` : fmt(x, 2);
};
const kpiValue = (k) => (k && k.format === "money") ? fmtMoney(k.v, k.currency) : fmt(k.v);
function delta(v, p, goodUp = true, label = t("deltaVsPrior")){ if (p == null || !Number.isFinite(Number(p)) || Number(p) === 0) return Number(p) === 0 && v ? `<span class="delta up">${t("deltaNew")}</span>` : `<span class="delta flat">${t("deltaNoPrior")}</span>`;
  const vn = Number(v), pn = Number(p);
  if (!Number.isFinite(vn)) return `<span class="delta flat">${t("deltaNoPrior")}</span>`;
  const d = Math.round((vn - pn) / pn * 100); const cls = d === 0 ? "flat" : ((d > 0) === goodUp ? "up" : "down");
  if (d === 0) return `<span class="delta flat">${esc(t("deltaUnchanged", {label, prior: fmt(pn)}))}</span>`;
  return `<span class="delta ${cls}">${esc(t("deltaPct", {signedPct: (d > 0 ? "+" : "") + d, label, prior: fmt(pn)}))}</span>`; }
/** Compact ▲/▼ beside CIP cells when a prior equal window exists. Omit on null/equal. Position: goodUp=false. */
function cipArrow(cur, prev, goodUp = true){
  if (prev == null || prev === "") return "";
  const vn = Number(cur), pn = Number(prev);
  if (!Number.isFinite(vn) || !Number.isFinite(pn) || vn === pn) return "";
  const rose = vn > pn;
  const better = goodUp ? rose : !rose;
  const tip = esc(t("cipPriorWas", {n: fmt(pn)}));
  return ` <span class="${better ? "up" : "down"}" title="${tip}" aria-label="${tip}">${rose ? "▲" : "▼"}</span>`;
}
/* Hub colors: 10 hues ~36° apart. Greedy assign prefers unused slots, then max min-distance to colors already taken, then max distance from the previous hub (stacked chart neighbors). */
const HUB_PAL = [
  {v: "--hub1", h: 0}, {v: "--hub2", h: 18}, {v: "--hub3", h: 42}, {v: "--hub4", h: 85}, {v: "--hub5", h: 155},
  {v: "--hub6", h: 175}, {v: "--hub7", h: 210}, {v: "--hub8", h: 239}, {v: "--hub9", h: 280}, {v: "--hub10", h: 330},
];
const hubHueDist = (a, b) => { let d = Math.abs(a - b); return d > 180 ? 360 - d : d; };
const HUBC = {home: "--ink-3"};
(() => {
  const used = [];
  DATA.hubs.filter(h => h.key !== "home").forEach(hub => {
    let best = 0, bestScore = -Infinity;
    for (let i = 0; i < HUB_PAL.length; i++){
      const reuse = used.filter(u => u === i).length;
      const others = used.filter(u => u !== i);
      const minD = others.length ? Math.min(...others.map(u => hubHueDist(HUB_PAL[i].h, HUB_PAL[u].h))) : 180;
      const last = used.length ? used[used.length - 1] : null;
      const vsLast = last == null ? 180 : hubHueDist(HUB_PAL[i].h, HUB_PAL[last].h);
      const score = -reuse * 1e6 + minD * 1e3 + vsLast;
      if (score > bestScore){ bestScore = score; best = i; }
    }
    used.push(best);
    HUBC[hub.key] = HUB_PAL[best].v;
  });
})();
const HUBL = Object.fromEntries(DATA.hubs.map(h => [h.key, h.label]));
const SEV = {crit: "p-crit", warn: "p-warn", good: "p-good", info: "p-info", high: "p-crit", medium: "p-warn", low: "p-neutral", Critical: "p-crit", High: "p-warn", Medium: "p-info", Low: "p-neutral"};
const SEVL = {crit: t("sevCritical"), warn: t("sevWatch"), good: t("sevOpportunity"), info: t("sevNote")};
/** KPI card titles: Builder stores English labels in DATA; resolve via dashboard i18n. */
function kpiLabel(k){
  const id = k && k.id != null ? String(k.id) : "";
  const help = k && k.help ? String(k.help) : ("kpi_" + id);
  const byHelp = {
    kpi_clicks: "helpKpiClicksTitle",
    kpi_impr: "helpKpiImprTitle",
    kpi_buyer: "helpKpiBuyerTitle",
    kpi_buyer_shop: "helpKpiBuyerTitle",
    kpi_buyer_content: "helpKpiBuyerContentTitle",
    kpi_svc: "helpKpiSvcTitle",
    kpi_svc_shop: "helpKpiSvcShopTitle",
    kpi_svc_content: "helpKpiSvcContentTitle",
    kpi_sessions: "helpKpiSessionsTitle",
    kpi_leads: "helpKpiLeadsTitle",
    kpi_leads_shop: "helpKpiLeadsShopTitle",
    kpi_leads_content: "helpKpiLeadsContentTitle",
    kpi_revenue: "helpKpiRevenueTitle",
    kpi_aov: "helpKpiAovTitle",
  };
  const byId = {
    clicks: "helpKpiClicksTitle",
    impr: "helpKpiImprTitle",
    sessions: "helpKpiSessionsTitle",
    buyer: "helpKpiBuyerTitle",
    svc: (typeof isProductSite === "function" && isProductSite()) ? "helpKpiSvcShopTitle" : "helpKpiSvcTitle",
    leads: (typeof isPurchaseSite === "function" && isPurchaseSite()) ? "helpKpiLeadsShopTitle" : "helpKpiLeadsTitle",
    revenue: "helpKpiRevenueTitle",
    aov: "helpKpiAovTitle",
  };
  const key = byHelp[help] || byId[id];
  if (key) {
    const tr = t(key);
    if (tr && tr !== key) return tr;
  }
  return k && k.label != null ? String(k.label) : id;
}
const SGCpost = (action, data) => { if (!SGC) return Promise.resolve(null); const payload = Object.assign({action, nonce: SGC.nonce}, data || {}); if (SGC.profile_id && payload.profile_id == null) payload.profile_id = SGC.profile_id; const b = new URLSearchParams(payload); return fetch(SGC.ajax, {method: "POST", credentials: "same-origin", body: b}).then(r => r.json()).catch(() => null); };
const ICON_MOON = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>`;
const ICON_SUN = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>`;
function applyTheme(theme){ document.documentElement.setAttribute("data-theme", theme); const b = $("#themeBtn"); if (b){ b.innerHTML = theme === "dark" ? ICON_SUN : ICON_MOON; b.title = theme === "dark" ? t("themeToLight") : t("themeToDark"); } }

/* ---------- reusable modal + per-column help ---------- */
/** Visible vertical slice of this document inside the parent viewport (local fallback when parent host unavailable). */
function viewportSlice() {
  try {
    const fe = window.frameElement;
    if (fe && window.parent && window.parent !== window) {
      const pr = fe.getBoundingClientRect();
      const ph = window.parent.innerHeight || window.parent.document.documentElement.clientHeight || 600;
      const top = Math.max(0, Math.round(-pr.top));
      const bottom = Math.min(document.documentElement.scrollHeight || document.body.scrollHeight, Math.round(ph - pr.top));
      return { top, height: Math.max(160, bottom - top) };
    }
  } catch (e) { /* cross-origin */ }
  const top = window.scrollY || document.documentElement.scrollTop || 0;
  return { top, height: Math.max(160, window.innerHeight || 400) };
}
function placeModalBg(bg) {
  const s = viewportSlice();
  bg.style.top = s.top + "px";
  bg.style.height = s.height + "px";
  bg.style.bottom = "auto";
  const panel = bg.querySelector(".sgc-modal");
  if (panel) panel.style.maxHeight = Math.max(120, s.height - 40) + "px";
}
function canHostModalInParent() {
  try {
    return !!(window.frameElement && window.parent && window.parent !== window);
  } catch (e) {
    return false;
  }
}
/** Collect OK result: named form fields when present, else Done note or Ignore reason. */
function collectModalOkResult(root) {
  const form = root.querySelector("[data-sgc-modal-form]");
  if (form) {
    const out = {};
    form.querySelectorAll("[name]").forEach((el) => {
      const n = el.getAttribute("name");
      if (!n) return;
      out[n] = String(el.value || "").trim();
    });
    return out;
  }
  const doneNote = root.querySelector("#sgc-done-note");
  if (doneNote) return { note: (doneNote.value || "").trim() };
  const ta = root.querySelector("#sgc-ign-reason");
  return { reason: ta ? (ta.value || "").trim() : "" };
}
function wireModalControls(root, close) {
  root.querySelectorAll("[data-close]").forEach(b => { b.onclick = () => close(); });
  const cancel = root.querySelector('[data-a="cancel"]');
  if (cancel) cancel.onclick = () => close(null);
  const ok = root.querySelector('[data-a="ok"]');
  if (ok) ok.onclick = () => close(collectModalOkResult(root));
  const focusEl = root.querySelector("[data-sgc-modal-focus]") || root.querySelector("#sgc-done-note") || root.querySelector("#sgc-ign-reason");
  if (focusEl) setTimeout(() => { try { focusEl.focus(); } catch (e) {} }, 30);
}
function openModalLocal(inner, opts) {
  opts = opts || {};
  const bg = document.createElement("div"); bg.className = "sgc-modal-bg"; bg.setAttribute("role", "dialog"); bg.setAttribute("aria-modal", "true");
  bg.innerHTML = `<div class="sgc-modal">${inner}</div>`;
  const onPlace = () => placeModalBg(bg);
  let closed = false;
  const close = (result) => {
    if (closed) return;
    closed = true;
    bg.remove();
    document.removeEventListener("keydown", onKey);
    window.removeEventListener("resize", onPlace);
    try { window.parent.removeEventListener("scroll", onPlace, true); } catch (e) {}
    if (typeof opts.onClose === "function") opts.onClose(result);
  };
  bg._sgcClose = close;
  function onKey(e){ if (e.key === "Escape") close(); }
  bg.addEventListener("click", e => { if (e.target === bg) close(); });
  wireModalControls(bg, close);
  document.addEventListener("keydown", onKey);
  window.addEventListener("resize", onPlace);
  try { window.parent.addEventListener("scroll", onPlace, true); } catch (e) {}
  document.body.appendChild(bg);
  placeModalBg(bg);
  return bg;
}
function openModalParent(inner, opts) {
  opts = opts || {};
  const id = "m" + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
  let closed = false;
  const finish = (result) => {
    if (closed) return;
    closed = true;
    window.removeEventListener("message", onMsg);
    if (typeof opts.onClose === "function") opts.onClose(result);
  };
  const onMsg = (ev) => {
    if (ev.source !== window.parent) return;
    const d = ev.data;
    if (!d || d.type !== "sgc-modal-result" || d.id !== id) return;
    finish(d.result);
  };
  window.addEventListener("message", onMsg);
  try {
    window.parent.postMessage({
      type: "sgc-modal",
      action: "open",
      id,
      html: inner,
      theme: document.documentElement.getAttribute("data-theme") || "light",
    }, window.location.origin);
  } catch (e) {
    window.removeEventListener("message", onMsg);
    return openModalLocal(inner, opts);
  }
  return {
    _sgcClose: (result) => {
      try {
        window.parent.postMessage({ type: "sgc-modal", action: "close", id, result }, window.location.origin);
      } catch (e) {}
      finish(result);
    },
  };
}
function openModal(inner, opts){
  if (canHostModalInParent()) return openModalParent(inner, opts);
  return openModalLocal(inner, opts);
}
/** Diamond busy overlay while plan Done / Ignore AJAX runs (parent host when embedded). */
let planBusyToken = null;
function showPlanBusyLocal() {
  hidePlanBusyLocal();
  const bg = document.createElement("div");
  bg.className = "sgc-busy-bg";
  bg.setAttribute("role", "status");
  bg.setAttribute("aria-live", "polite");
  bg.setAttribute("aria-busy", "true");
  bg.innerHTML = `<span class="sgc-busy-mark" aria-hidden="true"></span><span class="sr-only">${esc(t("planSaving"))}</span>`;
  const onPlace = () => placeModalBg(bg);
  bg._sgcBusyPlace = onPlace;
  document.body.appendChild(bg);
  placeModalBg(bg);
  window.addEventListener("resize", onPlace);
  try { window.parent.addEventListener("scroll", onPlace, true); } catch (e) {}
  return bg;
}
function hidePlanBusyLocal() {
  document.querySelectorAll(".sgc-busy-bg").forEach((bg) => {
    const onPlace = bg._sgcBusyPlace;
    if (onPlace) {
      window.removeEventListener("resize", onPlace);
      try { window.parent.removeEventListener("scroll", onPlace, true); } catch (e) {}
    }
    bg.remove();
  });
}
function showPlanBusy() {
  if (planBusyToken) hidePlanBusy(planBusyToken);
  const token = { el: showPlanBusyLocal(), parent: false };
  if (canHostModalInParent()) {
    try {
      window.parent.postMessage({
        type: "sgc-busy",
        action: "open",
        theme: document.documentElement.getAttribute("data-theme") || "light",
      }, window.location.origin);
      token.parent = true;
    } catch (e) {}
  }
  planBusyToken = token;
  return planBusyToken;
}
function hidePlanBusy(token) {
  const tok = token || planBusyToken;
  planBusyToken = null;
  if (tok && tok.parent) {
    try {
      window.parent.postMessage({ type: "sgc-busy", action: "close" }, window.location.origin);
    } catch (e) {}
  }
  hidePlanBusyLocal();
}
function helpModal(title, sub, rows){
  const li = rows.map(r => `<li><span class="hk">${esc(r[0])}</span><span class="hv">${r[1]}</span></li>`).join("");
  openModal(`<h3>${esc(title)}</h3>${sub ? `<p class="mod-sub">${esc(sub)}</p>` : ""}<ul class="help-list">${li}</ul><div class="sgc-modal-actions"><button type="button" class="primary" data-close>${t("btnGotIt")}</button></div>`);
}
function helpBtn(id){ return `<button type="button" class="help-i" data-help="${id}" title="${t("helpBtnTitle")}" aria-label="${t("helpBtnAria")}">?</button>`; }
/** Small GSC / GA / both chip for panel headers (data source, not a help control). */
function sourceBadge(kind){
  const key = kind === "gsc" ? "sourceBadgeGsc" : (kind === "ga" ? "sourceBadgeGa" : (kind === "both" ? "sourceBadgeBoth" : ""));
  if (!key) return "";
  const lab = t(key);
  return `<span class="src-badge" title="${esc(lab)}">${esc(lab)}</span>`;
}
function wireHelp(el){ el.querySelectorAll("[data-help]").forEach(b => b.onclick = () => { const h = HELP[b.dataset.help]; if (h) helpModal(h.title, h.sub, h.rows); }); }
/* Help content: how to read each tab and, most of all, what to DO with it. Values may contain light HTML. */
const HELP = {
  keywords: {title: t("helpKeywordsTitle"), sub: t("helpKeywordsSub"), rows: [
    [t("helpKeySources"), t("helpKeywordsSourcesBody")],
    [t("helpKeyVolumes"), t("helpKeywordsVolumesBody")],
    [t("helpKeyScore"), t("helpKeywordsScoreBody")],
  ]},
  keywords_table: {title: t("helpKeywordsTableTitle"), sub: t("helpKeywordsTableSub"), rows: [
    [t("colKeyword"), t("helpKeywordsKeywordBody")],
    [t("sevOpportunity"), t("helpKeywordsOppBody")],
    [t("colLang"), t("helpKeywordsLangBody")],
    [t("colHub"), t("helpKeywordsHubBody")],
    [t("ariaIntent"), t("helpKeywordsIntentBody")],
    [t("colAutocomplete"), t("helpKeywordsAutocompleteBody")],
    [t("colTargetPage"), t("helpKeywordsTargetPageBody")],
  ]},
  keywords_do: {title: t("helpKeywordsDoTitle"), sub: t("helpKeywordsDoSub"), rows: [
    [t("helpAlreadyRanking"), t("helpKeywordsDoAlreadyBody")],
    [t("filterNotYetRanking"), t("helpKeywordsDoNotYetBody")],
    [t("helpKeyFilters"), t("helpKeywordsDoFiltersBody")],
    [t("helpKeySync"), t("helpKeywordsDoSyncBody")],
  ]},
  queries: {title: t("helpQueriesTitle"), sub: t("helpQueriesSub"), rows: [
    [t("colQuery"), t("helpQueriesQueryBody")],
    [t("colImpr"), t("helpQueriesImprBody")],
    [t("colClicks"), t("helpQueriesClicksBody")],
    [t("colPos"), t("helpQueriesPosBody")],
    [t("colRankingPage"), t("helpQueriesRankingPageBody")],
    [t("planWhatToDoSummary"), t("helpQueriesWhatToDoBody")],
  ]},
  striking: {title: t("helpStrikingTitle"), sub: t("helpStrikingSub"), rows: [
    [t("helpKeyWhatThisTableIs"), t("helpStrikingWhatTableBody")],
    [t("helpKeyWhyItMatters"), t("helpStrikingWhyBody")],
    [t("colQuery"), tk("helpStrikingQueryService")],
    [t("colImpr"), t("helpStrikingImprBody")],
    [t("colClicks"), t("helpStrikingClicksBody")],
    [t("colPos"), t("helpStrikingPosBody")],
    [t("helpKeyRankingPageHub"), tk("helpStrikingPageHubService")],
    [t("helpKeyFilters"), t("helpStrikingFiltersBody")],
    [t("planWhatToDoSummary"), t("helpStrikingWhatToDoBody")],
  ]},
  pages: {title: t("helpPagesTitle"), sub: t("helpPagesSub"), rows: [
    [t("colPage"), t("helpPagesPageBody")],
    [t("colType"), tk("helpPagesTypeService", {service: tk("filterService"), blog: tk("filterBlog")})],
    [t("helpKeyImprPrev90d"), tk("helpPagesImprPrevService")],
    [t("helpKeyClicksPos"), t("helpPagesClicksPosBody")],
    [t("colTopNonBrandQuery"), t("helpPagesTopQueryBody")],
    [t("planWhatToDoSummary"), tk("helpPagesWhatToDoService")],
  ]},
  pages_table: {title: t("helpPagesTableTitle"), sub: t("helpPagesTableSub"), rows: [
    [t("helpKeyFilters"), t("helpPagesTableFiltersBody", {filters: [t("filterAll"), tk("filterService"), tk("filterBlog"), tk("filterHobbyist")].join(" / ")})],
    [t("helpKeySorting"), t("helpPagesTableSortingBody")],
    [t("helpKeyHobbyTag"), tk("helpPagesHobbyTagService")],
  ]},
  hubs: {title: t("helpHubsTitleService"), sub: t("helpHubsSubService"), rows: [
    [t("hubsStatImpr90d"), t("helpHubsImpr90dBody")],
    [t("hubsStatNonBrand"), t("helpHubsNonBrandBody")],
    [t("helpKeyIndexPill"), t("helpHubsIndexPillBody")],
    [t("helpKeyTopNonBrandQueries"), t("helpHubsTopQueriesBody")],
    [t("planWhatToDoSummary"), tk("helpHubsWhatToDoService")],
  ]},
  hubs_chart: {title: t("hubsWeeklyTitle"), sub: t("helpHubsChartSubInitial"), rows: [
    [t("helpKeyWhatItShows"), t("helpHubsChartWhatShowsInitial")],
    [t("helpKeyBrandIncluded"), t("helpHubsChartBrandBody")],
    [t("helpKeyHowToUseIt"), t("helpHubsChartHowInitial")],
  ]},
  hub_card: {title: t("helpHubCardTitle"), sub: t("helpHubCardSubInitial"), rows: [
    [t("hubsStatImpr90d"), t("helpHubCardImprBody")],
    [t("legendClicks"), t("helpHubCardClicksBody")],
    [t("helpKeyNonBrandPct"), t("helpHubCardNonBrandPctBody")],
    [t("helpKeyIndexPill"), t("helpHubCardPillsBody")],
    [t("helpKeyCrawlDate"), t("helpHubCardCrawlInitial")],
  ]},
  hub_queries: {title: t("helpKeyTopNonBrandQueries"), sub: t("helpHubQueriesSub"), rows: [
    [t("colQuery"), t("helpHubQueriesQueryService")],
    [t("helpKeyImprPos"), t("helpHubQueriesImprPosBody")],
    [t("helpKeyEmptyList"), t("helpHubQueriesEmptyBody")],
  ]},
  tracking: {title: t("helpTrackingTitle"), sub: tk("helpTrackingSubService"), rows: [
    [t("helpKeyLeadEvents"), t("helpTrackingLeadEventsBody")],
    [t("trackingReferralSpamTitle"), t("helpTrackingSpamBody")],
    [t("trackingDeadPathsTitle"), t("helpTrackingDeadPathsBody")],
    [t("helpKeyChannelsSources"), t("helpTrackingChannelsBody")],
    [t("helpKeyWhereSearchersAre"), t("helpTrackingWhereBody")],
    [t("planWhatToDoSummary"), tk("helpTrackingWhatToDoService")],
  ]},
  kpi_clicks: {title: t("helpKpiClicksTitle"), sub: t("helpKpiClicksSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiClicksShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiClicksWhy")],
  ]},
  kpi_impr: {title: t("helpKpiImprTitle"), sub: t("helpKpiImprSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiImprShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiImprWhy")],
  ]},
  kpi_sessions: {title: t("helpKpiSessionsTitle"), sub: t("helpKpiSessionsSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiSessionsShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiSessionsWhy")],
  ]},
  kpi_buyer: {title: t("helpKpiBuyerTitle"), sub: t("helpKpiBuyerSubService"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiBuyerShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiBuyerWhyService")],
  ]},
  kpi_buyer_shop: {title: t("helpKpiBuyerTitle"), sub: t("helpKpiBuyerSubShop"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiBuyerShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiBuyerWhyShop")],
  ]},
  kpi_buyer_catalog: {title: t("helpKpiBuyerTitle"), sub: t("helpKpiBuyerSubCatalog"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiBuyerShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiBuyerWhyCatalog")],
  ]},
  kpi_svc: {title: t("helpKpiSvcTitle"), sub: t("helpKpiSvcSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiSvcShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiSvcWhy")],
  ]},
  kpi_svc_shop: {title: t("helpKpiSvcShopTitle"), sub: t("helpKpiSvcShopSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiSvcShopShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiSvcShopWhy")],
  ]},
  kpi_svc_catalog: {title: t("helpKpiSvcShopTitle"), sub: t("helpKpiSvcShopSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiSvcShopShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiSvcCatalogWhy")],
  ]},
  kpi_leads: {title: t("helpKpiLeadsTitle"), sub: t("helpKpiLeadsSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiLeadsShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiLeadsWhy")],
  ]},
  kpi_leads_shop: {title: t("helpKpiLeadsShopTitle"), sub: t("helpKpiLeadsShopSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiLeadsShopShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiLeadsShopWhy")],
  ]},
  kpi_revenue: {title: t("helpKpiRevenueTitle"), sub: t("helpKpiRevenueSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiRevenueShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiRevenueWhy")],
  ]},
  kpi_aov: {title: t("helpKpiAovTitle"), sub: t("helpKpiAovSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiAovShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiAovWhy")],
  ]},
  sales: {title: t("helpSalesTitle"), sub: t("helpSalesSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpSalesShows")],
    [t("helpSalesShipping"), t("helpSalesShippingBody")],
    [t("planWhatToDoSummary"), t("helpSalesWhatToDo")],
  ]},
  sales_countries: {title: t("salesCountriesTitle"), sub: t("salesCountriesSub"), rows: [
    [t("helpSalesShipping"), t("helpSalesShippingBody")],
  ]},
  kpi_buyer_content: {title: t("helpKpiBuyerContentTitle"), sub: t("helpKpiBuyerSubContent"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiBuyerContentShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiBuyerWhyContent")],
  ]},
  kpi_svc_content: {title: t("helpKpiSvcContentTitle"), sub: t("helpKpiSvcContentSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiSvcContentShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiSvcContentWhy")],
  ]},
  kpi_leads_content: {title: t("helpKpiLeadsContentTitle"), sub: t("helpKpiLeadsContentSub"), rows: [
    [t("helpKeyWhatItShows"), t("helpKpiLeadsContentShows")],
    [t("helpKeyWhyItMatters"), t("helpKpiLeadsContentWhy")],
  ]},
};

/* ---------- CSV export (delimiter-aware, Excel-friendly) ---------- */
function toCSV(headers, rows, delim){
  const q = s => { s = String(s == null ? "" : s); return (s.includes('"') || s.includes("\n") || s.includes("\r") || s.includes(delim)) ? '"' + s.replace(/"/g, '""') + '"' : s; };
  const out = [headers.map(q).join(delim)];
  rows.forEach(r => out.push(r.map(q).join(delim)));
  return String.fromCharCode(0xFEFF) + out.join("\r\n");   // BOM so Excel reads UTF-8 + the delimiter correctly
}
function downloadCSV(name, headers, rows, delim){
  const blob = new Blob([toCSV(headers, rows, delim)], {type: "text/csv;charset=utf-8"});
  const a = document.createElement("a"); a.href = URL.createObjectURL(blob); a.download = name;
  document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 1500);
}
/** Filename-safe slug from profile display name (or id). */
function exportFileSlug(s){
  s = String(s == null ? "" : s);
  try { s = s.normalize("NFKD").replace(/[\u0300-\u036f]/g, ""); } catch (e) {}
  s = s.toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 48);
  return s || "profile";
}
/** shambix-{kind}-{profile}-{YYYY-MM-DD}.{ext} */
function exportFileName(kind, ext){
  const stamp = (DATA.generated || "").slice(0, 10) || "export";
  const prof = exportFileSlug((SGC && (SGC.profile_name || SGC.profile_id)) || "");
  return `shambix-${kind}-${prof}-${stamp}.${ext}`;
}
/** Export a Chart.js canvas as JPEG (solid surface fill + optional legend strip). */
function downloadChartJPG(chart, name, legend){
  if (!chart || !chart.canvas) return;
  const src = chart.canvas;
  const pad = 20, legendH = (legend && legend.length) ? 36 : 0;
  const out = document.createElement("canvas");
  out.width = src.width + pad * 2;
  out.height = src.height + pad * 2 + legendH;
  const ctx = out.getContext("2d");
  const surface = cssv("--surface") || "#ffffff";
  const ink2 = cssv("--ink-2") || "#4a505c";
  ctx.fillStyle = surface;
  ctx.fillRect(0, 0, out.width, out.height);
  if (legend && legend.length) {
    ctx.font = '500 13px system-ui, -apple-system, "Segoe UI", sans-serif';
    let x = pad, y = pad + 16;
    legend.forEach(item => {
      ctx.fillStyle = item.color;
      ctx.fillRect(x, y - 9, 11, 11);
      ctx.fillStyle = ink2;
      const label = String(item.label || "");
      ctx.fillText(label, x + 16, y);
      x += 16 + ctx.measureText(label).width + 18;
    });
  }
  ctx.drawImage(src, pad, pad + legendH);
  const a = document.createElement("a");
  a.href = out.toDataURL("image/jpeg", 0.92);
  a.download = name;
  document.body.appendChild(a); a.click(); a.remove();
}

/* ---------- shared plan state + Recommended Action Plan slices (same ids / Done / Ignore as Action plan) ---------- */
const PLAN_STATE = {
  done: Object.assign({}, (SGC && SGC.done) || store.get("plan", {})),
  ignored: Object.assign({}, (SGC && SGC.ignored) || store.get("plan_ignored", {})),
};
(DATA.plan || []).forEach(t => {
  if (t.status === "ignored" && !PLAN_STATE.ignored[t.id]) {
    PLAN_STATE.ignored[t.id] = { reason: t.ignore_reason || "", at: "" };
  }
});
const taskState = t => (PLAN_STATE.ignored[t.id] || t.status === "ignored") ? "ignored" : ((PLAN_STATE.done[t.id] || t.status === "done") ? "done" : (t.status === "partial" ? "partial" : "todo"));
const KINDL = {title: t("kindChangeTitle"), meta: t("kindChangeMeta"), copy: t("kindEditCopy"), heading: t("kindAddEditHeading"), faq: t("kindAddFaq"), "new-post": t("kindWritePost"), "new-landing": t("kindNewLanding"), "internal-link": t("kindInternalLink"), technical: t("kindTechnical"), conversion: t("kindConversion"), tracking: t("kindTracking"), offpage: t("kindOffpage"), local: t("kindLocalSeo"), measure: t("kindMeasure"), other: ""};
const PH = {"This week": 0, "Weeks 2-4": 1, "Weeks 2–4": 1, "Months 2-3": 2, "Months 2–3": 2};
const IMP = {Critical: 0, High: 1, Medium: 2, Low: 3};
const taskRank = t => (IMP[t.impact] ?? 2) * 10 + (PH[t.phase] ?? 3);
/** Mirror SHAMGRCO_Collector::path_key: host strip, no query/hash, leading + trailing slash (root stays /). */
function pathKey(p){
  let path = String(p ?? "").replace(/^https?:\/\/[^/]+/i, "").replace(/[?#].*$/, "");
  if (path === "" || path === "/") return "/";
  if (path[0] !== "/") path = "/" + path;
  if (!path.endsWith("/")) path += "/";
  return path;
}
/** Mirror SHAMGRCO_Builder::is_shop_money_path — Woo cats/PDPs/shop base (common locales). */
function isShopMoneyPath(p){
  const pk = pathKey(p);
  if (pk === "/" || !pk) return false;
  const cats = ["/product-category/", "/categoria-prodotto/", "/produkt-kategorie/", "/categorie-produit/", "/categoria-producto/", "/productcategorie/"];
  if (cats.some(s => pk.includes(s))) return true;
  const pdps = ["/product/", "/prodotto/", "/produkt/", "/produit/", "/producto/"];
  if (pdps.some(s => pk.startsWith(s))) return true;
  const shops = ["/shop/", "/negozio/", "/boutique/", "/tienda/", "/winkel/"];
  return shops.some(s => pk === s || pk.startsWith(s));
}
/** Woo catalog-only (products, no cart): leads KPI, product hub chrome. */
function isCatalogMode(){ return !!DATA.catalog_mode; }
/** True shop with cart/checkout: purchase outcomes. */
function isPurchaseSite(){ return DATA.site_kind === "shop" && !isCatalogMode(); }
/** Product-category money chrome (shop or catalog). */
function isProductSite(){ return DATA.site_kind === "shop" || isCatalogMode(); }
/** Blog / editorial: topics are the hubs; goals are reach, engagement and signups. */
function isContentSite(){ return DATA.site_kind === "content"; }
/** Wording override: `${key}Content` when this is a content site and that string exists, else the existing key. */
function tk(key, vars){
  const ck = key + "Content";
  const bag = (SGC && SGC.i18n) || {};
  return t(isContentSite() && Object.prototype.hasOwnProperty.call(bag, ck) ? ck : key, vars);
}
/** Buyer/intent gloss: buy (checkout shop) | inquire (catalog) | hire (services). */
function intentGlossMode(){ return isPurchaseSite() ? "buy" : (isCatalogMode() ? "inquire" : "hire"); }
/** Sitewide or hub funnel steps. Hub cards pass onlyKeys sessions+outcomes. */
function funnelStepLabels(opts){
  opts = opts || {};
  return {
    impressions: t("funnelStepImpressions"),
    clicks: t("funnelStepClicks"),
    sessions: t("funnelStepSessions"),
    outcomes: opts.outcomeLabel || t("funnelStepContactsOnPage"),
  };
}

function funnelHTML(funnel, opts){
  opts = opts || {};
  const f = funnel || {};
  let steps = Array.isArray(f.steps) ? f.steps : [];
  if (opts.onlyKeys && opts.onlyKeys.length) {
    const allow = {};
    opts.onlyKeys.forEach(k => { allow[k] = 1; });
    steps = steps.filter(s => s && allow[s.key]);
  }
  if (!steps.length) return "";
  const labels = funnelStepLabels(opts);
  const rows = steps.map(s => {
    const dir = s.dir || "unknown";
    const dlt = (s.prior !== null && s.prior !== undefined)
      ? delta(s.value, s.prior)
      : '<span class="delta flat">&nbsp;</span>';
    return `<div class="funnel-step" data-key="${esc(s.key)}" data-dir="${esc(dir)}"><div class="l">${esc(labels[s.key] || s.key)}</div><div class="v">${fmt(s.value)}</div>${dlt}</div>`;
  }).join("");
  const noOut = opts.noOutcomesNote || (typeof isPurchaseSite === "function" && isPurchaseSite() ? t("funnelNoPurchases") : t("funnelNoContacts"));
  const note = f.note === "no_outcomes" ? `<p class="note">${esc(noOut)}</p>` : "";
  const cls = opts.sitewide ? "funnel funnel--site" : "funnel";
  return `<div class="${cls}"><h3>${esc(opts.title || t("funnelHubTitle"))}</h3><div class="funnel-steps">${rows}</div>${note}</div>`;
}

/** Sitewide stage funnel: blue bar height = absolute volume (impressions may use a scale
 *  break so later steps stay readable). Red drop is drawn only when two bars share a scale
 *  (never across the impressions break). % keep / dropoff labels always use real counts.
 *  AI summary / badges / notes come from publish_report.funnel_read only. */
function funnelChartHTML(funnel, opts){
  opts = opts || {};
  const f = funnel || {};
  const steps = (Array.isArray(f.steps) ? f.steps : []).map(s => Object.assign({}, s, {v: Math.max(0, Number(s.value) || 0), pv: s.prior != null ? Math.max(0, Number(s.prior) || 0) : null}));
  if (!steps.length) return "";
  const shop = typeof isPurchaseSite === "function" && isPurchaseSite();
  const labels = funnelStepLabels(opts);
  const n = steps.length, W = 1000, H = 200, colW = W / n, bw = Math.min(64, colW * 0.24);
  const first = steps[0].v, restMax = Math.max(1, ...steps.slice(1).map(s => s.v));
  const broken = n > 1 && first > 0 && first / restMax >= 12;
  const scaleMax = broken ? restMax / 0.8 : Math.max(1, first);
  const hOf = i => (broken && i === 0) ? H : Math.min(H, steps[i].v / scaleMax * H);
  const xOf = i => i * colW;
  const tone = s => s.key === "outcomes" ? "var(--good)" : "var(--s1)";
  const STEP_HELP = {
    impressions: "funnel_step_impressions",
    clicks: "funnel_step_clicks",
    sessions: "funnel_step_sessions",
    outcomes: "funnel_step_outcomes",
  };
  const pctTxt = (num, den) => {
    if (!den) return "–";
    const p = num / den * 100;
    return (p > 0 && p < 1 ? p.toFixed(1) : String(Math.round(p))) + "%";
  };
  // ---- plot ----
  let g = "";
  [0.25, 0.5, 0.75].forEach(r => { g += `<line class="fz-grid" x1="0" x2="${W}" y1="${H * r}" y2="${H * r}"/>`; });
  const lab = [];
  steps.forEach((s, i) => {
    const h = hOf(i), x = xOf(i);
    if (i > 0) {
      const prev = steps[i - 1].v;
      const ph = hOf(i - 1), px = xOf(i - 1) + bw, mx = (px + x) / 2;
      // Across the impressions scale break, bar heights are not comparable: no red block / flow.
      const crossBreak = broken && i === 1;
      if (!crossBreak) {
        g += `<path class="fz-flow" style="fill:${tone(steps[i - 1])}" d="M${px},${H - ph} C${mx},${H - ph} ${mx},${H - h} ${x},${H - h} L${x},${H} L${px},${H} Z"/>`;
        const dropH = Math.max(0, ph - h);
        if (dropH > 0.5) g += `<rect class="fz-drop" x="${x}" y="${H - ph}" width="${bw}" height="${dropH}"/>`;
      }
      lab.push(`<span class="fz-keep" style="left:${(x + bw) / W * 100}%;top:${Math.min(92, (H - h) / H * 100)}%">${pctTxt(s.v, prev)}</span>`);
      if (prev && s.v < prev) {
        const lostTop = crossBreak ? Math.max(4, (H - h) / H * 100 - 14) : Math.max(4, (H - ph) / H * 100);
        lab.push(`<span class="fz-lost" style="left:${(x + bw) / W * 100}%;top:${lostTop}%">${esc(t("funnelsDropoffLabel", {pct: pctTxt(Math.max(0, prev - s.v), prev)}))}</span>`);
      }
    }
    if (h > 0) g += `<rect class="fz-bar" style="fill:${tone(s)}" x="${x}" y="${H - h}" width="${bw}" height="${h}" rx="2"/>`;
    else g += `<rect class="fz-bar fz-bar--zero" x="${x}" y="${H - 2}" width="${bw}" height="2"/>`;
    if (broken && i === 0) {
      const y = H * 0.32;
      g += `<path class="fz-break" d="M${x - 2},${y} l${bw / 4},-7 l${bw / 4},14 l${bw / 4},-14 l${bw / 4 + 4},7"/><path class="fz-break" d="M${x - 2},${y + 8} l${bw / 4},-7 l${bw / 4},14 l${bw / 4},-14 l${bw / 4 + 4},7"/>`;
    }
  });
  // ---- step headers: name, value, change vs prior 28 days ----
  const heads = steps.map((s, i) => {
    // Both periods at zero: no change to report (delta() would read "no prior").
    const dlt = s.pv !== null && !(s.pv === 0 && s.v === 0) ? delta(s.value, s.prior) : "";
    const helpId = STEP_HELP[s.key] || ("funnel_step_" + s.key);
    return `<div class="fz-head"><div class="l"><span class="fz-n">${i + 1}</span>${esc(labels[s.key] || s.key)}${helpBtn(helpId)}</div><div class="v">${fmt(s.v)}</div>${dlt ? `<div class="fz-d">${dlt}</div>` : ""}</div>`;
  }).join("");
  // ---- step-change cards: rate / prior / people lost are computed from the data;
  //      the badge and the explanation come only from the AI analysis (DATA.ai.funnel_read). ----
  const fr = (DATA.ai && DATA.ai.funnel_read && typeof DATA.ai.funnel_read === "object") ? DATA.ai.funnel_read : null;
  const frSteps = fr && fr.steps && typeof fr.steps === "object" ? fr.steps : {};
  const rate = (a, b) => (b ? a / b : null);
  const pc = r => r === null ? "–" : pctTxt(r * 100, 100);
  const content = typeof isContentSite === "function" && isContentSite();
  const RATE_NAME = {
    clicks: t("funnelsRateCtr"),
    sessions: t("funnelsRateLanding"),
    outcomes: shop ? t("funnelsRateConvPurchases") : (content ? t("funnelsRateConvGoals") : t("funnelsRateConvLeads")),
  };
  const ST = {good: ["p-good", t("funnelsStatusGood")], watch: ["p-warn", t("funnelsStatusWatch")], fix: ["p-crit", t("funnelsStatusFix")], early: ["p-neutral", t("funnelsStatusEarly")]};
  let anyAi = false;
  const cards = steps.map((s, i) => {
    if (i === 0) return `<div class="fz-card fz-card--legend"><span><i class="fz-sw fz-sw--kept"></i>${esc(t("funnelsLegendKept"))}</span><span><i class="fz-sw fz-sw--lost"></i>${esc(t("funnelsLegendLost"))}</span></div>`;
    const p = steps[i - 1];
    const r = rate(s.v, p.v), pr = (s.pv !== null && p.pv) ? rate(s.pv, p.pv) : null;
    const lost = Math.max(0, p.v - s.v);
    const lostTxt = !lost ? "" : s.key === "clicks" ? t("funnelsLostCtr", {n: fmt(lost)})
      : s.key === "sessions" ? t("funnelsLostLanding", {n: fmt(lost)})
      : s.key === "outcomes" ? (shop ? t("funnelsLostConvPurchases", {n: fmt(lost)}) : (content ? t("funnelsLostConvGoals", {n: fmt(lost)}) : t("funnelsLostConvLeads", {n: fmt(lost)})))
      : "";
    const ai = frSteps[s.key] && typeof frSteps[s.key] === "object" ? frSteps[s.key] : null;
    const badge = ai && ST[ai.status] ? ST[ai.status] : null;
    if (ai && (badge || ai.note)) anyAi = true;
    const was = pr !== null ? `<span class="fz-was">${esc(t("funnelsWasPrior", {pct: pc(pr)}))}</span>` : "";
    return `<div class="fz-card${badge ? " fz-card--" + esc(ai.status) : ""}">
      <div class="fz-card-h"><span class="fz-card-name">${esc(RATE_NAME[s.key] || labels[s.key] || s.key)}</span>${badge ? `<span class="pill ${badge[0]}">${esc(badge[1])}</span>` : ""}</div>
      <div class="fz-card-v"><b>${pc(r)}</b>${was}</div>
      ${lostTxt ? `<div class="fz-card-lost">${esc(lostTxt)}</div>` : ""}
      ${ai && ai.note ? `<p class="fz-card-a">${esc(ai.note)}</p>` : ""}</div>`;
  }).join("");
  const aiSummary = fr && fr.summary ? `<div class="tabnote fz-ai"><span class="tn-l">${t("labelAi")}</span><p>${esc(fr.summary)}</p></div>` : "";
  const hasAi = anyAi || !!(fr && fr.summary);
  const noOut = opts.noOutcomesNote || (shop ? t("funnelNoPurchasesSite") : tk("funnelNoContactsSite"));
  const notes = [];
  if (broken) notes.push(t("funnelsScaleBreak", {x: fmt(Math.round(first / Math.max(1, steps[1].v)))}));
  if (f.note === "no_outcomes") notes.push(noOut);
  if (!hasAi) notes.push(t("funnelsAiPending"));
  return `<div class="panel fz"><div class="panel-h"><h3>${esc(opts.title || t("funnelSiteTitle"))}</h3>${sourceBadge("both")}</div>
    ${aiSummary}
    <div class="fz-scroll"><div class="fz-inner" style="--fz-n:${n}">
      <div class="fz-heads">${heads}</div>
      <div class="fz-plot"><svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" aria-hidden="true">${g}</svg>${lab.join("")}</div>
      <div class="fz-cards">${cards}</div>
    </div></div>
    ${notes.map(x => `<p class="note">${esc(x)}</p>`).join("")}</div>`;
}

/** Pathways (Sankey): entry pages → up to 3 next steps, modelled from GA4 page-to-page transitions. */
function pathwaysHTML(pg){
  pg = pg || {};
  const entries = (pg.entries || []).filter(e => e && e.page && (e.sessions || 0) > 0);
  if (!entries.length) return "";
  const hops = (pg.hops || []).filter(h => h && h.from && h.to && h.from !== h.to && (h.sessions || 0) > 0);
  const outOf = {}, inOf = {};
  hops.forEach(h => { (outOf[h.from] = outOf[h.from] || []).push(h); inOf[h.to] = (inOf[h.to] || 0) + h.sessions; });
  entries.forEach(e => { inOf[e.page] = (inOf[e.page] || 0) + e.sessions; });
  const K = 5, MAXCOL = 4, cols = [];
  let cur = {};
  entries.forEach(e => { cur[e.page] = (cur[e.page] || 0) + e.sessions; });
  for (let c = 0; c < MAXCOL; c++) {
    // Drop flows under half a session: they would label as "≈ 0".
    const arr = Object.entries(cur).filter(a => a[1] >= 0.5).sort((a, b) => b[1] - a[1]);
    const nodes = arr.slice(0, K).map(([p, v]) => ({id: c + ":" + p, page: p, vol: v, members: [[p, v]]}));
    const rest = arr.slice(K);
    if (rest.length) nodes.push({id: c + ":__other", other: true, count: rest.length, vol: rest.reduce((a, b) => a + b[1], 0), members: rest});
    const total = nodes.reduce((a, b) => a + b.vol, 0);
    if (total < 0.5) break;
    const col = {nodes, total, pend: []};
    cols.push(col);
    if (c === MAXCOL - 1) break;
    const next = {};
    nodes.forEach(nd => nd.members.forEach(([p, v]) => {
      const outs = outOf[p] || [];
      const ot = outs.reduce((a, b) => a + b.sessions, 0);
      if (!ot) return;
      const moving = v * Math.min(1, ot / Math.max(ot, inOf[p] || 0));
      outs.forEach(h => { const fv = moving * h.sessions / ot; next[h.to] = (next[h.to] || 0) + fv; col.pend.push({src: nd.id, to: h.to, v: fv}); });
    }));
    cur = next;
  }
  if (cols.length < 2) return "";
  // Node colours: money hubs keep their hub colour, contact pages green, the rest blue.
  const hubOf = {};
  (DATA.hubs || []).forEach(hb => { if (hb.key === "home") return; (hb.urls || []).forEach(u => { if (u && u.page) hubOf[pathKey(u.page)] = hb.key; }); });
  const colorOf = nd => {
    if (nd.other) return "var(--ink-3)";
    const pk = pathKey(nd.page);
    if (hubOf[pk] && HUBC[hubOf[pk]]) return `var(${HUBC[hubOf[pk]]})`;
    if (/contact|contatt|kontakt|preventivo|quote/i.test(pk)) return "var(--good)";
    return "var(--s1)";
  };
  const W = 1000, NW = 9, GAP = 12, colW = W / cols.length;
  const SLOT = 34;
  const scale = 240 / Math.max(...cols.map(c => c.total));
  let H = 0;
  const byId = {};
  cols.forEach((col, c) => {
    let y = 0;
    col.nodes.forEach(nd => { nd.x = c * colW; nd.y = y; nd.h = Math.max(3, nd.vol * scale); nd.outY = y; nd.inY = y; nd.color = colorOf(nd); y += Math.max(nd.h, SLOT) + GAP; byId[nd.id] = nd; });
    H = Math.max(H, y - GAP);
  });
  let links = "";
  cols.forEach((col, c) => {
    if (!col.pend.length || !cols[c + 1]) return;
    const agg = {};
    col.pend.forEach(l => {
      const tgt = byId[(c + 1) + ":" + l.to] || byId[(c + 1) + ":__other"];
      if (!tgt) return;
      const k = l.src + "\u0000" + tgt.id;
      agg[k] = agg[k] || {src: byId[l.src], tgt, v: 0};
      agg[k].v += l.v;
    });
    Object.values(agg).sort((a, b) => (a.src.y - b.src.y) || (a.tgt.y - b.tgt.y)).forEach(l => {
      const w = l.v * scale;
      if (w < 0.3) return;
      const x0 = l.src.x + NW, x1 = l.tgt.x, mx = (x0 + x1) / 2;
      const y0 = l.src.outY, y1 = l.tgt.inY;
      l.src.outY += w; l.tgt.inY += w;
      const tip = `${l.src.other ? t("funnelsOtherPages", {n: l.src.count}) : l.src.page} → ${l.tgt.other ? t("funnelsOtherPages", {n: l.tgt.count}) : l.tgt.page}: ≈ ${fmt(Math.round(l.v))}`;
      links += `<path class="pw-link" style="fill:${l.src.color}" d="M${x0},${y0} C${mx},${y0} ${mx},${y1} ${x1},${y1} L${x1},${y1 + w} C${mx},${y1 + w} ${mx},${y0 + w} ${x0},${y0 + w} Z"><title>${esc(tip)}</title></path>`;
    });
  });
  let nodes = "", labels = "";
  cols.forEach((col, c) => col.nodes.forEach(nd => {
    nodes += `<rect class="pw-node" style="fill:${nd.color}" x="${nd.x}" y="${nd.y}" width="${NW}" height="${nd.h}" rx="2"/>`;
    const name = nd.other ? t("funnelsOtherPages", {n: nd.count}) : nd.page;
    const num = (c === 0 ? "" : "≈ ") + fmt(Math.round(nd.vol));
    labels += `<div class="pw-label${nd.other ? " pw-label--other" : ""}" style="left:calc(${(nd.x + NW) / W * 100}% + 6px);top:${nd.y / H * 100}%;width:calc(${100 / cols.length}% - 18px)" title="${esc(name)}"><code>${esc(name)}</code><span>${num}</span></div>`;
  }));
  const heads = cols.map((col, c) => `<div class="pw-head"><div class="l">${esc(c === 0 ? t("funnelsEntriesTitle") : c === 1 ? t("funnelsStepAfter") : t("funnelsStepsAfter", {n: c}))}</div><div class="s">${esc((c === 0 ? "" : "≈ ") + t("funnelsSessionsN", {n: fmt(Math.round(col.total))}))}</div></div>`).join("");
  return `<div class="panel pw"><div class="panel-h"><h3>${t("funnelsPathFlowTitle")}</h3>${sourceBadge("ga")}</div>
    <p class="note">${esc(t("funnelsPathwaysLede"))}</p>
    <div class="pw-scroll"><div class="pw-inner" style="--pw-n:${cols.length}">
      <div class="pw-heads">${heads}</div>
      <div class="pw-plot" style="height:${H}px"><svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none" aria-hidden="true">${links}${nodes}</svg>${labels}</div>
    </div></div></div>`;
}

/** Owner-confirmed peer hosts (Overview). Hidden when empty. */
function peersHTML(peers){
  const list = Array.isArray(peers) ? peers.filter(p => p && p.host) : [];
  if (!list.length) return "";
  const rows = list.map(p => {
    const why = p.why || p.label || "";
    return `<li><span class="chip">${esc(p.host)}</span>${why ? ` <span class="note">${esc(why)}</span>` : ""}</li>`;
  }).join("");
  return `<div class="panel peers"><div class="panel-h"><h3>${t("peersTitle")} ${helpBtn("peers")}</h3></div><p class="note">${t("peersLede")}</p><ul class="peer-list">${rows}</ul></div>`;
}

/** SERP snapshot under striking distance. Hidden when empty / no DFS data. */
function serpHTML(serp){
  const rows = Array.isArray(serp) ? serp.filter(r => r && r.query) : [];
  if (!rows.length) return "";
  const body = rows.map(r => {
    const doms = (r.domains || []).map(d => esc(d.domain || d)).filter(Boolean).join(", ");
    const pos = (r.own_rank !== null && r.own_rank !== undefined) ? esc(String(r.own_rank)) : "–";
    return `<tr><td class="q">${esc(r.query)}</td><td>${pos}</td><td>${doms || '<span class="note">–</span>'}</td></tr>`;
  }).join("");
  return `<div class="panel serp"><div class="panel-h"><h3>${t("serpTitle")} ${helpBtn("serp")}</h3></div><p class="note">${t("serpLede")}</p><table class="tbl"><thead><tr><th>${t("colQuery")}</th><th>${t("serpYourPos")}</th><th>${t("serpOtherDomains")}</th></tr></thead><tbody>${body}</tbody></table></div>`;
}

/** Hub money-page target: prefer page_{lang}, then any page_* (SCHEMA 3 real language keys). */
function hubTargetPage(hubMeta, lang){
  const m = hubMeta || {};
  const l = String(lang || "").toLowerCase().replace(/[^a-z]/g, "").slice(0, 2);
  if (l && m["page_" + l]) return m["page_" + l];
  const keys = Object.keys(m).filter(k => /^page_[a-z]{2}$/.test(k) && m[k]);
  return keys.length ? m[keys[0]] : "";
}
/** Money-page class for filters/labels: builder `service`/`home`, or shop URL heuristic. */
function isMoneyCls(x){
  const cls = x && (x.pcls || x.cls);
  if (cls === "service" || cls === "home") return true;
  return isProductSite() && x && x.page && isShopMoneyPath(x.page);
}
/** Empty-hub / type cell: never call unmapped product cats "blog" on shop/catalog profiles. */
function hubFallbackLabel(x){
  const shop = isProductSite();
  if (isMoneyCls(x)) return shop ? t("typeProduct") : tk("typeService");
  const cls = x && (x.pcls || x.cls);
  if (cls === "archive") return t("noteArchive");
  return t("noteBlog");
}
/** True when the plan path is on this site (site-relative or matching host). */
function isInternalPlanPath(page){
  const raw = String(page == null ? "" : page).trim();
  if (!raw) return false;
  if (raw.charAt(0) === "/") return true;
  try {
    const u = new URL(raw, (SGC && SGC.siteBase) ? String(SGC.siteBase) : undefined);
    const host = (SGC && SGC.host) ? String(SGC.host).toLowerCase() : "";
    const baseHost = (SGC && SGC.siteBase) ? (new URL(String(SGC.siteBase)).host || "").toLowerCase() : "";
    const h = (u.host || "").toLowerCase();
    return !!(h && (h === host || h === baseHost));
  } catch (e) {
    return false;
  }
}
/** Front-end URL for a plan page path (opens in a new tab). Internal site paths only. */
function pageViewUrl(page){
  if (!isInternalPlanPath(page)) return "";
  const pk = pathKey(page);
  const base = (SGC && SGC.siteBase) ? String(SGC.siteBase).replace(/\/$/, "") : ((SGC && SGC.host) ? ("https://" + SGC.host) : "");
  if (!base) return "";
  return pk === "/" ? base + "/" : base + pk;
}
/** WP admin edit URL when the path resolves to an editable post or term (from SGC.pathEdit). */
function pageEditUrl(page){
  if (!(SGC && SGC.pathEdit)) return "";
  const u = SGC.pathEdit[pathKey(page)];
  return u ? String(u) : "";
}
const SEO_CHIP_KINDS = {title: 1, meta: 1, copy: 1, heading: 1, faq: 1};
const ICO_VIEW = '<svg viewBox="0 0 16 16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" d="M6.2 9.8a2.6 2.6 0 0 1 0-3.7l1.5-1.5a2.6 2.6 0 1 1 3.7 3.7L10.5 9"/><path fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" d="M9.8 6.2a2.6 2.6 0 0 1 0 3.7L8.3 11.4a2.6 2.6 0 1 1-3.7-3.7L5.5 7"/></svg>';
const ICO_EDIT = '<svg viewBox="0 0 16 16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" d="M11.2 2.3a1.6 1.6 0 0 1 2.3 2.3L5.9 12.2 2.8 13l.8-3.1 7.6-7.6z"/></svg>';
const ICO_SEO = '<svg viewBox="0 0 16 16" aria-hidden="true"><circle cx="7" cy="7" r="4.2" fill="none" stroke="currentColor" stroke-width="1.5"/><path fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" d="M10.2 10.2L13.5 13.5"/></svg>';
/** Kind + page chips; page chip gets View / Edit icons (new tabs), not in the Done/Ignore column. */
function planMetaHTML(task){
  let h = "";
  if (task.kind && KINDL[task.kind]) h += `<span class="chip kind">${esc(KINDL[task.kind])}</span>`;
  if (task.page) {
    const view = pageViewUrl(task.page);
    const edit = pageEditUrl(task.page);
    let icos = "";
    if (view) icos += `<a class="chip-ico" href="${esc(view)}" target="_blank" rel="noopener noreferrer" title="${t("ariaViewPage")}" aria-label="${t("ariaViewPage")}">${ICO_VIEW}</a>`;
    if (edit) icos += `<a class="chip-ico" href="${esc(edit)}" target="_blank" rel="noopener noreferrer" title="${t("ariaEditInWordpress")}" aria-label="${t("ariaEditInWordpress")}">${ICO_EDIT}</a>`;
    const seo = SGC && SGC.seoPlugin && SGC.seoPlugin.label && task.kind && SEO_CHIP_KINDS[task.kind];
    if (seo) {
      const tip = t("planSeoReminder", {plugin: String(SGC.seoPlugin.label)});
      icos += `<span class="chip-ico is-note" title="${esc(tip)}" aria-label="${esc(tip)}">${ICO_SEO}</span>`;
    }
    h += `<span class="chip chip-page"><span class="chip-path">${esc(task.page)}</span>${icos ? `<span class="chip-icos">${icos}</span>` : ""}</span>`;
  }
  return h;
}
/** Up to 6 open by impact + sticky Done in top-6; ignored hidden. */
/** Open tasks only, best first. Done items live in the Action plan tab and Overview → Shipped, not in every panel. */
function selectNextTasks(list, limit){
  const byRank = (list || []).filter(t => taskState(t) !== "ignored").slice().sort((x, y) => taskRank(x) - taskRank(y));
  const open = byRank.filter(t => taskState(t) !== "done");
  return { tasks: open.slice(0, limit || 3), openCount: open.length, total: byRank.length };
}
const PLAN_TAB_KINDS = {
  queries: ["heading", "faq", "copy", "meta", "title"],
  keywords: ["new-post", "new-landing", "heading", "faq", "copy", "meta", "title"],
  pages: ["internal-link", "conversion"],
};
function planPathSet(tabKey){
  const set = new Set();
  if (tabKey === "queries") {
    (DATA.striking || []).forEach(x => { if (x.page) set.add(pathKey(x.page)); });
  } else if (tabKey === "keywords") {
    const hubs = (DATA.kw_meta && DATA.kw_meta.hubs) || {};
    Object.values(hubs).forEach(m => {
      if (!m || typeof m !== "object") return;
      Object.keys(m).forEach(k => {
        if (/^page_[a-z]{2}$/.test(k) && m[k]) set.add(pathKey(m[k]));
      });
    });
    (DATA.kw || []).forEach(x => {
      const tp = hubTargetPage(hubs[x.hub], x.lang);
      if (tp) set.add(pathKey(tp));
    });
  } else if (tabKey === "pages") {
    (DATA.pages || []).filter(p => !isMoneyCls(p) && p.cls === "blog" && !p.hobby && p.i > 0)
      .slice().sort((a, b) => b.i - a.i).slice(0, 20)
      .forEach(p => { if (p.page) set.add(pathKey(p.page)); });
  }
  return set;
}
function filterPlanForTab(tabKey){
  if (tabKey === "overview") return DATA.plan || [];
  const paths = planPathSet(tabKey);
  const kinds = PLAN_TAB_KINDS[tabKey] || [];
  return (DATA.plan || []).filter(t => {
    const pk = t.page ? pathKey(t.page) : "";
    if (pk && paths.has(pk)) return true;
    return !!(t.kind && kinds.includes(t.kind));
  });
}
function recommendedPlanHTML(tabKey, helpId){
  const isOverview = tabKey === "overview";
  const { tasks, openCount, total } = selectNextTasks(filterPlanForTab(tabKey), 3);
  // Topic tabs only show the panel when there is open work for that topic.
  if (!isOverview && !tasks.length) return "";
  const help = helpId ? " " + helpBtn(helpId) : "";
  const title = isOverview ? t("planRecommendedTitle") : t("planForThisTabTitle");
  let body;
  if (!(DATA.plan && DATA.plan.length)) {
    body = `<li class="note" style="padding:12px">${t("emptyNoActionPlan")}</li>`;
  } else if (!tasks.length) {
    body = `<li class="note" style="padding:12px">${total ? t("planAllDoneFooter") : t("emptyNoTasksTheme")}</li>`;
  } else {
    body = tasks.map(task => {
      const done = taskState(task) === "done";
      const doneTick = PLAN_STATE.done && PLAN_STATE.done[task.id];
      const doneNote = done && doneTick && typeof doneTick === "object" && doneTick.note ? doneTick.note : "";
      const actions = done
        ? `<div class="dn-actions"><button type="button" class="btn-quiet" data-undo-done="${task.id}">${t("btnUndo")}</button><button type="button" class="btn-quiet" data-goto="plan">${t("btnViewArrow")}</button></div>`
        : `<div class="dn-actions"><button type="button" class="btn-quiet" data-done="${task.id}">${t("btnDone")}</button><button type="button" class="btn-quiet" data-ignore="${task.id}">${t("btnIgnore")}</button></div>`;
      const extra = doneNote
        ? `<div class="note">${t("planDoneNote")}: ${esc(doneNote)}</div>`
        : (!done && task.evidence ? `<div class="note">${esc(task.evidence)}</div>` : "");
      return `<li class="${done ? "is-done" : ""}"><span class="pill ${done ? "p-good" : (SEV[task.impact] || "p-neutral")}">${done ? t("btnDone") : esc(task.impact || "")}</span><div class="dn-body"><div class="dn-task">${esc(task.task)}</div><div class="dn-meta">${planMetaHTML(task)}</div>${extra}</div>${actions}</li>`;
    }).join("");
  }
  const more = openCount - tasks.length;
  const footer = more > 0
    ? `<p class="note donext-more"><a href="#plan" data-goto="plan">${esc(t("planMoreOpen", {n: more}))}</a></p>`
    : "";
  return `<div class="panel donext-panel${isOverview ? "" : " donext-panel--tab"}"><div class="panel-h"><div><h3>${title}${help}</h3></div><button type="button" class="btn" data-goto="plan">${t("btnOpenActionPlan")}</button></div><ol class="donext">${body}</ol>${footer}</div>`;
}
/** Fresh, plain-language Claude summary shown at the top of a tab (per-tab findings). */
function tabNoteHTML(key){
  const n = DATA.ai && DATA.ai.tab_notes && DATA.ai.tab_notes[key];
  return n ? `<div class="tabnote"><span class="tn-l">${t("labelAi")}</span><p>${esc(n)}</p></div>` : "";
}
/** Copy-ready before→after / draft block for a task, inside a collapsible t("planWhatToDoSummary") (used on the Action plan). */
function detailHTML(task){
  let h = "";
  const isNew = task.kind === "new-post" || task.kind === "new-landing";
  if (task.suggested){
    if (task.current && !isNew){
      h += `<div class="ba"><div class="ba-row"><span class="ba-l">${t("planLabelNow")}</span><code>${esc(task.current)}</code></div><div class="ba-row"><span class="ba-l ok">${t("planLabelChangeTo")}</span><code class="sug">${esc(task.suggested)}</code><button type="button" class="copybtn" data-copy="${esc(task.suggested)}">${t("btnCopy")}</button></div></div>`;
    } else {
      h += `<div class="ba"><div class="ba-row"><span class="ba-l ok">${isNew ? t("planLabelDraft") : t("planLabelSuggested")}</span><code class="sug">${esc(task.suggested)}</code><button type="button" class="copybtn" data-copy="${esc(task.suggested)}">${t("btnCopy")}</button></div></div>`;
    }
  } else if (task.current){
    h += `<div class="ba"><div class="ba-row"><span class="ba-l">${t("planLabelNow")}</span><code>${esc(task.current)}</code></div></div>`;
  }
  if (task.evidence) h += `<div class="note ev">${t("planWhyPrefix", {evidence: esc(task.evidence)})}</div>`;
  return h ? `<details class="task-more"><summary>${t("planWhatToDoSummary")}</summary>${h}</details>` : "";
}
function wireCopy(el){ el.querySelectorAll("[data-copy]").forEach(b => b.onclick = async () => { try { await navigator.clipboard.writeText(b.getAttribute("data-copy")); const o = b.textContent; b.textContent = t("btnCopied"); setTimeout(() => b.textContent = o, 1500); } catch (e) { b.textContent = t("btnCopyBlocked"); } }); }

/* ---------- sortable, filterable table helper ---------- */
function table(el, cols, rows, opt = {}){
  let sortKey = opt.sort || null, dir = opt.dir != null ? opt.dir : -1;
  const draw = () => {
    let r = rows.slice(); if (sortKey){ const c = cols.find(c => c.k === sortKey); r.sort((a, b) => { const x = c.v ? c.v(a) : a[sortKey], y = c.v ? c.v(b) : b[sortKey];
      if (x == null) return 1; if (y == null) return -1; return (typeof x === "string" ? x.localeCompare(y) : x - y) * dir; }); }
    const lim = opt.limit || 400;
    const foot = opt.nofooter ? "" : `<p class="note" style="margin:6px 0 0">${r.length > lim ? t("tableShowingOf", {lim, n: fmt(r.length)}) : t("tableRowsCount", {n: fmt(r.length)})} ${t("tableClickToSort")}</p>`;
    el.innerHTML = `<div class="tablewrap${opt.tall ? " tall" : ""}"><table><thead><tr>${cols.map(c => `<th class="${c.n ? "n " : ""}${c.nosort ? "" : "sort"}" data-k="${c.k}" ${sortKey === c.k ? `aria-sort="${dir < 0 ? "descending" : "ascending"}"` : ""} scope="col">${c.h}</th>`).join("")}</tr></thead>
      <tbody>${r.slice(0, lim).map(x => `<tr>${cols.map(c => `<td class="${c.n ? "n" : ""}${c.cls ? " " + c.cls : ""}">${c.f ? c.f(x) : (c.n ? fmt(x[c.k]) : esc(x[c.k]))}</td>`).join("")}</tr>`).join("") || `<tr><td colspan="${cols.length}" class="empty">${t("emptyNothingMatches")}</td></tr>`}</tbody></table></div>${foot}`;
    el.querySelectorAll("th.sort").forEach(th => th.onclick = () => {
      const k = th.dataset.k;
      const col = cols.find(c => c.k === k);
      dir = sortKey === k ? -dir : (col && col.dir != null ? col.dir : -1);
      sortKey = k;
      draw();
    });
  };
  draw(); return {set(r){rows = r; draw();}};
}

/* ---------- charts ---------- */
const charts = [];
/** ISO week key "YYYY-Www" → Monday date (UTC YYYY-MM-DD), or null. */
function isoWeekMonday(iso){
  const m = String(iso || "").match(/^(\d{4})-W(\d{1,2})$/i);
  if (!m) return null;
  const y = +m[1], w = +m[2];
  const jan4 = new Date(Date.UTC(y, 0, 4));
  const dow = jan4.getUTCDay() || 7;
  const mon = new Date(jan4);
  mon.setUTCDate(jan4.getUTCDate() - (dow - 1) + (w - 1) * 7);
  return mon.toISOString().slice(0, 10);
}
function addDaysISO(iso, n){
  const d = new Date(String(iso).slice(0, 10) + "T12:00:00Z");
  if (Number.isNaN(d.getTime())) return "";
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
}
/** Resolve week-start dates for weeks_axis (ISO Monday from week key; fall back to stored start). */
function weekStartsForAxis(axis){
  const byW = Object.create(null);
  (DATA.weekly || []).forEach(row => { if (row && row.w && row.start) byW[row.w] = String(row.start).slice(0, 10); });
  return (axis || []).map(w => isoWeekMonday(w) || byW[w] || "");
}
function weekRangeLabel(start){
  if (!start) return "";
  const end = addDaysISO(start, 6);
  return end ? t("weekDateRange", {start, end}) : start;
}
/** Mon–Sun tip for a weekly row (prefer ISO week key over first-day-with-data). */
function weekTipForRow(row){
  const start = isoWeekMonday(row && row.w) || String((row && row.start) || "").slice(0, 10);
  return weekRangeLabel(start);
}
/** Hover tip when the pointer is over an x-axis week tick (W38 → date range). */
function weekTickHoverPlugin(weekTips){
  return {
    id: "weekTickHover",
    afterEvent(chart, args){
      const tip = chart.canvas.parentElement && chart.canvas.parentElement.querySelector(".chart-axis-tip");
      if (!tip) return;
      const e = args.event;
      const hide = () => { tip.hidden = true; };
      if (!e || e.type === "mouseout") { hide(); return; }
      if (e.type !== "mousemove") return;
      const xScale = chart.scales.x;
      if (!xScale || e.y < xScale.top - 4 || e.y > xScale.bottom + 4) { hide(); return; }
      let best = -1, bestD = 16;
      const n = xScale.ticks.length;
      for (let i = 0; i < n; i++) {
        const d = Math.abs(e.x - xScale.getPixelForTick(i));
        if (d < bestD) { bestD = d; best = i; }
      }
      const text = best >= 0 ? weekTips[best] : "";
      if (!text) { hide(); return; }
      tip.textContent = text;
      tip.hidden = false;
      tip.style.left = Math.round(xScale.getPixelForTick(best)) + "px";
      tip.style.top = Math.round(xScale.top) + "px";
    },
  };
}
function baseOpts(extra = {}){
  const ink2 = cssv("--ink-2"), line = cssv("--line");
  return Object.assign({responsive: true, maintainAspectRatio: false, animation: false, interaction: {mode: "index", intersect: false},
    plugins: {legend: {display: false}, tooltip: {backgroundColor: cssv("--surface"), titleColor: cssv("--ink"), bodyColor: cssv("--ink-2"), borderColor: cssv("--line-2"), borderWidth: 1, padding: 10, titleFont: {family: 'ui-monospace, Menlo, Consolas, monospace'}, callbacks: {label(ctx){ const v = ctx.parsed && ctx.parsed.y != null ? ctx.parsed.y : ctx.parsed; return (ctx.dataset.label ? ctx.dataset.label + ": " : "") + fmt(v); }}}},
    scales: {x: {grid: {display: false}, ticks: {color: ink2, maxRotation: 0, autoSkipPadding: 14, font: {family: 'ui-monospace, Menlo, Consolas, monospace', size: 10.5}}, border: {color: line}},
             y: {beginAtZero: true, grid: {color: line}, border: {display: false}, ticks: {color: ink2, font: {family: 'ui-monospace, Menlo, Consolas, monospace', size: 10.5}, maxTicksLimit: 5, callback: v => fmt(v)}}}}, extra);
}
const MS_COLORS = ["#e11d48","#2563eb","#059669","#d97706","#7c3aed","#db2777","#0891b2","#65a30d","#ea580c","#4f46e5"];
const msColor = n => MS_COLORS[(n - 1) % MS_COLORS.length];
/** Site-change markers: one dashed line per week + small numbered badges (stacked when several share a week).
 *  The text lives in the legend under the charts, so labels never pile up on the plot. */
const milestonePlugin = {id: "milestones", afterDatasetsDraw(ch, args, o){
  if (!o || !o.items || !o.items.length) return;
  const {ctx, chartArea: a, scales: {x}} = ch;
  const byPx = new Map();
  o.items.forEach(m => {
    const i = ch.data.labels.indexOf(m.at);
    if (i < 0) return;
    const px = Math.round(x.getPixelForValue(i));
    if (!byPx.has(px)) byPx.set(px, []);
    byPx.get(px).push(m);
  });
  const R = 7, STEP = 2 * R + 2, maxStack = Math.max(1, Math.floor((a.bottom - a.top - 4) / STEP));
  byPx.forEach((list, px) => {
    ctx.save();
    ctx.strokeStyle = cssv("--ink-3"); ctx.globalAlpha = .55; ctx.setLineDash([3, 3]); ctx.lineWidth = 1;
    ctx.beginPath(); ctx.moveTo(px, a.top); ctx.lineTo(px, a.bottom); ctx.stroke();
    ctx.restore();
    list.slice(0, maxStack).forEach((m, k) => {
      const cy = a.top + R + 1 + k * STEP;
      const last = k === maxStack - 1 && list.length > maxStack;
      ctx.save();
      ctx.fillStyle = last ? cssv("--ink-3") : msColor(m.n);
      ctx.beginPath(); ctx.arc(px, cy, R, 0, Math.PI * 2); ctx.fill();
      ctx.fillStyle = "#fff"; ctx.textAlign = "center"; ctx.textBaseline = "middle";
      ctx.font = '700 9px system-ui, -apple-system, "Segoe UI", sans-serif';
      ctx.fillText(last ? "+" + (list.length - k) : String(m.n), px, cy + .5);
      ctx.restore();
    });
  });
}};
function milestoneLegendHTML(ms){
  if (!ms || !ms.length) return "";
  return `<ol class="ms-legend">${ms.map(m => `<li><span class="ms-dot" style="background:${msColor(m.n)}">${m.n}</span><span class="ms-d">${esc(m.d || "")}</span><span class="ms-l">${esc(m.label)}</span></li>`).join("")}</ol>`;
}
function lineChart(canvas, labels, data, color, opts = {}){
  const weekTips = Array.isArray(opts.weekTips) ? opts.weekTips : null;
  const plugins = [milestonePlugin];
  if (weekTips) plugins.push(weekTickHoverPlugin(weekTips));
  const base = baseOpts();
  const tooltip = weekTips
    ? Object.assign({}, base.plugins.tooltip, {
        callbacks: Object.assign({}, base.plugins.tooltip.callbacks, {
          title(items){
            const i = items && items[0] ? items[0].dataIndex : -1;
            const lab = i >= 0 ? labels[i] : "";
            const range = i >= 0 ? weekTips[i] : "";
            return range ? (lab ? lab + " · " + range : range) : lab;
          },
        }),
      })
    : base.plugins.tooltip;
  const c = new Chart(canvas, {
    type: "line",
    plugins,
    data: {labels, datasets: [{data, borderColor: cssv(color), backgroundColor: cssv(color) + "22", fill: true, borderWidth: 2, pointRadius: 0, pointHoverRadius: 4, tension: .25, spanGaps: true}]},
    options: baseOpts({
      plugins: Object.assign({}, base.plugins, {
        tooltip,
        milestones: {items: opts.milestones || []},
      }),
    }),
  });
  charts.push(c);
  return c;
}
function spark(canvas, data, color){
  const c = new Chart(canvas, {type: "line", data: {labels: data.map((_, i) => i), datasets: [{data, borderColor: cssv(color), borderWidth: 1.5, pointRadius: d => d.dataIndex === data.length - 1 ? 2.5 : 0, pointBackgroundColor: cssv(color), fill: false, tension: .3}]},
    options: {responsive: true, maintainAspectRatio: false, animation: false, plugins: {legend: {display: false}, tooltip: {enabled: false}}, scales: {x: {display: false}, y: {display: false}}}}); charts.push(c); }

/* ---------- tabs ---------- */
const TABS = [
  {id: "overview", label: t("tabOverview")},
  {id: "funnels", label: t("tabFunnels")},
  {id: "queries", label: t("tabSearchQueries"), cnt: DATA.striking.length},
  {id: "hubs", label: isContentSite() ? t("tabTopics") : (isProductSite() ? t("tabProductPages") : t("tabServicePages")), cnt: DATA.hubs.length - 1},
  {id: "keywords", label: t("tabKeywordOpportunities"), cnt: DATA.kw.length},
  {id: "pages", label: t("tabContent"), cnt: DATA.pages.length},
  {id: "geo", label: t("tabAudience")},
  {id: "tracking", label: t("tabTrackingHealth")},
  ...(isPurchaseSite() ? [{id: "sales", label: t("tabSales")}] : []),
  {id: "plan", label: t("tabActionPlan"), cnt: DATA.plan.length},
];
/** Friendly hashes → canonical tab ids (admin.php?page=shamgrco#action_plan). */
const TAB_ALIASES = {
  action_plan: "plan", "action-plan": "plan",
  search_queries: "queries", "search-queries": "queries",
  service_pages: "hubs", "service-pages": "hubs",
  product_pages: "hubs", "product-pages": "hubs",
  keyword_opportunities: "keywords", "keyword-opportunities": "keywords",
  content: "pages",
  tracking_health: "tracking", "tracking-health": "tracking",
  funnel: "funnels",
  ai: "geo", "ai-traffic": "geo", ai_traffic: "geo",
  audience: "geo", sources: "geo",
  sales: "sales", woo: "sales", woo_sales: "sales", "woo-sales": "sales",
};
const resolveTab = id => {
  const key = String(id || "").trim().toLowerCase().replace(/\s+/g, "_");
  return TAB_ALIASES[key] || key;
};
const validTab = id => {
  id = resolveTab(id);
  return !!id && (id in R) && TABS.some(t => t.id === id);
};
const rendered = {};
function show(id){
  id = resolveTab(id);
  if (!validTab(id)) return;
  const cur = document.querySelector("nav.tabs button[aria-selected='true']");
  const same = cur && cur.dataset.id === id;
  if (!same) {
    document.querySelectorAll("nav.tabs button").forEach(b => b.setAttribute("aria-selected", b.dataset.id === id));
    document.querySelectorAll("section.tab").forEach(s => s.hidden = s.id !== "t-" + id);
  }
  if (!rendered[id]){ rendered[id] = true; R[id]($("#t-" + id)); }
  store.set("tab", id);
  if ((location.hash || "").slice(1) !== id) history.replaceState(null, "", "#" + id);
  try {
    if (window.parent && window.parent !== window) {
      window.parent.postMessage({ type: "sgc-tab", id }, window.location.origin);
    }
  } catch (e) {}
}

/* ---------- plan Done / Ignore mutators (shared by Recommended Action Plan panels + Action plan tab) ---------- */
const hasSgc = typeof SGC !== "undefined" && !!SGC;
let planRedraw = null;
const persistDone = () => { if (hasSgc) return; store.set("plan", PLAN_STATE.done); };
const persistIgnored = () => { if (hasSgc) return; store.set("plan_ignored", PLAN_STATE.ignored); };
const askIgnore = (taskText) => new Promise(resolve => {
  openModal(
    `<h3>${t("modalIgnoreTitle")}</h3><p>${esc(taskText)}</p><p class="note" style="margin-top:-4px">${t("modalIgnoreBody")}</p><textarea id="sgc-ign-reason" placeholder="${t("modalIgnorePlaceholder")}"></textarea><div class="sgc-modal-actions"><button type="button" data-a="cancel">${t("btnCancel")}</button><button type="button" class="primary" data-a="ok">${t("btnIgnore")}</button></div>`,
    { onClose: (v) => resolve(v === undefined ? null : v) }
  );
});
const askDone = (taskText) => new Promise(resolve => {
  openModal(
    `<h3>${t("modalDoneTitle")}</h3><p>${esc(taskText)}</p><p class="note" style="margin-top:-4px">${t("modalDoneBody")}</p><textarea id="sgc-done-note" placeholder="${t("modalDonePlaceholder")}"></textarea><div class="sgc-modal-actions"><button type="button" data-a="cancel">${t("btnCancel")}</button><button type="button" class="primary" data-a="ok">${t("btnDone")}</button></div>`,
    { onClose: (v) => resolve(v === undefined ? null : v) }
  );
});
/** ISO date helpers for KPI exclusion prefill (UTC calendar day). */
const ymdUTC = (d) => {
  const x = d instanceof Date ? d : new Date(d);
  return x.toISOString().slice(0, 10);
};
const daysAgoUTC = (n) => {
  const d = new Date();
  d.setUTCDate(d.getUTCDate() - n);
  return ymdUTC(d);
};
const kpiPageNorm = (path) => pathKey(path);
const ga4DateToYmd = (raw) => {
  const s = String(raw || "").trim();
  if (/^\d{8}$/.test(s)) return `${s.slice(0, 4)}-${s.slice(4, 6)}-${s.slice(6, 8)}`;
  if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
  return "";
};
/** Parse leads_90 row: legacy [ev, path, count] or [ev, path, date, count]. */
const parseLeadEventRow = (r) => {
  if (!Array.isArray(r)) return null;
  if (r.length >= 4) {
    return { ev: String(r[0] || ""), path: kpiPageNorm(r[1]), date: ga4DateToYmd(r[2]), count: Number(r[3]) || 0 };
  }
  if (r.length >= 3) {
    return { ev: String(r[0] || ""), path: kpiPageNorm(r[1]), date: "", count: Number(r[2]) || 0 };
  }
  return null;
};
const kpiAdjPages = (r) => (Array.isArray(r.pages) ? r.pages : []).map((p) => kpiPageNorm(p)).filter(Boolean);
const kpiAdjEvents = (r) => (Array.isArray(r.events) ? r.events : []).map((ev) => String(ev || "").toLowerCase()).filter(Boolean);
/** Whether an adjustment row matches this lead-event table row (event + page + date range). */
const kpiAdjMatchesLeadRow = (adj, rowParsed, kind) => {
  if (!rowParsed || !adj) return false;
  const ak = adj.kind === "purchases" ? "purchases" : "leads";
  if (ak !== kind) return false;
  const evLow = rowParsed.ev.toLowerCase();
  const events = kpiAdjEvents(adj);
  const pages = kpiAdjPages(adj);
  if (events.length && !events.includes(evLow)) return false;
  if (pages.length && !pages.includes(rowParsed.path)) return false;
  if (rowParsed.date) {
    const from = String(adj.from || "");
    const to = String(adj.to || "");
    if (from && rowParsed.date < from) return false;
    if (to && rowParsed.date > to) return false;
  } else if (pages.length) {
    return false;
  }
  return true;
};
/** Sum of matching exclusion counts capped at the row's raw count. */
const kpiLeadRowExcludedAmount = (rowParsed, kind) => {
  if (!rowParsed) return 0;
  let sum = 0;
  (DATA.kpi_adjustments || []).forEach((adj) => {
    if (!kpiAdjMatchesLeadRow(adj, rowParsed, kind)) return;
    sum += Math.max(0, Number(adj.count) || 0);
  });
  return Math.min(sum, Math.max(0, Number(rowParsed.count) || 0));
};
const leadEventsData = () => DATA.leads_90 || DATA.leads_365 || [];
/** Platform allowlist from Builder DATA (Plan_Util SoT); empty map = treat all as custom. */
const ga4PlatformEventMap = () => {
  const list = DATA && Array.isArray(DATA.ga4_platform_events) ? DATA.ga4_platform_events : [];
  const map = Object.create(null);
  list.forEach((n) => {
    const k = String(n || "").toLowerCase();
    if (k) map[k] = 1;
  });
  return map;
};
const isGa4KnownEvent = (name) => {
  const map = ga4PlatformEventMap();
  if (!Object.keys(map).length) return false;
  return !!map[String(name || "").toLowerCase()];
};
const formatGa4EventChips = (name, exclChip) => {
  const ev = String(name || "");
  const low = ev.toLowerCase();
  let chips = "";
  if (!isGa4KnownEvent(low)) {
    chips += ` <span class="chip brand" title="${esc(t("ga4CustomEventTitle"))}">${esc(t("ga4CustomEvent"))}</span>`;
  }
  if (exclChip) {
    chips += ` <span class="chip hobby" title="${esc(t("kpiExclAnnotatedTitle"))}">${esc(t("kpiExclAnnotated"))}</span>`;
  }
  return esc(ev) + chips;
};
const openKpiExclusionModal = (prefill) => new Promise((resolve) => {
  const p = prefill || {};
  const kind = p.kind || (typeof isPurchaseSite === "function" && isPurchaseSite() ? "purchases" : "leads");
  const from = p.from || daysAgoUTC(90);
  const to = p.to || ymdUTC(new Date());
  const count = p.count != null ? String(p.count) : "1";
  const events = p.events != null ? String(p.events) : "";
  const pages = p.pages != null ? String(p.pages) : "";
  const reason = p.reason != null ? String(p.reason) : "";
  const kindOpts = [
    `<option value="leads"${kind === "leads" ? " selected" : ""}>${esc(t("kpiAdjKindLeads"))}</option>`,
    `<option value="purchases"${kind === "purchases" ? " selected" : ""}>${esc(t("kpiAdjKindPurchases"))}</option>`,
  ].join("");
  openModal(
    `<h3>${esc(t("kpiExclModalTitle"))}</h3>` +
    `<p class="mod-sub">${esc(t("kpiExclModalSub"))}</p>` +
    `<div data-sgc-modal-form class="sgc-modal-form">` +
    `<label>${esc(t("kpiExclLabelKind"))}<select name="kind">${kindOpts}</select></label>` +
    `<div class="sgc-modal-form-row">` +
    `<label>${esc(t("kpiExclLabelFrom"))}<input type="date" name="from" value="${esc(from)}" data-sgc-modal-focus></label>` +
    `<label>${esc(t("kpiExclLabelTo"))}<input type="date" name="to" value="${esc(to)}"></label>` +
    `<label>${esc(t("kpiExclLabelCount"))}<input type="number" name="count" min="1" max="100000" value="${esc(count)}"></label>` +
    `</div>` +
    `<label>${esc(t("kpiExclLabelEvents"))}<input type="text" name="events" value="${esc(events)}" placeholder="${esc(t("kpiExclEventsPlaceholder"))}"></label>` +
    `<label>${esc(t("kpiExclLabelPages"))}<input type="text" name="pages" value="${esc(pages)}" placeholder="${esc(t("kpiExclPagesPlaceholder"))}"></label>` +
    `<label>${esc(t("kpiExclLabelReason"))}<input type="text" name="reason" value="${esc(reason)}" maxlength="200" placeholder="${esc(t("kpiExclReasonPlaceholder"))}"></label>` +
    `</div>` +
    `<div class="sgc-modal-actions"><button type="button" data-a="cancel">${esc(t("btnCancel"))}</button><button type="button" class="primary" data-a="ok">${esc(t("kpiExclSave"))}</button></div>`,
    { onClose: (v) => resolve(v === undefined ? null : v) }
  );
});
const saveKpiExclusionFromModal = async (prefill) => {
  const ans = await openKpiExclusionModal(prefill);
  if (!ans || typeof ans !== "object") return;
  const count = parseInt(ans.count || "0", 10);
  if (!ans.from || !ans.to || !count || count < 1) return;
  const rows = Array.isArray(DATA.kpi_adjustments) ? DATA.kpi_adjustments.slice() : [];
  rows.push({
    kind: ans.kind === "purchases" ? "purchases" : "leads",
    from: ans.from,
    to: ans.to,
    count,
    events: ans.events || "",
    pages: ans.pages || "",
    reason: ans.reason || "",
  });
  const r = await SGCpost("shamgrco_kpi_adjustments_save", {
    kpi_adjustments: JSON.stringify(rows),
  });
  if (r && r.success) {
    location.reload();
    return;
  }
  openModal(
    `<h3>${esc(t("kpiExclSaveFailTitle"))}</h3><p>${esc((r && r.data && r.data.message) ? String(r.data.message) : t("kpiExclSaveFail"))}</p><div class="sgc-modal-actions"><button type="button" class="primary" data-close>${esc(t("btnGotIt"))}</button></div>`
  );
};
/** GSC done-impact by task id from plan + prior changelog (Builder/Admin attach done_impact). */
const doneImpactById = () => {
  const map = {};
  const take = (row) => {
    if (!row || !row.id) return;
    const id = String(row.id);
    if (row.done_impact && row.done_impact.verdict) map[id] = row.done_impact;
    else if (row.impact && row.impact.verdict) map[id] = row.impact;
  };
  (DATA.plan || []).forEach(take);
  (DATA.changelog || []).forEach(take);
  return map;
};
const withDoneImpact = (rows) => {
  const map = doneImpactById();
  return (rows || []).map((r) => {
    if (!r || typeof r !== "object") return r;
    const out = { d: r.d, t: r.t };
    if (r.id) out.id = r.id;
    if (r.page) out.page = r.page;
    const di = (r.done_impact && r.done_impact.verdict) ? r.done_impact
      : (r.impact && r.impact.verdict) ? r.impact
      : (r.id && map[String(r.id)]) ? map[String(r.id)] : null;
    if (di) out.done_impact = di;
    return out;
  });
};
const applyChangelog = (r) => {
  if (r && r.success && r.data && Array.isArray(r.data.changelog)) {
    DATA.changelog = withDoneImpact(r.data.changelog);
    return true;
  }
  return false;
};
const syncShipped = () => {
  const today = new Date().toISOString().slice(0, 10);
  const done = PLAN_STATE.done, ignored = PLAN_STATE.ignored;
  const rows = [];
  const seen = {};
  (DATA.plan || []).forEach(t => {
    if (ignored[t.id]) return;
    const tick = done[t.id];
    const isDone = !!tick || t.status === "done";
    if (!isDone) return;
    let at = today;
    if (tick && typeof tick === "object" && tick.at) at = tick.at;
    const text = (t.task || (tick && tick.task) || "").trim();
    if (!text) return;
    rows.push({ d: at, t: text, id: t.id });
    seen[t.id] = 1;
  });
  Object.keys(done).forEach(id => {
    if (seen[id] || ignored[id]) return;
    const tick = done[id];
    if (!tick) return;
    let at = today, text = "";
    if (typeof tick === "object") {
      if (tick.at) at = tick.at;
      if (tick.task) text = String(tick.task).trim();
    }
    if (!text) return;
    rows.push({ d: at, t: text, id });
  });
  rows.sort((a, b) => b.d.localeCompare(a.d) || String(a.id).localeCompare(String(b.id)));
  DATA.changelog = withDoneImpact(rows);
};
function refreshAfterPlanChange(){
  const active = document.querySelector("nav.tabs button[aria-selected='true']");
  const id = active ? active.dataset.id : (store.get("tab", "overview"));
  if (id === "plan" && typeof planRedraw === "function") {
    charts.splice(0).forEach(c => { try { c.destroy(); } catch (e) {} });
    Object.keys(rendered).forEach(k => { if (k !== "plan") delete rendered[k]; });
    planRedraw();
    return;
  }
  charts.splice(0).forEach(c => { try { c.destroy(); } catch (e) {} });
  Object.keys(rendered).forEach(k => delete rendered[k]);
  show(id);
}
/** Same-session: hide Polluted when a spam-shaped task is Done/Ignored (server stamps spam_hosts). */
const mapHasSpamHosts = (map) => {
  if (!map || typeof map !== "object") return false;
  return Object.keys(map).some((k) => {
    const row = map[k];
    return row && typeof row === "object" && Array.isArray(row.spam_hosts) && row.spam_hosts.length > 0;
  });
};
const maybeAckSpamClient = (taskText, maps) => {
  if (maps) {
    if (mapHasSpamHosts(maps.done) || mapHasSpamHosts(maps.ignored)) {
      DATA.spam_acknowledged = true;
      DATA.spam = [];
      return;
    }
  }
  const text = String(taskText || "");
  if (!text && !(DATA.spam || []).length) return;
  const spamish = /\b(?:spam|referr|referral|referer|referrer|bot)\b/i.test(text)
    || /referral\s*spam|unwanted\s*referr/i.test(text);
  if (!spamish && !(DATA.spam || []).length) return;
  if (/referral\s*spam|spam\s*referr|unwanted\s*referr|referr.*(?:spam|filter|block)|(?:spam|filter|block).*referr/i.test(text)
    || (spamish && (DATA.spam || []).length)) {
    DATA.spam_acknowledged = true;
    DATA.spam = [];
  }
};
const setDone = async (id, on, note) => {
  const done = PLAN_STATE.done, ignored = PLAN_STATE.ignored;
  const t = DATA.plan.find(x => x.id === id);
  if (on) {
    const row = { at: new Date().toISOString().slice(0, 10), task: t && t.task ? t.task : "" };
    if (note) row.note = note;
    done[id] = row;
    if (ignored[id]) { delete ignored[id]; persistIgnored(); if (hasSgc) await SGCpost("shamgrco_plan_ignore", { id, ignored: 0 }); }
    maybeAckSpamClient(t && t.task ? t.task : "");
  } else {
    delete done[id];
  }
  if (hasSgc) {
    const payload = { id, done: on ? 1 : 0 };
    if (on && t && t.task) payload.task = t.task;
    if (on && note) payload.note = note;
    const r = await SGCpost("shamgrco_plan_toggle", payload);
    if (r && r.success && r.data && r.data.done) {
      PLAN_STATE.done = r.data.done;
      maybeAckSpamClient(t && t.task ? t.task : "", { done: r.data.done, ignored: PLAN_STATE.ignored });
    }
    if (!applyChangelog(r)) syncShipped();
  } else {
    persistDone();
    syncShipped();
  }
  refreshAfterPlanChange();
};
const setIgnored = async (id, on, reason) => {
  const done = PLAN_STATE.done, ignored = PLAN_STATE.ignored;
  const t = DATA.plan.find(x => x.id === id);
  if (on) {
    ignored[id] = { reason: reason || "", at: new Date().toISOString().slice(0, 10), task: t && t.task ? t.task : "" };
    delete done[id]; persistDone();
    maybeAckSpamClient(t && t.task ? t.task : "");
    if (hasSgc) {
      const r = await SGCpost("shamgrco_plan_ignore", { id, ignored: 1, reason: reason || "", task: t && t.task ? t.task : "" });
      if (r && r.success && r.data && r.data.ignored) {
        PLAN_STATE.ignored = r.data.ignored;
        maybeAckSpamClient(t && t.task ? t.task : "", { done: PLAN_STATE.done, ignored: r.data.ignored });
      }
      if (!applyChangelog(r)) syncShipped();
    } else {
      syncShipped();
    }
  } else {
    delete ignored[id];
    if (hasSgc) {
      const r = await SGCpost("shamgrco_plan_ignore", { id, ignored: 0 });
      if (!applyChangelog(r)) syncShipped();
    } else {
      syncShipped();
    }
  }
  persistIgnored();
  refreshAfterPlanChange();
};
async function withPlanBusy(fn) {
  const busy = showPlanBusy();
  try {
    await fn();
  } finally {
    hidePlanBusy(busy);
  }
}
function wirePlanActions(root){
  root.querySelectorAll("[data-done]").forEach(b => b.onclick = async () => {
    const id = b.getAttribute("data-done");
    const row = DATA.plan.find(x => x.id === id);
    const ans = await askDone(row ? row.task : id); if (!ans) return;
    await withPlanBusy(() => setDone(id, true, ans.note || ""));
  });
  root.querySelectorAll("[data-undo-done]").forEach(b => b.onclick = async () => {
    await withPlanBusy(() => setDone(b.getAttribute("data-undo-done"), false));
  });
  root.querySelectorAll("[data-ignore]").forEach(b => b.onclick = async () => {
    const id = b.getAttribute("data-ignore"); const t = DATA.plan.find(x => x.id === id);
    const ans = await askIgnore(t ? t.task : id); if (!ans) return;
    await withPlanBusy(() => setIgnored(id, true, ans.reason));
  });
  root.querySelectorAll("[data-undo-ign]").forEach(b => b.onclick = async () => {
    await withPlanBusy(() => setIgnored(b.getAttribute("data-undo-ign"), false));
  });
}
function wireRecommendedPlan(root){
  wirePlanActions(root);
  root.querySelectorAll("[data-goto]").forEach(b => b.onclick = e => { e.preventDefault(); show(b.dataset.goto); });
}
syncShipped();

$("#tabs").innerHTML = TABS.map(tab => `<button role="tab" data-id="${tab.id}">${tab.label}${tab.cnt ? `<span class="cnt">${fmt(tab.cnt)}</span>` : ""}</button>`).join("");
$("#tabs").onclick = e => { const b = e.target.closest("button"); if (b) show(b.dataset.id); };
$("#app").innerHTML = TABS.map(tab => `<section class="tab" id="t-${tab.id}" role="tabpanel" hidden></section>`).join("");
const rangeBits = (DATA.ranges && DATA.ranges.last90) ? `${DATA.ranges.last90[0]} → ${DATA.last_day}` : "";
if (SGC) {
  document.body.classList.add("sgc-embedded");
} else {
  const metaParts = [
    rangeBits ? t("metaCoverage", { range: rangeBits }) : null,
    t("metaDataPulled", { when: DATA.generated }),
    t("metaDashboardBuilt", { when: DATA.built || DATA.generated }),
    DATA.site ? t("metaGscSite", { site: DATA.site }) : null,
    t("metaGa4", { property: DATA.ga4_property || "–" }),
  ].filter(Boolean);
  $("#meta").textContent = metaParts.join(" · ");
}

/* theme: data-theme is already applied pre-paint; sync the button (standalone only), seed localStorage, wire toggle / parent messages */
applyDataI18nAttrs(document); applyTheme(PREFS.theme); store.set("theme", PREFS.theme);
const themeBtn = $("#themeBtn");
if (SGC) {
  if (themeBtn) themeBtn.hidden = true;
} else if (themeBtn) {
  themeBtn.hidden = false;
  themeBtn.onclick = () => {
    const t = document.documentElement.getAttribute("data-theme") === "dark" ? "light" : "dark";
    applyTheme(t); savePref("theme", t);
    const active = document.querySelector("nav.tabs button[aria-selected='true']");
    const id = active ? active.dataset.id : (store.get("tab", "overview"));
    charts.forEach(c => { try { c.destroy(); } catch (e) {} }); charts.length = 0;
    Object.keys(rendered).forEach(k => delete rendered[k]);
    show(id);
  };
}
function rethemeFromParent(theme) {
  if (theme !== "dark" && theme !== "light") return;
  applyTheme(theme); PREFS.theme = theme; store.set("theme", theme);
  const active = document.querySelector("nav.tabs button[aria-selected='true']");
  const id = active ? active.dataset.id : (store.get("tab", "overview"));
  charts.forEach(c => { try { c.destroy(); } catch (e) {} }); charts.length = 0;
  Object.keys(rendered).forEach(k => delete rendered[k]);
  show(id);
}
window.addEventListener("message", (ev) => {
  if (!ev.data) return;
  if (ev.data.type === "sgc-theme") {
    rethemeFromParent(ev.data.theme);
    return;
  }
  if (ev.data.type === "sgc-tab") {
    const id = resolveTab(ev.data.id);
    if (validTab(id)) show(id);
    return;
  }
  if (ev.data.type === "sgc-cloud" && SGC) {
    if (!SGC.cloud) SGC.cloud = {};
    if (ev.data.balance != null) SGC.cloud.balance = ev.data.balance;
    if (ev.data.connected != null) SGC.cloud.connected = !!ev.data.connected;
    if (ev.data.portal) SGC.cloud.portal = ev.data.portal;
    // Overview cloud/zero-credits banner is baked at render time; refresh when that tab is active.
    const active = document.querySelector("nav.tabs button[aria-selected='true']");
    const onOverview = active && active.dataset.id === "overview";
    if (onOverview && rendered.overview) {
      charts.splice(0).forEach(c => { try { c.destroy(); } catch (e) {} });
      Object.keys(rendered).forEach(k => delete rendered[k]);
      show("overview");
    } else {
      delete rendered.overview;
    }
  }
});

const R = {};
/* ---------- OVERVIEW ---------- */
R.overview = el => {
  // Skip incomplete weeks; keep last 16 complete weeks (≈ hub / spark window), not the full GSC history.
  const wAll = (DATA.weekly || []).filter(x => x && !x.partial);
  const w = wAll.slice(-16);
  // Axis: ISO week number (W38), same as hubs chart. Hover tip = Mon–Sun range.
  const labels = w.map(x => {
    const wk = String(x.w || "").replace(/^\d{4}-/, "");
    return wk || String(x.start || "").slice(0, 10);
  });
  const weekTips = w.map(weekTipForRow);
  const ms = (DATA.events || []).slice().sort((p, q) => String(p.d).localeCompare(String(q.d))).map(e => { let i = w.findIndex(x => x.start > e.d); if (i < 0 && w.length && e.d >= w[0].start) i = w.length; const at = i > 0 ? labels[i - 1] : null; return at ? {at, label: e.label, d: e.d} : null; }).filter(Boolean).map((m, k) => Object.assign(m, {n: k + 1}));
  const mix = DATA.mix90, mt = Object.values(mix).reduce((a, b) => a + b.i, 0) || 1;
  const MIX = isContentSite()
    ? [["buyer", t("mixDiscoveryContent"), "--good"], ["hobby", t("mixOffTopicContent"), "--warn"], ["brand", t("mixBrand"), "--info"]]
    : [["buyer", t("mixBuyerIntent"), "--good"], ["other", t("mixOtherUnclassified"), "--ink-3"], ["hobby", t("mixHobbyistTutorials"), "--warn"], ["brand", t("mixBrand"), "--info"]];
  const ch = DATA.change;
  const a = DATA.ai;
  const sitSrc = a
    ? t("overviewSitSrcAi", { when: esc(a.generated) }) + (a.model ? " · " + esc(a.model) : "")
    : esc(DATA.verdict_src || t("overviewSitSrcRules"));
  const cloud = (SGC && SGC.cloud) ? SGC.cloud : {};
  const settingsUrl = (SGC && SGC.settings) ? SGC.settings : "#";
  const portalUrl = cloud.portal || "#";
  const SEV_ORDER = { good: 0, crit: 1, warn: 2, info: 3 };
  const sortedVerdict = (DATA.verdict || []).slice().sort((x, y) => (SEV_ORDER[x.sev] ?? 9) - (SEV_ORDER[y.sev] ?? 9));
  let cloudBanner = "";
  if (SGC && !SGC.hasKey) {
    cloudBanner = `<div class="panel cloud-gate"><strong>${t("cloudNotConnectedStrong")}</strong> ${t("cloudNotConnectedBody")} <a href="${esc(settingsUrl)}" target="_parent">${t("cloudOpenSettings")}</a>${cloud.portal ? ` · <a href="${esc(portalUrl)}" target="_blank" rel="noopener">${t("cloudOpenPortal")}</a>` : ""} ${t("cloudCreateKeySuffix")}</div>`;
  } else if (cloud.connected && cloud.balance != null && Number(cloud.balance) <= 0) {
    cloudBanner = `<div class="panel cloud-gate warn"><strong>${t("cloudNoCreditsStrong")}</strong> (${esc(String(cloud.balance))}). <a href="${esc(portalUrl)}" target="_blank" rel="noopener">${t("cloudBuyCredits")}</a> ${t("cloudBeforeAiAgain")}</div>`;
  }
  let incompleteBanner = "";
  if (a && a.incomplete) {
    const parts = Array.isArray(a.incomplete_parts) && a.incomplete_parts.length ? a.incomplete_parts.join(", ") : t("tabActionPlan");
    incompleteBanner = `<div class="panel cloud-gate warn"><strong>${t("cloudIncompleteStrong")}</strong> ${t("cloudIncompleteBody", {parts: esc(parts)})} ${a.incomplete_reason ? esc(a.incomplete_reason) + " " : ""}${t("cloudIncompleteRegenerate")}</div>`;
  }
  const r28 = (DATA.ranges && DATA.ranges.last28) ? DATA.ranges.last28 : null;
  const p28 = (DATA.ranges && DATA.ranges.prev28) ? DATA.ranges.prev28 : null;
  const glanceNote = SGC
    ? (r28 && r28[0] && r28[1]
      ? t("overviewGlanceEmbeddedRange", {from: esc(r28[0]), to: esc(r28[1]), pFrom: p28 && p28[0] ? esc(p28[0]) : "", pTo: p28 && p28[1] ? esc(p28[1]) : ""})
      : t("overviewGlanceEmbedded"))
    : t("overviewGlanceStandalone", {day: esc(DATA.last_day)});
  el.innerHTML = `
  ${cloudBanner}
  ${incompleteBanner}
  <div class="glance"><h2>${t("overviewAtAGlance")}</h2><span class="note">${glanceNote}</span></div>
  <div class="kpis">${DATA.kpis.map((k, i) => `<div class="kpi ${k.alarm ? "alarm" : ""}"><div class="l">${esc(kpiLabel(k))}${helpBtn(k.help || ("kpi_" + (k.id || "")))}</div><div class="v">${kpiValue(k)}</div>${k.adj > 0 ? `<div class="kpi-adj note">${esc(t(Number(k.adj) === 1 ? "kpiTestsExcludedOne" : "kpiTestsExcluded", {n: k.adj}))}</div>` : ""}${k.prev !== null && k.prev !== undefined ? delta(k.v, k.prev) : '<span class="delta flat">&nbsp;</span>'}${Array.isArray(k.spark) && k.spark.length > 1 ? `<canvas id="sp${i}" aria-label="${t("aria16WeekTrend")}"></canvas>` : ""}</div>`).join("")}</div>
  <div class="panel"><h3>${t("overviewWhoSearches")}</h3><p class="note">${isContentSite() ? t("overviewQueryMixNoteContent") : (intentGlossMode() === "buy" ? t("overviewQueryMixNoteShop") : (intentGlossMode() === "inquire" ? t("overviewQueryMixNoteCatalog") : t("overviewQueryMixNoteService")))}</p>
    <div class="split" style="margin:12px 0" role="img" aria-label="${t("ariaQueryMix")}">${MIX.map(([k, l, c]) => `<span title="${l}: ${fmt(mix[k]?.i || 0)}" style="width:${(mix[k]?.i || 0) / mt * 100}%;background:var(${c})"></span>`).join("")}</div>
    <div class="legend">${MIX.map(([k, l, c]) => `<span><i style="background:var(${c})"></i>${l} <b>${fmt((mix[k]?.i || 0) / mt * 100, 1)}%</b> <span class="note">(${fmt(mix[k]?.c || 0)} ${t("legendClicks")})</span></span>`).join("")}</div></div>
  ${peersHTML(DATA.peer_sites)}
  ${"" /* Since baseline UI omitted: same absolutes as At a glance. DATA.baseline / kpi_baseline still filled for a later redesign. cachebust 1.5.15. */}
  <div class="panel situation">
    <div class="sit-head"><h3>${t("overviewWhereThingsStand")}</h3><span class="note">${sitSrc}</span></div>
    ${a ? `<p class="headline">${esc(a.headline)}</p>${a.summary ? `<p class="summary">${esc(a.summary)}</p>` : ""}` : ""}
    <ul class="verdict">${sortedVerdict.map(v => `<li><span class="pill ${SEV[v.sev]}">${SEVL[v.sev] || t("sevNote")}</span><span>${esc(v.msg)}</span></li>`).join("")}</ul>
    ${a || !SGC ? "" : `<p class="note" style="margin:12px 0 0">${SGC.hasKey ? t("overviewAutoChecksNote") : t("overviewAddKeyNote")}</p>`}
  </div>
  ${recommendedPlanHTML("overview")}
  <div class="grid g2">
    <div class="panel"><div class="panel-h"><div><h3>${t("overviewWeeklyImpressions")}</h3><p class="note">${t("overviewWeeklyImprNote", {host: esc(SGC ? SGC.host : t("fallbackTheSite"))})}</p></div>${sourceBadge("gsc")}</div><div class="chart"><canvas id="cImpr" role="img" aria-label="${t("ariaWeeklyImprChart")}"></canvas><span class="chart-axis-tip" hidden></span></div></div>
    <div class="panel"><div class="panel-h"><div><h3>${t("overviewWeeklyClicks")}</h3><p class="note">${t("overviewWeeklyClicksNote")}</p></div>${sourceBadge("gsc")}</div><div class="chart"><canvas id="cClk" role="img" aria-label="${t("ariaWeeklyClicksChart")}"></canvas><span class="chart-axis-tip" hidden></span></div></div>
  </div>
  ${ms.length ? `<details class="panel ms-panel"><summary><h3>${t("overviewChartMarkersTitle", {n: ms.length})}</h3></summary>${milestoneLegendHTML(ms)}</details>` : ""}
  <div class="panel"><h3>${t("overviewDidChangeRegister")}</h3><p class="note">${isProductSite() ? t("overviewChangeNoteShop", {date: ch.change}) : tk("overviewChangeNoteService", {date: ch.change})}</p>
    <div class="stat-inline" style="margin-top:12px"><div><b>${ch.pre}</b><span>${t("overviewPerDayBefore")}</span></div><div><b>${ch.post}</b><span>${t("overviewPerDayAfter")}</span></div><div><b>${ch.post_days}</b><span>${t("overviewDaysOfData")}</span></div></div>
    <p class="note" style="margin-top:10px"><b>${t("overviewShipped")}</b> <span class="note">${t("overviewShippedFrom")}</span>:</p>
    ${(() => {
    const items = (DATA.changelog || []).map(c => {
      const di = c.done_impact || (c.impact && c.impact.verdict ? c.impact : null);
      const imp = di && di.verdict ? di.verdict : "";
      const impLabel = imp === "too_early" ? t("doneImpactTooEarly")
        : imp === "improved" ? t("doneImpactImproved")
        : imp === "worse" ? t("doneImpactWorse")
        : imp === "flat" ? t("doneImpactFlat")
        : imp;
      const chip = imp ? ` <span class="chip ${imp === "improved" ? "you" : ""}">${esc(impLabel)}</span>` : "";
      return `<li><span class="chip">${esc(c.d)}</span> ${esc(c.t)}${chip}</li>`;
    });
    if (!items.length) return `<ul class="shipped-list"><li class="note">${t("emptyNothingMarkedDone")}</li></ul>`;
    const SHOW = 6;
    const rest = items.slice(SHOW);
    return `<ul class="shipped-list">${items.slice(0, SHOW).join("")}</ul>${rest.length ? `<details class="shipped-more"><summary>${esc(t("overviewShippedMore", {n: rest.length}))}</summary><ul class="shipped-list">${rest.join("")}</ul></details>` : ""}`;
    })()}
    <p class="note" style="margin-top:10px">${isProductSite() ? t("overviewCrawlHintShop", {day: DATA.last_day}) : tk("overviewCrawlHintService", {day: DATA.last_day})}</p></div>
  `;
  wireRecommendedPlan(el);
  DATA.kpis.forEach((k, i) => {
    if (!Array.isArray(k.spark) || k.spark.length < 2) return;
    const canvas = $("#sp" + i);
    if (canvas) spark(canvas, k.spark, "--s1");
  });
  lineChart($("#cImpr"), labels, w.map(x => x.i), "--s1", {milestones: ms, weekTips});
  lineChart($("#cClk"), labels, w.map(x => x.c), "--s1", {milestones: ms, weekTips});
  HELP.peers = { title: t("helpPeersTitle"), sub: "", rows: [[t("helpKeyWhatThisTableIs"), t("helpPeersBody")]] };
  wireHelp(el);
};

/* ---------- QUERIES ---------- */
R.queries = el => {
  const purchase = isPurchaseSite();
  const product = isProductSite();
  HELP.striking = {
    title: t("helpStrikingTitle"),
    sub: t("helpStrikingSub"),
    rows: [
      [t("helpKeyWhatThisTableIs"), t("helpStrikingWhatTableBody")],
      [t("helpKeyWhyItMatters"), t("helpStrikingWhyBody")],
      [t("colQuery"), purchase
        ? t("helpStrikingQueryShop")
        : (isCatalogMode() ? t("helpStrikingQueryCatalog") : tk("helpStrikingQueryService"))],
      [t("colImpr"), t("helpStrikingImprBody")],
      [t("colClicks"), t("helpStrikingClicksBody")],
      [t("colPos"), t("helpStrikingPosBody")],
      [t("helpKeyRankingPageHub"), product
        ? t("helpStrikingPageHubShop")
        : tk("helpStrikingPageHubService")],
      [t("helpKeyFilters"), t("helpStrikingFiltersBody")],
      [t("planWhatToDoSummary"), t("helpStrikingWhatToDoBody")],
    ],
  };
  HELP.peers = { title: t("helpPeersTitle"), sub: "", rows: [[t("helpKeyWhatThisTableIs"), t("helpPeersBody")]] };
  HELP.serp = { title: t("helpSerpTitle"), sub: "", rows: [[t("helpKeyWhatThisTableIs"), t("helpSerpBody")]] };
  el.innerHTML = `<div><h2>${t("queriesTitle")} ${helpBtn("queries")}</h2><p class="lede">${t("queriesLede", {host: esc(SGC ? SGC.host : t("fallbackTheSite"))})}</p></div>
  ${tabNoteHTML("queries")}
  ${recommendedPlanHTML("queries", "queries")}
  <div class="panel"><div class="panel-h tools"><h3>${t("queriesStrikingTitle")} ${helpBtn("striking")}</h3>${sourceBadge("gsc")}<div class="filters"><input type="search" id="qS" placeholder="${t("filterQueriesPlaceholder")}" aria-label="${t("ariaFilterQueries")}"><div class="seg" id="qPg"><button aria-pressed="true" data-v="all">${t("filterAllPages")}</button><button aria-pressed="false" data-v="service">${product ? t("filterProduct") : tk("filterService")}</button><button aria-pressed="false" data-v="blog">${tk("filterBlog")}</button></div><div class="exp-row"><button type="button" class="btn" id="qCsv" title="${t("btnTitleExportCsvRows")}">${t("btnExportCsv")}</button></div></div></div><p class="note" style="margin:-4px 0 12px">${t("queriesStrikingNote")}</p><div id="qT"></div></div>
  ${serpHTML(DATA.serp)}
  <div class="panel"><div class="panel-h"><div><h3>${t("queriesConversationalTitle")}</h3><p class="note">${t("queriesConversationalNote")}</p></div>${sourceBadge("gsc")}</div><div id="qC" style="margin-top:10px"></div></div>
  <div>
    <div class="panel"><div class="panel-h"><div><h3>${t("queriesMoversTitle")}</h3><p class="note">${t("queriesMoversNoteFull")}</p></div>${sourceBadge("gsc")}</div><div class="seg" id="qMSeg" style="margin:8px 0"><button aria-pressed="true" data-v="gainers">${t("moversSegGainers")}</button><button aria-pressed="false" data-v="losers">${t("moversSegLosers")}</button><button aria-pressed="false" data-v="new">${t("moversSegNew")}</button><button aria-pressed="false" data-v="lost">${t("moversSegLost")}</button></div><div id="qM" style="margin-top:10px"></div></div>
  </div>
  ${(DATA.ctr_gaps && DATA.ctr_gaps.length) ? `<div class="panel"><div class="panel-h"><div><h3>${t("ctrGapsTitle")}</h3><p class="note">${t("ctrGapsNote")}</p></div>${sourceBadge("gsc")}</div><div id="qGaps" style="margin-top:10px"></div></div>` : ""}`;
  const hubCol = product ? t("filterProduct") : t("colHub");
  const cols = [{k: "q", h: t("colQuery"), cls: "q"},
    {k: "i", h: t("colImpr"), n: 1, f: x => fmt(x.i) + cipArrow(x.i, x.pi, true)},
    {k: "c", h: t("colClicks"), n: 1, f: x => fmt(x.c) + cipArrow(x.c, x.pc, true)},
    {k: "p", h: t("colPos"), n: 1, f: x => fmt(x.p) + cipArrow(x.p, x.pp, false)},
    {k: "page", h: t("colRankingPage"), f: x => `<span class="chip">${esc(x.page)}</span>`}, {k: "hub", h: hubCol, f: x => x.hub ? esc(HUBL[x.hub] || x.hub) : `<span class="note">${hubFallbackLabel(x)}</span>`}];
  let pg = "all"; const tbl = table($("#qT"), cols, DATA.striking, {sort: "i"});
  const filtStriking = () => {
    const s = $("#qS").value.toLowerCase();
    return DATA.striking.filter(x => (!s || x.q.includes(s)) && (pg === "all" || (pg === "service" ? isMoneyCls(x) : !isMoneyCls(x) && (x.pcls === "blog" || x.pcls === "archive"))));
  };
  const apply = () => { tbl.set(filtStriking()); };
  $("#qS").oninput = apply; $("#qPg").onclick = e => { const b = e.target.closest("button"); if (!b) return; pg = b.dataset.v; $("#qPg").querySelectorAll("button").forEach(x => x.setAttribute("aria-pressed", x === b)); apply(); };
  const qCsv = $("#qCsv");
  if (qCsv) qCsv.onclick = () => {
    const rows = filtStriking().map(x => [
      x.q, x.i, x.c, x.p, x.page, x.hub ? (HUBL[x.hub] || x.hub) : hubFallbackLabel(x),
    ]);
    const headers = ["query", "impressions", "clicks", "position", "ranking_page", "hub"];
    downloadCSV(exportFileName("striking-distance", "csv"), headers, rows, PREFS.csv_delim);
    const o = qCsv.textContent; qCsv.textContent = t("btnExportedN", {n: rows.length}); setTimeout(() => { qCsv.textContent = o; }, 2000);
  };
  table($("#qC"), [
    {k: "q", h: t("colQuery"), cls: "q"},
    {k: "i", h: t("colImpr"), n: 1, f: x => fmt(x.i) + cipArrow(x.i, x.pi, true)},
    {k: "p", h: t("colPos"), n: 1, f: x => fmt(x.p) + cipArrow(x.p, x.pp, false)},
    {k: "page", h: t("colPage"), f: x => `<span class="chip">${esc(x.page)}</span>`},
  ], DATA.conversational, {sort: "i"});
  const qc = DATA.query_changes || {};
  const moversSeg = {
    gainers: qc.gainers || DATA.movers || [],
    losers: qc.losers || [],
    new: qc.new || [],
    lost: qc.lost || [],
  };
  let mSeg = "gainers";
  const mTbl = table($("#qM"), [
    {k: "q", h: t("colQuery"), cls: "q"},
    {k: "i", h: t("colImpr28d"), n: 1, f: x => fmt(x.i) + cipArrow(x.i, x.pi, true)},
    {k: "c", h: t("colClicks"), n: 1, f: x => fmt(x.c) + cipArrow(x.c, x.pc, true)},
    {k: "p", h: t("colPos"), n: 1, f: x => fmt(x.p) + cipArrow(x.p, x.pp, false)},
  ], moversSeg.gainers, {});
  const mSegEl = $("#qMSeg");
  if (mSegEl) mSegEl.onclick = e => {
    const b = e.target.closest("button");
    if (!b) return;
    mSeg = b.dataset.v;
    mSegEl.querySelectorAll("button").forEach(x => x.setAttribute("aria-pressed", x === b));
    mTbl.set(moversSeg[mSeg] || []);
  };
  if ($("#qGaps") && DATA.ctr_gaps) {
    table($("#qGaps"), [
      {k: "q", h: t("colQuery"), cls: "q"},
      {k: "pos", h: t("colPos"), n: 1},
      {k: "impr", h: t("colImpr"), n: 1},
      {k: "missed_clicks", h: t("colMissedClicks"), n: 1},
      {k: "page", h: t("colPage"), f: x => x.page ? `<span class="chip">${esc(x.page)}</span>` : ""},
    ], DATA.ctr_gaps, {sort: "missed_clicks"});
  }
  wireRecommendedPlan(el);
  wireHelp(el);
};

/* ---------- HUBS (Service pages / Product pages) ---------- */
/** Blog / editorial: one row per topic. Impressions and clicks are the 90-day hub totals; visits and goals are 28 days vs the prior 28 (hub mini-funnel). */
function reachRows(hubs){
  const val = (h, key) => {
    const st = ((h.funnel || {}).steps || []).find(x => x && x.key === key);
    return st ? {v: st.value, p: st.prior} : {v: null, p: null};
  };
  return hubs.map(h => ({label: h.label, imp: (h.i || 0) + (h.legacy_i || 0), clk: h.c || 0, ses: val(h, "sessions"), out: val(h, "outcomes")}));
}
/** Blog / editorial: reach summary panel for sharing with publishers or sponsors (built from DATA.kpis + hub funnels). */
function reachSummaryHTML(){
  const ids = ["clicks", "impr", "sessions", "leads"];
  const totals = (DATA.kpis || []).filter(k => ids.indexOf(k.id) >= 0).map(k => `<div><b>${fmt(k.v)}</b><span>${esc(kpiLabel(k))}</span></div>`).join("");
  return `<div class="panel"><div class="panel-h tools"><div><h3>${t("reachSummaryTitle")}</h3><p class="note">${t("reachSummaryNote")}${DATA.topics_truncated ? " " + t("reachTruncatedNote") : ""}</p></div><div class="exp-row"><button type="button" class="btn" id="reachCsv" title="${t("btnTitleExportCsvRows")}">${t("btnExportCsv")}</button> <button type="button" class="btn" id="reachPrint" title="${t("btnTitlePrintPdf")}">${t("btnPrintPdf")}</button></div></div>
    <div class="stat-inline">${totals}</div><div id="reachT"></div></div>`;
}
function wireReachSummary(hubs){
  const rows = reachRows(hubs);
  const cell = o => x => (x[o].v == null ? "–" : fmt(x[o].v) + cipArrow(x[o].v, x[o].p, true));
  const delta28 = (k, h) => ({k, h, n: 1, f: cell(k), v: x => x[k].v});
  const box = $("#reachT");
  if (box) table(box, [
    {k: "label", h: t("colTopic"), cls: "q"},
    {k: "imp", h: t("reachColImpr"), n: 1},
    {k: "clk", h: t("reachColClicks"), n: 1},
    delta28("ses", t("reachColSessions")),
    delta28("out", t("reachColGoals")),
  ], rows, {sort: "imp", nofooter: true});
  const csv = $("#reachCsv");
  if (csv) csv.onclick = () => {
    const out = rows.map(x => [x.label, x.imp, x.clk, x.ses.v, x.ses.p, x.out.v, x.out.p]);
    downloadCSV(exportFileName("topics", "csv"), ["topic", "impressions_90d", "clicks_90d", "sessions_28d", "sessions_prev_28d", "goals_28d", "goals_prev_28d"], out, PREFS.csv_delim);
    const o = csv.textContent; csv.textContent = t("btnExportedN", {n: out.length}); setTimeout(() => { csv.textContent = o; }, 2000);
  };
  const pr = $("#reachPrint");
  if (pr) pr.onclick = () => window.print();
}
R.hubs = el => {
  const hubs = DATA.hubs.filter(h => h.key !== "home");
  const shop = isProductSite();
  const tabLabel = isContentSite() ? t("tabTopics") : (shop ? t("tabProductPages") : t("tabServicePages"));
  const money = shop ? t("typeProduct") : tk("typeService");
  HELP.hubs = {
    title: isContentSite() ? t("helpHubsTitleContent") : (shop ? t("helpHubsTitleShop") : t("helpHubsTitleService")),
    sub: isContentSite()
      ? t("helpHubsSubContent")
      : (shop
        ? t("helpHubsSubShop")
        : t("helpHubsSubService")),
    rows: [
      [t("hubsStatImpr90d"), t("helpHubsImpr90dBody")],
      [t("hubsStatNonBrand"), t("helpHubsNonBrandBody")],
      [t("helpKeyIndexPill"), t("helpHubsIndexPillBody")],
      [t("helpKeyTopNonBrandQueries"), t("helpHubsTopQueriesBody")],
      [t("planWhatToDoSummary"), shop
        ? t("helpHubsWhatToDoShop")
        : tk("helpHubsWhatToDoService")],
    ],
  };
  HELP.hubs_chart = {
    title: t("hubsWeeklyTitle"),
    sub: shop
      ? t("helpHubsChartSubShop")
      : tk("helpHubsChartSubService"),
    rows: [
      [t("helpKeyWhatItShows"), t("helpHubsChartWhatShowsRuntime")],
      [t("helpKeyBrandIncluded"), t("helpHubsChartBrandBody")],
      [t("helpKeyHowToUseIt"), t("helpHubsChartHowRuntime")],
    ],
  };
  HELP.hub_card = {
    title: shop ? t("helpHubCardTitleShop") : tk("helpHubCardTitleService"),
    sub: t("helpHubCardSubRuntime"),
    rows: [
      [t("hubsStatImpr90d"), t("helpHubCardImprBody")],
      [t("legendClicks"), t("helpHubCardClicksBody")],
      [t("helpKeyNonBrandPct"), t("helpHubCardNonBrandPctBody")],
      [t("helpKeyIndexPill"), t("helpHubCardPillsBody")],
      [t("helpKeyCrawlDate"), t("helpHubCardCrawlRuntime")],
    ],
  };
  HELP.hub_queries = {
    title: t("helpKeyTopNonBrandQueries"),
    sub: t("helpHubQueriesSub"),
    rows: [
      [t("colQuery"), isContentSite() ? t("helpHubQueriesQueryContent") : (shop ? t("helpHubQueriesQueryProductPage") : t("helpHubQueriesQueryServicePage"))],
      [t("helpKeyImprPos"), t("helpHubQueriesImprPosBody")],
      [t("helpKeyEmptyList"), isContentSite() ? t("helpHubQueriesEmptyContent") : (isPurchaseSite()
        ? t("helpHubQueriesEmptyShop")
        : (isCatalogMode() ? t("helpHubQueriesEmptyCatalog") : t("helpHubQueriesEmptyService")))],
    ],
  };
  const weekAxis = DATA.weeks_axis || [];
  const weekStarts = weekStartsForAxis(weekAxis);
  const weekTips = weekStarts.map(weekRangeLabel);
  const weekLabels = weekAxis.map(w => w.replace(/^\d{4}-/, ""));
  /** One hub URL row + optional sibling issues. withLang: flag+code inside index pill (mono hub). */
  const hubUrlRow = (u, withLang) => {
    const ins = u.insp || {};
    const ok = ins.verdict === "PASS";
    const iss = (u.audit && u.audit.issues) || [];
    const tip = ins.coverage || ins.error || "";
    const aria = tip ? ` aria-label="${esc(tip)}"` : "";
    return `<div class="url"><span class="pill ${ok ? "p-good" : ins.verdict ? "p-crit" : "p-neutral"}" title="${esc(tip)}"${aria}>${withLang ? langBadgeInner(u.lang) : ""}</span><code>${esc(u.page)}</code><span class="note">${hubsUrlNote(u, ins)}</span></div>${iss.length ? `<ul class="issues">${iss.map(i => `<li class="${i.sev}">${esc(i.msg)}</li>`).join("")}</ul>` : ""}`;
  };
  /** Group by lang when hub has 2+ langs; else flat (lang on each pill). */
  const hubUrlsHtml = (urls) => {
    const list = urls || [];
    const order = [];
    const buckets = Object.create(null);
    list.forEach(u => {
      const k = langCode(u.lang) || "?";
      if (!buckets[k]) { buckets[k] = []; order.push(k); }
      buckets[k].push(u);
    });
    if (order.length < 2) return list.map(u => hubUrlRow(u, true)).join("");
    return order.map(k => `<div class="url-lang">${langBadgeInner(k)}</div>` + buckets[k].map(u => hubUrlRow(u, false)).join("")).join("");
  };
  el.innerHTML = `<div><h2>${esc(tabLabel)} ${helpBtn("hubs")}</h2><p class="lede">${tk("hubsLede")}</p></div>
  ${tabNoteHTML("hubs")}${isContentSite() ? reachSummaryHTML() : ""}
  <div class="panel"><div class="panel-h"><div><h3>${t("hubsWeeklyTitle")} ${helpBtn("hubs_chart")}</h3><p class="note">${t("hubsWeeklyNote")}</p></div><div class="panel-h-end">${sourceBadge("gsc")}<button type="button" class="btn" id="hubJpg" title="${t("btnTitleExportJpgChart")}">${t("btnExportJpg")}</button></div></div><div class="legend" style="margin:-4px 0 12px">${hubs.map(h => `<span><i style="background:var(${HUBC[h.key]})"></i>${esc(h.label)}</span>`).join("")}</div><div class="chart"><canvas id="hubC" role="img" aria-label="${t("ariaHubsChart")}"></canvas><span class="chart-axis-tip" hidden></span></div></div>
  <div class="grid g2">${hubs.map(h => { const nbShare = h.i + h.legacy_i ? Math.round(h.nonbrand_i / (h.brand_i + h.nonbrand_i || 1) * 100) : 0;
    return `<div class="panel hubcard"><div class="hubhead"><h3 style="display:flex;align-items:center;gap:8px"><i style="width:10px;height:10px;border-radius:2px;background:var(${HUBC[h.key]});display:inline-block"></i>${esc(h.label)}${helpBtn("hub_card")}</h3>
      <div class="stat-inline"><div><b>${fmt(h.i + h.legacy_i)}</b><span>${t("hubsStatImpr90d")}</span></div><div><b>${fmt(h.c)}</b><span>${t("legendClicks")}</span></div><div><b class="${nbShare < 30 ? "down" : "up"}">${fmt(nbShare)}%</b><span>${t("hubsStatNonBrand")}</span></div></div></div>
      ${funnelHTML(h.funnel, {
        onlyKeys: ["sessions", "outcomes"],
        outcomeLabel: isContentSite() ? t("funnelStepGoalsOnPage") : (isPurchaseSite() ? t("funnelStepPurchasesOnPage") : t("funnelStepContactsOnPage")),
      })}
      <div class="urls">${hubUrlsHtml(h.urls)}</div>
      <div><p class="note" style="margin:0 0 4px">${t("hubsTopQueriesLabel")} ${helpBtn("hub_queries")}</p>${h.nonbrand.length ? `<div class="hub-nb" data-hub="${esc(h.key)}"></div>` : `<p class="empty">${t("emptyNoNonBrandQueries")}</p>`}</div>
    </div>`; }).join("")}</div>`;
  const nbCols = [
    {k: "q", h: t("colQuery"), cls: "q", f: x => `${esc(x.q)}${x.page ? `<div class="note">${esc(x.page)}</div>` : ""}`},
    {k: "i", h: t("colImpr"), n: 1, f: x => t("imprPrefix", {n: fmt(x.i)}) + cipArrow(x.i, x.pi, true)},
    {k: "p", h: t("colPos"), n: 1, dir: 1, f: x => (x.p == null || x.p === "" ? "–" : t("posPrefix", {n: x.p})) + cipArrow(x.p, x.pp, false), v: x => x.p == null || x.p === "" ? null : +x.p},
  ];
  hubs.forEach(h => {
    if (!h.nonbrand || !h.nonbrand.length) return;
    const box = el.querySelector(`.hub-nb[data-hub="${CSS.escape(h.key)}"]`);
    if (box) table(box, nbCols, h.nonbrand, {sort: "i", nofooter: true, limit: 8});
  });
  const hubBase = baseOpts();
  const hubTooltip = Object.assign({}, hubBase.plugins.tooltip, {
    callbacks: Object.assign({}, hubBase.plugins.tooltip.callbacks, {
      title(items){
        const i = items && items[0] ? items[0].dataIndex : -1;
        const lab = i >= 0 ? weekLabels[i] : "";
        const range = i >= 0 ? weekTips[i] : "";
        return range ? (lab ? lab + " · " + range : range) : lab;
      },
    }),
  });
  const c = new Chart($("#hubC"), {
    type: "bar",
    plugins: [weekTickHoverPlugin(weekTips)],
    data: {labels: weekLabels, datasets: hubs.map(h => ({label: h.label, data: h.series, backgroundColor: cssv(HUBC[h.key]), borderColor: cssv("--surface"), borderWidth: {top: 2}, borderRadius: 2, stack: "s"}))},
    options: baseOpts({
      plugins: Object.assign({}, hubBase.plugins, {tooltip: hubTooltip}),
      scales: Object.assign({}, hubBase.scales, {x: Object.assign({}, hubBase.scales.x, {stacked: true}), y: Object.assign({}, hubBase.scales.y, {stacked: true})}),
    }),
  }); charts.push(c);
  const hubJpg = $("#hubJpg");
  if (hubJpg) hubJpg.onclick = () => {
    downloadChartJPG(c, exportFileName("weekly-impressions-by-hub", "jpg"), hubs.map(h => ({label: h.label, color: cssv(HUBC[h.key])})));
    const o = hubJpg.textContent; hubJpg.textContent = t("btnExported"); setTimeout(() => { hubJpg.textContent = o; }, 2000);
  };
  if (isContentSite()) wireReachSummary(hubs);
  wireHelp(el);
};

/* ---------- KEYWORDS ---------- */
R.keywords = el => {
  const kw = DATA.kw, st = store.get("kwf", {lang: "all", hubs: [], intents: [], s: "", geo: false, rank: "all"});
  if (st.rank == null) st.rank = "all";
  /** Migrate legacy single hub/intent strings; empty list = no filter (all). */
  const asFilterList = (multi, legacy) => {
    if (Array.isArray(multi)) return multi.map(String).filter(Boolean);
    if (legacy != null && legacy !== "" && legacy !== "all") return [String(legacy)];
    return [];
  };
  st.hubs = asFilterList(st.hubs, st.hub);
  st.intents = asFilterList(st.intents, st.intent);
  delete st.hub; delete st.intent;
  const hubs = DATA.hubs.filter(h => h.key !== "home");
  const product = isProductSite();
  const purchase = isPurchaseSite();
  const gloss = intentGlossMode();
  const hubCol = product ? t("filterProduct") : tk("filterService");
  const hubAria = product ? t("ariaProductHub") : tk("ariaServiceHub");
  const txLabel = gloss === "buy" ? t("filterTxBuy") : (gloss === "inquire" ? t("filterTxInquire") : tk("filterTxHire"));
  const intentSum = gloss === "buy" ? t("keywordsSumBuyIntent") : (gloss === "inquire" ? t("keywordsSumInquireIntent") : tk("keywordsSumHireIntent"));
  const commLabel = gloss === "buy" ? t("filterCommShop") : (gloss === "inquire" ? t("filterCommCatalog") : tk("filterCommService"));
  const probLabel = gloss === "buy" ? t("filterProbShop") : (gloss === "inquire" ? t("filterProbCatalog") : tk("filterProbService"));
  const tp = x => hubTargetPage(DATA.kw_meta.hubs[x.hub], x.lang);
  const nRank = kw.filter(x => x.pos).length;
  const showTrends = !!(DATA.kw_meta && DATA.kw_meta.show_trends);
  const trendsCfg = !!(DATA.kw_meta && DATA.kw_meta.trends_configured);
  // Keywords “local” filter uses Profiles regex_geo (not a hard-coded city list).
  const geoBody = String(DATA.regex_geo || "").trim();
  let geoRe = null;
  if (geoBody) {
    try { geoRe = new RegExp(geoBody, "i"); } catch (e) { geoRe = null; }
  }
  if (!geoBody) st.geo = false;
  // Sources help: mention DataForSEO only when Settings has it configured.
  HELP.keywords = {
    title: t("helpKeywordsTitle"),
    sub: t("helpKeywordsSub"),
    rows: [
      [t("helpKeySources"), t("helpKeywordsSourcesBody")],
      ...(trendsCfg
        ? [[t("helpKeyTrends"), t("helpKeywordsTrendsBody")]]
        : []),
      [t("helpKeyVolumes"), t("helpKeywordsVolumesBody")],
      [t("helpKeyScore"), t("helpKeywordsScoreBody")],
    ],
  };
  HELP.keywords_table = {
    title: t("helpKeywordsTableTitle"),
    sub: t("helpKeywordsTableSub"),
    rows: [
      [t("colKeyword"), t("helpKeywordsKeywordBody")],
      [t("sevOpportunity"), t("helpKeywordsOppBody")],
      [t("colLang"), t("helpKeywordsLangBody")],
      [hubCol, t("helpKeywordsHubBody")],
      [t("ariaIntent"), t("helpKeywordsIntentBody")],
      [t("colAutocomplete"), t("helpKeywordsAutocompleteBody")],
      ...(showTrends
        ? [[t("colTrendIdx"), (() => {
          if (trendsCfg) return t("helpKeywordsTrendIdxBodyLive");
          const setUrl = (SGC && SGC.settings) ? String(SGC.settings) + "#sgc-trends" : "";
          const helpBase = (SGC && SGC.help) ? String(SGC.help) : "";
          const helpUrl = helpBase ? (helpBase.indexOf("#") >= 0 ? helpBase : helpBase + "#trends") : "";
          const setLabel = t("linkSettingsGoogleTrends");
          const helpLabel = t("linkHelpGoogleTrends");
          const settingsLink = setUrl
            ? `<a href="${esc(setUrl)}" target="_parent">${esc(setLabel)}</a>`
            : esc(setLabel);
          const helpLink = helpUrl
            ? `<a href="${esc(helpUrl)}" target="_parent">${esc(helpLabel)}</a>`
            : esc(helpLabel);
          return t("helpKeywordsTrendIdxBodyStatic", {settingsLink, helpLink});
        })()]]
        : []),
      [t("colTargetPage"), t("helpKeywordsTargetPageBody")],
    ],
  };
  HELP.keywords_hub = {
    title: t("helpKeywordsHubSumTitle"),
    sub: t("helpKeywordsHubSumSub"),
    rows: [
      [t("helpKeyKeywordCount"), t("helpKeywordsHubSumCountBody")],
      [intentSum, t("helpKeywordsHubSumIntentBody", {intentLabel: intentSum})],
      [t("helpKeyTopPhrases"), t("helpKeywordsHubSumTopBody")],
      [t("helpKeyLangScore"), t("helpKeywordsHubSumScoreBody")],
    ],
  };
  el.innerHTML = `<div><h2>${t("tabKeywordOpportunities")} ${helpBtn("keywords")}</h2><p class="lede">${t("keywordsLede")}</p></div>
  ${tabNoteHTML("keywords")}
  ${recommendedPlanHTML("keywords", "keywords_do")}
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,250px),1fr))" id="kwSum"></div>
  <div class="panel"><div class="panel-h"><div><h3>${t("keywordsListTitle")} ${helpBtn("keywords_table")}</h3><p class="note">${t("keywordsListNote")}</p></div><div class="exp-row"><button type="button" class="btn" id="kCsv" title="${t("btnTitleExportCsvRows")}">${t("btnExportCsv")}</button><button type="button" class="btn" id="kCopy" title="${t("btnTitleCopyClipboard")}">${t("btnCopy")}</button></div></div>
      <div class="filters" style="margin:0 0 12px">
      <div class="seg" id="kL" aria-label="${t("ariaLanguage")}"><button data-v="all">${t("filterAll")}</button>${(() => {
        const fromKw = (kw || []).map(x => String(x.lang || "").toLowerCase()).filter(Boolean);
        const fromSite = (DATA.languages && Array.isArray(DATA.languages.codes)) ? DATA.languages.codes.map(c => String(c).toLowerCase()) : [];
        const codes = [...new Set([...fromSite, ...fromKw])].filter(Boolean);
        const order = codes.length ? codes : ["en"];
        return order.map(c => `<button data-v="${esc(c)}">${langBadgeInner(c)}</button>`).join("");
      })()}</div>
      <div class="seg" id="kR" aria-label="${t("ariaRankingStatus")}"><button data-v="all">${t("filterAll")}</button><button data-v="ranking">${t("filterAlreadyRanking", {n: fmt(nRank)})}</button><button data-v="new">${t("filterNotYetRanking")}</button></div>
      <div class="chk-filters" id="kH" role="group" aria-label="${hubAria}">${hubs.map(h => `<label class="chk"><input type="checkbox" value="${esc(h.key)}"> ${esc(h.label)}</label>`).join("")}</div>
      <div class="chk-filters" id="kI" role="group" aria-label="${t("ariaIntent")}"><label class="chk"><input type="checkbox" value="transactional"> ${esc(txLabel)}</label><label class="chk"><input type="checkbox" value="commercial"> ${esc(commLabel)}</label><label class="chk"><input type="checkbox" value="problem"> ${esc(probLabel)}</label><label class="chk"><input type="checkbox" value="generic"> ${t("filterGeneric")}</label><label class="chk"><input type="checkbox" value="informational"> ${t("filterInformational")}</label></div>
      ${geoBody ? `<label class="note" style="display:flex;gap:6px;align-items:center"><input type="checkbox" id="kG"> ${t("filterLocalGeo")}</label>` : ""}
      <input type="search" id="kS" placeholder="${t("placeholderSearchKeywords")}" aria-label="${t("ariaSearchKeywords")}">
    </div><div id="kT"></div></div>`;
  const INT = {transactional: "p-good", commercial: "p-info", problem: "p-warn", generic: "p-neutral", informational: "p-neutral"};
  const INTENT_KEY = {transactional: "intentTransactional", commercial: "intentCommercial", problem: "intentProblem", generic: "intentGeneric", informational: "intentInformational"};
  const cols = [{k: "kw", h: t("colKeyword"), cls: "q", f: x => `${esc(x.kw)}${x.pos ? ` <span class="chip you" title="${t("chipYouPosTitle")}">${t("chipYouPos", {n: x.pos})}</span>` : ""}`},
    {k: "opp", h: t("sevOpportunity"), f: x => `<div class="bar"><span style="width:${Math.max(4, x.opp)}px;background:var(${HUBC[x.hub]})"></span><b class="n" style="font-family:var(--f-mono)">${x.opp}</b></div>`},
    {k: "lang", h: t("colLang"), f: x => `<span class="chip">${langBadgeInner(x.lang)}</span>`}, {k: "hub", h: hubCol, f: x => esc(HUBL[x.hub] || x.hub)},
    {k: "intent", h: t("ariaIntent"), f: x => `<span class="pill ${INT[x.intent] || "p-neutral"}">${esc(t(INTENT_KEY[x.intent] || x.intent))}</span>`},
    {k: "sug", h: t("colAutocomplete"), n: 1, f: x => x.sug == null ? "–" : fmt(x.sug, 1)},
    ...(showTrends ? [{k: "tr", h: t("colTrendIdx"), n: 1, v: x => x.tr ?? -1, f: x => x.tr == null ? "–" : x.tr + (x.td ? `<span class="${x.td > 0 ? "up" : "down"}"> ${x.td > 0 ? "▲" : "▼"}</span>` : "")}] : []),
    {k: "target", h: t("colTargetPage"), nosort: 1, f: x => `<span class="chip">${esc(tp(x))}</span>`}];
  const tbl = table($("#kT"), cols, kw, {sort: "opp", limit: 300, tall: true});
  const geoMatch = (kw) => {
    if (!geoRe) return false;
    try { return geoRe.test(kw); } catch (e) { return false; }
  };
  const filt = () => kw.filter(x => (st.lang === "all" || x.lang === st.lang)
    && (!st.hubs.length || st.hubs.includes(x.hub))
    && (!st.intents.length || st.intents.includes(x.intent))
    && (st.rank === "all" || (st.rank === "ranking" ? !!x.pos : !x.pos))
    && (!st.s || x.kw.includes(st.s.toLowerCase()))
    && (!st.geo || !geoBody || geoMatch(x.kw)));
  const sum = rows => { $("#kwSum").innerHTML = hubs.map(h => { const r = rows.filter(x => x.hub === h.key); const top = r.slice().sort((a, b) => b.opp - a.opp).slice(0, 3);
    return `<div class="panel"><h3 style="display:flex;gap:8px;align-items:center"><i style="width:10px;height:10px;border-radius:2px;background:var(${HUBC[h.key]});display:inline-block"></i>${esc(h.label)} ${helpBtn("keywords_hub")}</h3><p class="note" style="margin:2px 0 8px">${t("keywordsSumLine", {n: fmt(r.length), tx: fmt(r.filter(x => x.intent === "transactional").length), intentLabel: intentSum})}</p>${top.map(x => `<div style="display:flex;justify-content:space-between;gap:8px;font-size:13px;padding:3px 0;border-top:1px solid var(--line)"><span>${esc(x.kw)}</span><span class="chip">${langBadgeInner(x.lang)} ${x.opp}</span></div>`).join("")}</div>`; }).join("");
    wireHelp($("#kwSum"));
  };

  /* Recommended Action Plan is rendered above; keyword list filters below. */
  const apply = () => { store.set("kwf", st); const r = filt(); tbl.set(r); sum(r);
    $("#kL").querySelectorAll("button").forEach(b => b.setAttribute("aria-pressed", b.dataset.v === st.lang));
    $("#kR").querySelectorAll("button").forEach(b => b.setAttribute("aria-pressed", b.dataset.v === st.rank));
    $("#kH").querySelectorAll("input").forEach(inp => { inp.checked = st.hubs.includes(inp.value); });
    $("#kI").querySelectorAll("input").forEach(inp => { inp.checked = st.intents.includes(inp.value); });
  };
  wireRecommendedPlan(el);
  $("#kL").onclick = e => { const b = e.target.closest("button"); if (b){ st.lang = b.dataset.v; apply(); } };
  $("#kR").onclick = e => { const b = e.target.closest("button"); if (b){ st.rank = b.dataset.v; apply(); } };
  $("#kH").onchange = () => { st.hubs = [...$("#kH").querySelectorAll("input:checked")].map(i => i.value); apply(); };
  $("#kI").onchange = () => { st.intents = [...$("#kI").querySelectorAll("input:checked")].map(i => i.value); apply(); };
  $("#kS").value = st.s;
  $("#kS").oninput = e => { st.s = e.target.value; apply(); };
  const kG = $("#kG");
  if (kG) { kG.checked = !!st.geo; kG.onchange = e => { st.geo = e.target.checked; apply(); }; }
  const CSVH = showTrends
    ? ["keyword", "lang", "hub", "intent", "opportunity", "autocomplete", "trend_index", "your_position", "gsc_impr_90d", "gsc_clicks_90d", "target_page"]
    : ["keyword", "lang", "hub", "intent", "opportunity", "autocomplete", "your_position", "gsc_impr_90d", "gsc_clicks_90d", "target_page"];
  const csvRows = () => filt().sort((a, b) => b.opp - a.opp).map(x => {
    const base = [x.kw, x.lang, HUBL[x.hub] || x.hub, x.intent, x.opp, x.sug != null ? x.sug.toFixed(1) : ""];
    if (showTrends) base.push(x.tr == null ? "" : x.tr);
    base.push(x.pos || "", x.gi != null ? x.gi : 0, x.gc != null ? x.gc : 0, tp(x));
    return base;
  });
  $("#kCsv").onclick = () => { const r = csvRows(); downloadCSV(exportFileName("keywords", "csv"), CSVH, r, PREFS.csv_delim); const b = $("#kCsv"); const o = b.textContent; b.textContent = t("btnExportedN", {n: r.length}); setTimeout(() => b.textContent = o, 2000); };
  $("#kCopy").onclick = async () => {
    const r = filt().sort((a, b) => b.opp - a.opp);
    const head = showTrends
      ? "keyword\tlang\thub\tintent\topportunity\tautocomplete\ttrend_index\tyour_position\tgsc_impr_90d\tgsc_clicks_90d\ttarget_page\n"
      : "keyword\tlang\thub\tintent\topportunity\tautocomplete\tyour_position\tgsc_impr_90d\tgsc_clicks_90d\ttarget_page\n";
    const tsv = head + r.map(x => {
      const cols = [x.kw, x.lang, HUBL[x.hub] || x.hub, x.intent, x.opp, x.sug != null ? x.sug.toFixed(1) : ""];
      if (showTrends) cols.push(x.tr == null ? "" : x.tr);
      cols.push(x.pos || "", x.gi != null ? x.gi : 0, x.gc != null ? x.gc : 0, tp(x));
      return cols.join("\t");
    }).join("\n");
    try { await navigator.clipboard.writeText(tsv); $("#kCopy").textContent = `${t("btnCopied")} ${r.length}`; } catch (e) { $("#kCopy").textContent = t("btnCopyBlocked"); } setTimeout(() => $("#kCopy").textContent = t("btnCopy"), 2500);
  };
  wireHelp(el);
  apply();
};

/* ---------- PAGES ---------- */
R.pages = el => {
  const P = DATA.pages;
  const shop = isProductSite();
  const svc = P.filter(p => isMoneyCls(p));
  const blog = P.filter(p => !isMoneyCls(p) && (p.cls === "blog" || p.cls === "archive"));
  const hobbyI = blog.filter(p => p.hobby).reduce((a, b) => a + b.i, 0), blogI = blog.reduce((a, b) => a + b.i, 0);
  const moneyBtn = shop ? t("filterProduct") : tk("filterService");
  const moneyImpr = shop ? t("pagesStatProductImpr") : tk("pagesStatServiceImpr");
  HELP.pages = {
    title: t("helpPagesTitle"),
    sub: t("helpPagesSub"),
    rows: [
      [t("colPage"), t("helpPagesPageBody")],
      [t("colType"), shop
        ? t("helpPagesTypeShop", {product: t("filterProduct"), blog: tk("filterBlog")})
        : tk("helpPagesTypeService", {service: tk("filterService"), blog: tk("filterBlog")})],
      [t("helpKeyImprPrev90d"), shop ? t("helpPagesImprPrevShop") : tk("helpPagesImprPrevService")],
      [t("helpKeyClicksPos"), t("helpPagesClicksPosBody")],
      [t("colTopNonBrandQuery"), t("helpPagesTopQueryBody")],
      [t("planWhatToDoSummary"), isPurchaseSite()
        ? t("helpPagesWhatToDoShop")
        : (isCatalogMode() ? t("helpPagesWhatToDoCatalog") : tk("helpPagesWhatToDoService"))],
    ],
  };
  HELP.pages_table = {
    title: t("helpPagesTableTitle"),
    sub: t("helpPagesTableSub"),
    rows: [
      [t("helpKeyFilters"), t("helpPagesTableFiltersBody", {filters: [t("filterAll"), moneyBtn, tk("filterBlog"), tk("filterHobbyist")].join(" / ")})],
      [t("helpKeySorting"), t("helpPagesTableSortingBody")],
      [t("helpKeyHobbyTag"), isPurchaseSite()
        ? t("helpPagesHobbyTagShop")
        : (isCatalogMode() ? t("helpPagesHobbyTagCatalog") : tk("helpPagesHobbyTagService"))],
    ],
  };
  const pagesRoute = isPurchaseSite()
    ? t("pagesLedeRouteShop")
    : (isCatalogMode() ? t("pagesLedeRouteCatalog") : tk("pagesLedeRouteService"));
  el.innerHTML = `<div><h2>${t("pagesTitle")} ${helpBtn("pages")}</h2><p class="lede">${t("pagesLedePrefix")} ${blogI ? t("pagesLedeBlogTraffic", {n: fmt(blogI)}) + " " : ""}${pagesRoute}</p></div>
  ${tabNoteHTML("pages")}
  ${recommendedPlanHTML("pages", "pages")}
  <div class="panel"><div class="stat-inline"><div><b>${fmt(blogI)}</b><span>${tk("pagesStatBlogImpr")}</span></div><div><b>${fmt(blogI ? Math.round(hobbyI / blogI * 100) : 0)}%</b><span>${tk("pagesStatHobbyistShare")}</span></div><div><b>${fmt(svc.reduce((a, b) => a + b.i, 0))}</b><span>${moneyImpr}</span></div><div><b>${fmt(P.length)}</b><span>${t("pagesStatSeenByGoogle")}</span></div></div></div>
  <div class="panel"><div class="panel-h tools"><h3>${t("pagesAllTitle")} ${helpBtn("pages_table")}</h3>${sourceBadge("gsc")}<div class="filters"><div class="seg" id="pF"><button data-v="all" aria-pressed="true">${t("filterAll")}</button><button data-v="service" aria-pressed="false">${moneyBtn}</button><button data-v="blog" aria-pressed="false">${tk("filterBlog")}</button><button data-v="hobby" aria-pressed="false">${tk("filterHobbyist")}</button><button data-v="decaying" aria-pressed="false">${t("filterDecaying")}</button><button data-v="rising" aria-pressed="false">${t("filterRising")}</button></div><input type="search" id="pS" placeholder="${t("placeholderFilterUrls")}" aria-label="${t("ariaFilterUrls")}"><div class="exp-row"><button type="button" class="btn" id="pPagesCsv" title="${t("btnTitleExportCsvRows")}">${t("btnExportCsv")}</button></div></div></div><div id="pT"></div></div>
  ${(DATA.cannibalisation && DATA.cannibalisation.length) ? `<div class="panel"><h3>${t("cannibalTitle")}</h3><div id="pCann" style="margin-top:10px"></div></div>` : ""}`;
  const typeLabel = x => {
    if (isMoneyCls(x)) return shop ? t("typeProduct") : tk("typeService");
    if (x.cls === "archive") return t("noteArchive");
    if (x.cls === "blog") return t("noteBlog");
    return x.cls;
  };
  const decSet = new Set((DATA.decaying_pages || []).map(x => pathKey(x.page)));
  const riseSet = new Set((DATA.rising_pages || []).map(x => pathKey(x.page)));
  const cols = [{k: "page", h: t("colPage"), cls: "q", f: x => `<code style="font:12px var(--f-mono)">${esc(x.page)}</code>${x.hobby ? ` <span class="chip hobby">${tk("chipHobby")}</span>` : ""}`},
    {k: "cls", h: t("colType"), f: x => `<span class="chip ${isMoneyCls(x) ? "buyer" : ""}">${esc(typeLabel(x))}</span>`},
    {k: "i", h: t("colImpr"), n: 1, f: x => fmt(x.i) + cipArrow(x.i, x.pi, true)},
    {k: "pi", h: t("colPrev90d"), n: 1, f: x => fmt(x.pi)},
    {k: "c", h: t("colClicks"), n: 1, f: x => fmt(x.c) + cipArrow(x.c, x.pc, true)},
    {k: "p", h: t("colPos"), n: 1, f: x => fmt(x.p) + cipArrow(x.p, x.pp, false)},
    {k: "top", h: t("colTopNonBrandQuery"), cls: "q"}];
  let f = "all"; const tbl = table($("#pT"), cols, P, {sort: "i", tall: true});
  const filtPages = () => {
    const s = $("#pS").value.toLowerCase();
    return P.filter(p => {
      if (s && !p.page.includes(s)) return false;
      if (f === "all") return true;
      if (f === "hobby") return p.hobby;
      if (f === "service") return isMoneyCls(p);
      if (f === "blog") return !isMoneyCls(p) && (p.cls === "blog" || p.cls === "archive");
      if (f === "decaying") return decSet.has(pathKey(p.page));
      if (f === "rising") return riseSet.has(pathKey(p.page));
      return p.cls === f;
    });
  };
  const apply = () => { tbl.set(filtPages()); };
  $("#pF").onclick = e => { const b = e.target.closest("button"); if (!b) return; f = b.dataset.v; $("#pF").querySelectorAll("button").forEach(x => x.setAttribute("aria-pressed", x === b)); apply(); };
  $("#pS").oninput = apply;
  const pCsvBtn = $("#pPagesCsv");
  if (pCsvBtn) pCsvBtn.onclick = () => {
    const rows = filtPages().map(x => [
      x.page, typeLabel(x), x.hobby ? 1 : 0, x.i, x.pi, x.c, x.p, x.top || "", x.hub ? (HUBL[x.hub] || x.hub) : "",
    ]);
    const headers = ["page", "type", "hobby", "impressions", "impressions_prev_90d", "clicks", "position", "top_nonbrand_query", "hub"];
    downloadCSV(exportFileName("content", "csv"), headers, rows, PREFS.csv_delim);
    const o = pCsvBtn.textContent; pCsvBtn.textContent = t("btnExportedN", {n: rows.length}); setTimeout(() => { pCsvBtn.textContent = o; }, 2000);
  };
  if ($("#pCann") && DATA.cannibalisation) {
    table($("#pCann"), [
      {k: "q", h: t("colQuery"), cls: "q"},
      {k: "pages", h: t("colPage"), f: x => (x.pages || []).map(p => `<span class="chip">${esc(p.page)} (${fmt(p.share * 100, 0)}%)</span>`).join(" ")},
      {k: "recommended_primary", h: t("colRankingPage"), f: x => `<span class="chip">${esc(x.recommended_primary || "")}</span>`},
    ], DATA.cannibalisation, {});
  }
  wireRecommendedPlan(el);
  wireHelp(el);
};

/* ---------- FUNNELS ---------- */
R.funnels = el => {
  const funnelsLede = isPurchaseSite() ? t("funnelsLedeShop") : (isCatalogMode() ? t("funnelsLedeCatalog") : tk("funnelsLedeService"));
  HELP.funnels = {
    title: t("helpFunnelsTitle"),
    sub: t("helpFunnelsSub"),
    rows: [
      [t("helpKeyWhatItShows"), isPurchaseSite() ? t("helpFunnelsWhatBodyShop") : (isCatalogMode() ? t("helpFunnelsWhatBodyCatalog") : tk("helpFunnelsWhatBodyService"))],
      [t("monthlyTitle"), t("monthlyLede")],
      [t("helpKeyPaths"), t("helpFunnelsPathsBody")],
    ],
  };
  HELP.funnel_step_impressions = {
    title: t("helpFunnelStepImpressionsTitle"),
    sub: t("helpFunnelStepImpressionsSub"),
    rows: [[t("helpKeyWhatItShows"), t("helpFunnelStepImpressionsBody")]],
  };
  HELP.funnel_step_clicks = {
    title: t("helpFunnelStepClicksTitle"),
    sub: t("helpFunnelStepClicksSub"),
    rows: [[t("helpKeyWhatItShows"), t("helpFunnelStepClicksBody")]],
  };
  HELP.funnel_step_sessions = {
    title: t("helpFunnelStepSessionsTitle"),
    sub: t("helpFunnelStepSessionsSub"),
    rows: [[t("helpKeyWhatItShows"), t("helpFunnelStepSessionsBody")]],
  };
  HELP.funnel_step_outcomes = {
    title: isPurchaseSite() ? t("helpFunnelStepOutcomesTitleShop") : tk("helpFunnelStepOutcomesTitle"),
    sub: isPurchaseSite() ? t("helpFunnelStepOutcomesSubShop") : tk("helpFunnelStepOutcomesSub"),
    rows: [[t("helpKeyWhatItShows"), isPurchaseSite() ? t("helpFunnelStepOutcomesBodyShop") : tk("helpFunnelStepOutcomesBody")]],
  };
  const funnelOpts = {
    title: t("funnelSiteTitle"),
    sitewide: true,
    outcomeLabel: isPurchaseSite() ? t("funnelStepPurchases") : tk("funnelStepOutcomes"),
    noOutcomesNote: isPurchaseSite() ? t("funnelNoPurchasesSite") : tk("funnelNoContactsSite"),
  };
  const siteFunnel = funnelChartHTML(DATA.funnel, funnelOpts);
  const pg = DATA.path_graph || {};
  const entries = pg.entries || [];
  const abandon = pg.abandon || [];
  const prox = DATA.conversion_proximity || [];
  const proxMode = DATA.proximity_mode || "";
  let pathFlow = "";
  if (DATA.path_edges_error) {
    pathFlow = `<div class="panel"><div class="panel-h"><h3>${t("funnelsPathFlowTitle")}</h3>${sourceBadge("ga")}</div><p class="note">${t("funnelsPathsError")}</p></div>`;
  } else if (entries.length) {
    pathFlow = pathwaysHTML(pg) || `<div class="panel"><div class="panel-h"><h3>${t("funnelsPathFlowTitle")}</h3>${sourceBadge("ga")}</div><p class="note">${t("funnelsNoNextHops")}</p></div>`;
  } else {
    pathFlow = `<div class="panel"><div class="panel-h"><h3>${t("funnelsPathFlowTitle")}</h3>${sourceBadge("ga")}</div><p class="note">${t("funnelsPathsPlaceholder")}</p></div>`;
  }
  // Leak list: exit rate = 1 - (onward sessions / incoming sessions).
  const bar = (pct, cls) => `<span class="mbar ${cls || ""}"><i style="width:${Math.max(2, Math.min(100, pct))}%"></i></span>`;
  let leakPanel = "";
  if (!DATA.path_edges_error && abandon.length) {
    const rows = abandon.map(a => {
      const ex = Math.max(0, Math.min(1, 1 - (a.ratio || 0))) * 100;
      return `<tr><td><code>${esc(a.page || "")}</code></td><td class="n">${fmt(a.sessions || 0)}</td><td class="n mcell">${bar(ex, "is-crit")}<b>${fmt(ex, 0)}%</b></td></tr>`;
    }).join("");
    leakPanel = `<div class="panel"><div class="panel-h"><div><h3>${t("funnelsAbandonTitle")}</h3><p class="note">${t("funnelsAbandonNote")}</p></div>${sourceBadge("ga")}</div><table><thead><tr><th>${t("colPage")}</th><th class="n">${t("colSessions")}</th><th class="n">${t("funnelsExitRate")}</th></tr></thead><tbody>${rows}</tbody></table></div>`;
  }
  let proxPanel = "";
  if (prox.length) {
    const max = Math.max(1, ...prox.map(p => p.to_target || p.sessions || 0));
    const proxRows = prox.map(p => { const v = p.to_target || p.sessions || 0; return `<tr><td><code>${esc(p.page || "")}</code></td><td class="n mcell">${bar(v / max * 100, "is-good")}<b>${fmt(v)}</b></td></tr>`; }).join("");
    const proxNote = proxMode === "events" ? t("funnelsProximityEventsNote") : t("funnelsProximityPathsNote");
    proxPanel = `<div class="panel"><div class="panel-h"><div><h3>${t("funnelsProximityTitle")}</h3><p class="note">${proxNote}</p></div>${sourceBadge("ga")}</div><table><thead><tr><th>${t("colPage")}</th><th class="n">${t("colSessions")}</th></tr></thead><tbody>${proxRows}</tbody></table></div>`;
  } else {
    proxPanel = `<div class="panel"><div class="panel-h"><h3>${t("funnelsProximityTitle")}</h3>${sourceBadge("ga")}</div><p class="note">${t("funnelsProximityPlaceholder")}</p></div>`;
  }
  const months = (DATA.monthly || []).slice(-12);
  const monthlyPanel = months.length
    ? `<div class="panel"><div class="panel-h"><div><h3>${t("monthlyTitle")}</h3><p class="note">${t("monthlyLede")}</p></div>${sourceBadge("gsc")}</div><div class="chart sm"><canvas id="fnM" role="img" aria-label="${esc(t("monthlyTitle"))}"></canvas></div></div>`
    : "";
  el.innerHTML = `<div><h2>${t("tabFunnels")} ${helpBtn("funnels")}</h2><p class="lede">${funnelsLede}</p></div>
  ${tabNoteHTML("funnels")}
  ${siteFunnel || `<div class="panel"><p class="note">${t("funnelsEmptyFunnel")}</p></div>`}
  ${monthlyPanel}
  ${pathFlow}
  <div class="grid g2 funnels-pair">${leakPanel || ""}${proxPanel}</div>`;
  const mc = $("#fnM");
  if (mc && typeof Chart !== "undefined") {
    const base = baseOpts();
    const c = new Chart(mc, {
      data: {labels: months.map(m => m.m || ""), datasets: [
        {type: "bar", label: t("colImpr"), data: months.map(m => m.i || 0), backgroundColor: cssv("--s1") + "aa", borderRadius: 4, yAxisID: "y", order: 2},
        {type: "line", label: t("colClicks"), data: months.map(m => m.c || 0), borderColor: cssv("--good"), backgroundColor: cssv("--good"), borderWidth: 2, pointRadius: 2.5, tension: .3, yAxisID: "y1", order: 1},
      ]},
      options: baseOpts({
        plugins: Object.assign({}, base.plugins, {legend: {display: true, position: "bottom", labels: {color: cssv("--ink-2"), boxWidth: 10, boxHeight: 10, font: {size: 11}}}}),
        scales: Object.assign({}, base.scales, {y1: Object.assign({}, base.scales.y, {position: "right", grid: {display: false}})}),
      }),
    });
    charts.push(c);
  }
  wireHelp(el);
};

/* ---------- SOURCES (tab id: geo) ---------- */
R.geo = el => {
  const spam = DATA.spam || [];
  HELP.geo = {
    title: t("helpAudienceTitle"),
    sub: t("helpAudienceSub"),
    rows: [
      [t("helpKeyChannelsSources"), t("helpTrackingChannelsBody")],
      [t("helpKeyWhereSearchersAre"), t("helpTrackingWhereBody")],
      [t("tabAiTraffic"), t("helpAiTrafficWhatBody") + " " + t("helpAiTrafficNotCitationsBody")],
    ],
  };
  // AI tools (referrals) — compact stat strip + table, or a one-line empty state.
  const rows = DATA.ai_sources || [];
  const totals = DATA.ai_totals || {};
  const body = rows.map(s => {
    const name = s.source || s.src || "";
    const sess = s.sessions != null ? s.sessions : (s.s || 0);
    const eng = s.engaged != null ? s.engaged : (s.e != null ? s.e : null);
    const ke = s.key_events != null ? s.key_events : (s.k != null ? s.k : null);
    const prior = s.prior != null ? s.prior : null;
    const dlt = prior !== null && prior !== undefined ? delta(sess, prior) : "";
    return `<tr><td>${esc(name)}</td><td class="n">${fmt(sess)}${dlt ? " " + dlt : ""}</td><td class="n">${eng != null ? fmt(eng) : "–"}</td><td class="n">${ke != null ? fmt(ke) : "–"}</td></tr>`;
  }).join("");
  const sessTot = totals.sessions != null ? totals.sessions : rows.reduce((a, s) => a + (Number(s.sessions != null ? s.sessions : s.s) || 0), 0);
  const engTot = totals.engaged != null ? totals.engaged : rows.reduce((a, s) => a + (Number(s.engaged != null ? s.engaged : s.e) || 0), 0);
  const keTot = totals.key_events != null ? totals.key_events : rows.reduce((a, s) => a + (Number(s.key_events != null ? s.key_events : s.k) || 0), 0);
  const aiPanel = `<div class="panel"><div class="panel-h"><div><h3>${t("aiTrafficPanelTitle")}</h3><p class="note">${t("aiTrafficLede")}</p></div>${sourceBadge("ga")}</div>
    ${rows.length || sessTot ? `<div class="stat-inline" style="margin:12px 0"><div><b>${fmt(sessTot)}</b><span>${t("colSessions")}</span>${totals.prior_sessions != null ? delta(sessTot, totals.prior_sessions) : ""}</div><div><b>${fmt(engTot)}</b><span>${t("colEngaged")}</span></div><div><b>${fmt(keTot)}</b><span>${t("colKeyEvents")}</span></div></div>` : ""}
    ${rows.length ? `<table><thead><tr><th>${t("colSource")}</th><th class="n">${t("colSessions")}</th><th class="n">${t("colEngaged")}</th><th class="n">${t("colKeyEvents")}</th></tr></thead><tbody>${body}</tbody></table>` : `<p class="note">${t("aiTrafficEmpty")}</p>`}</div>`;
  // Devices (GSC)
  const devices = (DATA.devices || []).map(d => {
    const name = d.device || d[0] || "";
    const i = d.i != null ? d.i : (d[2] != null ? d[2] : 0);
    const c = d.c != null ? d.c : (d[1] != null ? d[1] : 0);
    return `<tr><td>${esc(String(name).toLowerCase().replace(/^\w/, m => m.toUpperCase()))}</td><td class="n">${fmt(i)}</td><td class="n">${fmt(c)}</td></tr>`;
  }).join("");
  const devicesPanel = devices
    ? `<div class="panel"><div class="panel-h"><h3>${t("devicesTitle")}</h3>${sourceBadge("gsc")}</div><table><thead><tr><th></th><th class="n">${esc(t("colImpr"))}</th><th class="n">${esc(t("colClicks"))}</th></tr></thead><tbody>${devices}</tbody></table></div>`
    : "";
  el.innerHTML = `<div><h2>${t("tabAudience")} ${helpBtn("geo")}</h2><p class="lede">${t("audienceLede")}</p></div>
  ${tabNoteHTML("geo")}
  <div class="panel"><div class="panel-h"><h3>${t("trackingChannelsTitle")}</h3>${sourceBadge("ga")}</div><div id="auC" style="margin-top:8px"></div></div>
  <div class="grid g2">
    <div class="panel"><div class="panel-h"><h3>${t("trackingTopSourcesTitle")}</h3>${sourceBadge("ga")}</div><div id="auS" style="margin-top:8px"></div></div>
    <div class="panel"><div class="panel-h"><h3>${t("trackingWhereSearchers")}</h3>${sourceBadge("gsc")}</div><div id="auG" style="margin-top:8px"></div></div>
  </div>
  <div class="grid g2">${aiPanel}${devicesPanel}</div>`;
  table($("#auC"), [{k: "ch", h: t("colChannel")}, {k: "s", h: t("colSessions"), n: 1}, {k: t("chipSpam"), h: t("colOfWhichSpam"), n: 1, f: x => x.spam ? `<span class="down">${fmt(x.spam)}</span>` : "–"}, {k: "e", h: t("colEngaged"), n: 1}, {k: "k", h: t("colKeyEvents"), n: 1}], DATA.channels || [], {sort: "s"});
  table($("#auS"), [{k: "src", h: t("colSource"), f: x => esc(x.src) + (spam.some(s => s.src === x.src) ? ` <span class="chip hobby">${t("chipSpam")}</span>` : "")}, {k: "med", h: t("sevMedium")}, {k: "s", h: t("colSessions"), n: 1}, {k: "e", h: t("colEngaged"), n: 1}], DATA.sources || [], {sort: "s"});
  table($("#auG"), [
    {k: "country", h: t("colCountry"), f: x => `<span class="chip">${countryBadgeInner(x.country)}</span>`},
    {k: "i", h: t("colImpr"), n: 1, f: x => fmt(x.i) + cipArrow(x.i, x.pi, true)},
    {k: "c", h: t("colClicks"), n: 1, f: x => fmt(x.c) + cipArrow(x.c, x.pc, true)},
    {k: "p", h: t("colPos"), n: 1, f: x => fmt(x.p) + cipArrow(x.p, x.pp, false)},
  ], DATA.gsc_countries || [], {sort: "i"});
  wireHelp(el);
};

/* ---------- SALES (purchase sites) ---------- */
R.sales = el => {
  if (!isPurchaseSite()) {
    el.innerHTML = `<div><h2>${t("tabSales")}</h2><p class="lede">${t("salesEmptyNotPurchase")}</p></div>`;
    return;
  }
  const S = DATA.sales || null;
  const cur = (S && S.currency) || "";
  const money = (n) => fmtMoney(n, cur);
  let emptyMsg = "";
  if (!S || (!S.last28 && !(S.top_products_l28 || []).length && !(S.daily || []).length)) {
    emptyMsg = t("salesEmptyRefresh");
  } else if (S.source === "empty_import" || S.error) {
    emptyMsg = t("salesEmptyImport");
  }
  const l28 = (S && S.last28) || {};
  const p28 = (S && S.prev28) || {};
  const sparkVals = (S && Array.isArray(S.daily) ? S.daily : []).map(d => Number(d.net) || 0);
  const kpiStrip = `<div class="stat-inline" style="margin:12px 0">
    <div><b>${money(l28.net != null ? l28.net : S && S.ga4_revenue_l28)}</b><span>${t("salesNetRevenue")}</span>${p28.net != null ? delta(l28.net, p28.net) : ""}</div>
    <div><b>${fmt(l28.orders != null ? l28.orders : S && S.orders_l28)}</b><span>${t("salesOrders")}</span>${p28.orders != null ? delta(l28.orders, p28.orders) : ""}</div>
    <div><b>${money(l28.aov)}</b><span>${t("salesAov")}</span>${p28.aov != null ? delta(l28.aov, p28.aov) : ""}</div>
  </div>`;
  const prodCols = [
    {k: "name", h: t("colProduct"), f: r => {
      const label = esc(r.name || ("#" + (r.id || "")));
      return r.path ? `<a href="${esc(pageViewUrl(r.path) || r.path)}" target="_blank" rel="noopener">${label}</a>` : label;
    }},
    {k: "qty", h: t("colQty"), n: true},
    {k: "net", h: t("colNet"), n: true, f: r => money(r.net)},
  ];
  const catCols = [
    {k: "name", h: t("colCategory"), f: r => {
      const label = esc(r.name || ("#" + (r.id || "")));
      return r.path ? `<a href="${esc(pageViewUrl(r.path) || r.path)}" target="_blank" rel="noopener">${label}</a>` : label;
    }},
    {k: "qty", h: t("colQty"), n: true},
    {k: "net", h: t("colNet"), n: true, f: r => money(r.net)},
  ];
  const countryCols = [
    {k: "country", h: t("colCountry"), f: r => `<span class="chip">${countryBadgeInner(r.country || r.code || "")}</span>`},
    {k: "orders", h: t("salesOrders"), n: true},
    {k: "net", h: t("colNet"), n: true, f: r => money(r.net)},
  ];
  el.innerHTML = `<div><h2>${t("tabSales")} ${helpBtn("sales")}</h2><p class="lede">${t("salesLede")}</p></div>
  ${tabNoteHTML("sales")}
  ${emptyMsg ? `<div class="panel"><p class="note">${esc(emptyMsg)}</p></div>` : ""}
  <div class="panel"><div class="panel-h"><h3>${t("salesOverviewTitle")}</h3></div>${kpiStrip}${sparkVals.length > 1 ? `<canvas id="salesSpark" height="60" aria-label="${t("salesRevenueTrend")}"></canvas>` : ""}</div>
  <div class="grid g2">
    <div class="panel"><div class="panel-h"><h3>${t("salesTopProducts")}</h3></div><div id="salesTopP"></div></div>
    <div class="panel"><div class="panel-h"><h3>${t("salesLowProducts")}</h3></div><div id="salesLowP"></div></div>
  </div>
  <div class="grid g2">
    <div class="panel"><div class="panel-h"><h3>${t("salesTopCategories")}</h3></div><div id="salesCats"></div></div>
    <div class="panel"><div class="panel-h"><h3>${t("salesCountriesTitle")} ${helpBtn("sales_countries")}</h3><p class="note">${t("salesCountriesSub")}</p></div><div id="salesCountries"></div></div>
  </div>
  <div id="salesAskBox"></div>`;
  if (sparkVals.length > 1) spark($("#salesSpark"), sparkVals, "--c1");
  table($("#salesTopP"), prodCols, (S && S.top_products_l28) || [], {limit: 10, nofooter: true});
  table($("#salesLowP"), prodCols, (S && S.low_products_l28) || [], {limit: 10, nofooter: true});
  table($("#salesCats"), catCols, (S && S.top_categories_l28) || [], {limit: 10, nofooter: true});
  table($("#salesCountries"), countryCols, (S && S.countries_l28) || [], {limit: 10, nofooter: true});
  renderSalesAskBox($("#salesAskBox"), S);
};

/** Grounded Ask suggestions for the Sales tab (prefer woo tops; else hubs / countries). */
function salesAskSuggestions(S){
  const out = [];
  const cats = (S && Array.isArray(S.top_categories_l28) ? S.top_categories_l28 : []).filter(r => r && (r.name || r.path));
  const hubs = (DATA.hubs || []).filter(h => h && h.key !== "home" && h.label);
  const ship = (S && Array.isArray(S.countries_l28) ? S.countries_l28 : []).filter(r => r && (r.country || r.code));
  const gscC = (DATA.gsc_countries || []).filter(r => r && r.country);
  const catName = cats.length ? String(cats[0].name || cats[0].path) : (hubs.length ? String(hubs[0].label) : "");
  if (catName) {
    out.push({
      q: t("salesAskCatQ", {cat: catName}),
      label: t("salesAskCatLabel", {cat: catName}),
    });
  }
  // Shipping copy only for Woo shipping countries; GSC searchers get separate search-demand copy.
  if (ship.length) {
    const cc = String(ship[0].country || ship[0].code).toUpperCase();
    out.push({
      q: t("salesAskCountryQ", {country: cc}),
      label: t("salesAskCountryLabel", {country: cc}),
    });
  } else if (gscC.length) {
    const cc = String(gscC[0].country).toUpperCase();
    out.push({
      q: t("salesAskSearchCountryQ", {country: cc}),
      label: t("salesAskSearchCountryLabel", {country: cc}),
    });
  }
  if (out.length) {
    out.push({
      q: t("salesAskCompetitorQ"),
      label: t("salesAskCompetitorLabel"),
    });
  }
  return out.slice(0, 3);
}
function openAskFromDashboard(prefill){
  const text = String(prefill || "").replace(/\s+/g, " ").trim().slice(0, 500);
  try {
    window.parent.postMessage({ type: "sgc-ask-open", prefill: text }, window.location.origin);
  } catch (e) { /* parent may be unavailable in standalone */ }
}
function renderSalesAskBox(el, S){
  if (!el) return;
  const items = salesAskSuggestions(S);
  if (!items.length) {
    el.innerHTML = "";
    return;
  }
  el.innerHTML = `<div class="panel"><div class="panel-h"><h3>${t("salesAskTitle")}</h3><p class="note">${t("salesAskLede")}</p></div>
    <div class="chk-filters" style="margin-top:8px" role="group" aria-label="${t("salesAskTitle")}">${items.map((it, i) =>
      `<button type="button" class="btn" data-sales-ask="${i}">${esc(it.label)}</button>`
    ).join("")}</div></div>`;
  el.querySelectorAll("[data-sales-ask]").forEach(btn => {
    btn.onclick = () => {
      const i = Number(btn.getAttribute("data-sales-ask"));
      if (!Number.isFinite(i) || !items[i]) return;
      openAskFromDashboard(items[i].q);
    };
  });
}

/* ---------- TRACKING ---------- */
R.tracking = el => {
  const spam = DATA.spam, tot = DATA.sources.reduce((a, b) => a + b.s, 0);
  const shop = isPurchaseSite();
  const outTitle = t("trackingGa4EventsTitle");
  const outEmpty = shop
    ? `${t("trackingEmptyPurchases")}`
    : `${t("trackingEmptyLeads")}`;
  HELP.tracking_out_events = {
    title: outTitle,
    sub: t("helpTrackingOutEventsSub"),
    rows: [
      [t("helpKeyWhatItShows"), shop ? t("helpTrackingPurchaseOutEventsWhat") : t("helpTrackingLeadOutEventsWhat")],
      [t("helpKeyTestExclusions"), shop ? t("helpTrackingOutEventsMinusShop") : t("helpTrackingOutEventsMinusService")],
      [t("ga4CustomEvent"), t("helpTrackingCustomChipBody")],
    ],
  };
  HELP.tracking = {
    title: t("helpTrackingTitle"),
    sub: shop
      ? t("helpTrackingSubShop")
      : (isCatalogMode() ? t("helpTrackingSubCatalog") : tk("helpTrackingSubService")),
    rows: [
      [shop ? t("helpKeyPurchaseEvents") : t("helpKeyLeadEvents"), shop
        ? t("helpTrackingPurchaseEventsBody")
        : t("helpTrackingLeadEventsBodyLeadsOnly")],
      [t("trackingReferralSpamTitle"), t("helpTrackingSpamBody")],
      [t("trackingDeadPathsTitle"), t("helpTrackingDeadPathsBody")],
      [t("planWhatToDoSummary"), shop
        ? t("helpTrackingWhatToDoShop")
        : (isCatalogMode() ? t("helpTrackingWhatToDoCatalog") : tk("helpTrackingWhatToDoService"))],
    ],
  };
  const leadKind = shop ? "purchases" : "leads";
  const leadRows = leadEventsData();
  const detailedNames = {};
  leadRows.forEach((r) => {
    const p = parseLeadEventRow(r);
    if (p && p.ev) detailedNames[p.ev.toLowerCase()] = true;
  });
  // Outcome rows (page + date) first, then other GA4 aggregates not already broken out.
  const otherGa = (DATA.events_ga || []).filter((e) => !detailedNames[String(e.ev || "").toLowerCase()]);
  const formatExclCount = (raw, excl) => {
    const net = Math.max(0, raw - excl);
    if (excl > 0) {
      return `${fmt(raw)} <span class="down" title="${esc(t("kpiExclCountTitle"))}">(−${fmt(excl)})</span> · <b>${fmt(net)}</b>`;
    }
    return fmt(raw);
  };
  const leadRowsHtml = leadRows.map((r, i) => {
    const parsed = parseLeadEventRow(r);
    const ev = parsed ? parsed.ev : String(r[0] || "");
    const raw = parsed ? parsed.count : (r[2] != null ? Number(r[2]) : 0);
    const exclAmt = parsed ? kpiLeadRowExcludedAmount(parsed, leadKind) : 0;
    const net = Math.max(0, raw - exclAmt);
    const label = formatGa4EventChips(ev, exclAmt > 0);
    const minus = hasSgc
      ? `<button type="button" class="btn-quiet sgc-kpi-excl-minus" data-i="${i}" ${net < 1 ? "disabled" : ""} title="${esc(net < 1 ? t("kpiExclMinusDisabledTitle") : t("kpiExclMinusTitle"))}" aria-label="${esc(t("kpiExclMinusAria"))}">−</button>`
      : "";
    const dateCell = parsed && parsed.date ? esc(parsed.date) : "–";
    const pathCell = parsed ? esc(parsed.path) : esc(r[1]);
    return `<tr><td>${label}</td><td>${pathCell}</td><td>${dateCell}</td><td class="n">${formatExclCount(raw, exclAmt)} ${minus}</td></tr>`;
  }).join("");
  const otherRowsHtml = otherGa.map((e) => {
    const n = Number(e.n) || 0;
    const k = Number(e.k) || 0;
    return `<tr><td>${formatGa4EventChips(e.ev, false)}</td><td>–</td><td>–</td><td class="n">${fmt(n)}${k ? ` <span class="note">(${fmt(k)} ${esc(t("colKeyEvents"))})</span>` : ""}</td></tr>`;
  }).join("");
  const hasAnyEvents = leadRows.length || otherGa.length;
  const trackingOk = leadRows.length > 0;
  const spamPanel = `<div class="panel" style="margin-top:8px"><div class="panel-h"><h3>${t("trackingReferralSpamTitle")}</h3><div class="panel-h-end">${sourceBadge("ga")}<span class="pill ${DATA.spam_acknowledged ? "p-good" : (spam.length ? "p-crit" : "p-good")}">${DATA.spam_acknowledged ? t("statusHandled") : (spam.length ? t("statusPolluted") : t("statusClean"))}</span></div></div>
    ${DATA.spam_acknowledged ? `<p>${t("trackingSpamHandledBody")}</p>` : (spam.length ? `<p>${t("trackingSpamPollutedBody", {spam: fmt(spam.reduce((a, b) => a + b.s, 0)), tot: fmt(tot), domains: spam.map(s => `<code>${esc(s.src)}</code>`).join(", ")})}</p>` : `<p>${t("trackingNoSpam")}</p>`)}</div>`;
  const deadRaw = Array.isArray(DATA.dead_paths) ? DATA.dead_paths.slice() : [];
  const probeRe = /wp-login|xmlrpc|\.env|phpmyadmin|wp-config|\.git|\.well-known|cgi-bin/i;
  deadRaw.sort((a, b) => {
    const ap = probeRe.test(String(a.page || "")) ? 1 : 0;
    const bp = probeRe.test(String(b.page || "")) ? 1 : 0;
    if (ap !== bp) return ap - bp;
    return (Number(b.sessions) || 0) - (Number(a.sessions) || 0);
  });
  const deadRows = deadRaw.map(d => `<tr><td><code>${esc(d.page || "")}</code></td><td class="n">${fmt(d.sessions || 0)}</td></tr>`).join("");
  const deadPanel = `<div class="panel" style="margin-top:8px"><div class="panel-h tools"><h3>${t("trackingDeadPathsTitle")}</h3><div class="panel-h-end">${sourceBadge("ga")}${deadRaw.length ? `<button type="button" class="btn" id="deadCsv" title="${t("btnTitleExportCsvRows")}">${t("trackingDeadPathsCsv")}</button>` : ""}</div></div>
    <p class="note">${t("trackingDeadPathsLede")}</p>
    ${deadRaw.length ? `<table><thead><tr><th>${t("colPage")}</th><th class="n">${t("colSessions")}</th></tr></thead><tbody>${deadRows}</tbody></table>` : `<p class="note">${t("trackingDeadPathsEmpty")}</p>`}</div>`;
  const checkMeta = (code) => {
    if (code === "zero_outcomes") {
      if (shop) {
        return { title: t("check_zero_outcomes_title_shop"), fix: t("check_zero_outcomes_fix_shop") };
      }
      if (isCatalogMode()) {
        return { title: t("check_zero_outcomes_title_catalog"), fix: t("check_zero_outcomes_fix_catalog") };
      }
      return { title: tk("check_zero_outcomes_title_service"), fix: tk("check_zero_outcomes_fix_service") };
    }
    const title = t("check_" + code + "_title");
    const fix = t("check_" + code + "_fix");
    return {
      title: title && title !== ("check_" + code + "_title") ? title : code,
      fix: fix && fix !== ("check_" + code + "_fix") ? fix : "",
    };
  };
  const checkList = DATA.tracking_checks || [];
  HELP.tracking_checklist = {
    title: t("trackingChecklistTitle"),
    sub: t("helpTrackingChecklistSub"),
    rows: checkList.map(c => {
      const code = c.code || "";
      const m = checkMeta(code);
      const body = m.fix ? m.fix : t("helpTrackingChecklistFallback");
      return [m.title, body];
    }),
  };
  const checkRows = checkList.map(c => {
    const sev = c.severity || "warn";
    const pill = sev === "ok" ? "p-good" : (sev === "bad" ? "p-crit" : "p-warn");
    const sevLabel = sev === "ok" ? (SEVL.good || t("sevOpportunity"))
      : (sev === "bad" ? (SEVL.crit || t("sevCritical")) : (SEVL.warn || t("sevWatch")));
    const m = checkMeta(c.code || "");
    const fixLine = m.fix ? `<span class="note check-fix">${esc(m.fix)}</span>` : "";
    // One content cell (title+fix) so the note never lands in the pill column and stretches it.
    return `<li><span class="pill ${pill}">${esc(sevLabel)}</span><span class="check-body"><span class="check-title">${esc(m.title)}</span>${fixLine}</span></li>`;
  }).join("");
  const checklist = checkRows
    ? `<div class="panel"><h3>${t("trackingChecklistTitle")} ${helpBtn("tracking_checklist")}</h3><ul class="verdict">${checkRows}</ul></div>`
    : "";
  const smaps = (DATA.sitemaps || []).map(s => {
    const path = s.path || s[0] || "";
    const err = s.errors != null ? s.errors : 0;
    const warn = s.warnings != null ? s.warnings : 0;
    return `<tr><td><code>${esc(path)}</code></td><td class="n">${fmt(err)}</td><td class="n">${fmt(warn)}</td></tr>`;
  }).join("");
  const sitemapsPanel = smaps
    ? `<div class="panel"><div class="panel-h"><h3>${t("sitemapsTitle")}</h3>${sourceBadge("gsc")}</div><table><thead><tr><th></th><th class="n">${esc(t("colErrors"))}</th><th class="n">${esc(t("colWarnings"))}</th></tr></thead><tbody>${smaps}</tbody></table></div>`
    : "";
  const trackingLede = shop
    ? t("trackingLedeShop")
    : (isCatalogMode() ? t("trackingLedeCatalog") : tk("trackingLedeService"));
  el.innerHTML = `<div><h2>${t("tabTrackingHealth")} ${helpBtn("tracking")}</h2><p class="lede">${trackingLede}</p></div>
  ${tabNoteHTML("tracking")}
  ${checklist}
  <div class="grid g2">
    <div class="panel"><div class="panel-h"><h3>${outTitle} ${helpBtn("tracking_out_events")}</h3><div class="panel-h-end">${sourceBadge("ga")}<span class="pill ${trackingOk ? "p-good" : "p-crit"}">${trackingOk ? t("kindTracking") : t("statusNotTracking")}</span></div></div>
      ${hasAnyEvents ? `<table><thead><tr><th>${esc(t("colEvent"))}</th><th>${esc(t("colPage"))}</th><th>${esc(t("colDate"))}</th><th class="n">${esc(t("colCount"))}</th></tr></thead><tbody>${leadRowsHtml}${otherRowsHtml}</tbody></table>` :
      `<p>${outEmpty}</p>${DATA.ga_errors && DATA.ga_errors.length ? `<p class="note">${t("trackingGa4ErrorsPrefix")} ${DATA.ga_errors.map(esc).join("; ")}</p>` : ""}`}</div>
    <div>${spamPanel}${deadPanel}${sitemapsPanel}</div>
  </div>`;
  const deadCsvBtn = $("#deadCsv");
  if (deadCsvBtn) deadCsvBtn.onclick = () => {
    const rows = deadRaw.map(d => [d.page || "", d.sessions || 0]);
    downloadCSV(exportFileName("dead-paths", "csv"), [t("colPage"), t("colSessions")], rows, PREFS.csv_delim);
    const o = deadCsvBtn.textContent; deadCsvBtn.textContent = t("btnExportedN", {n: rows.length}); setTimeout(() => { deadCsvBtn.textContent = o; }, 2000);
  };
  el.querySelectorAll(".sgc-kpi-excl-minus").forEach((btn) => {
    btn.onclick = () => {
      if (btn.disabled) return;
      const i = parseInt(btn.getAttribute("data-i"), 10);
      const row = leadRows[i];
      if (!row) return;
      const parsed = parseLeadEventRow(row);
      if (!parsed) return;
      const exclAmt = kpiLeadRowExcludedAmount(parsed, leadKind);
      const remaining = Math.max(0, parsed.count - exclAmt);
      if (remaining < 1) return;
      const from = parsed.date || daysAgoUTC(90);
      const to = parsed.date || ymdUTC(new Date());
      saveKpiExclusionFromModal({
        kind: shop ? "purchases" : "leads",
        from,
        to,
        count: remaining,
        events: parsed.ev,
        pages: parsed.path,
        reason: "",
      });
    };
  });
  wireHelp(el);
};

/* ---------- PLAN ---------- */
R.plan = el => {
  // Persist Done map only (SGC.done / localStorage). Plan status===done is display-only, do not seed bool true (that wiped ship dates on persist).
  const done = PLAN_STATE.done;
  const ignored = PLAN_STATE.ignored;
  const IMPACT_SECTIONS = [
    ["Critical", t("planImpactDoThisFirst")],
    ["High", t("planImpactHighValue")],
    ["Medium", t("planImpactWorthDoing")],
    ["Low", t("planImpactNiceToHave")],
  ];
  const AREA_ENUM = ["Content", "Technical", "Conversion", "Tracking", "Off-site", "Local", "Other"];
  const AREA_LABEL = {
    Content: t("tabContent"), Technical: t("kindTechnical"), Conversion: t("kindConversion"),
    Tracking: t("kindTracking"), "Off-site": t("areaOffSite"), Local: t("areaLocal"), Other: t("areaOther"),
  };
  const areaCat = a => {
    const raw = String(a || "").trim();
    if (AREA_ENUM.includes(raw)) return raw;
    const key = raw.toLowerCase().replace(/\s+/g, " ");
    const aliases = {
      "off-page": "Off-site", offpage: "Off-site", "off page": "Off-site", "off site": "Off-site",
      "on-page": "Content", onpage: "Content", "on page": "Content",
      "internal links": "Content", "internal link": "Content",
      measure: "Tracking",
    };
    return aliases[key] || "Other";
  };
  const areaChipClass = a => "area-" + areaCat(a).toLowerCase().replace(/\s+/g, "-");
  const areaChipHTML = a => { const cat = areaCat(a); return `<span class="chip ${areaChipClass(cat)}">${esc(AREA_LABEL[cat] || cat)}</span>`; };
  let view = "todo";   // todo | done | ignored | all
  let areas = [];      // [] = all categories; else selected AREA_ENUM values
  const isDoneTick = task => !ignored[task.id] && (!!done[task.id] || task.status === "done");
  const stOf = task => ignored[task.id] ? "ignored" : isDoneTick(task) ? "done" : "todo";
  const matchFilters = task => (view === "all" || stOf(task) === view) && (!areas.length || areas.includes(areaCat(task.area)));
  const impactOf = task => (task.impact && IMP[task.impact] !== undefined) ? task.impact : "Medium";
  const draw = () => {
    const cnt = { todo: 0, done: 0, ignored: 0 }; DATA.plan.forEach(t => cnt[stOf(t)]++);
    const presentAreas = [];
    AREA_ENUM.forEach(a => { if (DATA.plan.some(t => areaCat(t.area) === a)) presentAreas.push(a); });
    areas = areas.filter(a => presentAreas.includes(a));
    const actionable = DATA.plan.filter(t => !ignored[t.id]);
    const n = actionable.filter(t => isDoneTick(t)).length, tot = actionable.length || 1, nIgn = DATA.plan.length - actionable.length;
    const catChk = presentAreas.length
      ? `<div class="chk-filters" id="pA" role="group" aria-label="${t("ariaFilterByCategory")}">${presentAreas.map(a => `<label class="chk"><input type="checkbox" value="${esc(a)}"${areas.includes(a) ? " checked" : ""}> ${esc(AREA_LABEL[a] || a)}</label>`).join("")}</div>`
      : "";
    const sectionsHtml = IMPACT_SECTIONS.map(([imp, title]) => {
      const rows = DATA.plan.filter(task => impactOf(task) === imp && matchFilters(task));
      if (!rows.length) return "";
      return `<div class="plan-phase"><h3 style="margin-top:6px">${esc(title)}</h3>${rows.map(task => {
        const ign = ignored[task.id], isDone = isDoneTick(task), reason = ign && ign.reason ? ign.reason : "";
        const doneTick = done[task.id];
        const doneNote = isDone && doneTick && typeof doneTick === "object" && doneTick.note ? doneTick.note : "";
        const statusPill = ign ? `<span class="pill p-neutral">${t("statusWontDo")}</span>` : isDone ? `<span class="pill p-good">${t("overviewShipped")}</span>` : task.status === "partial" ? `<span class="pill p-info">${t("statusInProgress")}</span>` : "";
        let actions = "";
        if (ign) {
          actions = `<button type="button" class="btn-quiet" data-undo-ign="${task.id}">${t("btnUndo")}</button>`;
        } else if (isDone) {
          actions = `<button type="button" class="btn-quiet" data-undo-done="${task.id}">${t("btnUndo")}</button>`;
        } else {
          actions = `<button type="button" class="btn-quiet" data-done="${task.id}">${t("btnDone")}</button><button type="button" class="btn-quiet" data-ignore="${task.id}">${t("btnIgnore")}</button>`;
        }
        const noteHtml = reason
          ? `<div class="note" style="margin-top:6px">${t("filterIgnored")}: ${esc(reason)}</div>`
          : (doneNote ? `<div class="note" style="margin-top:6px">${t("planDoneNote")}: ${esc(doneNote)}</div>` : "");
        return `<div class="task ${isDone ? "done" : ""} ${ign ? "ignored" : ""}" data-id="${task.id}">
        <div><div class="tt">${esc(task.task)}</div><div class="tm">${areaChipHTML(task.area)}${planMetaHTML(task)}</div>${detailHTML(task)}${noteHtml}</div>
        <div class="task-side">${statusPill}${actions}</div>
      </div>`;
      }).join("")}</div>`;
    }).join("") || `<p class="note">${t("emptyNothingHere")}${view === "todo" && !areas.length ? t("emptyEveryDoneOrIgnored") : "."}</p>`;
    el.innerHTML = `<div><h2>${t("tabActionPlan")}</h2><p class="lede">${t("planLedeGrouped")} ${DATA.ai ? t("planLedeUpdatedAi", {when: esc(DATA.ai.generated)}) : t("planLedeRegenerate")}${DATA.ai && DATA.ai.incomplete ? ` <strong>${t("planLedeIncomplete")}</strong>${DATA.ai.incomplete_parts && DATA.ai.incomplete_parts.includes("plan") ? " " + t("planLedeIncompletePlan") : ""}. ${t("planLedeIncompleteRegen")}` : ""} ${t("planLedeMarkDone", {where: hasSgc ? t("planSavedOnSite") : t("planSavedInBrowser")})}</p></div>
    ${tabNoteHTML("plan")}
    <div class="panel"><div class="panel-h"><h3>${t("planProgressTitle", {n, total: actionable.length})}</h3><span class="note">${Math.round(n / tot * 100)}%${nIgn ? ` · ${t("planIgnoredCount", {n: nIgn})}` : ""}</span></div><div class="progress"><span style="width:${n / tot * 100}%"></span></div></div>
    <div class="filters"><div class="seg" role="group" aria-label="${t("ariaFilterTasks")}">${[["todo", t("filterToDo"), cnt.todo], ["done", t("btnDone"), cnt.done], ["ignored", t("filterIgnored"), cnt.ignored], ["all", t("filterAll"), DATA.plan.length]].map(([k, l, c]) => `<button type="button" data-view="${k}" aria-pressed="${view === k}">${l} · ${c}</button>`).join("")}</div>${catChk}<div class="exp-row"><button type="button" class="btn" id="pCsv" title="${t("btnTitleExportCsvTasks")}">${t("btnExportCsv")}</button><button type="button" class="btn" id="pPrint" title="${t("btnTitlePrintPdf")}">${t("btnPrintPdf")}</button></div></div>
    ${sectionsHtml}`;
    el.querySelectorAll("[data-view]").forEach(b => b.onclick = () => { view = b.dataset.view; draw(); });
    const pA = $("#pA");
    if (pA) pA.onchange = () => { areas = [...pA.querySelectorAll("input:checked")].map(i => i.value); draw(); };
    wirePlanActions(el);
    const planCsvHeaders = ["id", "phase", "area", "kind", "task", "impact", "status", "page", "done_at", "done_note", "ignore_reason", "current", "suggested", "evidence"];
    const planCsvRows = () => DATA.plan.filter(matchFilters).map(t => {
      const ign = ignored[t.id], tick = done[t.id], st = stOf(t);
      let doneAt = "", doneNote = "";
      if (tick && typeof tick === "object") {
        if (tick.at) doneAt = tick.at;
        if (tick.note) doneNote = tick.note;
      }
      return [t.id || "", t.phase || "", t.area || "", t.kind || "", t.task || "", t.impact || "", st, t.page || "", doneAt, doneNote, (ign && ign.reason) ? ign.reason : "", t.current || "", t.suggested || "", t.evidence || ""];
    });
    const pCsv = $("#pCsv");
    if (pCsv) pCsv.onclick = () => {
      const r = planCsvRows();
      downloadCSV(exportFileName("action-plan", "csv"), planCsvHeaders, r, PREFS.csv_delim);
      const o = pCsv.textContent; pCsv.textContent = t("btnExportedN", {n: r.length}); setTimeout(() => pCsv.textContent = o, 2000);
    };
    const pPrint = $("#pPrint");
    if (pPrint) pPrint.onclick = () => {
      el.querySelectorAll("details.task-more").forEach(d => { d.open = true; });
      window.print();
    };
    wireCopy(el);
  };
  planRedraw = draw;
  draw();
};

const startTab = (() => {
  const fromHash = resolveTab((location.hash || "").slice(1));
  if (validTab(fromHash)) return fromHash;
  const fromStore = resolveTab(store.get("tab"));
  return validTab(fromStore) ? fromStore : "overview";
})();
show(startTab);
window.addEventListener("hashchange", () => {
  const id = resolveTab((location.hash || "").slice(1));
  if (validTab(id)) show(id);
});
matchMedia("(prefers-color-scheme: dark)").addEventListener("change", () => location.reload());
new MutationObserver(() => { Object.keys(rendered).forEach(k => delete rendered[k]); charts.splice(0).forEach(c => c.destroy()); document.querySelectorAll("section.tab").forEach(s => s.innerHTML = ""); show(validTab(store.get("tab")) ? store.get("tab") : "overview"); }).observe(document.documentElement, {attributes: true, attributeFilter: ["data-theme"]});
