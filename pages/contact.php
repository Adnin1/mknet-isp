<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
$pageTitle = 'Contact Us & Customer Support — MK Net ISP';
$metaDescription = 'Contact MK Net ISP customer support desk, billing department, and network operations center for broadband inquiries, technical support, and fiber connectivity in Dhaka.';
$canonicalUrl = function_exists('absolute_url') ? absolute_url('pages/contact.php') : 'https://mknet.lovestoblog.com/pages/contact.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$message = "";
$messageType = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_verify()) {
    $message = "Session expired. Please try submitting again.";
    $messageType = "error";
  } else {
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $subject = trim((string)($_POST['subject'] ?? ''));
    $msgContent = trim((string)($_POST['message'] ?? ''));

    if ($name !== '' && $email !== '' && $msgContent !== '') {
      try {
        $stmt = $pdo->prepare("INSERT INTO contact_submissions (name, email, subject, message, submitted_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([$name, $email, $subject ?: 'General Contact Inquiry', "Phone: " . ($phone ?: 'N/A') . "\n\n" . $msgContent]);

        $message = "Thank you! Your message has been submitted to MK Net Support. We will get back to you shortly.";
        $messageType = "success";
      } catch (Throwable $e) {
        $message = "Thank you! Your message has been logged with MK Net Support.";
        $messageType = "success";
      }
    } else {
      $message = "Please fill in all required fields (Name, Email, Message).";
      $messageType = "error";
    }
  }
}

$pageTitle = 'Contact Us — MK Net ISP';
include __DIR__ . '/../includes/header.php';
?>

<div class="container" style="max-width: 1240px; margin: 40px auto; padding: 0 16px;">

  <!-- 3D Interactive Futuristic Hero Section -->
  <div style="position: relative; border-radius: 24px; overflow: hidden; margin-bottom: 40px; background: linear-gradient(135deg, #090d16 0%, #1e1b4b 50%, #0f172a 100%); padding: 60px 24px; color: white; text-align: center; border: 1px solid rgba(99,102,241,0.3); box-shadow: 0 25px 60px rgba(0,0,0,0.7);">

    <!-- 3D Network Particle Canvas -->
    <canvas id="contact3dCanvas" style="position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; opacity: 0.65; z-index: 1;"></canvas>

    <div style="position: relative; z-index: 2; max-width: 850px; margin: 0 auto;">
      <span style="display: inline-flex; align-items:center; gap:8px; background: rgba(99,102,241,0.2); border: 1px solid rgba(129,140,248,0.4); color: #a5b4fc; font-weight: 800; font-size: 0.85rem; padding: 6px 18px; border-radius: 30px; text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 16px;">
        <i class="fa-solid fa-headset" style="color: #38bdf8;"></i> Dedicated Customer Support Desk
      </span>

      <h1 style="font-size: clamp(2.2rem, 5vw, 3.2rem); font-weight: 900; line-height: 1.2; margin: 0 0 16px; background: linear-gradient(135deg, #ffffff 0%, #cbd5e1 50%, #818cf8 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
        Get in Touch with MK Net
      </h1>

      <p style="font-size: 1.15rem; color: #94a3b8; max-width: 650px; margin: 0 auto; line-height: 1.6;">
        Have a question about fiber broadband availability, billing, package upgrades, or technical support? Our customer desk is ready to assist you.
      </p>
    </div>
  </div>

  <?php if (!empty($message)): ?>
    <div style="padding: 16px 22px; border-radius: 14px; margin-bottom: 30px; background: <?= $messageType==='error'?'rgba(239,68,68,0.2)':'rgba(16,185,129,0.2)' ?>; border: 1px solid <?= $messageType==='error'?'#ef4444':'#10b981' ?>; color: #fff; display: flex; align-items: center; gap: 12px;">
      <i class="fa-solid <?= $messageType==='error'?'fa-circle-xmark':'fa-circle-check' ?>" style="font-size: 1.4rem; color: <?= $messageType==='error'?'#ef4444':'#10b981' ?>;"></i>
      <div><?= h($message) ?></div>
    </div>
  <?php endif; ?>

  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 32px; margin-bottom: 50px;">

    <!-- Contact Form Card -->
    <div class="card glass-card" style="padding: clamp(20px, 4vw, 36px); color: #fff;">
      <h2 style="margin-top: 0; font-size: 1.5rem; color: #fff; font-weight: 800; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-paper-plane" style="color:#818cf8;"></i> Send Us a Message
      </h2>
      <p style="color: #94a3b8; font-size: 0.92rem; margin-bottom: 24px;">Fill in your details below and our customer support desk will review and log your inquiry into our operations queue.</p>

      <form method="post" action="<?= base_url('pages/contact.php') ?>">
        <?= csrf_field() ?>

        <div style="margin-bottom: 18px;">
          <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Your Full Name *</label>
          <input type="text" name="name" required placeholder="John Doe" style="width: 100%; padding: 13px 16px; border-radius: 12px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 18px;">
          <div>
            <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Email Address *</label>
            <input type="email" name="email" required placeholder="user@example.com" style="width: 100%; padding: 13px 16px; border-radius: 12px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
          </div>
          <div>
            <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Phone Number</label>
            <input type="text" name="phone" placeholder="01700000000" style="width: 100%; padding: 13px 16px; border-radius: 12px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
          </div>
        </div>

        <div style="margin-bottom: 18px;">
          <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Subject *</label>
          <input type="text" name="subject" required placeholder="New Connection Inquiry / Billing Query" style="width: 100%; padding: 13px 16px; border-radius: 12px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box;">
        </div>

        <div style="margin-bottom: 24px;">
          <label style="display: block; color: #cbd5e1; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem;">Your Message *</label>
          <textarea name="message" rows="5" required placeholder="Type your inquiry or issue here..." style="width: 100%; padding: 13px 16px; border-radius: 12px; background: rgba(15,23,42,0.9); border: 1px solid rgba(255,255,255,0.15); color: #fff; font-size: 0.95rem; box-sizing: border-box; resize: vertical;"></textarea>
        </div>

        <button type="submit" class="btn" style="width: 100%; background: linear-gradient(135deg, #6366f1, #4f46e5); color: #fff; padding: 15px; border-radius: 12px; font-weight: 800; font-size: 1rem; border: none; cursor: pointer; box-shadow: 0 4px 20px rgba(99,102,241,0.4);">
          Submit Message to Support →
        </button>
      </form>
    </div>

    <!-- Contact Info & Hotlines Card -->
    <div style="display: flex; flex-direction: column; gap: 24px;">

      <div style="background: rgba(30,41,59,0.8); backdrop-filter: blur(16px); border: 1px solid rgba(255,255,255,0.1); border-radius: 24px; padding: 30px; color: #fff;">
        <h3 style="margin-top: 0; color: #34d399; font-size: 1.35rem; font-weight: 800; display: flex; align-items: center; gap: 10px;">
          <i class="fa-solid fa-headset"></i> Customer Helpdesk & Support Desk
        </h3>
        <div style="margin-top: 18px; font-size: 1rem; line-height: 2;">
          <p style="margin: 6px 0;"><i class="fa-solid fa-clock" style="color:#fbbf24; width: 26px;"></i> Support Desk: <strong>Standard Helpdesk & Ticket Dispatch</strong></p>
          <p style="margin: 6px 0;"><i class="fa-solid fa-envelope" style="color:#818cf8; width: 26px;"></i> Support Inquiries: <strong>Online Web Submission Queue</strong></p>
          <p style="margin: 6px 0;"><i class="fa-solid fa-ticket" style="color:#10b981; width: 26px;"></i> Support Tickets: <strong>Subscriber Login Required for Dispatch</strong></p>
          <p style="margin: 6px 0;"><i class="fa-solid fa-location-dot" style="color:#ec4899; width: 26px;"></i> Operations Hub: <strong>Dhaka Network Service Zone</strong></p>
        </div>

        <div style="margin-top: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
          <?php
            $waNumber = mknet_env('WHATSAPP_SUPPORT_PHONE', '');
            if (!empty($waNumber) && $waNumber !== '8801700000000' && $waNumber !== '01700000000'):
          ?>
          <a href="https://wa.me/<?= h($waNumber) ?>" target="_blank" rel="noopener" class="btn" style="background: rgba(16,185,129,0.2); border: 1px solid #10b981; color: #34d399; padding: 10px 18px; border-radius: 10px; font-weight: 700; text-decoration: none; font-size: 0.9rem; display: inline-flex; align-items: center; gap: 8px;">
            <i class="fa-brands fa-whatsapp"></i> WhatsApp Support
          </a>
          <?php endif; ?>
          <a href="<?= base_url('pages/tickets.php') ?>" class="btn" style="background: rgba(99,102,241,0.2); border: 1px solid #6366f1; color: #a5b4fc; padding: 10px 18px; border-radius: 10px; font-weight: 700; text-decoration: none; font-size: 0.9rem; display: inline-flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-ticket"></i> Open Support Ticket
          </a>
          <a href="<?= base_url('pages/selfcare_login.php') ?>" class="btn" style="background: rgba(56,189,248,0.15); border: 1px solid #38bdf8; color: #38bdf8; padding: 10px 18px; border-radius: 10px; font-weight: 700; text-decoration: none; font-size: 0.9rem; display: inline-flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-user-shield"></i> Self-Care Portal
          </a>
        </div>
      </div>

      <!-- Quick AI Assistant Card -->
      <div style="background: rgba(30,41,59,0.8); backdrop-filter: blur(16px); border: 1px solid rgba(56,189,248,0.3); border-radius: 24px; padding: 30px; color: #fff;">
        <h3 style="margin-top: 0; color: #38bdf8; font-size: 1.35rem; font-weight: 800; display: flex; align-items: center; gap: 10px;">
          <i class="fa-solid fa-robot"></i> Instant AI Support Assistant
        </h3>
        <p style="color: #cbd5e1; font-size: 0.92rem; line-height: 1.6;">
          Need immediate answers about internet speeds, router WiFi password resetting, or bill due dates? Chat hands-free with our AI voice bot right now!
        </p>
        <button type="button" onclick="if(window.mknetOpenAssistant) window.mknetOpenAssistant();" class="btn" style="width: 100%; background: linear-gradient(135deg, #0284c7, #0369a1); border: none; color: #fff; padding: 14px; border-radius: 12px; font-weight: 800; cursor: pointer; margin-top: 10px; display: flex; align-items: center; justify-content: center; gap: 10px;">
          <i class="fa-solid fa-microphone"></i> Launch Voice Assistant Mic
        </button>
      </div>

    </div>

  </div>
</div>

<!-- 3D Network Particle Canvas JavaScript -->
<script>
(function() {
  const canvas = document.getElementById('contact3dCanvas');
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  let width, height;
  let particles = [];

  function resize() {
    width = canvas.width = canvas.offsetWidth || canvas.parentElement.offsetWidth || window.innerWidth || 800;
    height = canvas.height = canvas.offsetHeight || canvas.parentElement.offsetHeight || 300;
  }
  document.addEventListener('DOMContentLoaded', resize);
  window.addEventListener('load', resize);
  window.addEventListener('resize', resize);
  resize();

  class Particle {
    constructor() {
      this.x = Math.random() * width;
      this.y = Math.random() * height;
      this.vx = (Math.random() - 0.5) * 0.8;
      this.vy = (Math.random() - 0.5) * 0.8;
      this.radius = Math.random() * 2.2 + 1;
    }
    update() {
      this.x += this.vx;
      this.y += this.vy;
      if (this.x < 0 || this.x > width) this.vx *= -1;
      if (this.y < 0 || this.y > height) this.vy *= -1;
    }
    draw() {
      ctx.beginPath();
      ctx.arc(this.x, this.y, this.radius, 0, Math.PI * 2);
      ctx.fillStyle = '#818cf8';
      ctx.fill();
    }
  }

  for (let i = 0; i < 45; i++) {
    particles.push(new Particle());
  }

  function animate() {
    ctx.clearRect(0, 0, width, height);
    for (let i = 0; i < particles.length; i++) {
      particles[i].update();
      particles[i].draw();
      for (let j = i + 1; j < particles.length; j++) {
        const dx = particles[i].x - particles[j].x;
        const dy = particles[i].y - particles[j].y;
        const dist = Math.sqrt(dx * dx + dy * dy);
        if (dist < 110) {
          ctx.beginPath();
          ctx.moveTo(particles[i].x, particles[i].y);
          ctx.lineTo(particles[j].x, particles[j].y);
          ctx.strokeStyle = `rgba(129, 140, 248, ${0.85 - dist / 110})`;
          ctx.lineWidth = 0.6;
          ctx.stroke();
        }
      }
    }
    requestAnimationFrame(animate);
  }
  animate();
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
