-- Migration: 2026_11_19_update_official_package_pricing.sql
-- Description: Update commercial 12-tier internet package pricing matrix and image associations
-- Category Matrix:
--   Residential: Starter (20M @ 300 tk), Silver (50M @ 500 tk), Gold (100M @ 800 tk), Platinum (150M @ 1200 tk), Diamond (200M @ 1500 tk)
--   Business:    Turbo (120M @ 1000 tk), Bronze (200M @ 1800 tk), Silver (300M @ 2500 tk), Gold (400M @ 3300 tk)
--   Enterprise:  Enterprise 500M (500M @ 3800 tk), Enterprise 1000M (1000M @ 7000 tk), Enterprise 2000M (2000M @ 12000 tk)

START TRANSACTION;

-- 1. Residential: Starter (20 Mbps @ 300 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (1, 'Starter', 'starter', 20, 300.00, 300, 0, 'Ultra-fast basic fiber broadband for everyday browsing, social media, online classes, and HD video streaming.', '["20 Mbps Fiber Speed","Unlimited Data Cap","BDIX 100 Mbps Boost","24/7 Phone Support","Free Optical Setup (৳০)"]', '/assets/images/packages/starter.jpg', 'All Zones', 'Monthly', 1, 0, 1, 'residential', 'none')
ON DUPLICATE KEY UPDATE
    name='Starter', slug='starter', speed_mbps=20, price=300.00, price_bdt=300, data_cap=0,
    description='Ultra-fast basic fiber broadband for everyday browsing, social media, online classes, and HD video streaming.',
    features='["20 Mbps Fiber Speed","Unlimited Data Cap","BDIX 100 Mbps Boost","24/7 Phone Support","Free Optical Setup (৳০)"]',
    image='/assets/images/packages/starter.jpg', visible=1, order_index=1, category='residential';

-- 2. Residential: Silver (50 Mbps @ 500 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (2, 'Silver', 'silver-residential', 50, 500.00, 500, 0, 'High-performance home internet with buffer-free HD/4K streaming, smooth video calling, and fast downloads.', '["50 Mbps Fiber Speed","Zero Buffer HD Streaming","Low Ping Gaming","Free Dual-band ONU (৳০)","24/7 Priority Support"]', '/assets/images/packages/standard.jpg', 'All Zones', 'Monthly', 1, 1, 2, 'residential', 'Popular')
ON DUPLICATE KEY UPDATE
    name='Silver', slug='silver-residential', speed_mbps=50, price=500.00, price_bdt=500, data_cap=0,
    description='High-performance home internet with buffer-free HD/4K streaming, smooth video calling, and fast downloads.',
    features='["50 Mbps Fiber Speed","Zero Buffer HD Streaming","Low Ping Gaming","Free Dual-band ONU (৳০)","24/7 Priority Support"]',
    image='/assets/images/packages/standard.jpg', visible=1, featured=1, order_index=2, category='residential', badge='Popular';

-- 3. Residential: Gold (100 Mbps @ 800 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (3, 'Gold', 'gold-residential', 100, 800.00, 800, 0, 'Super-fast fiber for power users, multiple simultaneous 4K streams, cloud backups, and smart home ecosystems.', '["100 Mbps Ultra Fiber","Multi-Device 4K Streaming","Ultra-Low Gaming Latency","Free Dual-Band Wi-Fi Router","VIP Priority Routing"]', '/assets/images/packages/turbo.jpg', 'All Zones', 'Monthly', 1, 1, 3, 'residential', 'Best Value')
ON DUPLICATE KEY UPDATE
    name='Gold', slug='gold-residential', speed_mbps=100, price=800.00, price_bdt=800, data_cap=0,
    description='Super-fast fiber for power users, multiple simultaneous 4K streams, cloud backups, and smart home ecosystems.',
    features='["100 Mbps Ultra Fiber","Multi-Device 4K Streaming","Ultra-Low Gaming Latency","Free Dual-Band Wi-Fi Router","VIP Priority Routing"]',
    image='/assets/images/packages/turbo.jpg', visible=1, featured=1, order_index=3, category='residential', badge='Best Value';

-- 4. Residential: Platinum (150 Mbps @ 1200 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (4, 'Platinum', 'platinum-residential', 150, 1200.00, 1200, 0, 'Premium high-throughput symmetric connection designed for competitive esports, 8K streaming, and multi-user households.', '["150 Mbps Symmetric Speed","Esports Low-Ping Routing","8K UHD Multi-Stream","Free Dual-Band Gigabit Router","24/7 Dedicated Support"]', '/assets/images/services/home.jpg', 'All Zones', 'Monthly', 1, 0, 4, 'residential', 'none')
ON DUPLICATE KEY UPDATE
    name='Platinum', slug='platinum-residential', speed_mbps=150, price=1200.00, price_bdt=1200, data_cap=0,
    description='Premium high-throughput symmetric connection designed for competitive esports, 8K streaming, and multi-user households.',
    features='["150 Mbps Symmetric Speed","Esports Low-Ping Routing","8K UHD Multi-Stream","Free Dual-Band Gigabit Router","24/7 Dedicated Support"]',
    image='/assets/images/services/home.jpg', visible=1, order_index=4, category='residential';

-- 5. Residential: Diamond (200 Mbps @ 1500 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (5, 'Diamond', 'diamond-residential', 200, 1500.00, 1500, 0, 'The ultimate residential broadband experience with extreme multi-gigabit peering and top-tier priority field support.', '["200 Mbps Blazing Fiber","Uncapped Gigabit BDIX","Dedicated Priority Field Tech","Free Optical Terminal & Wi-Fi 6","Instant Re-route Fallback"]', '/assets/images/packages/default.jpg', 'All Zones', 'Monthly', 1, 0, 5, 'residential', 'Elite')
ON DUPLICATE KEY UPDATE
    name='Diamond', slug='diamond-residential', speed_mbps=200, price=1500.00, price_bdt=1500, data_cap=0,
    description='The ultimate residential broadband experience with extreme multi-gigabit peering and top-tier priority field support.',
    features='["200 Mbps Blazing Fiber","Uncapped Gigabit BDIX","Dedicated Priority Field Tech","Free Optical Terminal & Wi-Fi 6","Instant Re-route Fallback"]',
    image='/assets/images/packages/default.jpg', visible=1, order_index=5, category='residential', badge='Elite';

-- 6. Business: Turbo (120 Mbps @ 1000 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (6, 'Turbo', 'turbo-business', 120, 1000.00, 1000, 0, 'Commercial-grade broadband for startups, small offices, and retail establishments with guaranteed bandwidth allocation.', '["120 Mbps Symmetric Bandwidth","Real IP Included","99.9% Uptime SLA","Redundant Fiber Link","24/7 Business NOC Support"]', '/assets/images/packages/turbo.jpg', 'All Zones', 'Monthly', 1, 1, 6, 'business', 'Business Starter')
ON DUPLICATE KEY UPDATE
    name='Turbo', slug='turbo-business', speed_mbps=120, price=1000.00, price_bdt=1000, data_cap=0,
    description='Commercial-grade broadband for startups, small offices, and retail establishments with guaranteed bandwidth allocation.',
    features='["120 Mbps Symmetric Bandwidth","Real IP Included","99.9% Uptime SLA","Redundant Fiber Link","24/7 Business NOC Support"]',
    image='/assets/images/packages/turbo.jpg', visible=1, featured=1, order_index=6, category='business', badge='Business Starter';

-- 7. Business: Bronze (200 Mbps @ 1800 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (7, 'Bronze', 'bronze-business', 200, 1800.00, 1800, 0, 'Dedicated office connectivity with 1 static public IP, dual-loop fiber redundancy, and guaranteed 99.9% availability.', '["200 Mbps Dedicated Corporate Bandwidth","1 Static Public IP Included","99.9% SLA Guarantee","Dual Fiber Ring Protection","Priority Corporate NOC Support"]', '/assets/images/packages/business-bronze.jpg', 'All Zones', 'Monthly', 1, 0, 7, 'business', 'none')
ON DUPLICATE KEY UPDATE
    name='Bronze', slug='bronze-business', speed_mbps=200, price=1800.00, price_bdt=1800, data_cap=0,
    description='Dedicated office connectivity with 1 static public IP, dual-loop fiber redundancy, and guaranteed 99.9% availability.',
    features='["200 Mbps Dedicated Corporate Bandwidth","1 Static Public IP Included","99.9% SLA Guarantee","Dual Fiber Ring Protection","Priority Corporate NOC Support"]',
    image='/assets/images/packages/business-bronze.jpg', visible=1, order_index=7, category='business';

-- 8. Business: Silver (300 Mbps @ 2500 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (8, 'Silver', 'silver-business', 300, 2500.00, 2500, 0, 'High-throughput corporate pipe with 2 static public IPs, dedicated relationship manager, and enterprise cloud access.', '["300 Mbps High-Throughput Corporate Pipe","2 Static Public IPs Included","99.95% Availability SLA","Dedicated Account Manager","Direct Cloud & SaaS Peering"]', '/assets/images/packages/business-silver.jpg', 'All Zones', 'Monthly', 1, 1, 8, 'business', 'Popular')
ON DUPLICATE KEY UPDATE
    name='Silver', slug='silver-business', speed_mbps=300, price=2500.00, price_bdt=2500, data_cap=0,
    description='High-throughput corporate pipe with 2 static public IPs, dedicated relationship manager, and enterprise cloud access.',
    features='["300 Mbps High-Throughput Corporate Pipe","2 Static Public IPs Included","99.95% Availability SLA","Dedicated Account Manager","Direct Cloud & SaaS Peering"]',
    image='/assets/images/packages/business-silver.jpg', visible=1, featured=1, order_index=8, category='business', badge='Popular';

-- 9. Business: Gold (400 Mbps @ 3300 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (9, 'Gold', 'gold-business', 400, 3300.00, 3300, 0, 'Mission-critical enterprise branch broadband with multiple static IPs, redundant optical links, and 1-hour MTTR guarantee.', '["400 Mbps Enterprise-Grade Link","4 Static Public IPs Included","1-Hour MTTR Guarantee","Multi-Homed Core Routing","24/7 Dedicated Support Engineer"]', '/assets/images/services/business.jpg', 'All Zones', 'Monthly', 1, 0, 9, 'business', 'none')
ON DUPLICATE KEY UPDATE
    name='Gold', slug='gold-business', speed_mbps=400, price=3300.00, price_bdt=3300, data_cap=0,
    description='Mission-critical enterprise branch broadband with multiple static IPs, redundant optical links, and 1-hour MTTR guarantee.',
    features='["400 Mbps Enterprise-Grade Link","4 Static Public IPs Included","1-Hour MTTR Guarantee","Multi-Homed Core Routing","24/7 Dedicated Support Engineer"]',
    image='/assets/images/services/business.jpg', visible=1, order_index=9, category='business';

-- 10. Enterprise: Enterprise 500M (500 Mbps @ 3800 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (10, 'Enterprise 500M', 'enterprise-500m', 500, 3800.00, 3800, 0, 'Symmetrical 500 Mbps dedicated leased circuit with BGP peering support, /29 subnet, and 99.99% enterprise uptime SLA.', '["500 Mbps Dedicated Symmetrical Pipe","BGP Peering & /29 Subnet (/29 Real IPs)","99.99% Enterprise SLA Guarantee","30-Minute MTTR On-Site Support","Dedicated Optical Fiber Link"]', '/assets/images/services/dedicated.jpg', 'All Zones', 'Monthly', 1, 1, 10, 'enterprise', 'Enterprise')
ON DUPLICATE KEY UPDATE
    name='Enterprise 500M', slug='enterprise-500m', speed_mbps=500, price=3800.00, price_bdt=3800, data_cap=0,
    description='Symmetrical 500 Mbps dedicated leased circuit with BGP peering support, /29 subnet, and 99.99% enterprise uptime SLA.',
    features='["500 Mbps Dedicated Symmetrical Pipe","BGP Peering & /29 Subnet (/29 Real IPs)","99.99% Enterprise SLA Guarantee","30-Minute MTTR On-Site Support","Dedicated Optical Fiber Link"]',
    image='/assets/images/services/dedicated.jpg', visible=1, featured=1, order_index=10, category='enterprise', badge='Enterprise';

-- 11. Enterprise: Enterprise 1000M (1000 Mbps @ 7000 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (11, 'Enterprise 1000M', 'enterprise-1000m', 1000, 7000.00, 7000, 0, '1 Gigabit dedicated carrier-grade connection with dark fiber backbone access, custom routing tables, and 24/7 assigned engineer.', '["1000 Mbps (1 Gbps) Symmetrical Pipe","Dark Fiber Optical Backbone Access","Full BGP Multi-Homing Routing","24/7 Assigned Lead Network Engineer","Executive Priority Escalation SLA"]', '/assets/images/services/1.jpg', 'All Zones', 'Monthly', 1, 0, 11, 'enterprise', 'Gigabit')
ON DUPLICATE KEY UPDATE
    name='Enterprise 1000M', slug='enterprise-1000m', speed_mbps=1000, price=7000.00, price_bdt=7000, data_cap=0,
    description='1 Gigabit dedicated carrier-grade connection with dark fiber backbone access, custom routing tables, and 24/7 assigned engineer.',
    features='["1000 Mbps (1 Gbps) Symmetrical Pipe","Dark Fiber Optical Backbone Access","Full BGP Multi-Homing Routing","24/7 Assigned Lead Network Engineer","Executive Priority Escalation SLA"]',
    image='/assets/images/services/1.jpg', visible=1, order_index=11, category='enterprise', badge='Gigabit';

-- 12. Enterprise: Enterprise 2000M (2000 Mbps @ 12000 BDT)
INSERT INTO packages (id, name, slug, speed_mbps, price, price_bdt, data_cap, description, features, image, region, billing_cycle, visible, featured, order_index, category, badge)
VALUES (12, 'Enterprise 2000M', 'enterprise-2000m', 2000, 12000.00, 12000, 0, 'Ultra-tier 2 Gbps backbone link for data centers, ISPs, universities, and large enterprise headquarters with multi-peered carrier transit.', '["2000 Mbps (2 Gbps) Ultra Dedicated Link","Direct Carrier-Grade IP Transit","Custom ASN & /28 Subnet Allocation","15-Minute MTTR Executive SLA","Full Redundant Multi-Chassis Ring"]', '/assets/images/fiber-banner.jpg', 'All Zones', 'Monthly', 1, 1, 12, 'enterprise', 'Ultimate')
ON DUPLICATE KEY UPDATE
    name='Enterprise 2000M', slug='enterprise-2000m', speed_mbps=2000, price=12000.00, price_bdt=12000, data_cap=0,
    description='Ultra-tier 2 Gbps backbone link for data centers, ISPs, universities, and large enterprise headquarters with multi-peered carrier transit.',
    features='["2000 Mbps (2 Gbps) Ultra Dedicated Link","Direct Carrier-Grade IP Transit","Custom ASN & /28 Subnet Allocation","15-Minute MTTR Executive SLA","Full Redundant Multi-Chassis Ring"]',
    image='/assets/images/fiber-banner.jpg', visible=1, featured=1, order_index=12, category='enterprise', badge='Ultimate';

-- 13. Clean up legacy / inactive duplicate rows (> 12) to keep the catalog clean
UPDATE packages SET visible = 0 WHERE id > 12;

-- Record migration in schema_migrations
INSERT INTO schema_migrations (version, description, applied_at, filename)
VALUES ('2026_11_19_update_official_package_pricing', 'Update commercial 12-tier internet package pricing matrix and image associations', NOW(), 'migrations/2026_11_19_update_official_package_pricing.sql')
ON DUPLICATE KEY UPDATE applied_at = NOW();

COMMIT;
