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
    var baseUrl = window.MKNET_BASE_URL || (location.pathname.startsWith('/mknet') ? '/mknet' : '');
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

  // Client-Side Safe Fallback (Honest, verified information; 0 fake numbers)
  function getClientFallbackAnswer(msg) {
    var m = (msg || '').toLowerCase().trim();
    var isBn = /[\u0980-\u09FF]/.test(m) || /\b(kemon|aso|achen|koto|taka|dam|line|bikas|bikash|nagad|amar|wifi|pasword|pabe|nai|slow|thik|dhonnobad|khobor|bhalo|sathe|jevabe|chat|bujhte|bujhe|kortechi|kori|bhabe|bujhbe|shomossha|cholche|choltese|kivabe|korbo|lagbe|ache|keno|kothay|barabo|nite|chai|dibo|hobe)\b/i.test(m);

    // 1. Critical Line Faults & Optical Fiber Issues
    if (/\b(cholche na|choltese na|chole na|kaj korche na|kaj kore na|line nai|net nai|internet nai|no internet|offline|disconnected|connection lost|red light|los|los light|laal bati|lal bati|red blinking|pon off|pon light nai|pon nai|signal loss)\b/i.test(m) || /(চলতেছে না|চলছে না|কাজ করে না|কাজ করতেছে না|লাইন নাই|নেট নাই|লাল বাতি|এলওএস|পিওএন নাই)/u.test(m)) {
      return (isBn
        ? "🛠️ **এমকে নেট কারিগরি লাইন ডায়াগনস্টিক নির্দেশিকা:**\n" +
          "১. **ONU ডিভাইসের লাইট চেক:**\n" +
          "   • **LOS লাল বাতি জ্বললে/ব্লিঙ্ক করলে:** ফাইবার কেবলে সিগন্যাল বিঘ্নিত হয়েছে।\n" +
          "   • **PON লাইট নিভে থাকলে:** অপটিক্যাল সংযোগ ড্রপ করেছে।\n" +
          "২. **প্রাথমিক সমাধান:**\n" +
          "   • ওএনইউ ও Wi-Fi রাউটারের পাওয়ার এডাপ্টার ৩০ সেকেন্ড খুলে পুনরায় প্লাগ-ইন করুন।\n" +
          "   • হলুদ ফাইবার প্যাচকর্ডটি আলতো করে চেপে নিশ্চিত করুন।\n" +
          "৩. সমস্যা না মিটলে আমাদের [সাপোর্ট টিকেট](pages/tickets.php)-এ বিস্তারিত জানান।"
        : "🛠️ **MK Net Technical Line Diagnostic Guide:**\n" +
          "1. **Inspect ONU Indicator Lights:**\n" +
          "   • **LOS Red Light Blinking:** Optical fiber signal disruption.\n" +
          "   • **PON Light Off:** Link down from central distribution.\n" +
          "2. **Troubleshooting Steps:**\n" +
          "   • Power-cycle both ONU and Wi-Fi router for 30 seconds.\n" +
          "   • Reseat the yellow fiber patch cord securely into the ONU port.\n" +
          "3. If the fault persists, log a ticket via [Support Tickets](pages/tickets.php).") + " [ACTION:OPEN_TICKET]";
    }

    // 2. Slow Speed, Gaming, Latency, Buffering & Speed Test
    if (/\b(slow|lag|ping|high ping|packet loss|buffering|buffer|youtube buffer|pubg|freefire|speed kom|speed barabo|speed test|speedtest|fast\.com|bdix)\b/i.test(m) || /(স্লো|ল্যাগ|পিং বেশি|বাফারিং|স্পিড কম|স্পিড বাড়াবো|স্পিড টেস্ট)/u.test(m)) {
      return (isBn
        ? "⚡ **এমকে নেট স্পিড ও লো-পিং অপ্টিমাইজেশন গাইড:**\n" +
          "১. **গেমিং ও বাফারিংমুক্ত স্ট্রিমিং:** সরাসরি Cat6 ল্যান কেবল সংযোগ ব্যবহার করুন।\n" +
          "২. **ওয়াইফাই ব্যান্ড:** ডুয়েল-ব্যান্ড রাউটারে 5 GHz ব্যান্ড নির্বাচন করুন।\n" +
          "৩. **স্পিড টেস্ট:** লাইভ ব্যান্ডউইডথ পরিমাপ করতে [স্পিডোমিটার](pages/speedtest.php) চালান।"
        : "⚡ **MK Net Speed & Low-Ping Optimization Guide:**\n" +
          "1. **Gaming Stability:** Connect via direct Cat6 LAN cable for lower ping.\n" +
          "2. **Wi-Fi Optimization:** Switch to 5 GHz Wi-Fi on dual-band routers.\n" +
          "3. **Speed Test:** Measure live throughput with our [Speed Test](pages/speedtest.php).") + " [ACTION:SPEEDTEST]";
    }

    // 3. Customer Care & Helpdesk
    if (/\b(customer care|helpline|hotline|phone number|care number|contact number|support number|office|address|kothay|office kothay|head office|যোগাযোগ|হটলাইন|কাস্টমার কেয়ার|হেল্পলাইন|অফিস|ঠিকানা|ফোন নাম্বার)\b/i.test(m)) {
      return isBn
        ? "📞 **এমকে নেট অফিশিয়াল কাস্টমার সাপোর্ট ও হেল্পডেস্ক:**\n" +
          "• 🌐 **অনলাইন হেল্পডেস্ক:** প্রতিদিন সকাল ৯:০০ টা থেকে রাত ১০:০০ টা পর্যন্ত খোলা।\n" +
          "• 📧 **ইমেইল:** support@mknet.lovestoblog.com\n" +
          "• 🎫 **সাপোর্ট টিকেট:** সেলফকেয়ার পোর্টালে সরাসরি টিকেট খুলুন: [টিকেট পোর্টাল](pages/tickets.php)\n" +
          "• 🏢 **যোগাযোগ পেজ:** বিস্তারিত তথ্যের জন্য ভিজিট করুন: [যোগাযোগ পেজ](pages/contact.php)"
        : "📞 **MK Net Official Customer Support & Helpdesk:**\n" +
          "• 🌐 **Online Helpdesk:** Active daily from 9:00 AM to 10:00 PM.\n" +
          "• 📧 **Email:** support@mknet.lovestoblog.com\n" +
          "• 🎫 **Support Tickets:** Open a ticket at [Support Tickets](pages/tickets.php)\n" +
          "• 🏢 **Contact Page:** Reach out directly via [Contact Page](pages/contact.php)";
    }

    // 4. Billing, Payment, bKash, Nagad
    if (/\b(bkash|nagad|rocket|upay|bill|pay|payment|due|invoice|trxid|trx|bill koto|kivabe bill dibo|last date|payment method|বিকাশ|নগদ|রকেট|বিল|পেমেন্ট|বকেয়া|বিলের টাকা)\b/i.test(m)) {
      return (isBn
        ? "💳 **এমকে নেট বিল পরিশোধ নির্দেশনা (bKash & Nagad):**\n" +
          "১. সরাসরি আমাদের [পে বিল পোর্টাল](pages/paybill.php)-এ যান।\n" +
          "২. আপনার কাস্টমার আইডি প্রদান করে কার্ড বা এমএফএস-এ পেমেন্ট সম্পন্ন করুন।\n" +
          "৩. পেমেন্ট সম্পন্ন হলে সাথে সাথে আপনার অ্যাকাউন্ট নবায়ন হবে।"
        : "💳 **MK Net Bill Payment Guidelines (bKash & Nagad):**\n" +
          "1. Visit our official [Pay Bill Portal](pages/paybill.php).\n" +
          "2. Enter your Customer ID and settle dues via Cards or Mobile Banking.\n" +
          "3. Subscription is automatically renewed upon confirmation.") + " [ACTION:PAY_BILL]";
    }

    // 5. Packages, Prices & Offers
    if (/\b(package|packages|price|pricing|cost|rate|dam|dam koto|koto taka|speed|mbps|offer|discount|notun line|new line|new connection|connection nite|package change|flexi|custom plan|প্যাকেজ|প্যাকেজের দাম|দাম কত|খরচ কত|নতুন লাইন|নতুন সংযোগ|অফার)\b/i.test(m)) {
      return (isBn
        ? "🚀 **এমকে নেট ফাইবার অপটিক ইন্টারনেট প্যাকেজসমূহ:**\n" +
          "• **Starter Fiber:** ২০ Mbps — ৫০০ ৳/মাস\n" +
          "• **Standard Home:** ৩৫ Mbps — ৮০০ ৳/মাস\n" +
          "• **Super Turbo:** ৬০ Mbps — ১,২০০ ৳/মাস\n" +
          "• **Pro Gamer:** ১০০ Mbps — ১,৬০০ ৳/মাস\n\n" +
          "⚡ ১, ৭, ১৫ অথবা ৩০ দিনের কাস্টম ফ্লেক্সি টপ-আপের সুবিধা রয়েছে।\n" +
          "🔗 বিস্তারিত দেখতে ভিজিট করুন: [প্যাকেজ পেজ](pages/packages.php)"
        : "🚀 **MK Net High-Speed Fiber Packages:**\n" +
          "• **Starter Fiber:** 20 Mbps — 500 BDT/month\n" +
          "• **Standard Home:** 35 Mbps — 800 BDT/month\n" +
          "• **Super Turbo:** 60 Mbps — 1,200 BDT/month\n" +
          "• **Pro Gamer:** 100 Mbps — 1,600 BDT/month\n\n" +
          "⚡ Flexible custom day passes (1, 7, 15, 30 days) available.\n" +
          "🔗 View details at: [Packages Page](pages/packages.php)") + " [ACTION:PACKAGES]";
    }

    // 6. Router Setup & Wi-Fi Password
    if (/\b(wifi|router|password|pasword|pass change|change password|ssid|192\.168|tplink|tenda|dlink|netgear|range|wifi range|ওয়াইফাই|রাউটার|পাসওয়ার্ড পরিবর্তন|রেঞ্জ|পাসওয়ার্ড চেঞ্জ)\b/i.test(m)) {
      return (isBn
        ? "🔑 **রাউটার সেটআপ ও ওয়াইফাই পাসওয়ার্ড পরিবর্তনের নিয়ম:**\n" +
          "১. ব্রাউজারে http://192.168.0.1 অথবা http://192.168.1.1 লিখুন।\n" +
          "২. রাউটার ক্রেডেনশিয়াল দিয়ে লগইন করুন (ডিফল্ট: admin / admin)।\n" +
          "৩. Wireless Security-তে গিয়ে নতুন পাসওয়ার্ড সেট করে Save দিন।\n" +
          "৪. রেঞ্জ বাড়াতে রাউটার ঘরের খোলা জায়গায় ৪-৫ ফুট উঁচুতে রাখুন।"
        : "🔑 **Router Setup & Wi-Fi Password Change:**\n" +
          "1. Open http://192.168.0.1 or http://192.168.1.1 in your browser.\n" +
          "2. Log in with router credentials (default: admin / admin).\n" +
          "3. Navigate to Wireless Security, set a new passphrase, and save.\n" +
          "4. Place router elevated in a central room for best coverage.");
    }

    // 7. Greetings
    if (/\b(hi|hello|hey|salam|assalamu|kemon aso|kemon achen|valobashi|valo|bhalo|হাই|হ্যালো|কেমন আছেন|কেমন আছো|সালাম)\b/i.test(m)) {
      return isBn
        ? "হ্যালো! 👋 এমকে নেট এআই অ্যাসিস্ট্যান্টে আপনাকে স্বাগতম। ইন্টারনেট প্যাকেজ, বিকাশ/নগদ বিল পরিশোধ, ওয়াইফাই রাউটার সেটআপ বা লাইন সাপোর্ট নিয়ে প্রশ্ন করতে পারেন।"
        : "Hello! 👋 Welcome to MK Net AI Assistant. Ask me about internet packages, instant bill payments, Wi-Fi router setup, or line diagnostics.";
    }

    // 8. Fallback
    var cleanMsg = (m.length > 35) ? m.substring(0, 35) + '...' : m;
    return isBn
      ? "আমি আপনার বার্তাটি পেয়েছি: \"" + cleanMsg + "\"। 😊\n" +
        "এমকে নেট এআই অ্যাসিস্ট্যান্ট হিসেবে আপনাকে সহায়তা দিতে প্রস্তুত। নিচের বিষয়গুলো থেকে বেছে নিতে পারেন:\n" +
        "• 🚀 **প্যাকেজ ও রেট:** প্যাকেজের দাম দেখতে লিখুন 'প্যাকেজ'।\n" +
        "• 💳 **বিলিং ও পেমেন্ট:** বিল পরিশোধের নির্দেশনায় লিখুন 'বিল'।\n" +
        "• 🛠️ **লাইন সমস্যা:** ফাইবার লাইন ত্রুটি হলে লিখুন 'সমস্যা'।\n" +
        "• 🔑 **রাউটার সেটআপ:** ওয়াইফাই পাসওয়ার্ড পরিবর্তনে লিখুন 'রাউটার'।\n" +
        "• 🎫 **সাপোর্ট টিকেট:** সরাসরি যোগাযোগে ভিজিট করুন [টিকেট পেজ](pages/tickets.php)।"
      : "I received your query: \"" + cleanMsg + "\". 😊\n" +
        "MK Net AI Assistant can assist you with:\n" +
        "• 🚀 **Packages & Rates:** Type 'packages' to view internet plans.\n" +
        "• 💳 **Billing & Payments:** Type 'bill' for online payment steps.\n" +
        "• 🛠️ **Line Support:** Type 'slow' or 'red light' for troubleshooting.\n" +
        "• 🔑 **Wi-Fi Setup:** Type 'router' for Wi-Fi instructions.\n" +
        "• 🎫 **Support Tickets:** Visit [Support Tickets](pages/tickets.php).";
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

    var baseUrl = window.MKNET_BASE_URL || (location.pathname.startsWith('/mknet') ? '/mknet' : '');
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timeoutId = controller ? setTimeout(function() { controller.abort(); }, 1200) : null;

    try {
      var res = await fetch(baseUrl + '/pages/chatbot.php', {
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
