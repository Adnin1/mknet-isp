<aside class="sidebar" id="mknetAdminSidebar" aria-label="Admin navigation">
  <h2><span>MK</span> Admin Panel</h2>
  
  <ul class="menu">
    <li style="font-size: 0.75rem; color: #64748b; font-weight: 800; text-transform: uppercase; margin: 12px 0 4px 12px; letter-spacing: 1px;">Core Management</li>
    <li><a href="dashboard.php"><i class="fa-solid fa-chart-pie" style="color:#818cf8;"></i> Dashboard Overview</a></li>
    <?php if (isset($currentAdmin['role']) && strtolower((string)$currentAdmin['role']) === 'superadmin'): ?>
    <li><a href="manage_admins.php"><i class="fa-solid fa-user-shield" style="color:#38bdf8;"></i> Admin Users & Invites</a></li>
    <?php endif; ?>
    <li><a href="manage_users.php"><i class="fa-solid fa-users" style="color:#38bdf8;"></i> Customers & Subscribers</a></li>
    <li><a href="customer_control.php"><i class="fa-solid fa-sliders" style="color:#22d3ee;"></i> 360° Customer Control</a></li>
    <li><a href="manage_packages.php"><i class="fa-solid fa-box-open" style="color:#34d399;"></i> Internet Packages</a></li>
    <li><a href="manage_billing.php"><i class="fa-solid fa-credit-card" style="color:#fbbf24;"></i> Payments & Billing</a></li>
    <li><a href="invoices.php"><i class="fa-solid fa-file-invoice-dollar" style="color:#f472b6;"></i> Invoices & Receipts</a></li>
    <li><a href="manage_reconciliations.php"><i class="fa-solid fa-scale-balanced" style="color:#f59e0b;"></i> Payment Reconciliations</a></li>

    <li style="font-size: 0.75rem; color: #64748b; font-weight: 800; text-transform: uppercase; margin: 16px 0 4px 12px; letter-spacing: 1px;">Smart Management</li>
    <li><a href="manage_service_orders.php"><i class="fa-solid fa-clipboard-list" style="color:#38bdf8;"></i> Service Orders & Installs</a></li>
    <li><a href="manage_equipment.php"><i class="fa-solid fa-server" style="color:#a78bfa;"></i> Inventory Management</a></li>
    <li><a href="network_monitor.php"><i class="fa-solid fa-network-wired" style="color:#38bdf8;"></i> OLT & MikroTik Monitor</a></li>
    <li><a href="stock_accounts.php"><i class="fa-solid fa-boxes-stacked" style="color:#34d399;"></i> Stock & Accounts</a></li>
    <li><a href="hr_management.php"><i class="fa-solid fa-people-group" style="color:#f472b6;"></i> HR & Payroll Management</a></li>
    <li><a href="manage_store_orders.php"><i class="fa-solid fa-cart-flatbed" style="color:#f59e0b;"></i> Store Orders & Fulfilment</a></li>
    <li><a href="manage_campaigns.php"><i class="fa-solid fa-bullseye" style="color:#fbbf24;"></i> 6+1 & Referral Campaigns</a></li>
    <li><a href="manage_addons.php"><i class="fa-solid fa-puzzle-piece" style="color:#a78bfa;"></i> Speed Addons & Boosters</a></li>
    <li><a href="manage_coverage.php"><i class="fa-solid fa-map-location-dot" style="color:#f87171;"></i> Coverage & POP Areas</a></li>
    <li><a href="manage_coupons.php"><i class="fa-solid fa-tags" style="color:#fb923c;"></i> Promo Coupons</a></li>
    <li><a href="manage_announcements.php"><i class="fa-solid fa-bullhorn" style="color:#4ade80;"></i> Notices & Banners</a></li>
    <li><a href="system_updates.php"><i class="fa-solid fa-server" style="color:#2dd4bf;"></i> Core Server & Updates</a></li>

    <li style="font-size: 0.75rem; color: #64748b; font-weight: 800; text-transform: uppercase; margin: 16px 0 4px 12px; letter-spacing: 1px;">Support & Bot</li>
    <li><a href="ai_assistant.php" style="color:#38bdf8; font-weight:800;"><i class="fa-solid fa-wand-magic-sparkles"></i> AI Operations Copilot</a></li>
    <li><a href="manage_ai_control.php" style="color:#ec4899; font-weight:800;"><i class="fa-solid fa-brain"></i> Master AI Control Center</a></li>
    <li><a href="manage_whatsapp.php" style="color:#25d366; font-weight:800;"><i class="fa-brands fa-whatsapp"></i> WhatsApp Cloud Control</a></li>
    <li><a href="manage_tickets.php"><i class="fa-solid fa-headset" style="color:#ec4899;"></i> Support Tickets</a></li>
    <li><a href="manage_contact.php"><i class="fa-solid fa-envelope" style="color:#60a5fa;"></i> Contact Submissions</a></li>
    <li><a href="ai_rules.php"><i class="fa-solid fa-robot" style="color:#a78bfa;"></i> AI Assistant Knowledge</a></li>
    <li><a href="ai_logs.php"><i class="fa-solid fa-comments" style="color:#818cf8;"></i> Live AI Logs</a></li>

    <li style="font-size: 0.75rem; color: #64748b; font-weight: 800; text-transform: uppercase; margin: 16px 0 4px 12px; letter-spacing: 1px;">System Governance</li>
    <li><a href="manage_admins.php"><i class="fa-solid fa-user-shield" style="color:#c084fc;"></i> Admin Staff & RBAC</a></li>
    <li><a href="manage_settings.php"><i class="fa-solid fa-gears" style="color:#94a3b8;"></i> System Configuration</a></li>
    <li><a href="manage_site_content.php"><i class="fa-solid fa-pen-to-square" style="color:#cbd5e1;"></i> CMS & Site Content</a></li>
    <li style="margin-top: 16px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 10px;">
      <a href="logout.php" style="color: #fca5a5;"><i class="fa-solid fa-right-from-bracket"></i> Admin Logout</a>
    </li>
  </ul>
</aside>
