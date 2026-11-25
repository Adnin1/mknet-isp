<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'AI Voice Studio & Speech Engine — MK Net ISP';
include __DIR__ . '/../includes/header.php';
?>

<div class="container" style="max-width: 1050px; margin: 40px auto; padding: 0 16px;">

  <!-- Header -->
  <div style="text-align: center; margin-bottom: 35px;">
    <span style="background: rgba(236,72,153,0.15); border: 1px solid rgba(236,72,153,0.4); color: #f472b6; font-weight: 800; font-size: 0.85rem; padding: 6px 18px; border-radius: 30px; text-transform: uppercase; letter-spacing: 1.5px; display: inline-flex; align-items: center; gap: 8px;">
      <i class="fa-solid fa-microphone-lines"></i> MK Net Neural Voice & Speech Studio 2.0
    </span>
    <h1 style="font-size: clamp(2rem, 5vw, 2.8rem); font-weight: 900; color: #fff; margin: 14px 0 10px;">
      Hands-Free AI Voice Assistant
    </h1>
    <p style="color: #94a3b8; font-size: 1.1rem; max-width: 650px; margin: 0 auto;">
      Speak naturally in Bengali, English, or Romanized Banglish. Our bidirectional speech engine processes your intent and answers vocally in real time.
    </p>
  </div>

  <!-- Central Voice Studio Console -->
  <div style="background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(20px); border: 1px solid rgba(236,72,153,0.3); border-radius: 28px; padding: clamp(24px, 4vw, 44px); box-shadow: 0 20px 60px rgba(0,0,0,0.6); position: relative; overflow: hidden; margin-bottom: 40px; text-align: center;">

    <!-- Soundwave Canvas Visualizer -->
    <canvas id="voiceVisualizerCanvas" style="width: 100%; height: 90px; display: block; margin-bottom: 20px; border-radius: 12px;"></canvas>

    <!-- Glowing Microphone Trigger -->
    <div style="display: flex; justify-content: center; margin-bottom: 24px;">
      <button id="voiceStudioMicBtn" type="button" aria-label="Start Listening" style="width: 100px; height: 100px; border-radius: 50%; border: none; background: linear-gradient(135deg, #ec4899, #8b5cf6); color: #fff; font-size: 2.4rem; cursor: pointer; box-shadow: 0 10px 40px rgba(236,72,153,0.5); display: flex; align-items: center; justify-content: center; transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275); position: relative;">
        <i class="fa-solid fa-microphone" id="micIcon"></i>
        <div id="micWaveRing" style="position: absolute; inset: -10px; border: 2px solid rgba(236,72,153,0.6); border-radius: 50%; display: none; animation: ping 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;"></div>
      </button>
    </div>

    <!-- Status Subtitle -->
    <div id="voiceStatusText" style="font-size: 1.1rem; font-weight: 700; color: #cbd5e1; margin-bottom: 24px;">
      Tap the microphone above or select a preset query below to begin speaking
    </div>

    <!-- Dual Live Transcription & Vocal Answer Boxes -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 18px; margin-bottom: 28px; text-align: left;">

      <!-- Speech to Text Box -->
      <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(255,255,255,0.1); border-radius: 18px; padding: 20px;">
        <span style="font-size: 0.8rem; font-weight: 700; color: #a5b4fc; text-transform: uppercase; letter-spacing: 1px; display: flex; align-items: center; gap: 6px;">
          <i class="fa-solid fa-user"></i> What You Said (STT)
        </span>
        <div id="speechTranscriptDisplay" style="font-size: 1.05rem; color: #fff; margin-top: 10px; min-height: 60px; line-height: 1.5;">
          <em>Waiting for your voice input...</em>
        </div>
      </div>

      <!-- AI Voice Response Box -->
      <div style="background: rgba(30,41,59,0.7); border: 1px solid rgba(236,72,153,0.3); border-radius: 18px; padding: 20px;">
        <span style="font-size: 0.8rem; font-weight: 700; color: #f472b6; text-transform: uppercase; letter-spacing: 1px; display: flex; align-items: center; gap: 6px;">
          <i class="fa-solid fa-robot"></i> MK Net Neural Response (TTS)
        </span>
        <div id="aiVoiceResponseDisplay" style="font-size: 1.05rem; color: #fff; margin-top: 10px; min-height: 60px; line-height: 1.5;">
          <em>Hello! I'm ready to assist you. Ask me anything about packages, bill payments, or fiber line support.</em>
        </div>
      </div>

    </div>

    <!-- Voice Preset Commands -->
    <div style="text-align: left; margin-bottom: 25px;">
      <span style="font-size: 0.85rem; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 1px; display: block; margin-bottom: 10px;">
        💡 Click Any Voice Preset Command:
      </span>
      <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <button class="voice-preset-chip" data-speak="প্যাকেজের দাম কত" style="background: rgba(99,102,241,0.15); border: 1px solid rgba(99,102,241,0.4); color: #a5b4fc; padding: 8px 16px; border-radius: 20px; font-size: 0.88rem; font-weight: 600; cursor: pointer;">
          🚀 "প্যাকেজের দাম কত"
        </button>
        <button class="voice-preset-chip" data-speak="বিকাশে বিল কিভাবে দিব" style="background: rgba(56,189,248,0.15); border: 1px solid rgba(56,189,248,0.4); color: #38bdf8; padding: 8px 16px; border-radius: 20px; font-size: 0.88rem; font-weight: 600; cursor: pointer;">
          💳 "বিকাশে বিল কিভাবে দিব"
        </button>
        <button class="voice-preset-chip" data-speak="নেট স্লো হচ্ছে কি করব" style="background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.4); color: #f87171; padding: 8px 16px; border-radius: 20px; font-size: 0.88rem; font-weight: 600; cursor: pointer;">
          🛠️ "নেট স্লো হচ্ছে কি করব"
        </button>
        <button class="voice-preset-chip" data-speak="রাউটার সেটআপ কিভাবে করব" style="background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.4); color: #34d399; padding: 8px 16px; border-radius: 20px; font-size: 0.88rem; font-weight: 600; cursor: pointer;">
          📶 "রাউটার সেটআপ কিভাবে করব"
        </button>
        <button class="voice-preset-chip" data-speak="হটলাইন নাম্বার কত" style="background: rgba(245,158,11,0.15); border: 1px solid rgba(245,158,11,0.4); color: #fbbf24; padding: 8px 16px; border-radius: 20px; font-size: 0.88rem; font-weight: 600; cursor: pointer;">
          📞 "হটলাইন নাম্বার কত"
        </button>
      </div>
    </div>

    <!-- Audio Synthesis Controls -->
    <div style="background: rgba(30,41,59,0.5); border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; padding: 18px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; font-size: 0.9rem; color: #cbd5e1; text-align: left;">
      <div style="display: flex; align-items: center; gap: 10px;">
        <label for="voiceRateSlider">Speech Speed:</label>
        <input type="range" id="voiceRateSlider" min="0.8" max="1.4" step="0.1" value="1.0" style="cursor: pointer;">
        <span id="rateValueDisplay">1.0x</span>
      </div>
      <div style="display: flex; align-items: center; gap: 10px;">
        <label for="voicePitchSlider">Pitch:</label>
        <input type="range" id="voicePitchSlider" min="0.8" max="1.3" step="0.1" value="1.0" style="cursor: pointer;">
        <span id="pitchValueDisplay">1.0x</span>
      </div>
      <div>
        <label style="cursor: pointer; display: flex; align-items: center; gap: 8px;">
          <input type="checkbox" id="autoListenToggleStudio"> Continuous Auto-Listen Mode
        </label>
      </div>
    </div>

  </div>

</div>

<!-- Voice Studio JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', function() {
  const micBtn = document.getElementById('voiceStudioMicBtn');
  const micIcon = document.getElementById('micIcon');
  const waveRing = document.getElementById('micWaveRing');
  const statusText = document.getElementById('voiceStatusText');
  const transcriptDisplay = document.getElementById('speechTranscriptDisplay');
  const responseDisplay = document.getElementById('aiVoiceResponseDisplay');
  const rateSlider = document.getElementById('voiceRateSlider');
  const pitchSlider = document.getElementById('voicePitchSlider');
  const rateDisplay = document.getElementById('rateValueDisplay');
  const pitchDisplay = document.getElementById('pitchValueDisplay');
  const autoListenToggle = document.getElementById('autoListenToggleStudio');
  const canvas = document.getElementById('voiceVisualizerCanvas');
  const ctx = canvas.getContext('2d');

  rateSlider.addEventListener('input', () => { rateDisplay.textContent = rateSlider.value + 'x'; });
  pitchSlider.addEventListener('input', () => { pitchDisplay.textContent = pitchSlider.value + 'x'; });

  // Canvas visualizer animation
  function resizeCanvas() {
    canvas.width = canvas.offsetWidth;
    canvas.height = canvas.offsetHeight;
  }
  resizeCanvas();
  window.addEventListener('resize', resizeCanvas);

  let animFrame;
  let isListening = false;
  let wavePhase = 0;

  function drawWave() {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.lineWidth = 2;
    const centerY = canvas.height / 2;

    const grad = ctx.createLinearGradient(0, 0, canvas.width, 0);
    grad.addColorStop(0, '#ec4899');
    grad.addColorStop(0.5, '#8b5cf6');
    grad.addColorStop(1, '#38bdf8');
    ctx.strokeStyle = grad;

    ctx.beginPath();
    const freq = isListening ? 0.08 : 0.02;
    const amp = isListening ? 26 : 6;

    for (let x = 0; x < canvas.width; x++) {
      const y = centerY + Math.sin(x * freq + wavePhase) * amp * Math.sin(x / canvas.width * Math.PI);
      if (x === 0) ctx.moveTo(x, y);
      else ctx.lineTo(x, y);
    }
    ctx.stroke();
    wavePhase += isListening ? 0.15 : 0.04;
    animFrame = requestAnimationFrame(drawWave);
  }
  drawWave();

  // Speech Recognition Setup
  const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
  let recognition = null;
  if (SpeechRec) {
    recognition = new SpeechRec();
    recognition.continuous = false;
    recognition.interimResults = true;
    recognition.lang = 'bn-BD';

    recognition.onstart = function() {
      isListening = true;
      micBtn.style.background = '#ef4444';
      micBtn.style.boxShadow = '0 10px 40px rgba(239,68,68,0.7)';
      waveRing.style.display = 'block';
      statusText.innerHTML = '🔴 Listening... Speak clearly in Bengali or English now';
    };

    recognition.onresult = function(e) {
      let interim = '';
      let final = '';
      for (let i = e.resultIndex; i < e.results.length; ++i) {
        if (e.results[i].isFinal) final += e.results[i][0].transcript;
        else interim += e.results[i][0].transcript;
      }
      transcriptDisplay.textContent = final || interim;
      if (final) {
        processVoiceQuery(final);
      }
    };

    recognition.onerror = function() {
      stopListening();
      statusText.textContent = 'Microphone access paused. Tap to try again.';
    };

    recognition.onend = function() {
      stopListening();
    };
  }

  function startListening() {
    if (!recognition) {
      statusText.textContent = 'Web Speech API is not supported in this browser. Please use Google Chrome or Edge.';
      return;
    }
    try {
      recognition.start();
    } catch(e) {}
  }

  function stopListening() {
    isListening = false;
    micBtn.style.background = 'linear-gradient(135deg, #ec4899, #8b5cf6)';
    micBtn.style.boxShadow = '0 10px 40px rgba(236,72,153,0.5)';
    waveRing.style.display = 'none';
    statusText.textContent = 'Tap microphone to speak or click any preset query';
  }

  micBtn.addEventListener('click', function() {
    if (isListening) {
      if (recognition) recognition.stop();
      stopListening();
    } else {
      startListening();
    }
  });

  // Smart Reply Validator (filters anti-bot JS challenges)
  function isValidTextReply(text) {
    if (!text || typeof text !== 'string') return false;
    const trimmed = text.trim();
    if (trimmed.length < 5) return false;
    if (trimmed.includes('slowAES') ||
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

  // Local neural fallback for voice studio
  function getLocalVoiceFallback(msg) {
    const q = (msg || '').toLowerCase();
    if (/los|pon|red light|laal light|chole geche|cholche na|net nai|fiber|line cut|problem/.test(q)) {
      return "⚠️ অনু (ONU)-তে লাল LOS লাইট জ্বললে সাধারণত ফাইবার অপটিক ক্যাবল ক্ষতিগ্রস্ত বা আনপ্লাগড থাকে। ক্যাবলটি আলতো করে চেপে দেখুন ও রাউটার রিস্টার্ট দিন। লাইট না ঠিক হলে সেলফকেয়ার পোর্টালে টিকেট খুলুন।";
    }
    if (/ftp|movie|bdix server|live tv|torrent|cinema/.test(q)) {
      return "🎬 এমকে নেট গ্রাহকদের জন্য প্রিমিয়াম বিনোদন প্ল্যাটফর্ম: Official FTP: http://ftp.mknet.bd এবং Live TV: http://tv.mknet.bd!";
    }
    if (/real ip|static ip|public ip|cctv/.test(q)) {
      return "🌐 ডেডিকেটেড রিয়েল / স্ট্যাটিক পাবলিক IP মাসিক মাত্র ৳২০০। সিসিটিভি দূর থেকে লাইভ দেখা ও পোর্ট ফরওয়ার্ডিংয়ের জন্য পারফেক্ট। সেলফকেয়ার পোর্টাল থেকে রিকোয়েস্ট পাঠান।";
    }
    if (/emergency|sos|loan|internet sesh/.test(q)) {
      return "🚨 ইমার্জেন্সি SOS ব্যান্ডউইথ পাসে তাৎক্ষণিকভাবে ২৪ ঘণ্টার ফ্রি ইন্টারনেট চালু করুন: pages/emergency.php ভিজিট করুন।";
    }
    if (/ticket|complain|complaint|ovijog/.test(q)) {
      return "🎫 অফিসিয়াল সাপোর্ট টিকেট খুলুন pages/tickets.php থেকে। আমাদের টেকনিক্যাল টিম দ্রুত ব্যবস্থা নেবে।";
    }
    if (/coverage|area|available|location/.test(q)) {
      return "📍 ঢাকা মহানগরীর গুলশান, বনানী, উত্তরা, ধানমন্ডি, মিরপুর, বাড্ডা, খিলক্ষেত সহ প্রধান এলাকাগুলোতে এমকে নেট ফাইবার সক্রিয়। লাইভ চেক করুন pages/coverage.php তে।";
    }
    if (/slow|ping|lag|speed|packet|pubg|fps/.test(q)) {
      return "⚡ স্পিড ড্রপ বা গেমিং পিং ঠিক করতে: ১. রাউটার ও ONU ৩০ সেকেন্ড বন্ধ রেখে অন করুন। ২. Cat6 ল্যান কেবল সংযোগ ব্যবহার করুন। ৩. আমাদের স্পিড টেস্ট (pages/speedtest.php) চালান।";
    }
    if (/login|password|selfcare|dashboard|portal|credentials/.test(q)) {
      return "🔐 সেলফকেয়ার পোর্টালে লগইন করতে ভিজিট করুন: pages/selfcare_login.php। আপনার রেজিস্টার্ড ইমেইল/মোবাইল নম্বর ও ব্যক্তিগত পাসওয়ার্ড ব্যবহার করুন।";
    }
    if (/helpline|hotline|support|number|care|office|address|contact/.test(q)) {
      return "📞 MK Net অনলাইন হেল্পডেস্ক: প্রতিদিন সকাল ৯:০০ টা থেকে রাত ১০:০০ টা পর্যন্ত সক্রিয়। ইমেইল: support@mknet.lovestoblog.com। যোগাযোগ পেজ: pages/contact.php।";
    }
    if (/bill|bkash|nagad|payment|recharge|due|unpaid/.test(q)) {
      return "💳 বিল পরিশোধ করতে ভিজিট করুন 'পে বিল' পেজে (pages/paybill.php)। bKash/Nagad পেমেন্টে আপনার কাস্টমার আইডি রেফারেন্স হিসেবে দিন। ইনস্ট্যান্ট কানেকশন অ্যাক্টিভ হবে।";
    }
    if (/package|pack|offer|price|cost|mbps|flexi|student/.test(q)) {
      return "🚀 আমাদের সুপারফাস্ট প্যাকেজসমূহ: Starter 20 Mbps (৳৫০০), Pro 35 Mbps (৳৮০০), Extreme 60 Mbps (৳১,২০০)। এছাড়াও রয়েছে ১ থেকে ৩০ দিনের আনলিমিটেড ফ্লেক্সি পাস!";
    }
    if (/router|wifi|192\.168|setup|ssid|pass|tplink|tenda|dlink/.test(q)) {
      return "⚙️ ওয়াইফাই রাউটার সেটআপ: ব্রাউজারে http://192.168.0.1 অথবা 192.168.1.1 লিখে ইউজারনেম 'admin' ও পাসওয়ার্ড 'admin' দিয়ে লগইন করুন এবং Wireless Security-তে পাসওয়ার্ড পরিবর্তন করুন।";
    }
    if (/hardware|buy router|onu price|cat6/.test(q)) {
      return "🛒 এমকে নেট সার্টিফাইড হার্ডওয়্যার স্টোরে পাবেন ডুয়াল ব্যান্ড Wi-Fi 6 রাউটার ও গিগাবিট ONU ১ বছর রিপ্লেসমেন্ট ওয়ারেন্টি সহ।";
    }
    if (/hi|hello|hey|kemon|halo|assalamu/.test(q)) {
      return "হ্যালো! 👋 এমকে নেট AI ভয়েস স্টুডিওতে স্বাগতম। ইন্টারনেট সমস্যা, স্পিড, বিলিং বা প্যাকেজ সম্পর্কে যেকোনো প্রশ্ন জিজ্ঞাসা করুন!";
    }
    return "💡 আপনার প্রশ্নের সমাধান: সেলফকেয়ার পোর্টাল (pages/selfcare_login.php) ভিজিট করুন অথবা অনলাইন হেল্পডেস্কে যোগাযোগ করুন।";
  }

  // Query processing & vocal synthesis (Instant Fast-Response Architecture)
  async function processVoiceQuery(spokenText) {
    transcriptDisplay.textContent = spokenText;
    statusText.innerHTML = '<span class="status-dot"></span> 🤖 Analyzing query with MK Net AI...';

    const baseUrl = window.MKNET_BASE_URL || (location.pathname.startsWith('/mknet') ? '/mknet' : '');
    let reply = '';

    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    const timeoutId = controller ? setTimeout(() => controller.abort(), 850) : null;

    // 1. Fast server query with 850ms cap
    try {
      const res = await fetch(baseUrl + '/pages/chatbot.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: 'message=' + encodeURIComponent(spokenText),
        signal: controller ? controller.signal : undefined
      });
      if (timeoutId) clearTimeout(timeoutId);
      if (res.ok) {
        const raw = await res.text();
        if (isValidTextReply(raw)) {
          reply = raw;
        }
      }
    } catch (e) {}

    // 2. Instant edge neural fallback (0ms latency, zero hang)
    if (!reply) {
      if (typeof window.mknetSolveFallback === 'function') {
        reply = window.mknetSolveFallback(spokenText);
      } else {
        reply = getLocalVoiceFallback(spokenText);
      }
    }

    const cleanDisplay = reply.replace(/\[ACTION:[A-Z_]+\]/g, '').trim();
    responseDisplay.innerHTML = cleanDisplay.replace(/\n/g, '<br>');
    statusText.textContent = '🔊 Speaking response...';
    speak(cleanDisplay);
  }

  function speak(text) {
    if (!('speechSynthesis' in window)) return;
    const clean = text.replace(/\[ACTION:[A-Z_]+\]/g, '').replace(/[*#•_-]/g, ' ').trim();
    const utter = new SpeechSynthesisUtterance(clean);
    utter.rate = parseFloat(rateSlider.value);
    utter.pitch = parseFloat(pitchSlider.value);

    if (/[\u0980-\u09FF]/.test(clean)) {
      utter.lang = 'bn-BD';
    } else {
      utter.lang = 'en-US';
    }

    utter.onend = function() {
      statusText.textContent = 'Ready for next voice command';
      if (autoListenToggle.checked) {
        setTimeout(startListening, 500);
      }
    };

    window.speechSynthesis.cancel();
    window.speechSynthesis.speak(utter);
  }

  // Preset chips click
  document.querySelectorAll('.voice-preset-chip').forEach(btn => {
    btn.addEventListener('click', function() {
      const q = this.getAttribute('data-speak');
      if (q) processVoiceQuery(q);
    });
  });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
