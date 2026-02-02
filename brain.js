// brain.js — stable analysis + anti-gibberish + coming-soon toast
(() => {
  const API_URL = '/api/analyze/'; // same domain PHP endpoint

  const textarea = document.getElementById('problem');
  const analyzeBtn = document.getElementById('analyzeBtn');
  const counter = document.getElementById('counter');
  const category = document.getElementById('category');

  const warn = document.getElementById('warn');
  const tipText = document.getElementById('tipText');
  const clarityBadge = document.getElementById('clarityBadge');

  const statusDot = document.getElementById('statusDot');
  const statusText = document.getElementById('statusText');

  const toast = document.getElementById('toast');

  const resultEmpty = document.getElementById('resultEmpty');
  const resultBody = document.getElementById('resultBody');
  const scoreNum = document.getElementById('scoreNum');
  const resultSummary = document.getElementById('resultSummary');
  const confidenceBadge = document.getElementById('confidenceBadge');
  const caseBadge = document.getElementById('caseBadge');
  const copyCaseBtn = document.getElementById('copyCaseBtn');
  const reasonsEl = document.getElementById('reasons');
  const missingEl = document.getElementById('missing');

  const how = document.getElementById('how');
  const howBtn = document.getElementById('howBtn');
  const howBody = document.getElementById('howBody');

  const planBtns = document.querySelectorAll('[data-coming-soon="1"]');

  let lastCaseId = '';
  let toastTimer = null;

  const tips = {
    general: "Add who/what/when + any risk or consequence.",
    emotional: "Add what triggered it, how intense it feels, and how often it happens.",
    legal: "Add who is involved, any evidence/messages, and deadlines/dates.",
    financial: "Add amounts, deadlines, and what could be lost."
  };

  function setTip() {
    const c = category?.value || 'general';
    if (tipText) tipText.textContent = tips[c] || tips.general;
  }

  function showToast(msg, ms=2600) {
    if (!toast) return;
    toast.textContent = msg;
    toast.hidden = false;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toast.hidden = true;
      toast.textContent = '';
    }, ms);
  }

  // iOS/Safari: reset any stuck toast on bfcache restore
  window.addEventListener('pageshow', () => {
    if (toast) {
      toast.hidden = true;
      toast.textContent = '';
    }
    updateCounter();
    updateClarity();
    setTip();
  });

  function updateCounter() {
    if (!textarea || !counter) return;
    const len = (textarea.value || '').trim().length;
    counter.textContent = `${len} / 1500`;
    analyzeBtn.disabled = len < 10;
  }

  function gibberishScore(text) {
    const t = (text || '').trim();
    if (!t) return 0;

    const len = t.length;
    const letters = (t.match(/[A-Za-z]/g) || []).length;
    const spaces = (t.match(/\s/g) || []).length;
    const words = (t.toLowerCase().match(/[a-z]+/g) || []);
    const uniqueWords = new Set(words).size;

    // long repeated same char: hhhhhhh
    const maxRun = (() => {
      let m=1, r=1;
      for (let i=1;i<t.length;i++) {
        if (t[i]===t[i-1]) r++; else r=1;
        if (r>m) m=r;
      }
      return m;
    })();

    const vowelRatio = (() => {
      const v = (t.match(/[aeiou]/gi) || []).length;
      return letters ? v/letters : 0;
    })();

    const wordCount = words.length;
    const wordVar = wordCount ? (uniqueWords/wordCount) : 0;

    // heuristics: return 0..100 "quality"
    let q = 100;
    if (len < 25) q -= 25;
    if (wordCount < 6) q -= 25;
    if (letters/Math.max(1,len) < 0.45) q -= 20;
    if (maxRun >= 6) q -= 35;
    if (vowelRatio < 0.25) q -= 20;
    if (wordVar < 0.35 && wordCount >= 6) q -= 10;

    // obvious nonsense patterns
    if (/^[a-z]+$/i.test(t) && wordCount <= 1) q -= 60;

    return Math.max(0, Math.min(100, q));
  }

  function clarityFromQuality(q, len) {
    if (q < 25 || len < 15) return 'low';
    if (q < 55 || len < 45) return 'medium';
    return 'high';
  }

  function updateClarity() {
    if (!textarea || !clarityBadge) return;
    const text = textarea.value || '';
    const q = gibberishScore(text);
    const c = clarityFromQuality(q, text.trim().length);

    clarityBadge.textContent = `Clarity: ${c}`;
    clarityBadge.classList.remove('badge-good','badge-warn','badge-bad');
    if (c === 'high') clarityBadge.classList.add('badge-good');
    else if (c === 'medium') clarityBadge.classList.add('badge-warn');
    else clarityBadge.classList.add('badge-bad');
  }

  function setStatus(kind, txt) {
    if (!statusDot || !statusText) return;
    statusDot.classList.remove('dot-good','dot-warn','dot-bad');
    if (kind === 'good') statusDot.classList.add('dot-good');
    else if (kind === 'bad') statusDot.classList.add('dot-bad');
    else statusDot.classList.add('dot-warn');
    statusText.textContent = txt;
  }

  async function pingBackend() {
    try {
      const res = await fetch(API_URL, { method: 'GET', cache: 'no-store' });
      if (res.ok) setStatus('good','Online');
      else setStatus('warn','Waking…');
    } catch {
      setStatus('bad','Offline');
    }
  }

  function esc(s) {
    return (s ?? '').toString()
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#39;");
  }

  function renderResult(data) {
    // hide empty
    if (resultEmpty) resultEmpty.hidden = true;
    if (resultBody) resultBody.hidden = false;

    const score = typeof data.score === 'number' ? data.score : 0;
    const summary = data.summary || '';
    const conf = data.confidence || 'low';
    const cid = data.caseID || '';

    scoreNum.textContent = String(score);
    resultSummary.textContent = summary;
    confidenceBadge.textContent = `Confidence: ${conf}`;
    caseBadge.textContent = cid ? `Case: ${cid}` : 'Case: —';
    lastCaseId = cid;

    reasonsEl.innerHTML = '';
    (data.reasons || []).slice(0,6).forEach(r => {
      const li = document.createElement('li');
      li.innerHTML = esc(r);
      reasonsEl.appendChild(li);
    });

    missingEl.innerHTML = '';
    (data.missing || []).slice(0,6).forEach(m => {
      const li = document.createElement('li');
      li.innerHTML = esc(m);
      missingEl.appendChild(li);
    });
  }

  async function analyze() {
    if (!textarea) return;
    const text = textarea.value || '';
    const trimmed = text.trim();

    warn.hidden = true;
    warn.textContent = '';

    // quality gate: nonsense -> score 0 + low clarity, no backend call
    const q = gibberishScore(trimmed);
    const clarity = clarityFromQuality(q, trimmed.length);

    if (trimmed.length < 10) {
      showToast("Please write at least 10 characters.");
      return;
    }

    if (clarity === 'low' && q < 35) {
      renderResult({
        score: 0,
        confidence: 'low',
        caseID: '',
        summary: "Low clarity. Please describe the real situation in words (who/what/when/why).",
        reasons: ["Text looks unclear or random.", "Not enough meaningful details to estimate severity."],
        missing: ["Who is involved?", "What happened?", "When did it happen?", "What is the risk or consequence?"]
      });
      showToast("Low clarity — add real details for a reliable estimate.");
      return;
    }

    analyzeBtn.disabled = true;
    analyzeBtn.classList.add('loading');

    try {
      const controller = new AbortController();
      const t = setTimeout(() => controller.abort(), 15000);

      const res = await fetch(API_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ text: trimmed, category: category?.value || 'general', clientClarity: clarity }),
        signal: controller.signal
      });

      clearTimeout(t);

      if (!res.ok) throw new Error('bad response');

      const data = await res.json();
      renderResult(data);
      showToast("Done.");
    } catch (e) {
      // graceful fallback
      renderResult({
        score: clarity === 'high' ? 5 : 3,
        confidence: 'low',
        caseID: '',
        summary: "Backend not reachable right now — this is a local estimate based on clarity only.",
        reasons: ["Backend request failed.", "Showing a local informational estimate."],
        missing: ["Try again in a moment.", "Add more concrete details."]
      });
      showToast("Backend offline — showing a local estimate.");
    } finally {
      analyzeBtn.disabled = (textarea.value || '').trim().length < 10;
      analyzeBtn.classList.remove('loading');
    }
  }

  // Bind events
  textarea?.addEventListener('input', () => {
    updateCounter();
    updateClarity();
  });
  textarea?.addEventListener('focus', () => {
    updateCounter();
    updateClarity();
  });
  category?.addEventListener('change', setTip);

  analyzeBtn?.addEventListener('click', analyze);

  // Coming soon only on click
  planBtns.forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      showToast("Coming soon — payments aren’t enabled yet.");
    });
  });

  // How it works toggle
  howBtn?.addEventListener('click', () => {
    const open = how?.getAttribute('data-open') === '1';
    how?.setAttribute('data-open', open ? '0' : '1');
    howBtn.setAttribute('aria-expanded', open ? 'false' : 'true');
    if (howBody) howBody.hidden = open;
  });

  // Copy case ID
  copyCaseBtn?.addEventListener('click', async () => {
    if (!lastCaseId) {
      showToast("No case ID to copy.");
      return;
    }
    try {
      await navigator.clipboard.writeText(lastCaseId);
      showToast("Case ID copied.");
    } catch {
      // fallback
      const ta = document.createElement('textarea');
      ta.value = lastCaseId;
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      ta.remove();
      showToast("Case ID copied.");
    }
  });

  // Init
  setTip();
  updateCounter();
  updateClarity();
  pingBackend();
})();
