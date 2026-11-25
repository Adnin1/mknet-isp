<?php
declare(strict_types=1);

namespace MkNet\AiAssistant;

use PDO;
use Throwable;

class RuleBasedFallback implements AiProviderInterface
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getProviderName(): string
    {
        return 'RuleBasedFallback';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * Detect whether the input is in Bengali script or Banglish colloquial phrase
     */
    public static function isBengali(string $text): bool
    {
        return (bool)preg_match('/\p{Bengali}/u', $text) ||
               (bool)preg_match('/\b(kemon|aso|achen|koto|taka|dam|line|bikas|bikash|nagad|amar|wifi|pasword|pabe|nai|thik|dhonnobad|khobor|bhalo|sathe|jevabe|bujhte|bujhe|kortechi|kori|bhabe|bujhbe|shomossha|cholche|choltese|kivabe|korbo|lagbe|ache|keno|kothay|boro|barabo|nite|chai|dibo|hobe|dao|koro|dewa|deya|ki|jabe|sesh|ovijog|dekhao|janiye|bolun|parbo|apnar|tumi|apni|tar|bati|chole|geche|kinbo|kokhon|khola|shuru|bondho|parben|korben|bhai|vai|apnader|amader|ekhane)\b/i', $text);
    }

    public function generateReply(string $userMessage, ?int $userId = null, array $context = []): ?string
    {
        $raw = trim($userMessage);
        $m = mb_strtolower($raw);
        $bn = self::isBengali($raw);

        if ($m === '') {
            return $bn
                ? "অনুগ্রহ করে আপনার প্রশ্নটি লিখুন বা বলুন! আমি উত্তর দিতে প্রস্তুত।"
                : "Please type or speak your question! I am ready to assist you.";
        }

        // -----------------------------------------------------------------
        // 0. EXPLICIT TICKET CREATION CONFIRMATION FLOW (Safe & Confirmed)
        // -----------------------------------------------------------------
        if (preg_match('/\b(confirm ticket|create ticket|open ticket now|ticket confirm|yes ticket|ticket chai)\b/i', $m) ||
            preg_match('/(টিকেট নিশ্চিত|টিকেট খুলুন|টিকেট তৈরি করুন|টিকেট চাই)/u', $m) ||
            !empty($context['confirm_ticket'])) {

            if ($userId) {
                try {
                    $stmt = $this->pdo->prepare("INSERT INTO tickets (user_id, subject, department, priority, status) VALUES (?, ?, 'technical', 'high', 'open')");
                    $subj = "Assisted Support Request: " . mb_substr(strip_tags($raw), 0, 70);
                    $stmt->execute([$userId, $subj]);
                    $tktId = (int)$this->pdo->lastInsertId();

                    return $bn
                        ? "🎫 **সাপোর্ট টিকেট সফলভাবে তৈরি হয়েছে (#TKT-{$tktId})!**\n\n" .
                          "আমাদের টেকনিক্যাল সাপোর্ট টিম আপনার সমস্যাটি পর্যালোচনা করছে।\n" .
                          "• 🔍 টিকেটের স্ট্যাটাস দেখতে ভিজিট করুন: [আমার টিকেটসমূহ](pages/tickets.php)\n" .
                          "• ⏱️ কর্মঘণ্টা: সকাল ৯টা থেকে রাত ১০টা পর্যন্ত সক্রিয় হেল্পডেস্ক।"
                        : "🎫 **Support Ticket Created Successfully (#TKT-{$tktId})!**\n\n" .
                          "Our technical support team has received your request and is reviewing it.\n" .
                          "• 🔍 Track ticket status anytime at: [My Tickets](pages/tickets.php)\n" .
                          "• ⏱️ Helpdesk active daily 9:00 AM – 10:00 PM.";
                } catch (Throwable $e) {
                    return $bn
                        ? "⚠️ টিকেট তৈরিতে সাময়িক সমস্যা হয়েছে। অনুগ্রহ করে সরাসরি [টিকেট পেজ](pages/tickets.php)-এ গিয়ে টিকেট খুলুন।"
                        : "⚠️ Could not automatically log ticket. Please open your ticket directly at [Support Tickets](pages/tickets.php).";
                }
            } else {
                return $bn
                    ? "🔐 অ্যাকাউন্ট-নির্দিষ্ট সাপোর্ট টিকেট খুলতে অনুগ্রহ করে প্রথমে [লগইন করুন](pages/selfcare_login.php)। অথবা সাধারণ জিজ্ঞাসার জন্য আমাদের [যোগাযোগ পেজ](pages/contact.php) ব্যবহার করুন।"
                    : "🔐 To log a support ticket linked to your account, please [Log In to Self-Care](pages/selfcare_login.php) first. For general inquiries, reach us at [Contact Page](pages/contact.php).";
            }
        }

        // -----------------------------------------------------------------
        // 1. CRITICAL LINE FAULTS, FIBER CABLE CUT, LOS/PON ISSUES
        // -----------------------------------------------------------------
        if (preg_match('/\b(los|los light|red light|laal light|lal light|red bati|laal bati|blinking red|pon light nai|pon nai|pon off|fiber cut|tar kata|line cut|chole geche|cholche na|choltese na|chole na|kaj korche na|kaj kore na|line nai|net nai|internet nai|no internet|offline|disconnected|connection lost)\b/i', $m) ||
            preg_match('/(চলতেছে না|চলছে না|কাজ করে না|কাজ করতেছে না|লাইন নাই|নেট নাই|লাল বাতি|এলওএস|পিওএন নাই|সংযোগ বিচ্ছিন্ন|তার কাটা)/u', $m)) {

            $ticketHint = $userId
                ? ($bn
                    ? "\n\n💡 **আপনি কি একটি সাপোর্ট টিকেট তৈরি করতে চান?**\nলিখুন **confirm ticket** — আমরা তাৎক্ষণিক আপনার অ্যাকাউন্টে একটি সাপোর্ট টিকেট খুলে দেব।"
                    : "\n\n💡 **Would you like to open a support ticket?**\nReply with **confirm ticket** to immediately log a ticket under your account.")
                : ($bn
                    ? "\n\n💡 সমস্যা অব্যাহত থাকলে [লগইন করে টিকেট খুলুন](pages/tickets.php) অথবা আমাদের [যোগাযোগ পেজ](pages/contact.php)-এ বার্তা পাঠান।"
                    : "\n\n💡 If the issue persists, [log in to open a ticket](pages/tickets.php) or message our team via [Contact Page](pages/contact.php).");

            return $bn
                ? "🛠️ **এমকে নেট কারিগরি লাইন ডায়াগনস্টিক নির্দেশিকা:**\n" .
                  "১. **ONU ডিভাইসের লাইট চেক করুন:**\n" .
                  "   • **LOS লাল বাতি জ্বললে/ব্লিঙ্ক করলে:** অপটিক্যাল ফাইবার কেবলে সিগন্যাল লস বা তারের সংযোগে ত্রুটি হয়েছে।\n" .
                  "   • **PON বাতি নিভে থাকলে:** ডিস্ট্রিবিউশন হাবের সাথে অপটিক্যাল সংযোগ বিচ্ছিন্ন রয়েছে।\n" .
                  "২. **প্রাথমিক সমাধান:**\n" .
                  "   • ONU-এর পেছনে সংযুক্ত হলুদ/নীল ফাইবার প্যাচকর্ডটি আলতো করে চেপে নিশ্চিত করুন।\n" .
                  "   • ONU ও রাউটারের পাওয়ার অ্যাডাপ্টার খুলে ৩০ সেকেন্ড পর পুনরায় চালু করুন।\n" .
                  "৩. **হেল্পডেস্ক সহায়তা:** আমাদের অনলাইন হেল্পডেস্ক প্রতিদিন সকাল ৯:০০ থেকে রাত ১০:০০ পর্যন্ত খোলা থাকে।{$ticketHint}"
                : "🛠️ **MK Net Technical Line Diagnostic Guide:**\n" .
                  "1. **Inspect ONU Indicator Lights:**\n" .
                  "   • **LOS Red Blinking:** Optical fiber core signal loss or cable disruption in your local loop.\n" .
                  "   • **PON Light Off:** Link registration lost with central distribution switch.\n" .
                  "2. **Troubleshooting Steps:**\n" .
                  "   • Reseat the optical fiber patch cord firmly into the ONU port.\n" .
                  "   • Power-cycle both your ONU and Wi-Fi router for 30 seconds.\n" .
                  "3. **Helpdesk:** Our online support desk is active daily from 9:00 AM to 10:00 PM.{$ticketHint}";
        }

        // -----------------------------------------------------------------
        // 2. SLOW INTERNET, LATENCY, BUFFERING & GAMING PING
        // -----------------------------------------------------------------
        if (preg_match('/\b(slow|ping|lag|latency|speed kom|speed nai|buffering|buffer|packet loss|pubg|valorant|free fire|gaming|fps|speed test|speedtest|fast\.com|test speed)\b/i', $m) ||
            preg_match('/(স্পিড কম|বাফারিং|পিং বেশি|ল্যাগ|ধীরগতি|স্লো)/u', $m)) {

            return $bn
                ? "⚡ **এমকে নেট স্পিড ও পিং অপ্টিমাইজেশন টিপস:**\n" .
                  "১. **গেমিং ও লাইভ স্ট্রিমিং:** অনলাইন গেমিংয়ে স্থিতিশীল লো-পিং নিশ্চিত করতে রাউটারের সাথে Cat6 ল্যান কেবল সংযোগ ব্যবহার করুন।\n" .
                  "২. **ওয়াইফাই অপ্টিমাইজেশন:** ডুয়েল-ব্যান্ড রাউটারে 5 GHz ব্যান্ড নির্বাচন করুন এবং রাউটারটি কোনো বাধা ছাড়া ঘরের কেন্দ্রস্থলে রাখুন।\n" .
                  "৩. **ব্যান্ডউইথ টেস্ট:** রিয়েল-টাইম গতি যাচাই করতে আমাদের [স্পিড টেস্ট টুল](pages/speedtest.php) চালান।\n" .
                  "৪. অতিরিক্ত ব্যান্ডউইথ প্রয়োজন হলে আমাদের উচ্চগতির [প্যাকেজসমূহ](pages/packages.php) দেখুন।"
                : "⚡ **MK Net Speed & Ping Optimization Tips:**\n" .
                  "1. **Gaming & Low Latency:** Use a direct Cat6 Ethernet cable connection for optimal ping stability.\n" .
                  "2. **Wi-Fi Setup:** Connect to the 5 GHz Wi-Fi band on dual-band routers and place the router centrally.\n" .
                  "3. **Speed Test:** Measure your current bandwidth anytime with our [Speed Test Tool](pages/speedtest.php).\n" .
                  "4. For higher bandwidth, explore our fiber [Packages](pages/packages.php).";
        }

        // -----------------------------------------------------------------
        // 3. AUTHENTICATED USER BILL & DUE INQUIRY (Real DB Query)
        // -----------------------------------------------------------------
        if ($userId && (preg_match('/\b(amar bill|bill koto|due koto|amar due|kobe sesh|expiry|unpaid|amar account|my bill|my due|my expiry)\b/i', $m) ||
                        preg_match('/(আমার বিল|কত টাকা বাকি|বিল কত|মেয়াদ কবে|বকেয়া)/u', $m))) {
            try {
                $uStmt = $this->pdo->prepare("
                    SELECT u.username, u.name, u.package_expires_at, p.name AS pkg_name, p.price_bdt, p.speed_mbps
                    FROM users u
                    LEFT JOIN packages p ON u.package_id = p.id
                    WHERE u.id = ?
                    LIMIT 1
                ");
                $uStmt->execute([$userId]);
                $userRec = $uStmt->fetch(PDO::FETCH_ASSOC);

                $iStmt = $this->pdo->prepare("
                    SELECT SUM(amount) AS due_amount, COUNT(*) AS pending_count
                    FROM invoices
                    WHERE user_id = ? AND status = 'pending'
                ");
                $iStmt->execute([$userId]);
                $invRec = $iStmt->fetch(PDO::FETCH_ASSOC);

                $pkgName = htmlspecialchars($userRec['pkg_name'] ?? 'Custom Plan');
                $speed = (int)($userRec['speed_mbps'] ?? 0);
                $expiry = htmlspecialchars($userRec['package_expires_at'] ?? 'Active');
                $due = number_format((float)($invRec['due_amount'] ?? 0), 2);
                $pendingCount = (int)($invRec['pending_count'] ?? 0);

                return $bn
                    ? "💳 **আপনার অ্যাকাউন্ট ও বিলিং তথ্য:**\n" .
                      "• 📦 **বর্তমান প্যাকেজ:** {$pkgName} ({$speed} Mbps)\n" .
                      "• 📅 **মেয়াদ শেষ:** {$expiry}\n" .
                      "• 💰 **বর্তমান বকেয়া:** ৳{$due} ({$pendingCount}টি অনিষ্পন্ন ইনভয়েস)\n" .
                      "• 📲 **বিল পরিশোধ:** তাৎক্ষণিকভাবে বিল পরিশোধ করতে ভিজিট করুন: [পে বিল পোর্টাল](pages/paybill.php)"
                    : "💳 **Your Account & Billing Details:**\n" .
                      "• 📦 **Current Package:** {$pkgName} ({$speed} Mbps)\n" .
                      "• 📅 **Expiry Date:** {$expiry}\n" .
                      "• 💰 **Total Outstanding Due:** BDT {$due} ({$pendingCount} pending invoice(s))\n" .
                      "• 📲 **Pay Bill:** Settle your dues securely at: [Pay Bill Portal](pages/paybill.php)";
            } catch (Throwable $e) {}
        }

        // -----------------------------------------------------------------
        // 4. PACKAGES & PRICING INQUIRY (Real DB Query)
        // -----------------------------------------------------------------
        if (preg_match('/\b(package|packages|price|pricing|cost|rate|dam|dam koto|koto taka|speed|mbps|offer|discount|notun line|new line|new connection|connection nite|package change|flexi|custom plan)\b/i', $m) ||
            preg_match('/(প্যাকেজ|প্যাকেজের দাম|দাম কত|খরচ কত|নতুন লাইন|নতুন সংযোগ|অফার)/u', $m)) {

            $pkgLinesBn = [];
            $pkgLinesEn = [];
            try {
                $pStmt = $this->pdo->query("SELECT name, speed_mbps, price_bdt, price FROM packages WHERE visible = 1 ORDER BY price_bdt ASC LIMIT 5");
                $pkgs = $pStmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($pkgs as $p) {
                    $pName = htmlspecialchars($p['name']);
                    $pSpeed = (int)$p['speed_mbps'];
                    $pPrice = number_format((float)($p['price_bdt'] > 0 ? $p['price_bdt'] : $p['price']), 0);
                    $pkgLinesBn[] = "• **{$pName}:** {$pSpeed} Mbps — ৳{$pPrice}/মাস";
                    $pkgLinesEn[] = "• **{$pName}:** {$pSpeed} Mbps — BDT {$pPrice}/month";
                }
            } catch (Throwable $e) {}

            $listBn = !empty($pkgLinesBn) ? implode("\n", $pkgLinesBn) : "• Starter Fiber: 20 Mbps — ৳500/মাস\n• Standard Home: 35 Mbps — ৳800/মাস\n• Pro Fiber: 60 Mbps — ৳1,200/মাস";
            $listEn = !empty($pkgLinesEn) ? implode("\n", $pkgLinesEn) : "• Starter Fiber: 20 Mbps — BDT 500/month\n• Standard Home: 35 Mbps — BDT 800/month\n• Pro Fiber: 60 Mbps — BDT 1,200/month";

            return $bn
                ? "🚀 **এমকে নেট অপটিক্যাল ফাইবার ইন্টারনেট প্যাকেজসমূহ:**\n{$listBn}\n\n" .
                  "⚡ **কাস্টম ফ্লেক্সি পাস:** ১ দিন, ৭ দিন, ১৫ দিন অথবা ৩০ দিনের কাস্টম মেয়াদে রিচার্জ করার সুবিধা রয়েছে।\n" .
                  "🔗 বিস্তারিত দেখতে ও অর্ডার করতে ভিজিট করুন: [প্যাকেজ পোর্টাল](pages/packages.php)"
                : "🚀 **MK Net High-Speed Optical Fiber Packages:**\n{$listEn}\n\n" .
                  "⚡ **Custom Flexi Passes:** Flexible passes available for 1, 7, 15, or 30 days.\n" .
                  "🔗 Explore complete details and order online: [Packages Portal](pages/packages.php)";
        }

        // -----------------------------------------------------------------
        // 5. COVERAGE AREA INQUIRY (Real DB Query)
        // -----------------------------------------------------------------
        if (preg_match('/\b(coverage|area|available|coverage map|location|service area|gulshan|banani|uttara|dhanmondi|mirpur|badda|khilkhet|mohammadpur|motijheel|bashundhara|bogra|chittagong|thana|zila|district|kothay kothay|area te ache|pabo ki)\b/i', $m) ||
            preg_match('/(কভারেজ|এলাকা|লোকেশন|কোথায় কোথায়|পাওয়া যাবে)/u', $m)) {

            $covAreas = [];
            try {
                $cStmt = $this->pdo->query("SELECT DISTINCT district, upazila, status FROM coverage_areas WHERE status IN ('Available', 'Covered') ORDER BY district ASC LIMIT 6");
                while ($r = $cStmt->fetch(PDO::FETCH_ASSOC)) {
                    $covAreas[] = htmlspecialchars($r['district'] . ' (' . $r['upazila'] . ')');
                }
            } catch (Throwable $e) {}

            $covText = !empty($covAreas) ? implode(', ', $covAreas) : "ঢাকা (গুলশান, বনানী, উত্তরা, ধানমন্ডি, মিরপুর), চট্টগ্রাম, বগুড়া";

            return $bn
                ? "📍 **এমকে নেট অপটিক্যাল ফাইবার কভারেজ নেটওয়ার্ক:**\n" .
                  "এমকে নেট সক্রিয় অপটিক্যাল ফাইবার পরিচালনা করছে:\n" .
                  "• 🏙️ **সক্রিয় এলাকা:** {$covText} সহ সংশ্লিষ্ট অঞ্চলসমূহ।\n" .
                  "• 🔍 **লাইভ কভারেজ চেক:** আপনার নির্দিষ্ট ঠিকানায় সংযোগ আছে কিনা যাচাই করতে ভিজিট করুন: [কভারেজ ম্যাপ](pages/coverage.php) অথবা [লাইভ চেকার](pages/availability.php)।\n" .
                  "• 📝 নতুন সংযোগ অনুরোধ করতে ভিজিট করুন আমাদের [যোগাযোগ পেজ](pages/contact.php)।"
                : "📍 **MK Net Optical Fiber Coverage Network:**\n" .
                  "MK Net operates active fiber infrastructure across:\n" .
                  "• 🏙️ **Active Areas:** {$covText} and adjacent zones.\n" .
                  "• 🔍 **Live Feasibility:** Verify coverage at your exact location via [Coverage Map](pages/coverage.php) or [Availability Checker](pages/availability.php).\n" .
                  "• 📝 Request a new fiber connection via our [Contact Page](pages/contact.php).";
        }

        // -----------------------------------------------------------------
        // 6. BILLING, PAYMENTS, BKASH & NAGAD INSTRUCTIONS
        // -----------------------------------------------------------------
        if (preg_match('/\b(bkash|bikas|nagad|rocket|upay|bill|pay|payment|due|invoice|trxid|trx|recharge)\b/i', $m) ||
            preg_match('/(বিকাশ|বিকাশে|নগদ|রকেট|বিল|পেমেন্ট|বকেয়া|বিলের টাকা)/u', $m)) {

            return $bn
                ? "💳 **এমকে নেট বিল পরিশোধ নির্দেশনা (bKash & Nagad):**\n" .
                  "১. **অনলাইন পে বিল:** সরাসরি আমাদের [পে বিল পোর্টাল](pages/paybill.php)-এ গিয়ে আপনার কাস্টমার আইডি দিয়ে কার্ড বা এমএফএস-এ নিরাপদে পরিশোধ করুন।\n" .
                  "২. **রেফারেন্স:** পেমেন্টের সময় আপনার সঠিক কাস্টমার আইডি বা মোবাইল নম্বর উল্লেখ করুন।\n" .
                  "৩. **স্বয়ংক্রিয় রিনিউয়াল:** পেমেন্ট সম্পন্ন হওয়ার সাথে সাথে অ্যাকাউন্ট স্বয়ংক্রিয়ভাবে নবায়ন হয়ে যায়।"
                : "💳 **MK Net Bill Payment Guidelines (bKash & Nagad):**\n" .
                  "1. **Online Pay Bill:** Settle securely through our [Pay Bill Portal](pages/paybill.php) using cards or MFS.\n" .
                  "2. **Reference:** Provide your registered Customer ID or Phone Number in the reference field.\n" .
                  "3. **Automatic Renewal:** Your subscription is automatically cleared and renewed upon transaction confirmation.";
        }

        // -----------------------------------------------------------------
        // 7. ROUTER CONFIGURATION & WI-FI PASSWORD SETUP
        // -----------------------------------------------------------------
        if (preg_match('/\b(wifi|router|password|pasword|pass change|change password|ssid|192\.168|tplink|tenda|dlink|netgear|range|wifi range)\b/i', $m) ||
            preg_match('/(ওয়াইফাই|রাউটার|পাসওয়ার্ড পরিবর্তন|রেঞ্জ|পাসওয়ার্ড চেঞ্জ)/u', $m)) {

            return $bn
                ? "🔑 **রাউটার সেটআপ ও ওয়াইফাই পাসওয়ার্ড পরিবর্তনের নিয়ম:**\n" .
                  "১. ব্রাউজারে রাউটারের আইপি অ্যাড্রেস খুলুন (সাধারণত `http://192.168.0.1` অথবা `http://192.168.1.1`)।\n" .
                  "২. রাউটার অ্যাডমিন ক্রেডেনশিয়াল দিয়ে লগইন করুন (ডিফল্ট: admin / admin)।\n" .
                  "৩. **Wireless → Wireless Security** সেকশনে গিয়ে নতুন WPA2/WPA3 পাসওয়ার্ড সেট করে Save/Reboot দিন।\n" .
                  "৪. ওয়াইফাই কভারেজ উন্নত রাখতে রাউটারটি ঘরের খোলা জায়গায় মেঝে থেকে ৪-৫ ফুট উঁচুতে রাখুন।"
                : "🔑 **Router Configuration & Wi-Fi Password Change:**\n" .
                  "1. Open your router gateway address in a browser (`http://192.168.0.1` or `http://192.168.1.1`).\n" .
                  "2. Log in with router administrator credentials (default: admin / admin).\n" .
                  "3. Navigate to **Wireless → Wireless Security**, enter your new WPA2/WPA3 passphrase, and click Save.\n" .
                  "4. For optimal signal coverage, keep your router elevated 4–5 feet in an unobstructed central area.";
        }

        // -----------------------------------------------------------------
        // 8. CUSTOMER CARE, HELPDESK & CONTACT INFO (Verified Channels)
        // -----------------------------------------------------------------
        if (preg_match('/\b(customer care|helpline|hotline|phone number|care number|contact number|support number|office|address|kothay|office kothay|head office)\b/i', $m) ||
            preg_match('/(যোগাযোগ|হটলাইন|কাস্টমার কেয়ার|হেল্পলাইন|অফিস|ঠিকানা|ফোন নাম্বার)/u', $m)) {

            return $bn
                ? "📞 **এমকে নেট অফিশিয়াল কাস্টমার সাপোর্ট ও যোগাযোগ:**\n" .
                  "• 🌐 **অনলাইন হেল্পডেস্ক:** প্রতিদিন সকাল ৯:০০ টা থেকে রাত ১০:০০ টা পর্যন্ত সক্রিয়।\n" .
                  "• 📧 **ইমেইল সাপোর্ট:** support@mknet.lovestoblog.com\n" .
                  "• 🎫 **সাপোর্ট টিকেট:** সেলফকেয়ার পোর্টালে সরাসরি টিকেট খুলুন: [টিকেট পোর্টাল](pages/tickets.php)\n" .
                  "• 🏢 **যোগাযোগ পেজ:** বিস্তারিত ও বার্তা পাঠাতে ভিজিট করুন: [যোগাযোগ পেজ](pages/contact.php)"
                : "📞 **MK Net Official Customer Support & Contact:**\n" .
                  "• 🌐 **Online Helpdesk:** Active daily from 9:00 AM to 10:00 PM.\n" .
                  "• 📧 **Support Email:** support@mknet.lovestoblog.com\n" .
                  "• 🎫 **Support Tickets:** Open a ticket directly via [Support Tickets](pages/tickets.php)\n" .
                  "• 🏢 **Contact Us:** Reach out anytime through our [Contact Page](pages/contact.php)";
        }

        // -----------------------------------------------------------------
        // 9. GREETINGS & POLITE INQUIRIES
        // -----------------------------------------------------------------
        if (preg_match('/\b(hi|hello|hey|salam|assalamu|kemon aso|kemon achen|valobashi|valo|bhalo)\b/i', $m) ||
            preg_match('/(হ্যালো|হাই|সালাম|আসসালামু|কেমন আছেন|কেমন আছো)/u', $m)) {

            return $bn
                ? "হ্যালো! 👋 এমকে নেট ভার্চুয়াল এআই অ্যাসিস্ট্যান্টে আপনাকে স্বাগতম। আমি আপনাকে ইন্টারনেট প্যাকেজ, বিকাশ/নগদ বিল পরিশোধ, রাউটার ওয়াইফাই সেটআপ বা লাইন সাপোর্ট নিয়ে তথ্য দিতে প্রস্তুত। কীভাবে সহায়তা করতে পারি?"
                : "Hello! 👋 Welcome to MK Net AI Assistant. I am ready to help you with broadband packages, online bill payment, Wi-Fi router setup, and line diagnostics. How may I assist you today?";
        }

        // -----------------------------------------------------------------
        // 10. GRATITUDE & CLOSING
        // -----------------------------------------------------------------
        if (preg_match('/\b(thanks|thank you|dhonnobad|dhonnobaad|ধন্যবাদ|থ্যাংকস)\b/i', $m)) {
            return $bn
                ? "আপনাকে অসংখ্য ধন্যবাদ! 😊 এমকে নেট হাই-স্পিড ব্রডব্যান্ডের সাথে থাকার জন্য আন্তরিক ধন্যবাদ।"
                : "You are very welcome! 😊 Thank you for choosing MK Net High-Speed Broadband.";
        }

        // -----------------------------------------------------------------
        // 11. CONTEXTUAL SAFE FALLBACK (Zero injection reflection)
        // -----------------------------------------------------------------
        $cleanMsg = htmlspecialchars(strip_tags($raw));
        $displayMsg = (mb_strlen($cleanMsg) > 35) ? mb_substr($cleanMsg, 0, 35) . '...' : $cleanMsg;
        if ($displayMsg === '') $displayMsg = 'Query';

        return $bn
            ? "আমি আপনার বার্তাটি পেয়েছি: \"{$displayMsg}\"। 😊\n" .
              "এমকে নেট এআই অ্যাসিস্ট্যান্ট হিসেবে আপনাকে সুনির্দিষ্ট সহায়তা দিতে প্রস্তুত। নিচের অপশনগুলো থেকে বেছে নিন:\n" .
              "• 🚀 **প্যাকেজ ও রেট:** প্যাকেজের গতি ও দাম দেখতে লিখুন 'প্যাকেজ'।\n" .
              "• 💳 **বিলিং ও পেমেন্ট:** বিকাশ/নগদে বিল পরিশোধে লিখুন 'বিল'।\n" .
              "• 🛠️ **লাইন সমস্যা:** ফাইবার লাইন ডায়াগনস্টিক করতে লিখুন 'সমস্যা'।\n" .
              "• 🔑 **রাউটার সেটআপ:** ওয়াইফাই পাসওয়ার্ড পরিবর্তনে লিখুন 'রাউটার'।\n" .
              "• 🎫 **সাপোর্ট টিকেট:** সরাসরি সাপোর্ট টিকেট খুলতে ভিজিট করুন [টিকেট পেজ](pages/tickets.php)।"
            : "I received your query: \"{$displayMsg}\". 😊\n" .
              "As MK Net's AI Assistant, I can assist you with:\n" .
              "• 🚀 **Packages & Rates:** Type 'packages' to view high-speed fiber plans.\n" .
              "• 💳 **Billing & Payments:** Type 'bill' for online payment steps.\n" .
              "• 🛠️ **Line Support:** Type 'slow' or 'red light' for troubleshooting steps.\n" .
              "• 🔑 **Wi-Fi Setup:** Type 'router' for Wi-Fi configuration guidance.\n" .
              "• 🎫 **Support Tickets:** Open a ticket directly at [Support Tickets](pages/tickets.php).";
    }
}
