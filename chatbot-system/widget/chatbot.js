(() => {
  if (document.getElementById('techaid-ai-root')) return;

  const scriptEl = document.currentScript;
  const baseUrl = scriptEl ? scriptEl.src.replace(/\/widget\/chatbot\.js.*$/, '') : 'chatbot-system';

  const host = document.createElement('div');
  host.id = 'techaid-ai-root';
  host.style.display = 'none';
  document.body.appendChild(host);
  const shadow = host.attachShadow({ mode: 'open' });

  let settings = {
    chatbot_enabled: '1',
    chatbot_name: 'TechAid AI Assistant',
    chatbot_subtitle: 'Your Intelligent IT Service Partner',
    welcome_popup_enabled: '1',
    welcome_popup_delay: '4',
    welcome_popup_frequency: 'once_per_session',
    welcome_title: 'TechAid AI Assistant',
    welcome_message_en: "Hello! Welcome to TechAid Technology.\nWe help businesses simplify their technology with reliable IT solutions.\nHow can we help you today?",
    welcome_message_bn: "স্বাগতম TechAid Technology-তে!\nআপনার ব্যবসার প্রযুক্তিগত প্রয়োজন সহজ করতে আমরা আছি আপনার পাশে।\nআপনার কী ধরনের IT Support বা Solution প্রয়োজন?",
    welcome_show_services: '1',
    welcome_show_language: '1',
    language_default_mode: 'auto',
    whatsapp_enabled: '1',
    whatsapp_number: '8801620903488',
    whatsapp_label: 'Talk to us on WhatsApp',
    whatsapp_message_en: 'Hello TechAid Technology, I would like to know more about your IT services.',
    whatsapp_message_bn: 'আসসালামু আলাইকুম, আমি TechAid Technology-এর IT Services সম্পর্কে জানতে চাই।',
    lead_collection_enabled: '1',
    lead_require_consent: '1'
  };

  let sessionId = localStorage.getItem('techaid_cb_session') || '';
  let langMode = localStorage.getItem('techaid_cb_lang') || 'auto';
  let serviceContext = '';
  let servicesList = [];
  let lastFailedMsg = '';

  shadow.innerHTML = `
    <style>
      @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Bengali:wght@400;500;600;700&display=swap');
      * { box-sizing: border-box; font-family: 'Inter', 'Noto Sans Bengali', system-ui, -apple-system, sans-serif; -webkit-font-smoothing: antialiased; }
      .fab {
        position: fixed; bottom: 24px; right: 24px; z-index: 99998;
        width: 58px; height: 58px; border-radius: 50%; border: none; cursor: pointer;
        background: linear-gradient(135deg, #0B2D57, #1554A5);
        color: #fff; box-shadow: 0 10px 28px rgba(11,45,87,0.38);
        display: flex; align-items: center; justify-content: center;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
      }
      .fab:hover { transform: scale(1.06); box-shadow: 0 14px 32px rgba(0,210,255,0.35); }
      .fab-dot {
        position: absolute; top: 2px; right: 2px; width: 14px; height: 14px;
        border-radius: 50%; background: #22c55e; border: 2.5px solid #fff;
        box-shadow: 0 0 0 2px rgba(34,197,94,0.35);
      }
      .welcome-card {
        position: fixed; bottom: 86px; right: 24px; z-index: 99997;
        width: 400px; max-width: calc(100vw - 32px); max-height: calc(100vh - 165px);
        background: #fff; border-radius: 18px; border: 1px solid #e2e8f0;
        box-shadow: 0 20px 48px rgba(7,25,54,0.25); overflow: hidden;
        display: none; flex-direction: column;
      }
      .welcome-card.open { display: flex; }
      .wc-top {
        background: linear-gradient(160deg, #071936 0%, #0B2D57 100%);
        color: #fff; padding: 10px 14px;
      }
      .wc-hdr { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
      .wc-brand { display: flex; align-items: center; gap: 10px; }
      .wc-bot-icon {
        width: 34px; height: 34px; border-radius: 10px; background: rgba(0,210,255,0.14);
        border: 1px solid rgba(0,210,255,0.3); color: #00D2FF;
        display: flex; align-items: center; justify-content: center; flex-shrink: 0;
      }
      .wc-title { font-size: 15px; font-weight: 700; letter-spacing: -0.01em; }
      .wc-sub { font-size: 12px; color: #38bdf8; }
      .wc-hdr-right { display: flex; align-items: center; gap: 6px; }
      .wc-online {
        font-size: 11px; font-weight: 700; color: #34d399; background: rgba(16,185,129,0.15);
        border: 1px solid rgba(52,211,153,0.35); padding: 2px 8px; border-radius: 999px;
      }
      .wc-close { background: none; border: none; color: #cbd5e1; font-size: 18px; cursor: pointer; padding: 2px 5px; line-height: 1; }
      .wc-greet-title { font-size: 18px; font-weight: 700; line-height: 1.25; letter-spacing: -0.02em; margin-bottom: 3px; }
      .wc-msg { font-size: 12.5px; color: #e2e8f0; line-height: 1.4; white-space: pre-line; }
      .wc-divider { height: 1px; background: rgba(255,255,255,0.12); margin: 8px 0; }
      .wc-lang-lbl { font-size: 12px; font-weight: 600; margin-bottom: 6px; color: #e2e8f0; }
      .wc-langs { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
      .wc-lang-btn {
        padding: 6px 8px; border-radius: 8px; border: 1px solid rgba(56,189,248,0.35);
        background: rgba(255,255,255,0.04); font-size: 13px; font-weight: 600; cursor: pointer; color: #fff;
        transition: all 0.15s ease;
      }
      .wc-lang-btn:hover { background: rgba(255,255,255,0.1); }
      .wc-lang-btn.active { background: #0284c7; border-color: #38bdf8; }
      .wc-body { padding: 8px 14px 12px; font-size: 13px; color: #0f172a; background: #fff; overflow-y: auto; }
      .wc-svc-lbl { font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 6px; }
      .wc-services { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; margin-bottom: 8px; }
      .wc-svc {
        padding: 6px 8px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff;
        cursor: pointer; text-align: left; font-size: 12px; font-weight: 600; line-height: 1.25; color: #0f172a;
        display: flex; align-items: center; gap: 6px; transition: all 0.15s ease;
      }
      .wc-svc:hover { border-color: #0284c7; background: #f0f9ff; }
      .wc-svc-ico { color: #0284c7; flex-shrink: 0; font-size: 11px; }
      .wc-actions { display: flex; flex-direction: row; gap: 8px; align-items: stretch; }
      .btn-primary {
        flex: 1; padding: 9px 10px; border-radius: 9px; border: none; cursor: pointer;
        background: #0284c7; color: #fff; font-size: 13px; font-weight: 600; white-space: nowrap;
      }
      .btn-primary:hover { background: #0369a1; }
      .btn-wa {
        padding: 9px 12px; border-radius: 9px; border: 1px solid #10b981;
        background: #ecfdf5; color: #047857; font-size: 13px; font-weight: 600;
        text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 5px; white-space: nowrap;
      }
      .win {
        position: fixed; bottom: 90px; right: 24px; z-index: 99999;
        width: 390px; max-width: calc(100vw - 32px); height: min(500px, calc(100vh - 185px)); max-height: calc(100vh - 185px);
        background: #fff; border-radius: 18px; overflow: hidden;
        box-shadow: 0 20px 50px rgba(6,23,52,0.28); border: 1px solid #e2e8f0;
        display: none; flex-direction: column;
      }
      .win.open { display: flex; }
      @media (max-width: 640px) {
        .win { bottom: 0; right: 0; width: 100vw; max-width: 100vw; height: 100dvh; max-height: 100dvh; border-radius: 0; }
        .welcome-card { bottom: 90px; right: 12px; left: 12px; width: auto; }
      }
      .hdr {
        background: linear-gradient(135deg, #071936, #1554A5); color: #fff;
        padding: 12px 14px; display: flex; align-items: center; justify-content: space-between; gap: 8px;
      }
      .hdr-left { display: flex; align-items: center; gap: 8px; min-width: 0; }
      .hdr-title { font-size: 14px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
      .hdr-sub { font-size: 11px; color: #00D2FF; }
      .hdr-right { display: flex; align-items: center; gap: 6px; }
      .hdr-select {
        background: rgba(255,255,255,0.15); color: #fff; border: 1px solid rgba(255,255,255,0.25);
        border-radius: 6px; font-size: 11px; padding: 3px 6px; cursor: pointer;
      }
      .hdr-select option { color: #0f172a; }
      .hdr-btn { background: none; border: none; color: #fff; cursor: pointer; font-size: 15px; padding: 3px 5px; }
      .msgs { flex: 1; padding: 14px; overflow-y: auto; background: #f8fafc; display: flex; flex-direction: column; gap: 10px; }
      .msg-wrap { display: flex; flex-direction: column; max-width: 84%; }
      .msg-wrap.user { align-self: flex-end; align-items: flex-end; }
      .msg-wrap.assistant { align-self: flex-start; align-items: flex-start; }
      .bubble {
        padding: 11px 14px; border-radius: 14px; font-size: 14.5px; font-weight: 400; line-height: 1.6; letter-spacing: 0.005em; white-space: pre-wrap; word-break: break-word;
      }
      .user .bubble { background: #1554A5; color: #fff; border-bottom-right-radius: 4px; }
      .assistant .bubble { background: #fff; color: #0f172a; border: 1px solid #e2e8f0; border-bottom-left-radius: 4px; }
      .ts { font-size: 12px; color: #64748b; margin-top: 4px; }
      .typing { font-size: 12px; color: #64748b; font-style: italic; padding: 4px 8px; }
      .quick-bar {
        padding: 8px 12px; background: #fff; border-top: 1px solid #e2e8f0;
        display: flex; flex-wrap: wrap; gap: 6px;
      }
      .q-chip {
        padding: 5px 10px; border-radius: 999px; border: 1px solid #cbd5e1;
        background: #f8fafc; font-size: 11px; color: #0B2D57; cursor: pointer; flex-shrink: 0;
      }
      .q-chip.wa { background: #ecfdf5; border-color: #10b981; color: #047857; text-decoration: none; font-weight: 600; }
      .input-row {
        padding: 10px 12px; background: #fff; border-top: 1px solid #e2e8f0; display: flex; gap: 8px; align-items: center;
      }
      .input-row input {
        flex: 1; padding: 9px 12px; border-radius: 10px; border: 1px solid #cbd5e1; font-size: 13px; outline: none;
      }
      .input-row input:focus { border-color: #1554A5; }
      .send-btn {
        padding: 9px 14px; border-radius: 10px; border: none; background: #0B2D57; color: #fff;
        font-size: 13px; font-weight: 700; cursor: pointer;
      }
      .retry-btn { margin-top: 6px; padding: 4px 10px; border-radius: 6px; border: 1px solid #ef4444; background: #fef2f2; color: #dc2626; font-size: 11px; cursor: pointer; }
    </style>

    <div class="welcome-card" id="wc">
      <div class="wc-top">
        <div class="wc-hdr">
          <div class="wc-brand">
            <div class="wc-bot-icon">🤖</div>
            <div>
              <div class="wc-title" id="wc-title">TechAid AI Assistant</div>
              <div class="wc-sub" id="wc-sub">Your Intelligent IT Service Partner</div>
            </div>
          </div>
          <div class="wc-hdr-right">
            <span class="wc-online">Online</span>
            <button class="wc-close" id="wc-close" aria-label="Close">×</button>
          </div>
        </div>
        <div class="wc-greet-title" id="wc-greet-title">Hello! Welcome to TechAid 👋</div>
        <div class="wc-msg" id="wc-msg"></div>
        <div class="wc-divider"></div>
        <div class="wc-lang-lbl">Choose your language</div>
        <div class="wc-langs" id="wc-langs">
          <button type="button" class="wc-lang-btn" data-lang="bn">বাংলা</button>
          <button type="button" class="wc-lang-btn" data-lang="en">English</button>
        </div>
      </div>
      <div class="wc-body">
        <div class="wc-svc-lbl">Explore Our Services</div>
        <div class="wc-services" id="wc-services"></div>
        <div class="wc-actions">
          <button type="button" class="btn-primary" id="wc-start">Start Chat →</button>
          <a href="#" target="_blank" rel="noopener noreferrer" class="btn-wa" id="wc-wa">WhatsApp</a>
        </div>
      </div>
    </div>

    <div class="win" id="win" role="dialog" aria-label="TechAid AI Assistant">
      <div class="hdr">
        <div class="hdr-left">
          <div>
            <div class="hdr-title" id="hdr-title">TechAid AI Assistant</div>
            <div class="hdr-sub" id="hdr-sub">Online • IT Consultant</div>
          </div>
        </div>
        <div class="hdr-right">
          <select class="hdr-select" id="lang-select" aria-label="Language">
            <option value="auto">Auto</option>
            <option value="bn">বাংলা</option>
            <option value="en">EN</option>
          </select>
          <button class="hdr-btn" id="clear-btn" title="Clear chat" aria-label="Clear chat">🗑</button>
          <button class="hdr-btn" id="close-btn" title="Close" aria-label="Close">×</button>
        </div>
      </div>
      <div class="msgs" id="msgs"></div>
      <div class="quick-bar" id="quick-bar">
        <button type="button" class="q-chip" data-q="What services do you provide?">Services</button>
        <button type="button" class="q-chip" data-q="আমার অফিসের জন্য IT Support প্রয়োজন।">IT Support (বাংলা)</button>
        <button type="button" class="q-chip" data-q="I need a quotation for my office.">Get Quote</button>
        <a href="#" target="_blank" rel="noopener noreferrer" class="q-chip wa" id="chat-wa">WhatsApp</a>
      </div>
      <form class="input-row" id="chat-form">
        <input type="text" id="chat-input" placeholder="Type in Bangla, Banglish or English..." autocomplete="off" maxlength="2000">
        <button type="submit" class="send-btn" id="send-btn">Send</button>
      </form>
    </div>

    <button class="fab" id="fab" aria-label="Open TechAid AI Assistant">
      <span class="fab-dot" aria-hidden="true"></span>
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
      </svg>
    </button>
  `;

  const wc = shadow.getElementById('wc');
  const win = shadow.getElementById('win');
  const fab = shadow.getElementById('fab');
  const msgs = shadow.getElementById('msgs');
  const langSelect = shadow.getElementById('lang-select');
  const chatInput = shadow.getElementById('chat-input');

  function waUrl() {
    const num = (settings.whatsapp_number || '8801620903488').replace(/\D+/g, '');
    const text = langMode === 'bn' ? (settings.whatsapp_message_bn || '') : (settings.whatsapp_message_en || '');
    return 'https://wa.me/' + num + (text ? '?text=' + encodeURIComponent(text) : '');
  }

  function updateLanguageUI() {
    langSelect.value = langMode;
    localStorage.setItem('techaid_cb_lang', langMode);
    shadow.querySelectorAll('.wc-lang-btn').forEach(b => {
      b.classList.toggle('active', b.dataset.lang === langMode);
    });
    const wcMsg = shadow.getElementById('wc-msg');
    wcMsg.textContent = langMode === 'bn' ? settings.welcome_message_bn : settings.welcome_message_en;
    const url = waUrl();
    shadow.getElementById('wc-wa').href = url;
    shadow.getElementById('wc-wa').textContent = settings.whatsapp_label || 'Talk to us on WhatsApp';
    shadow.getElementById('chat-wa').href = url;
  }

  function formatMessage(text) {
    const escaped = String(text || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
    return escaped
      .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
      .replace(/\*(.+?)\*/g, '<em>$1</em>')
      .replace(/`([^`]+)`/g, '<strong>$1</strong>')
      .replace(/\n/g, '<br>');
  }

  function appendMsg(sender, text, ts, isError) {
    const wrap = document.createElement('div');
    wrap.className = 'msg-wrap ' + sender;
    const bubble = document.createElement('div');
    bubble.className = 'bubble';
    bubble.innerHTML = formatMessage(text);
    wrap.appendChild(bubble);
    if (isError && lastFailedMsg) {
      const rBtn = document.createElement('button');
      rBtn.type = 'button';
      rBtn.className = 'retry-btn';
      rBtn.textContent = 'Retry';
      rBtn.onclick = () => { rBtn.remove(); sendMessage(lastFailedMsg); };
      wrap.appendChild(rBtn);
    }
    const timeEl = document.createElement('div');
    timeEl.className = 'ts';
    timeEl.textContent = ts || new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    wrap.appendChild(timeEl);
    msgs.appendChild(wrap);
    msgs.scrollTop = msgs.scrollHeight;
  }

  async function sendMessage(text) {
    if (!text.trim()) return;
    lastFailedMsg = text;
    appendMsg('user', text);
    chatInput.value = '';
    const typing = document.createElement('div');
    typing.className = 'typing';
    typing.textContent = langMode === 'bn' ? 'TechAid AI লিখছে...' : 'TechAid AI is typing...';
    msgs.appendChild(typing);
    msgs.scrollTop = msgs.scrollHeight;

    try {
      const res = await fetch(baseUrl + '/api/chat.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          session_id: sessionId,
          message: text,
          language: langMode,
          service_context: serviceContext
        })
      });
      const data = await res.json();
      typing.remove();
      if (!res.ok || !data.ok) {
        appendMsg('assistant', data.error || 'Sorry, something went wrong.', '', true);
        return;
      }
      if (data.session_id) {
        sessionId = data.session_id;
        localStorage.setItem('techaid_cb_session', sessionId);
      }
      lastFailedMsg = '';
      appendMsg('assistant', data.reply);
    } catch (e) {
      typing.remove();
      appendMsg('assistant', 'Network error. Please try again.', '', true);
    }
  }

  function openChat(initialPrompt) {
    wc.classList.remove('open');
    win.classList.add('open');
    if (msgs.children.length === 0) {
      const greet = langMode === 'bn' ? settings.welcome_message_bn : settings.welcome_message_en;
      appendMsg('assistant', greet);
    }
    if (initialPrompt) sendMessage(initialPrompt);
    setTimeout(() => chatInput.focus(), 100);
  }

  fab.onclick = () => {
    wc.classList.remove('open');
    if (win.classList.contains('open')) win.classList.remove('open');
    else openChat();
  };
  shadow.getElementById('close-btn').onclick = () => win.classList.remove('open');
  shadow.getElementById('wc-start').onclick = () => openChat();
  shadow.getElementById('wc-close').onclick = () => {
    wc.classList.remove('open');
    sessionStorage.setItem('techaid_wc_dismissed', '1');
    localStorage.setItem('techaid_wc_dismissed', '1');
  };

  langSelect.onchange = () => { langMode = langSelect.value; updateLanguageUI(); };
  shadow.querySelectorAll('.wc-lang-btn').forEach(btn => {
    btn.onclick = () => { langMode = btn.dataset.lang; updateLanguageUI(); };
  });

  shadow.getElementById('clear-btn').onclick = async () => {
    msgs.innerHTML = '';
    serviceContext = '';
    if (sessionId) {
      await fetch(baseUrl + '/api/session.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ session_id: sessionId, action: 'clear' })
      }).catch(() => {});
    }
    openChat();
  };

  shadow.querySelectorAll('.q-chip[data-q]').forEach(chip => {
    chip.onclick = () => sendMessage(chip.dataset.q);
  });

  shadow.getElementById('chat-form').onsubmit = (e) => {
    e.preventDefault();
    sendMessage(chatInput.value);
  };

  // Initialize session, settings & services
  Promise.all([
    fetch(baseUrl + '/api/session.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ session_id: sessionId })
    }).then(r => r.json()).catch(() => null),
    fetch(baseUrl + '/api/services.php').then(r => r.json()).catch(() => null)
  ]).then(([sessData, svcData]) => {
    if (sessData && sessData.ok) {
      sessionId = sessData.session_id;
      localStorage.setItem('techaid_cb_session', sessionId);
      if (sessData.settings) {
        settings = Object.assign(settings, sessData.settings);
      }
      if (settings.chatbot_enabled === '0') {
        host.remove();
        return;
      }
      host.style.display = '';
      shadow.getElementById('wc-title').textContent = settings.welcome_title || settings.chatbot_name;
      shadow.getElementById('hdr-title').textContent = settings.chatbot_name;
      shadow.getElementById('wc-sub').textContent = settings.chatbot_subtitle;
      if (!localStorage.getItem('techaid_cb_lang') && settings.language_default_mode) {
        langMode = settings.language_default_mode;
      }
      if (Array.isArray(sessData.history) && sessData.history.length > 0) {
        sessData.history.forEach(h => appendMsg(h.sender, h.message, h.created_at ? h.created_at.slice(11, 16) : ''));
      }
    }

    if (svcData && svcData.ok && Array.isArray(svcData.services)) {
      servicesList = svcData.services;
      const svcContainer = shadow.getElementById('wc-services');
      if (settings.welcome_show_services !== '0') {
        servicesList.slice(0, 6).forEach(s => {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'wc-svc';
          const ico = document.createElement('span');
          ico.className = 'wc-svc-ico';
          ico.textContent = '◆';
          const lbl = document.createElement('span');
          lbl.textContent = s.title || s.name || '';
          btn.appendChild(ico);
          btn.appendChild(lbl);
          btn.onclick = () => {
            serviceContext = s.title || s.name;
            const prompt = langMode === 'bn'
              ? 'আমি ' + serviceContext + ' সার্ভিস সম্পর্কে জানতে চাই।'
              : 'I would like to know more about ' + serviceContext + '.';
            openChat(prompt);
          };
          svcContainer.appendChild(btn);
        });
      }
    }

    updateLanguageUI();

    const freq = settings.welcome_popup_frequency || 'once_per_session';
    const dismissed = freq === 'once_ever'
      ? localStorage.getItem('techaid_wc_dismissed')
      : sessionStorage.getItem('techaid_wc_dismissed');

    if (settings.welcome_popup_enabled !== '0' && !dismissed && !win.classList.contains('open')) {
      const delay = Math.max(1, Math.min(15, parseInt(settings.welcome_popup_delay || '4', 10))) * 1000;
      setTimeout(() => {
        if (!win.classList.contains('open')) wc.classList.add('open');
      }, delay);
    }
  });
})();
