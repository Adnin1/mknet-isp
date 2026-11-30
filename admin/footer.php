  </main>

  <footer style="padding: 20px 24px; border-top: 1px solid rgba(255,255,255,0.08); background: rgba(15,23,42,0.6); color: #94a3b8; font-size: 0.85rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <div>&copy; <?= date('Y') ?> <strong>MK Net ISP</strong>. All rights reserved. Admin System v2.0</div>
    <div>System Status: <span style="color: #34d399; font-weight: 700;">● Engine Operational</span></div>
  </footer>
</div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  // Highlight active link in sidebar (menu & dark-mode toggles are handled once in admin/header.php)
  const currentPath = window.location.pathname.split('/').pop();
  document.querySelectorAll('.sidebar ul.menu li a').forEach(link => {
    const linkPath = link.getAttribute('href');
    if (linkPath === currentPath) {
      link.classList.add('active');
    }
  });
});
</script>
</body>
</html>
