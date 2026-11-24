/* Growth Console admin: job runner UI, Ask AI, settings helpers. */
(function () {
  "use strict";
  const A = window.SGCA || {};
  const I18N = A.i18n || {};
  const t = (k, fallback) => (I18N[k] != null && I18N[k] !== "" ? String(I18N[k]) : fallback);
  const $ = (s, r = document) => r.querySelector(s);
  const tf = (k, fallback, ...a) => { let i = 0; return t(k, fallback).replace(/%(?:(\d+)\$)?s/g, (m, n) => String(a[n ? n - 1 : i++] ?? "")); };
  const esc = s => String(s ?? "").replace(/[&<>"]/g, c => ({"&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;"}[c]));
  const scrubHttpBody = (status, text) => {
    let s = String(text || "");
    s = s.replace(/<script[\s\S]*?<\/script>/gi, " ").replace(/<style[\s\S]*?<\/style>/gi, " ");
    s = s.replace(/<[^>]+>/g, " ").replace(/\s+/g, " ").trim();
    const known = s.match(/\b(503 Service Unavailable|502 Bad Gateway|504 Gateway Time-?out|500 Internal Server Error)\b/i);
    if (known) {
      return tf("serverSaidOverload", "Server said (HTTP %1$s): %2$s. Temporary host/proxy overload; retry shortly.", status, known[1]);
    }
    if (s.length > 180) s = s.slice(0, 180) + "…";
    return tf("serverSaid", "Server said (HTTP %1$s): %2$s", status, s || t("unreadableResponse", "unreadable response"));
  };
  const post = (action, data = {}) => {
    const payload = Object.assign({action, nonce: A.nonce}, data);
    if (A.profile_id && payload.profile_id == null) payload.profile_id = A.profile_id;
    const b = new URLSearchParams(payload);
    return fetch(A.ajax, {method: "POST", credentials: "same-origin", body: b}).then(async r => {
      const t = await r.text();
      try { return JSON.parse(t); } catch (e) { return {success: false, data: scrubHttpBody(r.status, t)}; }
    }).catch(e => ({success: false, data: String(e)}));
  };

  /* ---------- tiny, safe Markdown ---------- */
  function md(src) {
    const lines = esc(src).split(/\r?\n/); let html = "", list = null, table = [];
    const inline = s => s.replace(/`([^`]+)`/g, "<code>$1</code>").replace(/\*\*([^*]+)\*\*/g, "<strong>$1</strong>").replace(/(^|[\s(])\*([^*\s][^*]*)\*/g, "$1<em>$2</em>")
      .replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>');
    const flushList = () => { if (list) { html += `</${list}>`; list = null; } };
    const flushTable = () => { if (!table.length) return; const rows = table.filter(r => !/^\|?\s*:?-{2,}/.test(r)).map(r => r.replace(/^\||\|$/g, "").split("|").map(c => inline(c.trim())));
      html += "<table class='widefat striped'>" + rows.map((r, i) => "<tr>" + r.map(c => i ? `<td>${c}</td>` : `<th>${c}</th>`).join("") + "</tr>").join("") + "</table>"; table = []; };
    for (const l of lines) {
      if (/^\s*\|.*\|\s*$/.test(l)) { flushList(); table.push(l.trim()); continue; } else flushTable();
      let m;
      if ((m = l.match(/^(#{1,4})\s+(.*)/))) { flushList(); html += `<h${Math.min(4, m[1].length + 2)}>${inline(m[2])}</h${Math.min(4, m[1].length + 2)}>`; }
      else if ((m = l.match(/^\s*[-*]\s+(.*)/))) { if (list !== "ul") { flushList(); html += "<ul>"; list = "ul"; } html += `<li>${inline(m[1])}</li>`; }
      else if ((m = l.match(/^\s*\d+[.)]\s+(.*)/))) { if (list !== "ol") { flushList(); html += "<ol>"; list = "ol"; } html += `<li>${inline(m[1])}</li>`; }
      else if (!l.trim()) { flushList(); }
      else { flushList(); html += `<p>${inline(l)}</p>`; }
    }
    flushList(); flushTable(); return html;
  }
  const renderMsgs = root => root && root.querySelectorAll(".sgc-msg[data-md]").forEach(el => { el.innerHTML = el.classList.contains("sgc-user") ? "<p>" + esc(el.dataset.md) + "</p>" : md(el.dataset.md); el.removeAttribute("data-md"); });

  /* ---------- job runner ---------- */
  const box = $("#sgc-job");
  let running = false, jobPending = false, awaitingAnswer = false, lastType = null, etaLabel = "";
  const TITLES = {
    refresh: t("refreshing", "Refreshing data"),
    ai: t("analysing", "AI is analysing your data"),
    rebuild: t("rebuilding", "Rebuilding"),
    ask: t("answering", "AI is answering"),
    profile: t("profiling", "AI is profiling"),
  };
  /** Expected duration from last successful segment times (data / keywords / ai). */
  function computeEta(type, extra = {}) {
    const d = A.durations || {};
    let secs = 0;
    if (type === "refresh") {
      secs += Number(d.data) || 0;
      if (extra.force_kw || A.kw_due) secs += Number(d.keywords) || 0;
      if (extra.with_ai) secs += Number(d.ai) || 0;
    } else if (type === "ai") {
      secs += Number(d.ai) || 0;
    }
    if (secs < 20) return "";
    const mins = Math.max(1, Math.round(secs / 60));
    if (mins === 1) return t("expectedAbout1", "Expected time: about 1 min");
    return t("expectedAbout", "Expected time: about %d min").replace("%d", String(mins));
  }
  function paintEta(show) {
    const eta = $("#sgc-job-eta");
    if (!eta) return;
    if (show && etaLabel) {
      eta.textContent = etaLabel;
      eta.hidden = false;
    } else {
      eta.textContent = "";
      eta.hidden = true;
    }
  }
  const stayTypes = {ask: 1, profile: 1};
  /** True while a step loop or AJAX start/answer is in flight. */
  function jobBusy() { return running || jobPending; }
  /** True when a new job must not start (includes Claude waiting for an option/typed answer). */
  function startBlocked() { return jobBusy() || awaitingAnswer; }
  function scrollToJob() {
    if (!box) return;
    box.hidden = false;
    box.scrollIntoView({behavior: "smooth", block: "nearest"});
  }
  function paintPending(type, extra = {}) {
    if (!box) return;
    const mode = extra.mode ? String(extra.mode) : "";
    etaLabel = computeEta(type, extra);
    paint({
      type,
      status: "running",
      step: t("jobStarting", "Starting"),
      progress: t("propsLoading", "Loading…"),
      pct: 0,
      log: [t("propsLoading", "Loading…")],
      mode: mode || undefined,
      _pending: true,
    });
    const logEl = $("#sgc-job-log");
    if (logEl) logEl.hidden = false;
    scrollToJob();
  }
  function pendingAsk(j) {
    if (j && j.pending_ask && typeof j.pending_ask === "object") {
      return {
        question: String(j.pending_ask.question || j.pending_question || ""),
        options: Array.isArray(j.pending_ask.options) ? j.pending_ask.options.map(String).filter(Boolean) : [],
        note: String(j.pending_ask.note || ""),
      };
    }
    return {
      question: String((j && j.pending_question) || ""),
      options: [],
      note: "",
    };
  }
  function paintWaiting(j) {
    const askBox = $("#sgc-job-ask");
    awaitingAnswer = !!(j && j.status === "waiting_user");
    if (!askBox) return;
    if (awaitingAnswer) {
      askBox.hidden = false;
      const ask = pendingAsk(j);
      const q = $("#sgc-job-question");
      if (q) q.textContent = ask.question || t("jobAiNeedsAnswer", "AI needs an answer.");
      const note = $("#sgc-job-ask-note");
      if (note) {
        if (ask.note) { note.hidden = false; note.textContent = ask.note; }
        else { note.hidden = true; note.textContent = ""; }
      }
      const opts = $("#sgc-job-options");
      if (opts) {
        opts.innerHTML = "";
        if (ask.options.length) {
          opts.hidden = false;
          ask.options.forEach(label => {
            const b = document.createElement("button");
            b.type = "button";
            b.className = "button";
            b.textContent = label;
            b.addEventListener("click", () => {
              opts.querySelectorAll(".button").forEach(x => x.classList.remove("is-selected"));
              b.classList.add("is-selected");
              const ta = $("#sgc-job-answer");
              if (ta) ta.value = label;
              sendJobAnswer(label);
            });
            opts.appendChild(b);
          });
        } else {
          opts.hidden = true;
        }
      }
      const ta = $("#sgc-job-answer");
      if (ta) {
        if (!ta.value) ta.focus();
      }
    } else {
      askBox.hidden = true;
      const opts = $("#sgc-job-options");
      if (opts) { opts.innerHTML = ""; opts.hidden = true; }
    }
  }
  function jobMsg(v, fallback) {
    if (v == null || v === "") return fallback || t("jobUnknownError", "Unknown error");
    if (typeof v === "object") {
      if (typeof v.message === "string" && v.message) return v.message;
      try { return JSON.stringify(v); } catch (e) { return fallback || t("jobUnknownError", "Unknown error"); }
    }
    const s = String(v);
    return s === "undefined" || s === "null" ? (fallback || t("jobUnknownError", "Unknown error")) : s;
  }
  function paint(j) {
    if (!box || !j) return;
    box.hidden = false;
    const errTxt = jobMsg(j.error, t("jobUnknownError", "Unknown error"));
    const title = j.status === "done" ? t("jobDone", "Done")
      : j.status === "error" ? tf("jobStopped", "Stopped: %s", errTxt)
      : j.status === "waiting_user" ? t("waitingAnswer", "Waiting for your answer")
      : (TITLES[j.type] || t("jobWorking", "Working")) + (j.mode ? " (" + j.mode + ")" : "") + "…";
    $("#sgc-job-title").textContent = title;
    $("#sgc-job-step").textContent = j.status === "running" ? `${j.step}${j.progress ? " · " + j.progress : ""} · ${j.pct}%`
      : j.status === "waiting_user" ? (j.progress || t("answerBelow", "Answer below to continue"))
      : (j.warnings && j.warnings.length ? j.warnings.length + " warning(s), see log" : "");
    if (j.status === "error" && j.error_links && j.error_links.credits) {
      const stepEl = $("#sgc-job-step");
      const mk = (href, label) => { const a = document.createElement("a"); a.href = href; a.target = "_blank"; a.rel = "noopener"; a.textContent = label; return a; };
      stepEl.textContent = "";
      stepEl.appendChild(mk(j.error_links.credits, t("buyCredits", "Buy credits")));
      if (j.error_links.guide) { stepEl.appendChild(document.createTextNode(" · ")); stepEl.appendChild(mk(j.error_links.guide, t("creditsGuide", "How many credits do I need?"))); }
    }
    $("#sgc-job-bar").style.width = (j.status === "done" ? 100 : j.pct) + "%";
    paintEta(j.status === "running" || j.status === "waiting_user" || !!j._pending);
    box.classList.toggle("is-error", j.status === "error");
    box.classList.toggle("is-done", j.status === "done");
    box.classList.toggle("is-pending", !!j._pending);
    const logArr = Array.isArray(j.log) ? j.log : [];
    const warnArr = Array.isArray(j.warnings) ? j.warnings : [];
    const logLines = logArr.map(x => jobMsg(x, "")).filter(Boolean)
      .concat(warnArr.map(w => "! " + jobMsg(w, "")));
    if (j.status === "error" && !logLines.length) logLines.push(errTxt);
    $("#sgc-job-log").textContent = logLines.length ? logLines.join("\n") : (j._pending ? t("propsLoading", "Loading…") : "");
    paintWaiting(j);
    if (j.type === "ask") paintAsk(j, "#sgc-ask-log");
    if (j.type === "profile") paintAsk(j, "#sgc-profile-log");
    if (j.cloud_balance != null) {
      paintCloudBalance(j.cloud_balance);
      pushCloudToFrame({ connected: true, balance: j.cloud_balance });
      usageLoaded = false;
      const menu = $("#sgc-bb-account");
      const label = $("#sgc-bb-account-label");
      if (label && menu) {
        const profile = menu.getAttribute("data-profile") || "";
        const googleOk = menu.getAttribute("data-google") === "1";
        const keyOk = menu.getAttribute("data-key-set") === "1";
        if (!profile) label.textContent = t("noProfileSet", "No profile set");
        else if (!googleOk) label.textContent = t("googleNotConnected", "Google not connected");
        else if (!keyOk) label.textContent = t("noApiKeySet", "No API key set");
        else {
          const fmt = t("profileCredits", "%1$s · Credits: %2$s");
          label.textContent = fmt.replace("%1$s", profile).replace("%2$s", String(j.cloud_balance));
        }
      }
    }
  }
  function paintAsk(j, sel) {
    const log = $(sel || "#sgc-ask-log"); if (!log || !j.transcript) return;
    log.innerHTML = j.transcript.map(m => `<div class="sgc-msg sgc-${m.role}" data-md="${esc(m.text)}"></div>`).join("")
      + (j.status === "running" ? `<div class="sgc-msg sgc-assistant sgc-thinking">${esc(j.progress || "Thinking")}… ${j.log && j.log.length ? "<small>" + esc(j.log[j.log.length - 1]) + "</small>" : ""}</div>` : "")
      + (j.status === "waiting_user" ? (() => {
          const ask = pendingAsk(j);
          let body = esc(ask.question || j.pending_question || "");
          if (ask.note) body += `<p class="sgc-meta">${esc(ask.note)}</p>`;
          if (ask.options.length) {
            body += `<div class="sgc-ask-options sgc-ask-options-readonly">${ask.options.map(o => `<span class="button button-secondary" aria-hidden="true">${esc(o)}</span>`).join("")}</div>`;
          }
          return `<div class="sgc-msg sgc-assistant">${body}</div>`;
        })() : "");
    renderMsgs(log); log.scrollTop = log.scrollHeight;
  }
  async function loop() {
    if (running) return; running = true;
    let errors = 0;
    const creditTypes = { ai: 1, ask: 1, profile: 1, refresh: 1 };
    while (true) {
      const r = await post("shamgrco_job_step");
      if (!r.success) {
        if (++errors > 4) {
          const msg = jobMsg(r.data, t("jobStepFailed", "Job step failed. Check Logs for details."));
          paint({status: "error", error: msg, log: [msg], pct: 0, type: lastType || ""});
          break;
        }
        await new Promise(s => setTimeout(s, 4000));
        continue;
      }
      errors = 0; const j = r.data;
      if (!j) {
        const msg = t("jobNoActive", "No active job. Start again from the dashboard.");
        paint({status: "error", error: msg, log: [msg], pct: 0, type: lastType || ""});
        break;
      }
      lastType = j.type; paint(j);
      if (j.durations) A.durations = j.durations;
      if (j.status === "waiting_user") break;
      if (j.status !== "running") {
        if (creditTypes[j.type] || creditTypes[lastType]) {
          try { await refreshCloudStatus(true); } catch (e) { /* ignore */ }
        }
        if (j.type === "profile" && (j.status === "done" || j.status === "error")) {
          try {
            if (j.edit_flash) sessionStorage.setItem("shamgrco_profile_flash", JSON.stringify(j.edit_flash));
          } catch (e) { /* ignore */ }
          setTimeout(() => {
            try {
              const u = new URL(location.href);
              u.searchParams.set("shamgrco_flash", "1");
              u.searchParams.set("_sgc", String(Date.now()));
              location.assign(u.toString());
            } catch (e) {
              location.reload();
            }
          }, 1200);
        } else if (j.status === "done" && !stayTypes[j.type]) {
          setTimeout(() => location.reload(), 900);
        }
        break;
      }
      await new Promise(s => setTimeout(s, 700));
    }
    running = false;
  }
  async function start(type, extra = {}) {
    if (startBlocked()) return;
    jobPending = true;
    paintPending(type, extra);
    let r;
    try {
      r = await post("shamgrco_job_start", Object.assign({type}, extra));
    } catch (e) {
      jobPending = false;
      const msg = jobMsg(e, t("jobStartFailed", "Could not start job."));
      paint({status: "error", error: msg, log: [msg], pct: 0, type});
      return;
    }
    if (!r.success) {
      jobPending = false;
      const msg = jobMsg(r.data, t("jobStartFailed", "Could not start job."));
      if (r.data && r.data.code === "low_credits") {
        if (confirm(msg)) return start(type, Object.assign(extra, {low_ok: 1}));
        box.hidden = true;
        const links = r.data.links || {};
        if (links.credits) {
          paint({status: "error", error: t("lowCreditsStopped", "Not started. Add credits first, then run it again."), error_links: links, log: [msg], pct: 0, type});
          scrollToJob();
        }
        return;
      }
      if (msg.includes("waiting for your answer")) { box.hidden = true; alert(msg); return; }
      if (msg.includes("Another job is running")) {
        if (confirm(msg + "\n\n" + t("jobStartAnyway", "Start anyway (the other job is abandoned)?"))) {
          return start(type, Object.assign(extra, {override: 1}));
        }
        box.hidden = true;
        return;
      }
      if (type === "ask" || type === "profile") { box.hidden = true; alert(msg); return; }
      paint({status: "error", error: msg, log: [msg], pct: 0, type});
      scrollToJob();
      return;
    }
    jobPending = false;
    paint(r.data);
    scrollToJob();
    loop();
  }
  document.querySelectorAll("[data-job]").forEach(b => b.addEventListener("click", () => {
    if (startBlocked()) return;
    const type = b.dataset.job, extra = {};
    if (type === "refresh") { extra.with_ai = $("#sgc-with-ai") && $("#sgc-with-ai").checked ? 1 : ""; extra.force_kw = $("#sgc-force-kw") && $("#sgc-force-kw").checked ? 1 : ""; }
    if (type === "profile") {
      extra.mode = b.dataset.mode || "build";
      if (b.dataset.profileId) extra.profile_id = b.dataset.profileId;
    }
    start(type, extra);
  }));
  if ($("#sgc-job-log-toggle")) $("#sgc-job-log-toggle").onclick = () => { const l = $("#sgc-job-log"); l.hidden = !l.hidden; };
  if ($("#sgc-job-cancel")) $("#sgc-job-cancel").onclick = async () => {
    const r = await post("shamgrco_job_cancel");
    if (r.success && r.data) {
      paint(r.data);
      if (r.data.type === "profile") setTimeout(() => location.reload(), 400);
    }
  };
  if ($("#sgc-job-close")) $("#sgc-job-close").onclick = () => { box.hidden = true; };
  async function sendJobAnswer(answer) {
    answer = String(answer || "").trim();
    if (!answer || jobBusy()) return;
    jobPending = true;
    const askBox = $("#sgc-job-ask");
    if (askBox) askBox.hidden = true;
    paint({
      type: lastType || (A.job && A.job.type) || "profile",
      status: "running",
      step: t("sendingAnswer", "Sending answer"),
      progress: t("propsLoading", "Loading…"),
      pct: 0,
      log: [t("propsLoading", "Loading…")],
      _pending: true,
    });
    scrollToJob();
    let r;
    try {
      r = await post("shamgrco_job_answer", {answer});
    } finally {
      jobPending = false;
    }
    if (!r.success) {
      alert(r.data);
      if (askBox) askBox.hidden = false;
      return;
    }
    const ta = $("#sgc-job-answer");
    if (ta) ta.value = "";
    lastType = (r.data && r.data.type) || lastType;
    paint(r.data);
    scrollToJob();
    if (r.data && r.data.status === "running") loop();
  }
  if ($("#sgc-job-answer-btn")) $("#sgc-job-answer-btn").onclick = () => {
    const ta = $("#sgc-job-answer");
    sendJobAnswer(ta ? ta.value : "");
  };
  if ($("#sgc-job-answer")) $("#sgc-job-answer").addEventListener("keydown", e => {
    if (e.key === "Enter" && (e.ctrlKey || e.metaKey)) {
      e.preventDefault();
      sendJobAnswer(e.target.value);
    }
  });
  // Resume a job that was running / waiting when the page loaded.
  if (A.job && box && (A.job.status === "running" || A.job.status === "waiting_user")) {
    etaLabel = computeEta(A.job.type, { with_ai: A.job.with_ai ? 1 : "", force_kw: A.job.force_kw ? 1 : "" });
    paint(A.job);
    if (A.job.status === "running") loop();
  }

  /* ---------- Ask AI ---------- */
  const ask = $("#sgc-ask");
  renderMsgs($("#sgc-ask-log"));
  if ($("#sgc-ask-toggle")) $("#sgc-ask-toggle").onclick = () => { ask.hidden = !ask.hidden; if (!ask.hidden) { $("#sgc-ask-q").focus(); const l = $("#sgc-ask-log"); l.scrollTop = l.scrollHeight; } };
  if ($("#sgc-ask-form")) $("#sgc-ask-form").onsubmit = e => {
    e.preventDefault(); const q = $("#sgc-ask-q").value.trim(); if (!q || startBlocked()) return;
    $("#sgc-ask-q").value = ""; start("ask", {question: q});
  };
  if ($("#sgc-ask-q")) $("#sgc-ask-q").addEventListener("keydown", e => { if (e.key === "Enter" && (e.ctrlKey || e.metaKey)) $("#sgc-ask-form").requestSubmit(); });
  if ($("#sgc-ask-reset")) $("#sgc-ask-reset").onclick = async () => { await post("shamgrco_ask_reset"); $("#sgc-ask-log").innerHTML = ""; };
  if ($("#sgc-watch-btn")) $("#sgc-watch-btn").onclick = async () => {
    const inp = $("#sgc-watch-path"); const msg = $("#sgc-watch-msg");
    const path = (inp && inp.value || "").trim(); if (!path) { if (msg) msg.textContent = t("watchEnterPath", "Enter a path or URL."); return; }
    if (msg) msg.textContent = "…";
    const r = await post("shamgrco_watch_path", {path});
    if (!r || !r.success) { if (msg) msg.textContent = (r && r.data) ? String(r.data) : t("watchFailed", "Could not watch that page."); return; }
    if (msg) msg.textContent = (r.data && r.data.message) ? r.data.message : t("watchSaved", "Saved.");
    if (inp && r.data && r.data.added) inp.value = "";
  };
  if ($("#sgc-watch-path")) $("#sgc-watch-path").addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); $("#sgc-watch-btn") && $("#sgc-watch-btn").click(); } });

  /* ---------- info tips (? next to dashboard controls) ---------- */
  (function initInfoTips() {
    const wraps = Array.from(document.querySelectorAll(".sgc-info-wrap"));
    if (!wraps.length) return;
    let openWrap = null;
    let hoverTimer = null;
    const close = () => {
      if (!openWrap) return;
      const btn = openWrap.querySelector(".sgc-info-btn");
      const pop = openWrap.querySelector(".sgc-info-pop");
      if (btn) btn.setAttribute("aria-expanded", "false");
      if (pop) pop.hidden = true;
      openWrap.classList.remove("is-open");
      openWrap = null;
    };
    const open = (wrap, pinned) => {
      if (openWrap && openWrap !== wrap) close();
      const btn = wrap.querySelector(".sgc-info-btn");
      if (!btn) return;
      let pop = wrap.querySelector(".sgc-info-pop");
      if (!pop) {
        pop = document.createElement("span");
        pop.className = "sgc-info-pop";
        pop.setAttribute("role", "tooltip");
        pop.textContent = btn.getAttribute("data-sgc-tip") || btn.getAttribute("aria-label") || "";
        wrap.appendChild(pop);
      }
      pop.hidden = false;
      btn.setAttribute("aria-expanded", "true");
      wrap.classList.add("is-open");
      wrap.dataset.pinned = pinned ? "1" : "0";
      openWrap = wrap;
    };
    wraps.forEach((wrap) => {
      const btn = wrap.querySelector(".sgc-info-btn");
      if (!btn) return;
      btn.addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (openWrap === wrap && wrap.dataset.pinned === "1") { close(); return; }
        open(wrap, true);
      });
      wrap.addEventListener("mouseenter", () => {
        clearTimeout(hoverTimer);
        open(wrap, openWrap === wrap && wrap.dataset.pinned === "1");
      });
      wrap.addEventListener("mouseleave", () => {
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => {
          if (openWrap === wrap && wrap.dataset.pinned !== "1") close();
        }, 120);
      });
      btn.addEventListener("focus", () => open(wrap, false));
      btn.addEventListener("blur", () => {
        setTimeout(() => {
          if (openWrap === wrap && wrap.dataset.pinned !== "1" && document.activeElement !== btn) close();
        }, 0);
      });
    });
    document.addEventListener("click", () => close());
    document.addEventListener("keydown", (e) => { if (e.key === "Escape") close(); });
  })();

  /* ---------- settings page ---------- */
  function paintSectionStatus(id, state, label, detail) {
    const el = $(id);
    if (!el) return;
    const st = state === "ok" || state === "warn" || state === "fail" ? state : "fail";
    const mark = st === "ok" ? "✓" : (st === "warn" ? "!" : "✗");
    const credits = el.getAttribute("data-credits-url") || "";
    const buy = credits
      ? ` <a class="sgc-section-status-link" href="${esc(credits)}" target="_blank" rel="noopener">${esc(t("buyCredits", "Buy credits"))}</a>`
      : "";
    el.className = "sgc-section-status is-" + st;
    el.dataset.state = st;
    el.innerHTML = `<span class="sgc-section-status-mark" aria-hidden="true">${mark}</span> <strong class="sgc-section-status-label">${esc(label)}</strong>`
      + (detail ? ` <span class="sgc-section-status-detail">${esc(detail)}</span>` : "")
      + buy;
  }

  function creditsDetail(balance) {
    if (balance == null) return t("creditsEllipsis", "Credits: …");
    return t("creditsFmt", "Credits: %s").replace("%s", String(balance));
  }

  const tg = $("#sgc-test-google");
  if (tg) tg.onclick = async () => {
    const out = $("#sgc-google-out"); out.textContent = t("testingGoogle", "Testing… (save property choices first if you just changed them)");
    const r = await post("shamgrco_test_google");
    if (!r.success) {
      out.textContent = typeof r.data === "string" ? r.data : t("statusTestFailed", "Test failed");
      paintSectionStatus("#sgc-google-section-status", "fail", t("statusTestFailed", "Test failed"), out.textContent);
      return;
    }
    out.innerHTML = tf("googleTestSummary", "Account <code>%1$s</code> · GSC: %2$s · GA4: %3$s", esc(r.data.account), esc(r.data.gsc), esc(r.data.ga4));
    const gscOk = String(r.data.gsc || "").indexOf("OK") === 0;
    const ga4 = String(r.data.ga4 || "");
    const ga4Ok = ga4.indexOf("OK") === 0 || ga4.indexOf("skipped") === 0;
    if (gscOk && ga4Ok) {
      paintSectionStatus("#sgc-google-section-status", "ok", t("statusReady", "Ready"), `${r.data.account || ""} · ${r.data.gsc}${r.data.ga4 ? " · " + r.data.ga4 : ""}`.replace(/^\s·\s/, ""));
    } else {
      paintSectionStatus("#sgc-google-section-status", "fail", t("statusTestFailed", "Test failed"), `${r.data.gsc || ""}${r.data.ga4 ? " · " + r.data.ga4 : ""}`);
    }
  };

  function paintGoogleNomatch(host, gscMatches, ga4Matches, loadErr) {
    const note = $("#sgc-google-nomatch");
    const gscSel = $("#sgc-gsc-site");
    const ga4Sel = $("#sgc-ga4-prop");
    const badGsc = !loadErr && gscMatches === 0;
    const badGa4 = !loadErr && ga4Matches === 0;
    if (gscSel) gscSel.classList.toggle("sgc-select-error", badGsc || !!loadErr);
    if (ga4Sel) ga4Sel.classList.toggle("sgc-select-error", badGa4 || !!loadErr);
    if (loadErr) {
      if (note) { note.hidden = false; note.innerHTML = esc(loadErr); }
      paintSectionStatus("#sgc-google-section-status", "fail", t("propsLoadFailed", "Could not load properties"), loadErr);
      return;
    }
    if (badGsc) {
      if (note) {
        note.hidden = false;
        note.innerHTML = (badGa4 ? t("nomatchGscGa4", "No Search Console or GA4 property matches this site") : t("nomatchGsc", "No Search Console property matches this site"))
          + (host ? ` (<code>${esc(host)}</code>)` : "") + ". " + t("nomatchTail", "Connect using the account that has access to this website on Google Analytics and Google Search Console. If you just added the property, click <b>Refresh properties</b> or <b>Reload list</b>.");
      }
      paintSectionStatus("#sgc-google-section-status", "fail", t("propsNoMatchTitle", "No matching properties"), host ? tf("noGscForHost", "No Search Console property for %s.", host) : t("noGscThisSite", "No Search Console property matches this site."));
      return;
    }
    if (note) { note.hidden = true; note.textContent = ""; }
    const cur = (gscSel && gscSel.getAttribute("data-current")) || "";
    if (!cur) {
      paintSectionStatus("#sgc-google-section-status", "warn", t("statusIncomplete", "Incomplete"), t("pickGscProperty", "Pick a matching Search Console property, then Save and Test."));
    } else if (badGa4) {
      paintSectionStatus("#sgc-google-section-status", "warn", t("statusIncomplete", "Incomplete"), t("gscNoGa4", "Search Console is available; no matching GA4 property (optional but needed for Tracking)."));
    }
    /* Ready / tested state stays from PHP until Test runs when GSC matches exist. */
  }

  async function loadGoogleProps(force) {
    const gscSel = $("#sgc-gsc-site");
    const ga4Sel = $("#sgc-ga4-prop");
    if (!gscSel || gscSel.tagName !== "SELECT") return;
    /* Server renders the cached list (data-loaded="1"): no Google call on page load. */
    if (!force && gscSel.dataset.loaded === "1") return;
    /* Keep the current choice (in-progress pick, else saved value) across a reload. */
    const curGsc = gscSel.value || gscSel.getAttribute("data-current") || "";
    const curGa4 = ga4Sel ? (ga4Sel.value || ga4Sel.getAttribute("data-current") || "") : "";
    const btn = $("#sgc-google-refresh-props");
    const cachedNote = $("#sgc-props-cached");
    /* Never wipe the options while loading: the saved values stay selected, so Save keeps working. */
    if (btn) { btn.disabled = true; btn.dataset.label = btn.dataset.label || btn.textContent; btn.textContent = t("propsLoading", "Loading…"); }
    if (cachedNote) cachedNote.textContent = t("propsLoadingNote", "Loading properties from Google…");
    const r = await post("shamgrco_list_google_properties");
    if (btn) { btn.disabled = false; btn.textContent = btn.dataset.label || btn.textContent; }
    if (!r.success) {
      const err = typeof r.data === "string" ? r.data : t("googlePropsLoadFailed", "Could not load Google properties");
      if (cachedNote) cachedNote.textContent = "";
      paintGoogleNomatch("", 0, 0, err);
      const out = $("#sgc-google-out");
      if (out) out.textContent = err;
      return;
    }
    if (cachedNote) cachedNote.textContent = t("propsUpdatedNow", "List updated just now.");
    const host = r.data.host || "";
    const matches = (r.data.gsc || []).filter((x) => x.match);
    const others = (r.data.gsc || []).filter((x) => !x.match);
    let html = matches.length
      ? `<option value="">${esc(t("propsSelectMatch", "Select a matching property…"))}</option>`
      : `<option value="">${esc(t("propsNoGsc", "No matching Search Console property"))}</option>`;
    matches.forEach((x) => {
      html += `<option value="${esc(x.site)}" ${x.site === curGsc ? "selected" : ""}>${esc(tf("propMatches", "%1$s · matches %2$s", x.site, host))}</option>`;
    });
    if (others.length) {
      html += `<optgroup label="${esc(t("propsOtherGroup", "Other properties (cannot save)"))}">`;
      others.forEach((x) => {
        html += `<option value="${esc(x.site)}" disabled>${esc(x.site)}</option>`;
      });
      html += `</optgroup>`;
    }
    if (curGsc && matches.some((x) => x.site === curGsc)) {
      /* keep selected via loop above */
    } else if (curGsc && matches.length) {
      /* saved value no longer matches: leave placeholder selected */
    }
    gscSel.innerHTML = html;
    gscSel.dataset.loaded = "1";
    let gaMatches = [];
    if (ga4Sel) {
      gaMatches = (r.data.ga4 || []).filter((x) => x.match);
      const gaOthers = (r.data.ga4 || []).filter((x) => !x.match);
      let ghtml = gaMatches.length
        ? `<option value="">${esc(t("propsSelectMatch", "Select a matching property…"))}</option>`
        : `<option value="">${esc(t("propsNoGa4", "No matching GA4 property"))}</option>`;
      gaMatches.forEach((x) => {
        ghtml += `<option value="${esc(x.id)}" data-match="1" ${String(x.id) === String(curGa4) ? "selected" : ""}>${esc(x.name)} (${esc(x.id)})</option>`;
      });
      if (gaOthers.length) {
        ghtml += `<optgroup label="${esc(t("propsOtherGroup", "Other properties (cannot save)"))}">`;
        gaOthers.forEach((x) => {
          ghtml += `<option value="${esc(x.id)}" disabled>${esc(x.name)} (${esc(x.id)})</option>`;
        });
        ghtml += `</optgroup>`;
      }
      ga4Sel.innerHTML = ghtml;
    }
    paintGoogleNomatch(host, matches.length, ga4Sel ? gaMatches.length : 1, "");
  }
  const reloadProps = $("#sgc-google-refresh-props");
  if (reloadProps) reloadProps.onclick = () => { const s = $("#sgc-gsc-site"); if (s) s.dataset.loaded = ""; loadGoogleProps(true); };
  if ($("#sgc-gsc-site") && $("#sgc-gsc-site").tagName === "SELECT") loadGoogleProps(false);
  function paintCloudBalance(n) {
    ["#sgc-cloud-balance", "#sgc-bb-balance"].forEach((sel) => {
      const el = $(sel);
      if (el && n != null) el.textContent = String(n);
    });
  }

  function pushCloudToFrame(d) {
    const frame = $("#sgc-frame");
    if (!frame || !frame.contentWindow || !d) return;
    try {
      frame.contentWindow.postMessage({
        type: "sgc-cloud",
        balance: d.balance,
        connected: d.connected,
        portal: d.portal || undefined,
      }, "*");
    } catch (e) { /* ignore */ }
  }

  let usageLoaded = false;
  let usageLoading = false;
  function paintUsageList(events, note) {
    const list = $("#sgc-bb-usage");
    if (!list) return;
    if (note) {
      list.hidden = false;
      list.innerHTML = `<li class="sgc-bb-usage-note">${esc(note)}</li>`;
      return;
    }
    const rows = Array.isArray(events) ? events.slice(0, 5) : [];
    if (!rows.length) {
      list.hidden = false;
      list.innerHTML = `<li class="sgc-bb-usage-note">${esc(t("usageEmpty", "No recent credit activity"))}</li>`;
      return;
    }
    list.hidden = false;
    list.innerHTML = rows.map((ev) => {
      const when = ev && ev.when ? String(ev.when) : "";
      const label = ev && ev.label ? String(ev.label) : (ev && ev.kind ? String(ev.kind) : "");
      const units = ev && ev.units != null ? Math.abs(Number(ev.units) || 0) : 0;
      const credit = !!(ev && ev.credit);
      const sign = credit ? "+" : "-";
      const amtClass = credit ? "is-credit" : "is-debit";
      return `<li class="sgc-bb-usage-item"><span class="sgc-bb-usage-main">${when ? `<span class="sgc-bb-usage-when">${esc(when)}</span>` : ""}${esc(label)}</span><span class="sgc-bb-usage-amt ${amtClass}">${esc(sign + String(units))}</span></li>`;
    }).join("");
  }
  async function loadCreditUsage(force) {
    const list = $("#sgc-bb-usage");
    const menu = $("#sgc-bb-account");
    if (!list || !menu) return;
    if (menu.getAttribute("data-key-set") !== "1") {
      list.hidden = true;
      list.innerHTML = "";
      return;
    }
    if (usageLoading) return;
    if (usageLoaded && !force) return;
    usageLoading = true;
    paintUsageList(null, t("usageLoading", "Loading recent activity…"));
    try {
      const r = await post("shamgrco_cloud_usage", force ? { force: 1, limit: 5 } : { limit: 5 });
      if (!r.success) {
        paintUsageList(null, typeof r.data === "string" ? r.data : t("usageFailed", "Could not load recent activity"));
        return;
      }
      usageLoaded = true;
      paintUsageList((r.data && r.data.events) || []);
    } catch (e) {
      paintUsageList(null, t("usageFailed", "Could not load recent activity"));
    } finally {
      usageLoading = false;
    }
  }

  function paintAccountHeader(d) {
    const menu = $("#sgc-bb-account");
    const dot = $("#sgc-bb-account-dot");
    const label = $("#sgc-bb-account-label");
    if (!menu || !d) return;
    const keyOk = d.key_set !== false && (d.key_set === true || menu.getAttribute("data-key-set") === "1");
    const googleOk = menu.getAttribute("data-google") === "1";
    const profile = menu.getAttribute("data-profile") || "";
    const ok = !!(d.connected && keyOk && profile && googleOk);
    menu.setAttribute("data-connected", d.connected ? "1" : "0");
    if (d.key_set === true || d.key_set === false) {
      menu.setAttribute("data-key-set", d.key_set ? "1" : "0");
    }
    if (dot) {
      dot.classList.toggle("is-ok", ok);
      dot.classList.toggle("is-bad", !ok);
      dot.classList.add("is-pulse");
    }
    if (label) {
      if (!profile) label.textContent = t("noProfileSet", "No profile set");
      else if (!googleOk) label.textContent = t("googleNotConnected", "Google not connected");
      else if (!keyOk) label.textContent = t("noApiKeySet", "No API key set");
      else if (d.connected && d.balance != null) {
        label.textContent = t("profileCredits", "%1$s · Credits: %2$s")
          .replace("%1$s", profile)
          .replace("%2$s", String(d.balance));
      } else {
        label.textContent = t("profileCredits", "%1$s · Credits: %2$s")
          .replace("%1$s", profile)
          .replace("%2$s", "…");
      }
    }
    const bbLab = $("#sgc-bb-label");
    if (bbLab && d.label != null) bbLab.textContent = d.label || "";
    const warn = $("#sgc-bb-acct-conn-warn");
    if (warn) warn.hidden = !!d.connected;
  }

  function applyCloudStatus(d) {
    if (!d) return;
    if (d.connected && d.balance != null) paintCloudBalance(d.balance);
    paintAccountHeader(d);
    pushCloudToFrame(d);
    if (d.connected) usageLoaded = false;
    if (d.connected) {
      if (d.balance != null && Number(d.balance) <= 0) {
        paintSectionStatus(
          "#sgc-cloud-section-status",
          "warn",
          t("statusConnectedNoCredits", "Connected, no credits"),
          t("statusBuyCreditsPortal", "Buy credits in the portal before AI profiling or analysis.")
        );
      } else {
        const detail = [(d.label || ""), creditsDetail(d.balance)].filter(Boolean).join(" · ");
        paintSectionStatus("#sgc-cloud-section-status", "ok", t("statusReady", "Ready"), detail);
      }
    } else if (d.error) {
      paintSectionStatus("#sgc-cloud-section-status", "fail", t("statusConnProblem", "Connection problem"), d.error);
    } else if (d.key_set) {
      paintSectionStatus(
        "#sgc-cloud-section-status",
        "warn",
        t("statusKeyNotVerified", "Key saved, not verified"),
        t("statusClickTestCloud", "Click Test Cloud connection below.")
      );
    } else {
      paintSectionStatus(
        "#sgc-cloud-section-status",
        "fail",
        t("statusNotSetUp", "Not set up"),
        t("statusAddPortalKey", "Add a portal API key (sgc_…), Save Changes, then Test.")
      );
    }
  }

  async function refreshCloudStatus(force) {
    if (!$("#sgc-cloud-section-status") && !$("#sgc-cloud-balance") && !$("#sgc-bb-balance") && !$("#sgc-bb-account")) return;
    const r = await post("shamgrco_cloud_status", force ? { force: 1 } : {});
    if (!r.success || !r.data) return;
    applyCloudStatus(r.data);
  }
  // Force after key rotate / first paint when balance is still "…".
  const cloudStEl = $("#sgc-cloud-section-status");
  const balEl = $("#sgc-cloud-balance") || $("#sgc-bb-balance");
  const needForce = !!(balEl && balEl.textContent.trim() === "…")
    || !!(cloudStEl && /…/.test(cloudStEl.textContent || ""));
  refreshCloudStatus(needForce);

  const tcloud = $("#sgc-test-cloud");
  if (tcloud) tcloud.onclick = async () => {
    const out = $("#sgc-cloud-out"); out.textContent = t("testingCloud", "Testing… (save first if you just pasted a key)");
    const r = await post("shamgrco_test_cloud");
    if (!r.success) {
      out.textContent = typeof r.data === "string" ? r.data : JSON.stringify(r.data);
      applyCloudStatus({ connected: false, key_set: true, balance: null, error: out.textContent, label: "" });
      return;
    }
    const d = r.data || {};
    const bal = d.balance != null ? `balance ${d.balance}` : "connected";
    const lab = d.label ? ` · ${d.label}` : "";
    out.textContent = `OK · ${bal}${lab}`;
    applyCloudStatus({
      connected: true,
      key_set: true,
      balance: d.balance,
      label: d.label || "",
      error: "",
    });
  };

  /* SA file picker removed (OAuth Connect). */

  /* ---------- dashboard iframe: expand to full content height (no clipped frame) ---------- */
  const frame = $("#sgc-frame");
  if (frame) {
    /* Deep-link: pass admin.php?page=shamgrco#plan (or #action_plan) into the iframe URL. */
    const bootHash = (location.hash || "").replace(/^#/, "");
    if (bootHash) {
      try {
        const u = new URL(frame.getAttribute("src") || frame.src, location.href);
        if (u.hash.replace(/^#/, "") !== bootHash) {
          u.hash = bootHash;
          frame.src = u.href;
        }
      } catch (e) {}
    }
    let ro = null, timer = null, lastH = 0;
    const sizeFrame = () => {
      try {
        const doc = frame.contentDocument;
        if (!doc || !doc.documentElement || !doc.body) return;
        /* Measure the content, not the scroll box: scrollHeight never drops below the
           current frame height, so the frame could grow but never shrink on a shorter tab. */
        const win = doc.defaultView;
        const sy = win ? (win.scrollY || 0) : 0;
        let bottom = 0;
        Array.prototype.forEach.call(doc.body.children, (node) => {
          if (!node.getClientRects().length) return;
          const cs = win ? win.getComputedStyle(node) : null;
          if (cs && (cs.position === "fixed" || cs.position === "absolute")) return;
          const mb = cs ? parseFloat(cs.marginBottom) || 0 : 0;
          bottom = Math.max(bottom, node.getBoundingClientRect().bottom + sy + mb);
        });
        const pb = win ? parseFloat(win.getComputedStyle(doc.body).paddingBottom) || 0 : 0;
        const h = Math.max(Math.ceil(bottom + pb), 480);
        if (Math.abs(lastH - h) > 2) {
          lastH = h;
          frame.style.height = h + "px";
        }
      } catch (e) { /* cross-origin — keep CSS fallback */ }
    };
    const schedule = () => {
      clearTimeout(timer);
      timer = setTimeout(sizeFrame, 50);
    };
    const watch = () => {
      try {
        const doc = frame.contentDocument;
        if (!doc || !doc.body) return;
        if (ro) ro.disconnect();
        ro = new ResizeObserver(schedule);
        ro.observe(doc.documentElement);
        ro.observe(doc.body);
        doc.defaultView.addEventListener("hashchange", schedule);
        new MutationObserver(schedule).observe(doc.body, { childList: true, subtree: true, attributes: true, attributeFilter: ["hidden", "open", "class"] });
        sizeFrame();
        setTimeout(sizeFrame, 400);
        setTimeout(sizeFrame, 1200);
      } catch (e) {}
    };
    frame.addEventListener("load", watch);
    if (frame.contentDocument && frame.contentDocument.readyState === "complete") watch();

    /* Keep wp-admin URL hash in sync with the iframe tab (and the reverse on hashchange). */
    window.addEventListener("message", (ev) => {
      if (ev.origin !== window.location.origin) return;
      const d = ev.data;
      if (!d || d.type !== "sgc-tab" || !d.id) return;
      const id = String(d.id);
      if ((location.hash || "").replace(/^#/, "") !== id) {
        history.replaceState(null, "", "#" + id);
      }
    });
    window.addEventListener("hashchange", () => {
      const id = (location.hash || "").replace(/^#/, "");
      if (!id || !frame.contentWindow) return;
      try {
        frame.contentWindow.postMessage({ type: "sgc-tab", id }, window.location.origin);
      } catch (e) {}
    });

    /* Host help / Ignore modals in the WP admin page so they stay inside the browser viewport. */
    let dashModal = null;
    const replyModal = (id, result) => {
      try {
        if (frame.contentWindow) {
          frame.contentWindow.postMessage({ type: "sgc-modal-result", id, result }, window.location.origin);
        }
      } catch (e) {}
    };
    const closeDashModal = (result) => {
      if (!dashModal) return;
      const id = dashModal.id;
      const el = dashModal.el;
      dashModal = null;
      document.removeEventListener("keydown", onDashModalKey);
      if (el && el.parentNode) el.remove();
      replyModal(id, result);
    };
    const onDashModalKey = (e) => {
      if (e.key === "Escape" && dashModal) {
        e.preventDefault();
        closeDashModal(null);
      }
    };
    const openDashModal = (id, html, theme) => {
      if (dashModal) closeDashModal(null);
      const wrap = document.createElement("div");
      wrap.className = "sgc-dash-modal";
      wrap.setAttribute("data-theme", theme === "dark" ? "dark" : "light");
      wrap.innerHTML = `<div class="sgc-dash-modal-backdrop" data-close="1"></div><div class="sgc-dash-modal-panel" role="dialog" aria-modal="true">${html}</div>`;
      const panel = wrap.querySelector(".sgc-dash-modal-panel");
      const close = (result) => closeDashModal(result);
      wrap.querySelectorAll("[data-close]").forEach((b) => { b.addEventListener("click", () => close()); });
      const cancel = wrap.querySelector('[data-a="cancel"]');
      if (cancel) cancel.addEventListener("click", () => close(null));
      const ok = wrap.querySelector('[data-a="ok"]');
      if (ok) ok.addEventListener("click", () => {
        const form = wrap.querySelector("[data-sgc-modal-form]");
        if (form) {
          const out = {};
          form.querySelectorAll("[name]").forEach((el) => {
            const n = el.getAttribute("name");
            if (!n) return;
            out[n] = String(el.value || "").trim();
          });
          close(out);
          return;
        }
        const doneNote = wrap.querySelector("#sgc-done-note");
        if (doneNote) {
          close({ note: (doneNote.value || "").trim() });
          return;
        }
        const ta = wrap.querySelector("#sgc-ign-reason");
        close({ reason: ta ? (ta.value || "").trim() : "" });
      });
      wrap.querySelector(".sgc-dash-modal-backdrop").addEventListener("click", () => close());
      document.addEventListener("keydown", onDashModalKey);
      document.body.appendChild(wrap);
      dashModal = { id, el: wrap };
      const focusEl = wrap.querySelector("[data-sgc-modal-focus]") || wrap.querySelector("#sgc-done-note") || wrap.querySelector("#sgc-ign-reason");
      if (focusEl) setTimeout(() => { try { focusEl.focus(); } catch (e) {} }, 30);
      else if (panel) {
        const primary = panel.querySelector(".primary,[data-close]");
        if (primary) setTimeout(() => { try { primary.focus(); } catch (e) {} }, 30);
      }
    };
    let dashBusy = null;
    const closeDashBusy = () => {
      if (!dashBusy) return;
      if (dashBusy.parentNode) dashBusy.remove();
      dashBusy = null;
    };
    const openDashBusy = () => {
      closeDashBusy();
      const wrap = document.createElement("div");
      wrap.className = "sgc-dash-busy";
      wrap.setAttribute("role", "status");
      wrap.setAttribute("aria-live", "polite");
      wrap.setAttribute("aria-busy", "true");
      wrap.innerHTML = `<div class="sgc-dash-busy-backdrop" aria-hidden="true"></div><span class="sgc-dash-busy-mark" aria-hidden="true"></span>`;
      document.body.appendChild(wrap);
      dashBusy = wrap;
    };
    window.addEventListener("message", (ev) => {
      if (ev.origin !== window.location.origin) return;
      if (ev.source !== frame.contentWindow) return;
      const d = ev.data;
      if (!d) return;
      if (d.type === "sgc-ask-open") {
        const toggle = $("#sgc-ask-toggle");
        if (!toggle || toggle.disabled) return;
        const askBox = $("#sgc-ask");
        const q = $("#sgc-ask-q");
        if (askBox) askBox.hidden = false;
        if (q && typeof d.prefill === "string") {
          const clean = String(d.prefill).replace(/[\u0000-\u001F\u007F]/g, " ").replace(/\s+/g, " ").trim().slice(0, 500);
          if (clean) q.value = clean;
          q.focus();
        }
        if (askBox && typeof askBox.scrollIntoView === "function") {
          askBox.scrollIntoView({ behavior: "smooth", block: "nearest" });
        }
        return;
      }
      if (d.type === "sgc-busy") {
        if (d.action === "open") openDashBusy();
        else if (d.action === "close") closeDashBusy();
        return;
      }
      if (d.type !== "sgc-modal") return;
      if (d.action === "open" && d.id && typeof d.html === "string") {
        openDashModal(d.id, d.html, d.theme);
      } else if (d.action === "close" && dashModal && d.id === dashModal.id) {
        closeDashModal(d.result);
      }
    });
  }

  /* ---------- brand header: Tips & Issues + Account menus ---------- */
  (function initBrandMenus() {
    const menus = Array.from(document.querySelectorAll(".sgc-bb-menu"));
    if (!menus.length) return;
    const PAD = 12;
    const clearPanelPlace = (panel) => {
      if (!panel) return;
      panel.classList.remove("is-align-start", "is-align-end");
      panel.style.left = "";
      panel.style.right = "";
      panel.style.maxWidth = "";
    };
    /* Prefer the side with more viewport room; clamp max-width if neither side fits. */
    const placePanel = (menu, panel) => {
      if (!menu || !panel || panel.hidden) return;
      clearPanelPlace(panel);
      const btn = menu.querySelector(".sgc-bb-menu-btn") || menu;
      const rect = btn.getBoundingClientRect();
      const vw = document.documentElement.clientWidth || window.innerWidth || 0;
      if (!vw) {
        panel.classList.add("is-align-end");
        return;
      }
      const spaceRight = Math.max(0, vw - rect.left - PAD);
      const spaceLeft = Math.max(0, rect.right - PAD);
      const preferStart = spaceRight >= spaceLeft;
      panel.classList.add(preferStart ? "is-align-start" : "is-align-end");
      const panelW = Math.min(420, Math.floor(vw * 0.92));
      if (preferStart) {
        const fit = Math.max(160, Math.min(panelW, vw - rect.left - PAD));
        if (fit < panelW) panel.style.maxWidth = fit + "px";
      } else {
        const fit = Math.max(160, Math.min(panelW, rect.right - PAD));
        if (fit < panelW) panel.style.maxWidth = fit + "px";
      }
    };
    const placeOpen = () => {
      menus.forEach((m) => {
        if (!m.classList.contains("is-open")) return;
        const panel = m.querySelector(".sgc-bb-panel");
        if (panel) placePanel(m, panel);
      });
    };
    const closeAll = (except) => {
      menus.forEach((m) => {
        if (except && m === except) return;
        m.classList.remove("is-open");
        const btn = m.querySelector(".sgc-bb-menu-btn");
        const panel = m.querySelector(".sgc-bb-panel");
        if (btn) btn.setAttribute("aria-expanded", "false");
        if (panel) {
          panel.hidden = true;
          clearPanelPlace(panel);
        }
      });
    };
    menus.forEach((menu) => {
      const btn = menu.querySelector(".sgc-bb-menu-btn");
      const panel = menu.querySelector(".sgc-bb-panel");
      if (!btn || !panel) return;
      btn.addEventListener("click", (e) => {
        e.stopPropagation();
        const open = !menu.classList.contains("is-open");
        closeAll(open ? menu : null);
        menu.classList.toggle("is-open", open);
        btn.setAttribute("aria-expanded", open ? "true" : "false");
        panel.hidden = !open;
        if (open) {
          placePanel(menu, panel);
          if (menu.id === "sgc-bb-tips") markTipsSeen();
          if (menu.id === "sgc-bb-account") loadCreditUsage(false);
        } else {
          clearPanelPlace(panel);
        }
      });
    });
    document.addEventListener("click", () => closeAll());
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") closeAll();
    });
    window.addEventListener("resize", placeOpen);
    menus.forEach((m) => {
      const panel = m.querySelector(".sgc-bb-panel");
      if (panel) panel.addEventListener("click", (e) => e.stopPropagation());
    });
    /* Clicks inside #sgc-frame do not bubble to parent document — close menus there too. */
    const frame = document.getElementById("sgc-frame");
    if (frame) {
      const attach = () => {
        try {
          const doc = frame.contentDocument;
          if (!doc || doc._sgcMenuClose) return;
          doc._sgcMenuClose = true;
          doc.addEventListener("click", () => closeAll());
          doc.addEventListener("pointerdown", () => closeAll());
        } catch (e) {}
      };
      frame.addEventListener("load", attach);
      if (frame.contentDocument && frame.contentDocument.readyState === "complete") attach();
    }

    const TIPS_KEY = "shamgrco_tips_seen_v1";
    function readSeen() {
      try {
        const raw = localStorage.getItem(TIPS_KEY);
        const o = raw ? JSON.parse(raw) : {};
        return o && typeof o === "object" ? o : {};
      } catch (e) {
        return {};
      }
    }
    function writeSeen(o) {
      try { localStorage.setItem(TIPS_KEY, JSON.stringify(o)); } catch (e) {}
    }
    function syncTipsUnseen() {
      const tips = $("#sgc-bb-tips");
      const countEl = $("#sgc-bb-tips-count");
      if (!tips || !countEl) return;
      const seen = readSeen();
      let unseen = 0;
      tips.querySelectorAll(".sgc-bb-tip[data-tip-id]").forEach((li) => {
        const id = li.getAttribute("data-tip-id");
        const isNew = id && !seen[id];
        li.classList.toggle("is-unseen", !!isNew);
        if (isNew) unseen++;
      });
      if (unseen > 0) {
        countEl.hidden = false;
        countEl.textContent = String(unseen);
      } else {
        countEl.hidden = true;
        countEl.textContent = "0";
      }
    }
    function markTipsSeen() {
      const tips = $("#sgc-bb-tips");
      if (!tips) return;
      const seen = readSeen();
      tips.querySelectorAll(".sgc-bb-tip[data-tip-id]").forEach((li) => {
        const id = li.getAttribute("data-tip-id");
        if (id) seen[id] = 1;
        li.classList.remove("is-unseen");
      });
      writeSeen(seen);
      const countEl = $("#sgc-bb-tips-count");
      if (countEl) {
        countEl.hidden = true;
        countEl.textContent = "0";
      }
    }
    syncTipsUnseen();

    const guideBtn = $("#sgc-bb-credits-guide-btn");
    const guideDlg = $("#sgc-credits-guide");
    if (guideBtn && guideDlg) {
      guideBtn.addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        closeAll();
        if (typeof guideDlg.showModal === "function") guideDlg.showModal();
        else guideDlg.setAttribute("open", "");
      });
    }
  })();

  /* ---------- dashboard theme (plugin header → iframe) ---------- */
  const themeBtn = $("#sgc-theme-btn");
  if (themeBtn) {
    const ICON_MOON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>';
    const ICON_SUN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
    const paintThemeBtn = (th) => {
      themeBtn.dataset.theme = th;
      themeBtn.innerHTML = th === "dark" ? ICON_SUN : ICON_MOON;
      themeBtn.title = th === "dark" ? t("themeToLight", "Switch to light theme") : t("themeToDark", "Switch to dark theme");
    };
    themeBtn.addEventListener("click", async () => {
      const next = themeBtn.dataset.theme === "dark" ? "light" : "dark";
      paintThemeBtn(next);
      await post("shamgrco_save_pref", { theme: next });
      const frame = $("#sgc-frame");
      if (frame && frame.contentWindow) {
        try { frame.contentWindow.postMessage({ type: "sgc-theme", theme: next }, "*"); } catch (e) {}
      }
    });
  }

  /* ---------- API logs detail modal ---------- */
  const logModal = $("#sgc-log-modal");
  if (logModal) {
    const body = $("#sgc-log-modal-body");
    const title = $("#sgc-log-modal-title");
    const close = () => { logModal.hidden = true; };
    logModal.querySelectorAll("[data-close]").forEach(el => el.addEventListener("click", close));
    document.addEventListener("keydown", e => { if (e.key === "Escape" && !logModal.hidden) close(); });
    document.querySelectorAll(".sgc-log-detail").forEach(btn => {
      btn.addEventListener("click", async () => {
        const id = btn.getAttribute("data-id");
        logModal.hidden = false;
        if (title) title.textContent = tf("logTitle", "Log %s", id);
        if (body) body.innerHTML = "<p class='sgc-meta'>" + esc(t("propsLoading", "Loading…")) + "</p>";
        const r = await post("shamgrco_log_get", { id });
        if (!r.success || !r.data) {
          if (body) body.innerHTML = "<p class='sgc-badge sgc-badge-fail'>" + esc(r.data || t("logLoadFailed", "Failed to load")) + "</p>";
          return;
        }
        const e = r.data;
        const req = (e.request && e.request.body) != null ? e.request.body : "";
        const res = (e.response && e.response.body) != null ? e.response.body : "";
        const trunc = (e.request && e.request.truncated) || (e.response && e.response.truncated);
        if (body) {
          body.innerHTML =
            "<p><span class='sgc-badge " + (e.ok ? "sgc-badge-ok" : "sgc-badge-fail") + "'>" + (e.ok ? t("logSuccess", "success") : t("logFailed", "failed")) + "</span> " +
            "<code>" + esc(e.channel) + "</code> · code <code>" + esc(e.code) + "</code> · " + esc(e.ms || 0) + " ms" +
            (e.profile ? " · profile <code>" + esc(e.profile) + "</code>" : "") +
            (trunc ? " · <em>" + esc(t("logTruncated", "payload truncated")) + "</em>" : "") + "</p>" +
            "<p><strong>" + esc(e.summary || "") + "</strong></p>" +
            (e.url ? "<p class='sgc-meta'>" + esc(e.method || "") + " " + esc(e.url) + "</p>" : "") +
            "<h3>Request</h3><pre class='sgc-log-pre'>" + esc(typeof req === "string" ? req : JSON.stringify(req, null, 2)) + "</pre>" +
            "<h3>Response</h3><pre class='sgc-log-pre'>" + esc(typeof res === "string" ? res : JSON.stringify(res, null, 2)) + "</pre>";
        }
      });
    });
  }

  document.querySelectorAll(".sgc-inv-drift-notice .notice-dismiss").forEach(btn => {
    btn.addEventListener("click", e => {
      const box = btn.closest(".sgc-inv-drift-notice");
      if (!box) return;
      e.preventDefault();
      const pid = box.getAttribute("data-profile") || A.profile_id || "";
      post("shamgrco_dismiss_inventory_drift", {profile_id: pid}).then(r => {
        if (r && r.success) box.remove();
        else box.hidden = true;
      });
    });
  });

  /* Profile AI flash: PHP paints sticky banner; JS heals if paint missed, then re-persists server-side. */
  (function paintStoredProfileFlash() {
    const host = $("#sgc-profile-flash-host");
    if (!host) return;
    const cleanFlashParams = () => {
      try {
        const u = new URL(location.href);
        let changed = false;
        ["shamgrco_flash", "shamgrco_notice"].forEach(k => {
          if (u.searchParams.has(k)) { u.searchParams.delete(k); changed = true; }
        });
        if (changed) history.replaceState(null, "", u.pathname + u.search + u.hash);
      } catch (e) { /* ignore */ }
    };
    const dismissLabel = esc(t("dismissNotice", "Dismiss this notice."));
    const fmt = (key, fallback, s) => t(key, fallback).replace("%s", String(s == null ? "" : s));
    const paintFlash = (flash) => {
      const ok = !!flash.ok;
      const source = String(flash.source || "");
      const mod = ok ? "is-ok" : "is-err";
      const err = String(flash.error || t("flashSomethingWrong", "Something went wrong."));
      let title = t("flashSaved", "Profile saved.");
      if (ok && source === "ai_check") title = t("flashAiCheckOk", "AI Recheck saved the profile.");
      else if (ok && source === "ai_build") title = t("flashAiBuildOk", "AI Build saved the profile.");
      else if (!ok && source === "ai_check") title = fmt("flashAiCheckFail", "AI Recheck failed: %s", err);
      else if (!ok && source === "ai_build") title = fmt("flashAiBuildFail", "AI Build failed: %s", err);
      else if (!ok) title = fmt("flashSaveFail", "Save failed: %s", err);
      let extra = "";
      if (ok && flash.summary) {
        extra += "<p class='sgc-profile-flash-summary'>" + esc(String(flash.summary)) + "</p>";
      }
      const hubsAfter = Array.isArray(flash.hubs_after) ? flash.hubs_after : [];
      const hubsAdded = Array.isArray(flash.hubs_added) ? flash.hubs_added.filter(Boolean) : [];
      const hubsRemoved = Array.isArray(flash.hubs_removed) ? flash.hubs_removed.filter(Boolean) : [];
      if (ok && (hubsAfter.length || hubsAdded.length || hubsRemoved.length)) {
        extra += "<p><strong>" + esc(t("moneyHubsNow", "Money hubs now:")) + "</strong> " + esc(hubsAfter.length ? hubsAfter.join(", ") : t("none", "(none)")) + "</p>";
        if (hubsRemoved.length) extra += "<p>" + esc(t("removedHubs", "Removed hubs:")) + " " + esc(hubsRemoved.join(", ")) + "</p>";
        if (hubsAdded.length) extra += "<p>" + esc(t("addedHubs", "Added hubs:")) + " " + esc(hubsAdded.join(", ")) + "</p>";
      }
      if (ok && flash.existing && Array.isArray(flash.sections) && flash.sections.length) {
        extra += "<p><strong>" + esc(t("flashUpdatedSections", "Updated sections:")) + "</strong></p><ul class='ul-disc'>" + flash.sections.map(s => "<li>" + esc(s) + "</li>").join("") + "</ul>";
      } else if (ok && flash.existing && (!flash.sections || !flash.sections.length) && !hubsAdded.length && !hubsRemoved.length && !flash.summary) {
        extra += "<p>" + esc(t("flashNoFieldChanges", "No field changes (model already matched).")) + "</p>";
      }
      if (ok && flash.paths_refresh) {
        extra += "<p>" + esc(t("flashPathsRefresh", "Hub paths or audit pages changed: run Refresh data to update the URL map.")) + "</p>";
      }
      (flash.notes || []).forEach(n => { if (n) extra += "<p>" + esc(n) + "</p>"; });
      host.innerHTML = `<div class="sgc-profile-flash ${mod}" data-sgc-flash="1" role="status"><button type="button" class="sgc-profile-flash-dismiss" aria-label="${dismissLabel}"><span aria-hidden="true">&times;</span></button><p class="sgc-profile-flash-title">${esc(title)}</p>${extra}</div>`;
      host.setAttribute("data-has-php-flash", "1");
    };

    if (host.getAttribute("data-has-php-flash") === "1" && host.querySelector(".sgc-profile-flash")) {
      try { sessionStorage.removeItem("shamgrco_profile_flash"); } catch (e) { /* ignore */ }
      cleanFlashParams();
      return;
    }
    let raw = "";
    try { raw = sessionStorage.getItem("shamgrco_profile_flash") || ""; } catch (e) { /* ignore */ }
    let wantFlash = false;
    try {
      const sp = new URLSearchParams(location.search);
      wantFlash = sp.has("shamgrco_flash") || sp.has("shamgrco_notice");
    } catch (e) { /* ignore */ }
    if (!raw && wantFlash && A.job && A.job.type === "profile" && A.job.edit_flash) {
      try { raw = JSON.stringify(A.job.edit_flash); } catch (e) { /* ignore */ }
    }
    if (!raw) return;
    let flash;
    try { flash = JSON.parse(raw); } catch (e) { return; }
    if (!flash || typeof flash !== "object") return;
    const pid = host.getAttribute("data-profile-id") || A.profile_id || "";
    if (flash.profile_id && pid && flash.profile_id !== pid) return;
    if (pid && !flash.profile_id) flash.profile_id = pid;
    paintFlash(flash);
    cleanFlashParams();
    // Re-persist so further reloads keep the banner (profile meta SoT) until dismiss.
    post("shamgrco_persist_profile_flash", {profile_id: pid, flash: JSON.stringify(flash)}).then(() => {
      try { sessionStorage.removeItem("shamgrco_profile_flash"); } catch (e) { /* ignore */ }
    }).catch(() => { /* keep sessionStorage for another reload */ });
  })();

  /* Sticky flash: dismiss clears server-side so reloads do not resurrect it. Never auto-closes. */
  document.addEventListener("click", e => {
    const btn = e.target && e.target.closest && e.target.closest(".sgc-profile-flash-dismiss");
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    const box = btn.closest(".sgc-profile-flash");
    const host = $("#sgc-profile-flash-host");
    const pid = (host && host.getAttribute("data-profile-id")) || A.profile_id || "";
    try { sessionStorage.removeItem("shamgrco_profile_flash"); } catch (err) { /* ignore */ }
    post("shamgrco_dismiss_profile_flash", {profile_id: pid}).then(() => {
      if (box) box.remove();
      if (host && !host.querySelector(".sgc-profile-flash")) host.setAttribute("data-has-php-flash", "0");
    });
  });

  /* Site kind ↔ catalog: catalog prefers Shop (product hubs + lead KPIs); Services and Blog / editorial clear catalog. */
  (function syncSiteKindCatalog() {
    const kind = $("#sgc-site-kind");
    const cat = $("#sgc-catalog-mode");
    if (!kind || !cat) return;
    kind.addEventListener("change", () => {
      if (kind.value !== "shop" && cat.checked) cat.checked = false;
    });
    cat.addEventListener("change", () => {
      if (cat.checked && kind.value !== "shop") kind.value = "shop";
    });
  })();

  /* Profiles: KPI test exclusions (dated leads/purchases subtract). */
  (function kpiAdjustmentsUi() {
    const root = $("#sgc-kpi-adj");
    if (!root) return;
    const body = root.querySelector(".sgc-kpi-adj-body");
    const empty = root.querySelector(".sgc-kpi-adj-empty");
    const status = root.querySelector(".sgc-kpi-adj-status");
    const addBtn = $("#sgc-kpi-adj-add-btn");
    const cancelBtn = $("#sgc-kpi-adj-cancel-btn");
    const pid = root.getAttribute("data-profile-id") || A.profile_id || "";
    let rows = [];
    let editIdx = -1;
    try {
      rows = JSON.parse(root.getAttribute("data-rows") || "[]");
      if (!Array.isArray(rows)) rows = [];
    } catch (e) { rows = []; }

    const kindLabel = (k) => k === "purchases" ? t("kpiAdjPurchases", "Purchases") : t("kpiAdjLeads", "Leads");
    const eventsCsv = (r) => Array.isArray(r.events) ? r.events.join(", ") : String(r.events || "");
    const pagesCsv = (r) => Array.isArray(r.pages) ? r.pages.join(", ") : String(r.pages || "");
    const readForm = () => ({
      kind: ($("#sgc-kpi-adj-kind") || {}).value || "leads",
      from: (($("#sgc-kpi-adj-from") || {}).value || "").trim(),
      to: (($("#sgc-kpi-adj-to") || {}).value || "").trim(),
      count: parseInt((($("#sgc-kpi-adj-count") || {}).value || "0"), 10),
      events: (($("#sgc-kpi-adj-events") || {}).value || "").trim(),
      pages: (($("#sgc-kpi-adj-pages") || {}).value || "").trim(),
      reason: (($("#sgc-kpi-adj-reason") || {}).value || "").trim(),
    });
    const clearForm = () => {
      if ($("#sgc-kpi-adj-count")) $("#sgc-kpi-adj-count").value = "1";
      if ($("#sgc-kpi-adj-events")) $("#sgc-kpi-adj-events").value = "";
      if ($("#sgc-kpi-adj-pages")) $("#sgc-kpi-adj-pages").value = "";
      if ($("#sgc-kpi-adj-reason")) $("#sgc-kpi-adj-reason").value = "";
    };
    const setEditMode = (on) => {
      if (addBtn) addBtn.textContent = on ? t("kpiAdjUpdate", "Update") : t("kpiAdjAdd", "Add");
      if (cancelBtn) cancelBtn.hidden = !on;
    };
    const cancelEdit = () => {
      editIdx = -1;
      clearForm();
      setEditMode(false);
      if (status) status.textContent = "";
    };
    const paint = () => {
      if (!body) return;
      body.innerHTML = rows.map((r, i) => {
        const ev = eventsCsv(r);
        const pg = pagesCsv(r);
        return `<tr data-i="${i}"><td>${esc(kindLabel(r.kind))}</td><td>${esc(r.from || "")}</td><td>${esc(r.to || "")}</td><td>${esc(String(r.count || 0))}</td><td>${esc(ev)}</td><td>${esc(pg)}</td><td>${esc(r.reason || "")}</td><td><button type="button" class="button-link sgc-kpi-adj-edit" data-i="${i}">${esc(t("kpiAdjEdit", "Edit"))}</button> <button type="button" class="button-link-delete sgc-kpi-adj-del" data-i="${i}" aria-label="${esc(t("kpiAdjRemove", "Remove"))}">${esc(t("kpiAdjRemove", "Remove"))}</button></td></tr>`;
      }).join("");
      if (empty) empty.hidden = rows.length > 0;
    };
    paint();

    if (addBtn) addBtn.onclick = () => {
      const f = readForm();
      if (!f.from || !f.to) {
        if (status) status.textContent = t("kpiAdjNeedDates", "Choose a from and to date.");
        return;
      }
      if (!f.count || f.count < 1) {
        if (status) status.textContent = t("kpiAdjNeedCount", "Count must be at least 1.");
        return;
      }
      const row = { kind: f.kind, from: f.from, to: f.to, count: f.count, reason: f.reason, events: f.events, pages: f.pages };
      if (editIdx >= 0 && editIdx < rows.length) {
        const prev = rows[editIdx] || {};
        if (prev.id) row.id = prev.id;
        if (prev.at) row.at = prev.at;
        rows[editIdx] = row;
      } else {
        rows.push(row);
      }
      cancelEdit();
      paint();
    };
    if (cancelBtn) cancelBtn.onclick = () => cancelEdit();

    root.addEventListener("click", (e) => {
      const edit = e.target && e.target.closest && e.target.closest(".sgc-kpi-adj-edit");
      if (edit) {
        e.preventDefault();
        const i = parseInt(edit.getAttribute("data-i"), 10);
        if (Number.isNaN(i) || i < 0 || i >= rows.length) return;
        const r = rows[i] || {};
        editIdx = i;
        if ($("#sgc-kpi-adj-kind")) $("#sgc-kpi-adj-kind").value = r.kind === "purchases" ? "purchases" : "leads";
        if ($("#sgc-kpi-adj-from")) $("#sgc-kpi-adj-from").value = r.from || "";
        if ($("#sgc-kpi-adj-to")) $("#sgc-kpi-adj-to").value = r.to || "";
        if ($("#sgc-kpi-adj-count")) $("#sgc-kpi-adj-count").value = String(r.count || 1);
        if ($("#sgc-kpi-adj-events")) $("#sgc-kpi-adj-events").value = eventsCsv(r);
        if ($("#sgc-kpi-adj-pages")) $("#sgc-kpi-adj-pages").value = pagesCsv(r);
        if ($("#sgc-kpi-adj-reason")) $("#sgc-kpi-adj-reason").value = r.reason || "";
        setEditMode(true);
        if (status) status.textContent = "";
        return;
      }
      const btn = e.target && e.target.closest && e.target.closest(".sgc-kpi-adj-del");
      if (!btn) return;
      e.preventDefault();
      const i = parseInt(btn.getAttribute("data-i"), 10);
      if (Number.isNaN(i) || i < 0 || i >= rows.length) return;
      rows.splice(i, 1);
      if (editIdx === i) cancelEdit();
      else if (editIdx > i) editIdx -= 1;
      paint();
    });

    const saveBtn = $("#sgc-kpi-adj-save");
    if (saveBtn) saveBtn.onclick = async () => {
      if (status) status.textContent = t("kpiAdjSaving", "Saving…");
      saveBtn.disabled = true;
      const r = await post("shamgrco_kpi_adjustments_save", {
        profile_id: pid,
        kpi_adjustments: JSON.stringify(rows),
      });
      saveBtn.disabled = false;
      if (r && r.success) {
        const msg = (r.data && r.data.message) ? String(r.data.message) : t("kpiAdjSaved", "Saved.");
        if (status) status.textContent = msg;
        if (r.data && Array.isArray(r.data.rows)) {
          rows = r.data.rows;
          cancelEdit();
          paint();
        }
      } else {
        const err = (r && r.data && r.data.message) ? String(r.data.message) : (typeof r.data === "string" ? r.data : t("kpiAdjSaveFail", "Save failed."));
        if (status) status.textContent = err;
      }
    };
  })();

  /* Searchable Advice language combobox (Settings). */
  (function adviceLangCombo() {
    const root = document.querySelector("[data-sgc-lang-combo]");
    if (!root) return;
    const toggle = root.querySelector(".sgc-lang-combo-toggle");
    const panel = root.querySelector(".sgc-lang-combo-panel");
    const q = root.querySelector(".sgc-lang-combo-q");
    const hidden = root.querySelector("#sgc-advice-lang");
    const labelEl = root.querySelector(".sgc-lang-combo-label");
    const empty = root.querySelector(".sgc-lang-combo-empty");
    const opts = () => Array.from(root.querySelectorAll(".sgc-lang-combo-opt"));
    if (!toggle || !panel || !q || !hidden || !labelEl) return;

    const open = () => {
      panel.hidden = false;
      toggle.setAttribute("aria-expanded", "true");
      q.value = "";
      filter("");
      q.focus();
    };
    const close = () => {
      panel.hidden = true;
      toggle.setAttribute("aria-expanded", "false");
    };
    const select = (btn) => {
      if (!btn) return;
      const val = btn.getAttribute("data-value") || "";
      const lab = btn.getAttribute("data-label") || btn.textContent || val;
      hidden.value = val;
      labelEl.textContent = lab;
      opts().forEach((o) => {
        const on = o === btn;
        o.classList.toggle("is-selected", on);
        o.setAttribute("aria-selected", on ? "true" : "false");
      });
      close();
      toggle.focus();
    };
    const filter = (term) => {
      const t = String(term || "").trim().toLowerCase();
      let shown = 0;
      root.querySelectorAll(".sgc-lang-combo-group").forEach((g) => {
        let gShown = 0;
        g.querySelectorAll(".sgc-lang-combo-opt").forEach((o) => {
          const hay = ((o.getAttribute("data-label") || "") + " " + (o.getAttribute("data-value") || "")).toLowerCase();
          const ok = !t || hay.indexOf(t) !== -1;
          o.hidden = !ok;
          if (ok) { shown++; gShown++; }
        });
        g.hidden = gShown === 0;
      });
      if (empty) empty.hidden = shown > 0;
    };

    toggle.addEventListener("click", (e) => {
      e.preventDefault();
      if (panel.hidden) open(); else close();
    });
    q.addEventListener("input", () => filter(q.value));
    q.addEventListener("keydown", (e) => {
      if (e.key === "Escape") { e.preventDefault(); close(); toggle.focus(); return; }
      if (e.key === "Enter") {
        e.preventDefault();
        const first = opts().find((o) => !o.hidden);
        if (first) select(first);
      }
      if (e.key === "ArrowDown") {
        e.preventDefault();
        const first = opts().find((o) => !o.hidden);
        if (first) first.focus();
      }
    });
    root.addEventListener("click", (e) => {
      const btn = e.target && e.target.closest && e.target.closest(".sgc-lang-combo-opt");
      if (!btn || !root.contains(btn)) return;
      e.preventDefault();
      select(btn);
    });
    document.addEventListener("click", (e) => {
      if (!panel.hidden && !root.contains(e.target)) close();
    });
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && !panel.hidden) close();
    });
  })();

  /* ---------- WP dashboard widget: trend chart hover tip ---------- */
  (function initDwChartTip() {
    const chart = document.querySelector(".sgc-dw-chart");
    if (!chart) return;
    const tip = chart.querySelector(".sgc-dw-tip");
    const svg = chart.querySelector(".sgc-dw-trend");
    if (!tip || !svg) return;
    const weekOf = (d) => {
      const tpl = t("widgetWeekOf", "Week of %s");
      return tpl.indexOf("%s") >= 0 ? tpl.replace("%s", d) : tpl + " " + d;
    };
    const show = (hit, clientX) => {
      const start = hit.getAttribute("data-start") || "";
      const c = hit.getAttribute("data-c") || "–";
      const i = hit.getAttribute("data-i") || "–";
      tip.innerHTML =
        (start ? `<span class="sgc-dw-tip-d">${esc(weekOf(start))}</span>` : "") +
        `<span class="sgc-dw-tip-row"><span>${esc(t("widgetClicks", "Clicks"))}</span><b>${esc(c)}</b></span>` +
        `<span class="sgc-dw-tip-row"><span>${esc(t("widgetImpr", "Impressions"))}</span><b>${esc(i)}</b></span>`;
      tip.hidden = false;
      const rect = chart.getBoundingClientRect();
      const x = Math.max(70, Math.min(rect.width - 70, clientX - rect.left));
      tip.style.left = x + "px";
      tip.style.top = "12px";
    };
    const hide = () => { tip.hidden = true; };
    svg.addEventListener("pointerover", (e) => {
      const hit = e.target && e.target.closest && e.target.closest(".sgc-dw-hit");
      if (!hit) return;
      show(hit, e.clientX);
    });
    svg.addEventListener("pointermove", (e) => {
      const hit = e.target && e.target.closest && e.target.closest(".sgc-dw-hit");
      if (!hit || tip.hidden) return;
      const rect = chart.getBoundingClientRect();
      tip.style.left = Math.max(70, Math.min(rect.width - 70, e.clientX - rect.left)) + "px";
    });
    svg.addEventListener("pointerout", (e) => {
      const to = e.relatedTarget;
      if (to && (to === svg || svg.contains(to))) return;
      hide();
    });
    svg.addEventListener("focusin", (e) => {
      const hit = e.target && e.target.closest && e.target.closest(".sgc-dw-hit");
      if (!hit) return;
      const r = hit.getBoundingClientRect();
      show(hit, r.left + r.width / 2);
    });
    svg.addEventListener("focusout", hide);
  })();
})();
