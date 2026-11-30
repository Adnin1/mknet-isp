<?php
/**
 * MK Net Proactive AI Assistant & Voice Studio Widget
 * Multilingual, Secure, Zero-XSS, Responsive and Touch-Friendly
 */
?>
<div id="mknetAssistant">
  <button id="mknetAssistantToggle" type="button" aria-label="Open MK Net AI Assistant" title="MK Net AI Assistant">
    <span id="mknetAssistantIcon"><i class="fa-solid fa-headset"></i></span>
    <span class="mknet-badge-pulse"></span>
  </button>

  <div id="mknetAssistantPanel" role="dialog" aria-label="MK Net Assistant" aria-hidden="true">
    <div id="mknetAssistantHead">
      <div style="display:flex; align-items:center; gap:10px;">
        <div style="width:36px; height:36px; background:rgba(255,255,255,0.2); border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1.2rem;">
          🤖
        </div>
        <div>
          <strong style="font-size:1.05rem;">MK Net AI Assistant</strong>
          <div class="mknet-assistant-sub">🟢 Verified ISP Knowledge • Voice &amp; Chat</div>
        </div>
      </div>
      <div style="display:flex; align-items:center; gap:8px;">
        <button id="mknetClearChat" type="button" title="Clear conversation history" style="background:rgba(255,255,255,0.15); border:none; color:#fff; border-radius:6px; padding:4px 8px; font-size:11px; cursor:pointer; font-weight:600;">🧹 Clear</button>
        <button id="mknetAssistantClose" type="button" aria-label="Close">×</button>
      </div>
    </div>

    <!-- Mode Selector & Quick Actions -->
    <div id="mknetQuickActions">
      <button class="mknet-chip" id="mknetAutoListenToggle" style="background:rgba(16,185,129,0.2); color:#34d399; border-color:#10b981;">🔄 Auto-Listen: Off</button>
      <button class="mknet-chip" data-ask="Check my bill">💳 Check Bill</button>
      <button class="mknet-chip" data-ask="Packages and price">🚀 Packages</button>
      <button class="mknet-chip" data-ask="My internet is slow">🛠️ Fix Internet</button>
      <button class="mknet-chip" data-ask="Support hours and helpdesk">📞 Helpdesk</button>
      <button class="mknet-chip" data-ask="Open support ticket">🎫 Open Ticket</button>
    </div>

    <div id="mknetAssistantLog" aria-live="polite">
      <div class="mknet-msg mknet-msg-bot">
        Hello! 👋 Welcome to MK Net AI Assistant!
        <br><br>
        💡 <em>Ask questions in Bengali, English, or Banglish about packages, billing, line diagnostics, or router setup.</em>
      </div>
    </div>

    <form id="mknetAssistantForm">
      <button type="button" id="mknetAssistantMic" title="Speak in Bengali or English" aria-label="Speak">🎤</button>
      <input type="text" id="mknetAssistantInput" placeholder="Ask any question or tap mic..." autocomplete="off">
      <button type="submit" id="mknetAssistantSend" aria-label="Send">➤</button>
    </form>
  </div>
</div>

<style>
#mknetAssistant { position:fixed; bottom:20px; right:20px; z-index:99999; font-family:'Plus Jakarta Sans', sans-serif; }
#mknetAssistantToggle {
  width:60px; height:60px; border-radius:50%; border:none; cursor:pointer;
  background:linear-gradient(135deg,#6366f1,#4f46e5); color:#fff; font-size:24px;
  box-shadow:0 10px 30px rgba(99,102,241,0.5);
  display:flex; align-items:center; justify-content:center; position:relative;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  touch-action: manipulation;
}
#mknetAssistantToggle:hover { transform: none; filter: brightness(1.1); box-shadow:0 12px 35px rgba(99,102,241,0.7); }
.mknet-badge-pulse {
  position:absolute; top:2px; right:2px; width:14px; height:14px; background:#10b981; border:2px solid #0f172a; border-radius:50%;
  animation: mknetBadgePulse 2s infinite;
}
@keyframes mknetBadgePulse { 0%,100%{ transform:scale(1); opacity:1; } 50%{ transform:scale(1.4); opacity:0.6; } }

#mknetAssistantPanel {
  display:none; position:absolute; bottom:76px; right:0; width:390px; max-width:92vw;
  max-height:82vh; background:#0f172a; color:#f8fafc; border-radius:20px; overflow:hidden;
  box-shadow:0 20px 60px rgba(0,0,0,0.7); border:1px solid rgba(255,255,255,0.15);
  flex-direction:column; transform:translateY(20px); opacity:0; transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}
#mknetAssistantPanel.open { display:flex; transform:translateY(0); opacity:1; }

#mknetAssistantHead {
  display:flex; justify-content:space-between; align-items:center; padding:14px 16px;
  background:linear-gradient(135deg,#1e1b4b,#312e81); color:#fff; border-bottom:1px solid rgba(255,255,255,0.1);
}
.mknet-assistant-sub { font-size:11px; color:#a5b4fc; margin-top:2px; }
#mknetAssistantClose { background:none; border:none; color:#94a3b8; font-size:24px; cursor:pointer; line-height:1; min-width:44px; min-height:44px; display:flex; align-items:center; justify-content:center; }
#mknetAssistantClose:hover { color:#fff; }

#mknetQuickActions {
  display:flex; gap:6px; overflow-x:auto; padding:10px 12px; background:rgba(30,41,59,0.5); border-bottom:1px solid rgba(255,255,255,0.05);
}
#mknetQuickActions::-webkit-scrollbar { height:3px; }
#mknetQuickActions::-webkit-scrollbar-thumb { background:rgba(99,102,241,0.5); border-radius:4px; }

.mknet-chip {
  white-space:nowrap; background:rgba(99,102,241,0.15); border:1px solid rgba(99,102,241,0.3); color:#a5b4fc;
  padding:6px 12px; border-radius:16px; font-size:12px; font-weight:600; cursor:pointer; transition:all 0.2s ease;
  touch-action: manipulation;
}
.mknet-chip:hover { background:rgba(99,102,241,0.35); color:#fff; transform: none; }

#mknetAssistantLog { padding:14px; overflow-y:auto; flex:1; min-height:240px; max-height:400px; }
.mknet-msg { padding:10px 14px; border-radius:14px; margin-bottom:10px; font-size:13.5px; line-height:1.5; white-space:pre-line; max-width:88%; box-shadow:0 2px 8px rgba(0,0,0,0.2); word-break:break-word; }
.mknet-msg-bot { background:#1e293b; color:#f1f5f9; border-top-left-radius:2px; border:1px solid rgba(255,255,255,0.05); }
.mknet-msg-user { background:linear-gradient(135deg,#6366f1,#4f46e5); color:#fff; margin-left:auto; border-top-right-radius:2px; }

.mknet-chat-action-btn {
  display:inline-block; background:linear-gradient(135deg,#4f46e5,#6366f1);
  color:#fff !important; font-size:12px; font-weight:600; padding:6px 12px;
  border-radius:8px; text-decoration:none !important; margin-top:6px;
  box-shadow:0 2px 6px rgba(0,0,0,0.3); transition:opacity 0.2s ease;
  touch-action: manipulation;
}
.mknet-chat-action-btn:hover { opacity:0.9; }

#mknetAssistantForm { display:flex; gap:8px; padding:12px; background:#0f172a; border-top:1px solid rgba(255,255,255,0.08); }
#mknetAssistantInput { flex:1; padding:10px 14px; border-radius:12px; border:1px solid rgba(255,255,255,0.15); background:#1e293b; color:#fff; font-size:16px; }
#mknetAssistantInput:focus { outline:none; border-color:#6366f1; }
#mknetAssistantMic, #mknetAssistantSend { background:#6366f1; border:none; color:#fff; border-radius:12px; width:44px; height:44px; cursor:pointer; font-size:16px; display:flex; align-items:center; justify-content:center; transition:all 0.2s ease; touch-action: manipulation; }
#mknetAssistantMic:hover, #mknetAssistantSend:hover { background:#4f46e5; }
body.light-mode #mknetAssistantPanel { background:#ffffff; color:#0f172a; border-color:rgba(15,23,42,0.14); box-shadow:0 20px 50px rgba(15,23,42,0.18); }
body.light-mode #mknetAssistantHead, body.light-mode #mknetAssistantHead strong { color:#ffffff !important; }
body.light-mode #mknetQuickActions { background:#f8fafc; border-bottom-color:rgba(15,23,42,0.08); }
body.light-mode .mknet-chip { background:rgba(99,102,241,0.1); border-color:rgba(99,102,241,0.28); color:#4338ca; }
body.light-mode .mknet-chip:hover { background:rgba(99,102,241,0.22); color:#312e81; }
body.light-mode .mknet-msg-bot { background:#f1f5f9; color:#0f172a; border-color:rgba(15,23,42,0.08); }
body.light-mode #mknetAssistantForm { background:#f8fafc; border-top-color:rgba(15,23,42,0.08); }
body.light-mode #mknetAssistantInput { background:#ffffff; color:#0f172a; border-color:#cbd5e1; }
#mknetAssistantMic.listening { background:#ef4444; animation: mknetBadgePulse 1s infinite; }

@media (max-width: 480px) {
  #mknetAssistant {
    bottom: 14px !important;
    right: 14px !important;
  }
  #mknetAssistantToggle {
    width: 52px !important;
    height: 52px !important;
    font-size: 20px !important;
  }
  #mknetAssistantPanel {
    position: fixed !important;
    bottom: 74px !important;
    left: 10px !important;
    right: 10px !important;
    width: auto !important;
    max-width: calc(100vw - 20px) !important;
    max-height: 72vh !important;
  }
  #mknetAssistantLog {
    max-height: 48vh !important;
  }
  #mknetAssistantInput {
    font-size: 16px !important;
  }
}
</style>

<script>
(function () {
  var toggleBtn = document.getElementById('mknetAssistantToggle');
  var panel = document.getElementById('mknetAssistantPanel');
  var closeBtn = document.getElementById('mknetAssistantClose');
  var clearBtn = document.getElementById('mknetClearChat');
  var form = document.getElementById('mknetAssistantForm');
  var input = document.getElementById('mknetAssistantInput');
  var log = document.getElementById('mknetAssistantLog');
  var micBtn = document.getElementById('mknetAssistantMic');
  var quickActions = document.getElementById('mknetQuickActions');
  var autoListenBtn = document.getElementById('mknetAutoListenToggle');

  var autoListenMode = false;

  function openPanel() { panel.classList.add('open'); panel.setAttribute('aria-hidden', 'false'); input.focus(); }
  function closePanel() { panel.classList.remove('open'); panel.setAttribute('aria-hidden', 'true'); }

  toggleBtn.addEventListener('click', function () {
    panel.classList.contains('open') ? closePanel() : openPanel();
  });
  closeBtn.addEventListener('click', closePanel);
  window.mknetOpenAssistant = openPanel;
  window.mknetSolveFallback = getClientFallbackAnswer;
  window.mknetAskAssistant = function(query) {
    openPanel();
    if (query) {
      setTimeout(function() {
        input.value = query;
        ask(query);
      }, 120);
    }
  };

  clearBtn.addEventListener('click', function() {
    log.innerHTML = '<div class="mknet-msg mknet-msg-bot">Conversation cleared! How can I assist you now?</div>';
  });

  autoListenBtn.addEventListener('click', function() {
    autoListenMode = !autoListenMode;
    if (autoListenMode) {
      autoListenBtn.textContent = "🔄 Auto-Listen: ON";
      autoListenBtn.style.background = "rgba(16,185,129,0.4)";
      autoListenBtn.style.color = "#fff";
      startListening();
    } else {
      autoListenBtn.textContent = "🔄 Auto-Listen: OFF";
      autoListenBtn.style.background = "rgba(16,185,129,0.2)";
      autoListenBtn.style.color = "#34d399";
    }
  });

  // Quick Action Chips
  quickActions.addEventListener('click', function(e) {
    if (e.target.classList.contains('mknet-chip') && e.target !== autoListenBtn) {
      var question = e.target.getAttribute('data-ask');
      if (question) ask(question);
    }
  });

  // Strict XSS Sanitization & Safe Markdown Formatter
  function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/[&<>"']/g, function(m) {
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
    });
  }

  function formatSafeMessage(text) {
    if (!text) return '';
    var safe = escapeHtml(text);

    // Markdown bold **text**
    safe = safe.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');

    // Markdown italic *text*
    safe = safe.replace(/\*([^*]+)\*/g, '<em>$1</em>');

    // Markdown links [text](path) with URL scheme safety validation
    safe = safe.replace(/\[([^\]]+)\]\(([^)]+)\)/g, function(match, label, url) {
      var cleanUrl = url.trim();
      if (/^(javascript|data|vbscript):/i.test(cleanUrl)) {
        return label;
      }
      return '<a href="' + cleanUrl + '" target="_blank" rel="noopener noreferrer" style="color:#818cf8; text-decoration:underline;">' + label + '</a>';
    });

    // Action Pills — non-disruptive, clickable inside chat
    var baseUrl = (window.MKNET_BASE_URL || (location.pathname.startsWith('/mknet') ? '/mknet' : '')).replace(/\/+$/, '');
    safe = safe.replace(/\[ACTION:PAY_BILL\]/g, '<div style="margin-top:8px;"><a href="' + baseUrl + '/pages/paybill.php" class="mknet-chat-action-btn">💳 Pay Bill Online</a></div>');
    safe = safe.replace(/\[ACTION:PACKAGES\]/g, '<div style="margin-top:8px;"><a href="' + baseUrl + '/pages/packages.php" class="mknet-chat-action-btn">🚀 View Packages</a></div>');
    safe = safe.replace(/\[ACTION:OPEN_TICKET\]/g, '<div style="margin-top:8px;"><a href="' + baseUrl + '/pages/tickets.php" class="mknet-chat-action-btn">🎫 Open Support Ticket</a></div>');
    safe = safe.replace(/\[ACTION:SPEEDTEST\]/g, '<div style="margin-top:8px;"><a href="' + baseUrl + '/pages/speedtest.php" class="mknet-chat-action-btn">⚡ Run Speed Test</a></div>');
    safe = safe.replace(/\[ACTION:AVAILABILITY\]/g, '<div style="margin-top:8px;"><a href="' + baseUrl + '/pages/availability.php" class="mknet-chat-action-btn">📍 Check Coverage</a></div>');
    safe = safe.replace(/\[ACTION:SELFCARE\]/g, '<div style="margin-top:8px;"><a href="' + baseUrl + '/pages/selfcare_login.php" class="mknet-chat-action-btn">🔐 Self-Care Login</a></div>');
    safe = safe.replace(/\[ACTION:EMERGENCY\]/g, '<div style="margin-top:8px;"><a href="' + baseUrl + '/pages/emergency.php" class="mknet-chat-action-btn">🚨 Emergency SOS Pass</a></div>');

    return safe.replace(/\n/g, '<br>');
  }

  function addMsg(text, who) {
    var div = document.createElement('div');
    div.className = 'mknet-msg mknet-msg-' + who;
    div.innerHTML = formatSafeMessage(text);
    log.appendChild(div);
    log.scrollTop = log.scrollHeight;
  }

  // Client-Side Safe Fallback (Concise, zero-garbage; mirrors RuleBasedFallback)
  function getClientFallbackAnswer(msg) {
    var m = (msg || '').toLowerCase().trim();
    var isBn = /[\u0980-\u09FF]/.test(m) || /\b(kemon|aso|achen|koto|taka|dam|line|bikas|bikash|nagad|amar|wifi|pasword|pabe|nai|thik|dhonnobad|khobor|bhalo|shomossha|cholche|choltese|kivabe|korbo|lagbe|ache|keno|kothay|barabo|nite|chai|dibo|hobe|aste|kom)\b/i.test(m);

    if (/\b(slow|lag|latency|ping|buffering|buffer|speed kom|speed nai|aste|pubg|free fire|gaming)\b/i.test(m) || /(স্লো|ল্যাগ|পিং|বাফারিং|স্পিড কম|ধীরগতি)/u.test(m)) {
      return (isBn
        ? "⚡ রাউটারের **5 GHz** ব্যান্ড ব্যবহার করুন, ONU/রাউটার ৩০ সেকেন্ড রিস্টার্ট দিন অথবা Cat6 LAN কেবল ব্যবহার করুন। লাইভ স্পিড দেখুন [Speed Test](pages/speedtest.php)-এ!"
        : "⚡ Switch to **5 GHz Wi-Fi**, restart your ONU/router for 30s, or test via Cat6 LAN on [Speed Test](pages/speedtest.php). Upgrading to 50–100 Mbps also cuts lag!") + " [ACTION:SPEEDTEST]";
    }
    if (/\b(cholche na|choltese na|chole na|kaj korche na|kaj kore na|line nai|net nai|internet nai|no internet|offline|disconnected|red light|los|laal bati|lal bati|pon off|pon nai)\b/i.test(m) || /(চলতেছে না|চলছে না|কাজ করে না|লাইন নাই|নেট নাই|লাল বাতি|এলওএস)/u.test(m)) {
      return (isBn
        ? "🛠️ ONU-এর হলুদ ফাইবার প্যাচকর্ড ঠিক আছে কি না দেখুন এবং ONU ও রাউটার ৩০ সেকেন্ড রিস্টার্ট দিন। সমস্যা থাকলে টিকেট খুলুন।"
        : "🛠️ Check that your ONU yellow fiber patch cord is seated firmly and power-cycle both ONU & router for 30s.") + " [ACTION:OPEN_TICKET]";
    }
    if (/\b(wifi setup|router setup|kivabe setup|setup korbo|wifi password|password change|change password|192\.168|tplink|tenda|dlink|netgear)\b/i.test(m) || /(ওয়াইফাই সেটআপ|রাউটার সেটআপ|পাসওয়ার্ড পরিবর্তন|কিভাবে সেটআপ)/u.test(m) || (/\b(wifi|router)\b/i.test(m) && /\b(setup|config|kivabe|how|password)\b/i.test(m))) {
      return isBn
        ? "🔑 ব্রাউজারে `192.168.0.1` বা `192.168.1.1` খুলে রাউটারের স্টিকারের ইউজার/পাস দিয়ে লগইন করুন এবং **Wireless Settings** থেকে Wi-Fi নাম ও পাসওয়ার্ড সেভ করুন।"
        : "🔑 Open `192.168.0.1` or `192.168.1.1` in your browser, log in with your router sticker credentials, and update your Wi-Fi name & password under **Wireless Settings**.";
    }
    if (/\b(bkash|nagad|rocket|upay|bill|pay|payment|due|invoice)\b/i.test(m) || /(বিকাশ|নগদ|বিল|পেমেন্ট|বকেয়া)/u.test(m)) {
      return (isBn
        ? "💳 [Pay Bill Portal](pages/paybill.php)-এ Customer ID দিয়ে **bKash, Nagad বা কার্ডে** বিল দিন — সাথে সাথেই অটো-রিনিউ হবে।"
        : "💳 Pay via **bKash, Nagad, or Cards** on [Pay Bill Portal](pages/paybill.php) for instant auto-renewal.") + " [ACTION:PAY_BILL]";
    }
    if (/\b(package|packages|price|pricing|cost|rate|dam|mbps|offer|promo|new line|custom plan|flexi)\b/i.test(m) || /(প্যাকেজ|দাম|খরচ|নতুন লাইন|অফার)/u.test(m)) {
      return (isBn
        ? "🚀 আবাসিক, বিজনেস ও এন্টারপ্রাইজ ফাইবার প্যাকেজ, **ফ্রি সেটআপ**, **৬+১ অফার** ও ১–৩৬৫ দিনের কাস্টম প্ল্যান দেখুন [Packages Page](pages/packages.php)-এ!"
        : "🚀 Browse Residential, Business & Enterprise plans with **Free Setup, 6+1 Month Free**, and 1–365 day custom billing on [Packages Page](pages/packages.php)!") + " [ACTION:PACKAGES]";
    }
    if (/\b(hi|hello|hey|salam|assalamu|kemon aso|kemon achen)\b/i.test(m) || /(হাই|হ্যালো|কেমন আছেন|সালাম)/u.test(m)) {
      return isBn
        ? "হ্যালো! 👋 MK Net প্যাকেজ, ওয়াইফাই সেটআপ, স্পিড সমস্যা বা বিল পেমেন্ট নিয়ে প্রশ্ন করুন।"
        : "Hi! 👋 Ask me about MK Net fiber plans, Wi-Fi setup, speed fixes, or bill payments.";
    }
    return isBn
      ? "আমি এই বিষয়ে নিশ্চিত নই। প্যাকেজ, ওয়াইফাই সেটআপ, স্পিড সমস্যা বা বিল পেমেন্ট নিয়ে জিজ্ঞাসা করুন।"
      : "I couldn't match that directly. Please ask about packages, Wi-Fi setup, speed fixes, or bill payments.";
  }

  // Audio Speech Synthesis
  function speak(text) {
    if (!('speechSynthesis' in window)) return;
    try {
      var voiceText = text.replace(/\[ACTION:[A-Z_]+\]/g, '')
                          .replace(/\*\*/g, '')
                          .replace(/[•#\-_]/g, ' ')
                          .trim();
      var utter = new SpeechSynthesisUtterance(voiceText);
      utter.lang = /[\u0980-\u09FF]/.test(voiceText) ? 'bn-BD' : 'en-US';
      utter.rate = 1.0;

      utter.onend = function() {
        if (autoListenMode && SpeechRecognition) {
          setTimeout(startListening, 500);
        }
      };

      window.speechSynthesis.cancel();
      window.speechSynthesis.speak(utter);
    } catch (e) {}
  }

  function showTyping() {
    hideTyping();
    var typingDiv = document.createElement('div');
    typingDiv.id = 'mknetTypingIndicator';
    typingDiv.className = 'mknet-msg mknet-msg-bot';
    typingDiv.style.cssText = 'display:inline-flex; align-items:center; gap:6px; padding:10px 14px;';
    typingDiv.innerHTML = '<span class="status-dot" style="width:7px; height:7px;"></span><span class="status-dot" style="width:7px; height:7px; animation-delay:0.2s;"></span><span class="status-dot" style="width:7px; height:7px; animation-delay:0.4s;"></span> <span style="font-size:0.8rem; color:#94a3b8; margin-left:4px;">Thinking...</span>';
    log.appendChild(typingDiv);
    log.scrollTop = log.scrollHeight;
  }

  function hideTyping() {
    var t = document.getElementById('mknetTypingIndicator');
    if (t) t.remove();
  }

  async function ask(message) {
    if (!message || message.trim() === '') return;
    var cleanMsg = message.trim();
    addMsg(cleanMsg, 'user');
    input.value = '';
    setTimeout(function() { input.focus(); }, 50);

    showTyping();

    var finalReply = null;

    function isValidTextReply(t) {
      if (!t || typeof t !== 'string') return false;
      var trimmed = t.trim();
      if (trimmed.length === 0) return false;
      if (trimmed.includes('403 Forbidden') ||
          trimmed.includes('Understanding Access Denied') ||
          trimmed.includes('toNumbers(') ||
          trimmed.includes('/aes.js') ||
          trimmed.startsWith('<!DOCTYPE') ||
          trimmed.startsWith('<html') ||
          trimmed.startsWith('<script') ||
          (trimmed.length > 500 && (trimmed.includes('<body') || trimmed.includes('<div')))) {
        return false;
      }
      return true;
    }

    var baseUrl = (window.MKNET_BASE_URL || (location.pathname.startsWith('/mknet') ? '/mknet' : '')).replace(/\/+$/, '');
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timeoutId = controller ? setTimeout(function() { controller.abort(); }, 10000) : null;

    try {
      var res = await fetch(baseUrl + '/pages/ai_reply.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin',
        body: 'message=' + encodeURIComponent(cleanMsg),
        signal: controller ? controller.signal : undefined
      });
      if (timeoutId) clearTimeout(timeoutId);
      if (res.ok) {
        var reply = await res.text();
        if (isValidTextReply(reply)) {
          finalReply = reply;
        }
      }
    } catch (err) {}

    // Resilient fallback if server was slow or offline
    if (!finalReply) {
      finalReply = getClientFallbackAnswer(cleanMsg);
    }

    hideTyping();

    addMsg(finalReply, 'bot');
    speak(finalReply);
  }

  function handleSend(e) {
    if (e) { e.preventDefault(); e.stopPropagation(); }
    var val = input.value.trim();
    if (!val) return false;
    ask(val);
    return false;
  }

  form.addEventListener('submit', handleSend);
  document.getElementById('mknetAssistantSend').addEventListener('click', handleSend);
  input.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') {
      handleSend(e);
    }
  });

  // Web Speech API
  var SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
  var listening = false;
  var activeRecog = null;

  function startListening() {
    if (!SpeechRecognition) return;
    if (listening) {
      if (activeRecog) try { activeRecog.stop(); } catch(e){}
      listening = false;
      micBtn.classList.remove('listening');
      input.placeholder = "Ask any question or tap mic...";
      return;
    }

    try {
      activeRecog = new SpeechRecognition();
      activeRecog.lang = 'bn-BD';
      activeRecog.interimResults = false;
      activeRecog.maxAlternatives = 1;

      activeRecog.onstart = function() {
        listening = true;
        micBtn.classList.add('listening');
        input.placeholder = "🎙️ Listening... Speak your question now...";
      };

      activeRecog.onresult = function(e) {
        var said = e.results[0][0].transcript;
        input.value = said;
        ask(said);
      };

      activeRecog.onerror = function() {
        listening = false;
        micBtn.classList.remove('listening');
        input.placeholder = "Ask any question or tap mic...";
      };

      activeRecog.onend = function() {
        listening = false;
        micBtn.classList.remove('listening');
        input.placeholder = "Ask any question or tap mic...";
      };

      activeRecog.start();
    } catch (e) {
      listening = false;
      micBtn.classList.remove('listening');
    }
  }

  if (!SpeechRecognition) {
    micBtn.title = "Voice recognition not supported in this browser. Please type your message.";
  } else {
    micBtn.addEventListener('click', startListening);
  }
})();
</script>
