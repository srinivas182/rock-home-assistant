/*!
 * HomeRock AI assistant widget.
 *
 * Internal (RightAlly portals):
 *   <script src="https://ai.example.com/widget/widget.js" data-mode="internal"
 *           data-bridge="https://app.example.com/ai_bridge/token" defer></script>
 * Public (website):
 *   <script src="https://ai.example.com/widget/widget.js" data-mode="public" defer></script>
 *
 * No dependencies. Renders inside a closed shadow root so the host page's CSS
 * cannot affect it and it cannot affect the host page. All model text is
 * escaped before the small markdown subset is applied.
 */
(function () {
  'use strict';

  var script = document.currentScript;
  if (!script || window.__homerockAssistantLoaded) return;
  window.__homerockAssistantLoaded = true;

  var MODE = script.getAttribute('data-mode') === 'internal' ? 'internal' : 'public';
  var BRIDGE = script.getAttribute('data-bridge') || '';
  var API = new URL(script.src).origin + '/api/v1/' + MODE;
  var STORE_KEY = 'hr-assistant-' + MODE;

  var state = {
    open: false,
    busy: false,
    conversationId: load('conversation'),
    visitorId: load('visitor') || randomId(),
    token: null,
    tokenExpires: 0,
    turnstileToken: null,
    config: null,
    pendingBooking: null
  };
  save('visitor', state.visitorId);

  // ---------- storage helpers (storage can be blocked; never fail) ----------
  function load(k) { try { return sessionStorage.getItem(STORE_KEY + '-' + k); } catch (e) { return null; } }
  function save(k, v) { try { v == null ? sessionStorage.removeItem(STORE_KEY + '-' + k) : sessionStorage.setItem(STORE_KEY + '-' + k, v); } catch (e) {} }
  function randomId() {
    var a = new Uint8Array(18);
    (window.crypto || window.msCrypto).getRandomValues(a);
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }

  // ---------- markup ----------
  var host = document.createElement('div');
  host.setAttribute('id', 'homerock-assistant');
  document.body.appendChild(host);
  var root = host.attachShadow({ mode: 'closed' });

  root.innerHTML = '' +
    '<style>' +
    ':host{all:initial}' +
    '*{box-sizing:border-box;font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif}' +
    '.launcher{position:fixed;right:20px;bottom:20px;z-index:2147483000;height:52px;padding:0 18px 0 14px;border:0;border-radius:26px;background:#1F4FE0;color:#fff;font-size:14px;font-weight:600;display:flex;align-items:center;gap:10px;cursor:pointer;box-shadow:0 10px 30px rgba(15,26,43,.25)}' +
    '.launcher:focus-visible,button:focus-visible,a:focus-visible,input:focus-visible,textarea:focus-visible{outline:3px solid #9DB4FF;outline-offset:2px}' +
    '.panel{position:fixed;right:20px;bottom:84px;z-index:2147483001;width:min(400px,calc(100vw - 24px));height:min(620px,calc(100vh - 110px));background:#fff;border:1px solid #E1E4E9;border-radius:16px;box-shadow:0 16px 48px rgba(15,26,43,.22);display:none;flex-direction:column;overflow:hidden;color:#111827}' +
    '.panel.open{display:flex}' +
    '@media (max-width:480px){.panel{right:0;bottom:0;width:100vw;height:100vh;border-radius:0}.launcher{right:14px;bottom:14px}}' +
    '.head{background:#0E1A2B;color:#fff;padding:14px 16px;display:flex;align-items:center;gap:10px}' +
    '.logo{width:30px;height:30px;border-radius:8px;background:#1F4FE0;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700}' +
    '.title{display:flex;flex-direction:column;margin-right:auto}.title b{font-size:14px}.title span{font-size:11.5px;color:#A9B6C9}' +
    '.icon{background:transparent;border:0;color:#C9D2E0;width:36px;height:36px;border-radius:8px;cursor:pointer;display:flex;align-items:center;justify-content:center}.icon:hover{background:#1B2A40;color:#fff}' +
    '.log{flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:12px;background:#FAFBFC}' +
    '.msg{max-width:88%;padding:10px 12px;font-size:13.5px;line-height:1.55;word-wrap:break-word}' +
    '.bot{align-self:flex-start;background:#fff;border:1px solid #EEF0F3;border-radius:12px 12px 12px 4px}' +
    '.me{align-self:flex-end;background:#1F4FE0;color:#fff;border-radius:12px 12px 4px 12px;white-space:pre-wrap}' +
    '.bot p{margin:0 0 8px}.bot p:last-child{margin:0}.bot ul,.bot ol{margin:4px 0 8px;padding-left:20px}.bot table{border-collapse:collapse;margin:6px 0;font-size:12.5px;width:100%}.bot th,.bot td{border-bottom:1px solid #EEF0F3;padding:4px 6px;text-align:left}.bot code{background:#F3F5F8;padding:1px 4px;border-radius:4px;font-size:12px}' +
    '.meta{align-self:flex-start;display:flex;flex-wrap:wrap;gap:6px;margin-top:-4px;max-width:88%}' +
    '.chip{font-size:11.5px;color:#4B5563;border:1px solid #E1E4E9;background:#fff;padding:3px 8px;border-radius:6px}' +
    '.rate{background:#fff;border:1px solid #E1E4E9;border-radius:6px;font-size:11.5px;padding:3px 8px;cursor:pointer;color:#374151}.rate[aria-pressed=true]{background:#EEF2FF;border-color:#C9D6FF;color:#1F4FE0}' +
    '.typing{align-self:flex-start;color:#6B7482;font-size:12.5px;padding:4px 2px}' +
    '.form{align-self:stretch;background:#fff;border:1px solid #EEF0F3;border-radius:12px;padding:14px;display:flex;flex-direction:column;gap:8px}' +
    '.form b{font-size:13px}.row{display:grid;grid-template-columns:1fr 1fr;gap:8px}' +
    '.form input[type=text],.form input[type=email],.form input[type=tel],.form select{font:inherit;font-size:13px;border:1px solid #D5DAE1;border-radius:8px;padding:8px 10px;width:100%;color:#111827;background:#fff}' +
    '.consent{display:flex;gap:8px;font-size:11.5px;color:#4B5563;line-height:1.45}.consent input{margin-top:2px;accent-color:#1F4FE0}' +
    '.primary{height:40px;border:0;border-radius:8px;background:#1F4FE0;color:#fff;font-weight:600;font-size:13px;cursor:pointer;text-decoration:none;display:flex;align-items:center;justify-content:center}.primary:disabled{opacity:.6;cursor:default}' +
    '.err{color:#B4481F;font-size:12px}' +
    '.foot{border-top:1px solid #EEF0F3;padding:10px;display:flex;gap:8px;align-items:flex-end;background:#fff}' +
    'textarea{flex:1;resize:none;border:1px solid #D5DAE1;border-radius:10px;padding:10px 12px;font-size:13.5px;max-height:120px;min-height:42px;color:#111827}' +
    '.send{width:42px;height:42px;border:0;border-radius:10px;background:#1F4FE0;color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;flex:none}.send:disabled{opacity:.5;cursor:default}' +
    '.note{font-size:11px;color:#6B7482;padding:0 12px 10px;background:#fff}.note a{color:#1F4FE0}' +
    '.ts{min-height:0}' +
    '@media (prefers-reduced-motion:no-preference){.panel.open{animation:pop .16s ease-out}@keyframes pop{from{opacity:0;transform:translateY(8px)}}}' +
    '</style>' +
    '<button class="launcher" type="button" aria-expanded="false" aria-controls="hr-panel">' +
      '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>' +
      '<span>Ask HomeRock AI</span>' +
    '</button>' +
    '<section class="panel" id="hr-panel" role="dialog" aria-label="HomeRock AI assistant">' +
      '<div class="head"><div class="logo" aria-hidden="true">HR</div>' +
        '<div class="title"><b>HomeRock assistant</b><span>AI assistant</span></div>' +
        '<button class="icon new" type="button" aria-label="New conversation" title="New conversation"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button>' +
        '<button class="icon close" type="button" aria-label="Close assistant"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>' +
      '</div>' +
      '<div class="log" aria-live="polite"></div>' +
      '<div class="ts"></div>' +
      '<form class="foot"><label for="hr-q" style="position:absolute;left:-9999px">Your question</label>' +
        '<textarea id="hr-q" rows="1" maxlength="1500" placeholder="Ask a question"></textarea>' +
        '<button class="send" type="submit" aria-label="Send"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4z"/></svg></button>' +
      '</form>' +
      '<div class="note"></div>' +
    '</section>';

  var $ = function (s) { return root.querySelector(s); };
  var launcher = $('.launcher'), panel = $('.panel'), log = $('.log'), form = $('.foot'),
      input = $('textarea'), sendBtn = $('.send'), note = $('.note'), tsBox = $('.ts');

  // ---------- rendering ----------
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }

  // Small, safe markdown subset: paragraphs, **bold**, `code`, lists, pipe tables.
  function md(text) {
    var lines = esc(text).split('\n'), out = [], list = null, table = [];
    function inline(s) { return s.replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/`([^`]+)`/g, '<code>$1</code>'); }
    function flushList() { if (list) { out.push('</' + list + '>'); list = null; } }
    function flushTable() {
      if (!table.length) return;
      var rows = table.filter(function (r) { return !/^\s*\|?\s*:?-{2,}/.test(r); });
      out.push('<table>' + rows.map(function (r, i) {
        var cells = r.replace(/^\s*\||\|\s*$/g, '').split('|');
        var tag = i === 0 ? 'th' : 'td';
        return '<tr>' + cells.map(function (c) { return '<' + tag + '>' + inline(c.trim()) + '</' + tag + '>'; }).join('') + '</tr>';
      }).join('') + '</table>');
      table = [];
    }
    lines.forEach(function (line) {
      if (/^\s*\|.*\|\s*$/.test(line)) { flushList(); table.push(line); return; }
      flushTable();
      var ul = line.match(/^\s*[-*]\s+(.*)$/), ol = line.match(/^\s*\d+[.)]\s+(.*)$/);
      if (ul || ol) {
        var kind = ul ? 'ul' : 'ol';
        if (list !== kind) { flushList(); out.push('<' + kind + '>'); list = kind; }
        out.push('<li>' + inline((ul || ol)[1]) + '</li>');
        return;
      }
      flushList();
      if (line.trim() === '') return;
      out.push('<p>' + inline(line) + '</p>');
    });
    flushList(); flushTable();
    return out.join('');
  }

  function scroll() { log.scrollTop = log.scrollHeight; }

  function addMe(text) {
    var d = document.createElement('div');
    d.className = 'msg me';
    d.textContent = text;
    log.appendChild(d); scroll();
  }

  function addBot(text, sources, messageId) {
    var d = document.createElement('div');
    d.className = 'msg bot';
    d.innerHTML = md(text);
    log.appendChild(d);
    var meta = document.createElement('div');
    meta.className = 'meta';
    (sources || []).slice(0, 4).forEach(function (s) {
      var c = document.createElement('span'); c.className = 'chip'; c.textContent = s; meta.appendChild(c);
    });
    if (MODE === 'internal' && messageId) {
      ['helpful', 'unhelpful'].forEach(function (r) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'rate'; b.setAttribute('aria-pressed', 'false');
        b.textContent = r === 'helpful' ? 'Helpful' : 'Not helpful';
        b.addEventListener('click', function () {
          rate(messageId, r);
          meta.querySelectorAll('.rate').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
          b.setAttribute('aria-pressed', 'true');
        });
        meta.appendChild(b);
      });
    }
    if (meta.childNodes.length) log.appendChild(meta);
    scroll();
  }

  function typing(on) {
    var t = log.querySelector('.typing');
    if (on && !t) { t = document.createElement('div'); t.className = 'typing'; t.textContent = 'Thinking…'; log.appendChild(t); scroll(); }
    if (!on && t) t.remove();
  }

  // ---------- network ----------
  function getToken() {
    if (MODE !== 'internal') return Promise.resolve(null);
    if (state.token && Date.now() < state.tokenExpires) return Promise.resolve(state.token);
    return fetch(BRIDGE, { credentials: 'include', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) {
        if (r.status === 401) throw new Error('Please sign in to RightAlly again.');
        if (!r.ok) throw new Error('The assistant is not available right now.');
        return r.json();
      })
      .then(function (j) {
        state.token = j.token;
        state.tokenExpires = Date.now() + Math.max(30, (j.expires_in || 300) - 30) * 1000;
        return state.token;
      });
  }

  function api(path, method, body) {
    return getToken().then(function (token) {
      var headers = { 'Accept': 'application/json', 'Content-Type': 'application/json' };
      if (token) headers.Authorization = 'Bearer ' + token;
      return fetch(API + path, { method: method || 'GET', headers: headers, body: body ? JSON.stringify(body) : undefined, credentials: 'omit' });
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.status === 401 && MODE === 'internal') { state.token = null; }
        if (!r.ok && !j.answer) { var e = new Error(j.message || 'Something went wrong. Please try again.'); e.status = r.status; throw e; }
        return j;
      });
    });
  }

  function rate(id, rating) { api('/rate', 'POST', { message_id: id, rating: rating }).catch(function () {}); }

  // ---------- Turnstile (public only, when configured) ----------
  function loadTurnstile(siteKey) {
    if (!siteKey) return;
    var s = document.createElement('script');
    s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    s.async = true;
    s.onload = function () {
      if (!window.turnstile) return;
      var holder = document.createElement('div');
      holder.style.cssText = 'position:fixed;right:24px;bottom:96px;z-index:2147483002';
      document.body.appendChild(holder);
      window.turnstile.render(holder, {
        sitekey: siteKey, size: 'invisible',
        callback: function (t) { state.turnstileToken = t; },
        'expired-callback': function () { state.turnstileToken = null; }
      });
    };
    document.head.appendChild(s);
  }

  // ---------- booking form (public) ----------
  function showBooking(action) {
    if (log.querySelector('.form')) return;
    var f = document.createElement('form');
    f.className = 'form';
    f.noValidate = true;
    f.innerHTML = '<b>' + esc(action.title || 'Book a call with our team') + '</b>' +
      '<div class="row"><input type="text" name="first_name" autocomplete="given-name" placeholder="First name" aria-label="First name" required>' +
      '<input type="text" name="last_name" autocomplete="family-name" placeholder="Last name" aria-label="Last name" required></div>' +
      '<input type="email" name="email" autocomplete="email" placeholder="Email" aria-label="Email" required>' +
      '<input type="tel" name="phone" autocomplete="tel" placeholder="Mobile phone" aria-label="Mobile phone" required>' +
      '<div class="row"><select name="licensed" aria-label="Are you licensed?"><option value="">Licensed?</option><option value="1">Yes, licensed</option><option value="0">Not yet</option></select>' +
      '<input type="text" name="location" autocomplete="address-level1" placeholder="State or city" aria-label="State or city"></div>' +
      '<label class="consent"><input type="checkbox" name="consent" required><span>' + esc(action.consent_text || (state.config && state.config.consent_text) || '') + '</span></label>' +
      '<div class="err" role="alert"></div>' +
      '<button class="primary" type="submit">Choose a call time</button>';
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var err = f.querySelector('.err'), btn = f.querySelector('button');
      var data = {
        first_name: f.first_name.value.trim(), last_name: f.last_name.value.trim(),
        email: f.email.value.trim(), phone: f.phone.value.trim(),
        licensed: f.licensed.value === '' ? null : f.licensed.value === '1',
        location: f.location.value.trim(), consent: f.consent.checked,
        calendar: action.calendar, reason: action.reason,
        conversation_id: state.conversationId, visitor_id: state.visitorId,
        turnstile_token: state.turnstileToken
      };
      if (!data.first_name || !data.last_name || !data.email || !data.phone) { err.textContent = 'Please fill in your name, email and phone.'; return; }
      if (!data.consent) { err.textContent = 'Please tick the consent box so we can contact you.'; return; }
      btn.disabled = true; err.textContent = '';
      api('/lead', 'POST', data).then(function (j) {
        f.innerHTML = '<b>Thanks, ' + esc(data.first_name) + '!</b><p style="margin:0;font-size:13px">' + esc(j.message || 'Our team will be in touch.') + '</p>' +
          (j.calendar_url ? '<a class="primary" target="_blank" rel="noopener" href="' + esc(j.calendar_url) + '">Pick a time</a>' : '');
      }).catch(function (e2) { btn.disabled = false; err.textContent = e2.message; });
    });
    log.appendChild(f); scroll();
  }

  // ---------- conversation ----------
  function ask(text) {
    if (state.busy || !text) return;
    state.busy = true; sendBtn.disabled = true;
    addMe(text); typing(true);
    var body = { message: text, conversation_id: state.conversationId };
    if (MODE === 'public') { body.visitor_id = state.visitorId; body.turnstile_token = state.turnstileToken; }
    api('/chat', 'POST', body).then(function (j) {
      typing(false);
      if (j.conversation_id) { state.conversationId = j.conversation_id; save('conversation', j.conversation_id); }
      addBot(j.answer || '', j.sources, j.message_id);
      (j.actions || []).forEach(function (a) { if (a.type === 'show_booking_form') showBooking(a); });
    }).catch(function (e) {
      typing(false);
      addBot(e.message || 'Something went wrong. Please try again.');
    }).then(function () {
      state.busy = false; sendBtn.disabled = false;
      var openForm = log.querySelector('.form input[name=first_name]');
      (openForm && !openForm.value ? openForm : input).focus();
    });
  }

  function greet() {
    if (log.childNodes.length) return;
    var g = state.config && state.config.greeting;
    addBot(g || (MODE === 'internal' ? 'Ask me about your deals, earnings, caps or team.' : "Hi! Ask me how HomeRock works for agents, or book a call with our team."));
  }

  function toggle(open) {
    state.open = open;
    panel.classList.toggle('open', open);
    launcher.setAttribute('aria-expanded', String(open));
    if (open) {
      if (!state.config) {
        api('/config').then(function (c) {
          state.config = c;
          if (MODE === 'public') {
            if (c.enabled === false) { host.remove(); return; }
            loadTurnstile(c.turnstile_site_key);
            note.innerHTML = 'Your details go only to HomeRock.' + (c.privacy_url ? ' <a target="_blank" rel="noopener" href="' + esc(c.privacy_url) + '">Privacy</a>' : '');
          } else {
            note.textContent = 'Answers use only data you can already see in RightAlly.';
          }
          greet();
        }).catch(function (e) { state.config = {}; greet(); if (e.message) addBot(e.message); });
      } else { greet(); }
      setTimeout(function () { input.focus(); }, 50);
    } else { launcher.focus(); }
  }

  launcher.addEventListener('click', function () { toggle(!state.open); });
  $('.close').addEventListener('click', function () { toggle(false); });
  $('.new').addEventListener('click', function () { state.conversationId = null; save('conversation', null); log.innerHTML = ''; greet(); input.focus(); });
  root.addEventListener('keydown', function (e) { if (e.key === 'Escape' && state.open) toggle(false); });
  form.addEventListener('submit', function (e) { e.preventDefault(); var t = input.value.trim(); input.value = ''; input.style.height = ''; ask(t); });
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit')); } });
  input.addEventListener('input', function () { input.style.height = 'auto'; input.style.height = Math.min(120, input.scrollHeight) + 'px'; });
})();
