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
     * Detect whether the input is in Bengali script or Banglish colloquial phrase.
     */
    public static function isBengali(string $text): bool
    {
        return (bool)preg_match('/\p{Bengali}/u', $text) ||
               (bool)preg_match('/\b(kemon|aso|achen|koto|taka|dam|line|bikas|bikash|nagad|amar|wifi|pasword|pabe|nai|thik|dhonnobad|khobor|bhalo|sathe|jevabe|bujhte|bujhe|kortechi|kori|bhabe|bujhbe|shomossha|cholche|choltese|kivabe|korbo|lagbe|ache|keno|kothay|boro|barabo|nite|chai|dibo|hobe|dao|koro|dewa|deya|ki|jabe|sesh|ovijog|dekhao|janiye|bolun|parbo|apnar|tumi|apni|tar|bati|chole|geche|kinbo|kokhon|khola|shuru|bondho|parben|korben|bhai|vai|apnader|amader|ekhane|aste|kom|beshi)\b/i', $text);
    }

    public function generateReply(string $userMessage, ?int $userId = null, array $context = []): ?string
    {
        $raw = trim($userMessage);
        $m = mb_strtolower($raw);
        $bn = self::isBengali($raw);

        if ($m === '') {
            return $bn
                ? "হ্যালো! প্যাকেজ, ওয়াইফাই সেটআপ, স্পিড বা বিল নিয়ে যেকোনো প্রশ্ন করুন।"
                : "Hi! Ask me anything about MK Net packages, Wi-Fi setup, speed troubleshooting, or bill payments.";
        }

        // 0. EXPLICIT TICKET CREATION CONFIRMATION FLOW
        if (preg_match('/\b(confirm ticket|create ticket|open ticket now|ticket confirm|yes ticket|ticket chai)\b/i', $m) ||
            preg_match('/(টিকেট নিশ্চিত|টিকেট খুলুন|টিকেট তৈরি করুন|টিকেট চাই)/u', $m) ||
            !empty($context['confirm_ticket'])) {
            return $this->handleTicketCreation($raw, $userId, $bn);
        }

        // 1. PRIORITY DIAGNOSTICS & SETUP (Evaluated BEFORE generic package/price intents)

        // 1a. Slow Internet / Wi-Fi Slow / High Ping / Buffering
        if (preg_match('/\b(slow|lag|latency|ping|buffering|buffer|packet loss|speed kom|speed nai|aste|pubg|valorant|free fire|gaming)\b/i', $m) ||
            preg_match('/(স্লো|ল্যাগ|পিং|বাফারিং|স্পিড কম|ধীরগতি|আস্তে)/u', $m)) {
            return $bn
                ? "⚡ **ওয়াইফাই/নেট স্লো হলে দ্রুত সমাধান:**\n১. রাউটারের **5 GHz** ব্যান্ড ব্যবহার করুন এবং রাউটারটি ঘরের মাঝখানে খোলা জায়গায় রাখুন।\n২. রাউটার ও ONU ৩০ সেকেন্ডের জন্য রিস্টার্ট দিন, অথবা গেমিং/বড় ডাউনলোডে Cat6 LAN কেবল ব্যবহার করুন।\n৩. রিয়েল স্পিড দেখতে [Speed Test](pages/speedtest.php) চালান — বাড়তি স্পিডের জন্য ৫০–১০০ Mbps প্ল্যান নিতে পারেন।"
                : "⚡ **Quick Fix for Slow Wi-Fi / High Ping:**\n1. Switch to your router's **5 GHz** band and keep it elevated in a central open spot.\n2. Restart your ONU & router for 30s, or use a Cat6 LAN cable for gaming/4K.\n3. Check live speed on [Speed Test](pages/speedtest.php) — upgrading to 50–100 Mbps gives ultra-low BDIX ping!";
        }

        // 1b. Line Down / No Internet / LOS Red Light / PON Off
        if (preg_match('/\b(los|red light|laal light|lal light|red bati|laal bati|blinking red|pon off|pon nai|fiber cut|tar kata|line cut|chole geche|cholche na|choltese na|chole na|kaj korche na|kaj kore na|line nai|net nai|internet nai|no internet|offline|disconnected)\b/i', $m) ||
            preg_match('/(চলতেছে না|চলছে না|কাজ করে না|কাজ করতেছে না|লাইন নাই|নেট নাই|লাল বাতি|এলওএস|পিওএন|তার কাটা|সংযোগ বিচ্ছিন্ন)/u', $m)) {
            $tktHint = $userId
                ? ($bn ? "\nনা মিটলে **confirm ticket** লিখুন, আমি এখনি টিকেট খুলে দেব।" : "\nStill down? Reply **confirm ticket** and I'll open a priority ticket now.")
                : ($bn ? "\nনা মিটলে [Support Tickets](pages/tickets.php)-এ টিকেট খুলুন।" : "\nStill down? Open a ticket at [Support Tickets](pages/tickets.php).");
            return $bn
                ? "🛠️ **লাইন ডাউন / LOS লাল বাতির সমাধান:**\n১. ONU-এর পেছনের হলুদ ফাইবার প্যাচকর্ডটি আলতো করে চেপে ঠিকমতো লাগানো আছে কি না দেখুন।\n২. ONU ও রাউটারের পাওয়ার ৩০ সেকেন্ড বন্ধ করে আবার চালু করুন।{$tktHint}"
                : "🛠️ **No Internet / LOS Red Light Fix:**\n1. Check that the yellow fiber patch cord behind your ONU is firmly seated.\n2. Power-cycle both ONU and router for 30 seconds.{$tktHint}";
        }

        // 1c. Wi-Fi Setup / Router Configuration / Password Change
        if (preg_match('/\b(wifi setup|router setup|kivabe setup|setup korbo|configure|ssid|192\.168|tplink|tenda|dlink|netgear|password change|change password|pass change|wifi password|pasword)\b/i', $m) ||
            preg_match('/(ওয়াইফাই সেটআপ|রাউটার সেটআপ|কীভাবে সেটআপ|কিভাবে সেটআপ|পাসওয়ার্ড পরিবর্তন|পাসওয়ার্ড চেঞ্জ|ওয়াইফাই পাসওয়ার্ড)/u', $m) ||
            (preg_match('/\b(wifi|router)\b/i', $m) && preg_match('/\b(setup|config|kivabe|how|connect|password|name)\b/i', $m))) {
            return $bn
                ? "🔑 **ওয়াইফাই/রাউটার সেটআপ ও পাসওয়ার্ড পরিবর্তন:**\n১. রাউটারের Wi-Fi বা LAN-এ যুক্ত হয়ে ব্রাউজারে `192.168.0.1` বা `192.168.1.1` খুলুন।\n২. রাউটারের পেছনের স্টিকারে থাকা ইউজারনেম/পাসওয়ার্ড (সাধারণত `admin`/`admin`) দিয়ে লগইন করুন।\n৩. **Wireless / Wi-Fi Settings**-এ গিয়ে নতুন নাম (SSID) ও শক্তিশালী পাসওয়ার্ড দিয়ে Save করুন।"
                : "🔑 **Wi-Fi Router Setup & Password Guide:**\n1. Connect to your router and open `192.168.0.1` or `192.168.1.1` in a browser.\n2. Log in using the credentials on your router's bottom sticker (often `admin`/`admin`).\n3. Open **Wireless Settings**, set your Wi-Fi name (SSID) & password, and click Save.";
        }

        // 2. AUTHENTICATED USER BILL & DUE INQUIRY
        if ($userId && (preg_match('/\b(amar bill|bill koto|due koto|amar due|kobe sesh|expiry|unpaid|amar account|my bill|my due|my expiry)\b/i', $m) ||
                        preg_match('/(আমার বিল|কত টাকা বাকি|বিল কত|মেয়াদ কবে|বকেয়া)/u', $m))) {
            $billReply = $this->handleUserBill($userId, $bn);
            if ($billReply !== null) return $billReply;
        }

        // 3. PACKAGES, PRICING & PERSUASIVE SALES RECOMMENDATION
        if (preg_match('/\b(package|packages|plan|plans|price|pricing|cost|rate|dam|koto taka|mbps|offer|promo|discount|6\+1|notun line|new line|new connection|connection nite|custom plan|flexi|why mk|best plan)\b/i', $m) ||
            preg_match('/(প্যাকেজ|দাম|খরচ|নতুন লাইন|নতুন সংযোগ|অফার|প্ল্যান)/u', $m)) {
            return $this->handlePackages($bn);
        }

        // 3b. SELF-CARE PORTAL / LOGIN (before coverage 'kothay' checks)
        if (preg_match('/\b(selfcare|self-care|portal|login|dashboard|profile)\b/i', $m) || preg_match('/(সেলফকেয়ার|লগইন)/u', $m)) {
            return $bn
                ? "🔐 আপনার বিল, প্যাকেজ, ব্যবহারের হিসাব ও টিকেট দেখতে [Self-Care Portal](pages/selfcare_login.php)-এ লগইন করুন।"
                : "🔐 Manage your plan, invoices, usage, and tickets anytime in the [Self-Care Portal](pages/selfcare_login.php).";
        }

        // 4. COVERAGE & AVAILABILITY
        if (preg_match('/\b(coverage|area|available|availability|location|service area|gulshan|banani|uttara|dhanmondi|mirpur|badda|mohammadpur|motijheel|bashundhara|bogra|chittagong|kothay kothay|area te ache|pabo ki)\b/i', $m) ||
            preg_match('/(কভারেজ|এলাকা|লোকেশন|কোথায়|পাওয়া যাবে)/u', $m)) {
            return $this->handleCoverage($bn);
        }

        // 5. BILLING & PAYMENT METHODS
        if (preg_match('/\b(bkash|bikas|nagad|rocket|upay|bill|pay|payment|due|invoice|trxid|recharge)\b/i', $m) ||
            preg_match('/(বিকাশ|নগদ|রকেট|বিল|পেমেন্ট|বকেয়া)/u', $m)) {
            return $bn
                ? "💳 **অনলাইনে বিল পরিশোধ:** [Pay Bill Portal](pages/paybill.php)-এ আপনার Customer ID দিয়ে **bKash, Nagad বা কার্ডের** মাধ্যমে পেমেন্ট করুন — পেমেন্টের সাথে সাথেই সংযোগ অটো-রিনিউ হবে।"
                : "💳 **Instant Bill Payment:** Visit [Pay Bill Portal](pages/paybill.php), enter your Customer ID, and pay securely via **bKash, Nagad, or Cards** — your connection renews automatically.";
        }

        // 6. TECHNICAL ISP CONCEPTS (BDIX, ONU, Fiber, Real IP, Speed Test, DNS, 2.4/5GHz, Mesh)
        if (preg_match('/\b(bdix|onu|optical|real ip|static ip|public ip|speedtest|speed test|dns|pppoe|2\.4\s*ghz|5\s*ghz|dual band|mesh|repeater|extender)\b/i', $m)) {
            if (preg_match('/\b(2\.4|5\s*ghz|dual band|mesh|repeater|extender)\b/i', $m)) {
                return $bn
                    ? "📶 **2.4 GHz vs 5 GHz:** কাছে বসে সর্বোচ্চ স্পিড ও লো-পিংয়ের জন্য **5 GHz** ব্যবহার করুন; দেয়ালের ওপাশে বেশি রেঞ্জের জন্য **2.4 GHz** ভালো কাজ করে।"
                    : "📶 **2.4 GHz vs 5 GHz:** Use **5 GHz** for maximum speed and lowest gaming ping nearby; use **2.4 GHz** for wider wall-penetrating range.";
            }
            if (preg_match('/\b(real ip|static ip|public ip)\b/i', $m)) {
                return $bn
                    ? "🌐 **Real / Static IP:** আমাদের Business ও Enterprise প্যাকেজে Real IP সুবিধা রয়েছে। সক্রিয় করতে [Support Tickets](pages/tickets.php)-এ অনুরোধ করুন।"
                    : "🌐 **Real / Static IP:** Included with our Business & Enterprise tiers. Request activation anytime via [Support Tickets](pages/tickets.php).";
            }
            return $bn
                ? "🌐 **MK Net ফাইবার টেকনোলজি:** আমাদের প্রতিটি প্যাকেজে **BDIX লো-পিং রাউটিং**, আনলিমিটেড ডেটা এবং ফ্রি অপটিক্যাল ONU/রাউটার সুবিধা থাকে। লাইভ স্পিড দেখতে [Speed Test](pages/speedtest.php) ব্যবহার করুন।"
                : "🌐 **MK Net Fiber Tech:** Every plan includes **BDIX low-ping routing**, unlimited data, and free optical setup/ONU. Test your live throughput anytime on [Speed Test](pages/speedtest.php).";
        }

        // 6b. ACCOUNT LIFECYCLE (Shifting/Relocation, Reactivate, Cancel/Refund, Referral/6+1, Invoice, Appointment)
        if (preg_match('/\b(shift|shifting|relocate|move|busa bodol|basha bodol|home change)\b/i', $m) || preg_match('/(বাসা বদল|শিফট|লাইন ট্রান্সফার)/u', $m)) {
            return $bn
                ? "🚚 **লাইন শিফটিং / বাসা বদল:** আপনার নতুন ঠিকানা জানিয়ে [Book Appointment](pages/appointment.php) বা [Support Tickets](pages/tickets.php)-এ অনুরোধ করলে আমাদের টেকনিশিয়ান দ্রুত লাইন স্থানান্তর করে দেবেন।"
                : "🚚 **Home Shifting / Relocation:** Submit your new address via [Book Appointment](pages/appointment.php) or [Support Tickets](pages/tickets.php) and our field team will relocate your fiber line.";
        }
        if (preg_match('/\b(suspend|expired|reactivate|reconnect|bondho|chalu|activate)\b/i', $m) || preg_match('/(বন্ধ|মেয়াদ শেষ|চালু|রিঅ্যাক্টিভেট)/u', $m)) {
            return $bn
                ? "🔄 **সংযোগ পুনরায় চালু:** [Pay Bill Portal](pages/paybill.php)-এ বকেয়া পরিশোধ করলে বা ১–৩০ দিনের ফ্লেক্সি টপ-আপ নিলে সাথে সাথেই লাইন সচল হবে।"
                : "🔄 **Reactivate Connection:** Pay your due or pick a 1–30 day flexi top-up at [Pay Bill Portal](pages/paybill.php) and your line reactivates automatically.";
        }
        if (preg_match('/\b(refund|cancel|unsubscribe|complaint|ovijog|complain)\b/i', $m) || preg_match('/(রিফান্ড|ক্যানসেল|অভিযোগ)/u', $m)) {
            return $bn
                ? "📝 **অভিযোগ বা রিফান্ড অনুরোধ:** অনুগ্রহ করে [Support Tickets](pages/tickets.php)-এ আপনার কাস্টমার আইডিসহ বিস্তারিত লিখুন — আমাদের সিনিয়র টিম দ্রুত সমাধান করবে।"
                : "📝 **Complaints & Refunds:** Please submit your Customer ID and details at [Support Tickets](pages/tickets.php) so our senior team can resolve it promptly.";
        }
        if (preg_match('/\b(referral|refer|6\+1|promo|coupon|bonus)\b/i', $m) || preg_match('/(রেফার|কুপন|বোনাস)/u', $m)) {
            return $bn
                ? "🎁 **৬+১ অফার ও রেফারেল:** ৬ মাসের বিল একসাথে দিলে **১ মাস সম্পূর্ণ ফ্রি (৭ মাস)** পাবেন, এবং [Packages](pages/packages.php) চেকআউটে প্রোমো কুপন ব্যবহার করা যায়!"
                : "🎁 **6+1 Promo & Coupons:** Prepay 6 months to get **1 month FREE (7 months total)**, and apply promo codes directly at [Packages](pages/packages.php) checkout!";
        }
        if (preg_match('/\b(selfcare|portal|login|dashboard|profile|account)\b/i', $m) || preg_match('/(সেলফকেয়ার|লগইন|অ্যাকাউন্ট)/u', $m)) {
            return $bn
                ? "🔐 আপনার বিল, প্যাকেজ, ব্যবহারের হিসাব ও টিকেট দেখতে [Self-Care Portal](pages/selfcare_login.php)-এ লগইন করুন।"
                : "🔐 Manage your plan, invoices, usage, and tickets anytime in the [Self-Care Portal](pages/selfcare_login.php).";
        }

        // 7. SUPPORT, HELPDESK & CONTACT
        if (preg_match('/\b(customer care|helpline|hotline|phone|contact|support|office|address|ticket|helpdesk)\b/i', $m) ||
            preg_match('/(যোগাযোগ|হটলাইন|কাস্টমার কেয়ার|হেল্পলাইন|অফিস|টিকেট|সাপোর্ট)/u', $m)) {
            return $bn
                ? "📞 **MK Net সাপোর্ট:** প্রতিদিন সকাল ৯টা–রাত ১০টা পর্যন্ত অনলাইন হেল্পডেস্ক খোলা। দ্রুত সমাধানের জন্য [Support Tickets](pages/tickets.php) বা [Contact Page](pages/contact.php) ব্যবহার করুন।"
                : "📞 **MK Net Support:** Our helpdesk is active daily 9:00 AM – 10:00 PM. For fastest response, open a ticket at [Support Tickets](pages/tickets.php) or message us on [Contact Page](pages/contact.php).";
        }

        // 8. GREETINGS & THANKS
        if (preg_match('/\b(hi|hello|hey|salam|assalamu|kemon aso|kemon achen)\b/i', $m) ||
            preg_match('/(হ্যালো|হাই|সালাম|আসসালামু|কেমন আছেন|কেমন আছো)/u', $m)) {
            return $bn
                ? "হ্যালো! 👋 আমি MK Net AI Assistant। সুপার-ফাস্ট ফাইবার প্যাকেজ, ওয়াইফাই সেটআপ, স্পিড সমস্যা বা বিল পেমেন্ট — কীভাবে সাহায্য করতে পারি?"
                : "Hi there! 👋 I'm MK Net AI Assistant. Looking for a blazing-fast fiber plan, Wi-Fi setup help, speed fix, or bill payment?";
        }

        if (preg_match('/\b(thanks|thank you|dhonnobad|dhonnobaad|ধন্যবাদ|থ্যাংকস)\b/i', $m)) {
            return $bn
                ? "আপনাকেও ধন্যবাদ! 😊 MK Net-এর সাথেই থাকুন।"
                : "You're welcome! 😊 Enjoy uninterrupted fiber with MK Net.";
        }

        // 9. CONCISE INTELLIGENT FALLBACK (Zero unmatched dump)
        return $bn
            ? "আমি সরাসরি এই বিষয়ে নিশ্চিত তথ্য পাইনি। আপনি **প্যাকেজ ও অফার**, **ওয়াইফাই সেটআপ**, **স্পিড/লাইন সমস্যা** বা **বিল পেমেন্ট** নিয়ে জিজ্ঞাসা করতে পারেন — অথবা [Support Tickets](pages/tickets.php)-এ টিকেট খুলুন।"
            : "I'm not 100% sure on that specific question, but I can help right away with **fiber packages & promos**, **Wi-Fi setup**, **speed/line fixes**, or **bill payments** — or open a ticket at [Support Tickets](pages/tickets.php).";
    }

    private function handleTicketCreation(string $raw, ?int $userId, bool $bn): string
    {
        if (!$userId) {
            return $bn
                ? "🔐 টিকেট খুলতে প্রথমে [Self-Care Login](pages/selfcare_login.php) করুন, অথবা [Contact Page](pages/contact.php)-এ বার্তা পাঠান।"
                : "🔐 Please [Log In to Self-Care](pages/selfcare_login.php) first to create an account-linked ticket, or reach us at [Contact Page](pages/contact.php).";
        }
        try {
            $stmt = $this->pdo->prepare("INSERT INTO tickets (user_id, subject, department, priority, status) VALUES (?, ?, 'technical', 'high', 'open')");
            $subj = "Assisted Support Request: " . mb_substr(strip_tags($raw), 0, 70);
            $stmt->execute([$userId, $subj]);
            $tktId = (int)$this->pdo->lastInsertId();
            return $bn
                ? "🎫 **সাপোর্ট টিকেট তৈরি হয়েছে (#TKT-{$tktId})!** আমাদের টেকনিক্যাল টিম দ্রুত ব্যবস্থা নিচ্ছে। স্ট্যাটাস দেখুন: [My Tickets](pages/tickets.php)"
                : "🎫 **Ticket Created (#TKT-{$tktId})!** Our NOC team is reviewing it now. Track status at [My Tickets](pages/tickets.php).";
        } catch (Throwable $e) {
            return $bn
                ? "⚠️ সরাসরি [টিকেট পেজ](pages/tickets.php)-এ গিয়ে টিকেট খুলুন।"
                : "⚠️ Please open your ticket directly at [Support Tickets](pages/tickets.php).";
        }
    }

    private function handleUserBill(int $userId, bool $bn): ?string
    {
        try {
            $uStmt = $this->pdo->prepare("SELECT u.package_expires_at, p.name AS pkg_name, p.speed_mbps FROM users u LEFT JOIN packages p ON u.package_id = p.id WHERE u.id = ? LIMIT 1");
            $uStmt->execute([$userId]);
            $userRec = $uStmt->fetch(PDO::FETCH_ASSOC);

            $iStmt = $this->pdo->prepare("SELECT SUM(amount) AS due_amount, COUNT(*) AS pending_count FROM invoices WHERE user_id = ? AND status = 'pending'");
            $iStmt->execute([$userId]);
            $invRec = $iStmt->fetch(PDO::FETCH_ASSOC);

            $pkgName = htmlspecialchars($userRec['pkg_name'] ?? 'Active Plan');
            $speed = (int)($userRec['speed_mbps'] ?? 0);
            $expiry = htmlspecialchars($userRec['package_expires_at'] ?? 'Active');
            $due = number_format((float)($invRec['due_amount'] ?? 0), 2);
            $pendingCount = (int)($invRec['pending_count'] ?? 0);

            return $bn
                ? "💳 **আপনার বিলিং তথ্য:** {$pkgName} ({$speed} Mbps) | মেয়াদ: {$expiry} | বকেয়া: **৳{$due}** ({$pendingCount}টি ইনভয়েস)। পরিশোধ করুন: [Pay Bill](pages/paybill.php)"
                : "💳 **Your Billing Summary:** {$pkgName} ({$speed} Mbps) | Expiry: {$expiry} | Due: **BDT {$due}** ({$pendingCount} pending). Settle at [Pay Bill](pages/paybill.php).";
        } catch (Throwable $e) {
            return null;
        }
    }

    private function handlePackages(bool $bn): string
    {
        $pkgLinesBn = [];
        $pkgLinesEn = [];
        try {
            $pStmt = $this->pdo->query("SELECT name, speed_mbps, price_bdt, price FROM packages WHERE visible = 1 ORDER BY price_bdt ASC LIMIT 4");
            $pkgs = $pStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($pkgs as $p) {
                $pName = htmlspecialchars((string)$p['name']);
                $pSpeed = (int)$p['speed_mbps'];
                $pPrice = number_format((float)($p['price_bdt'] > 0 ? $p['price_bdt'] : $p['price']), 0);
                $pkgLinesBn[] = "• **{$pName}** ({$pSpeed} Mbps) — ৳{$pPrice}/মাস";
                $pkgLinesEn[] = "• **{$pName}** ({$pSpeed} Mbps) — BDT {$pPrice}/mo";
            }
        } catch (Throwable $e) {}

        $listBn = !empty($pkgLinesBn) ? implode("\n", $pkgLinesBn) : "• Starter থেকে Enterprise — ২০ থেকে ২০০০ Mbps পর্যন্ত প্ল্যান রয়েছে।";
        $listEn = !empty($pkgLinesEn) ? implode("\n", $pkgLinesEn) : "• Plans from 20 Mbps to 2000 Mbps available.";

        return $bn
            ? "🚀 **MK Net ফাইবার প্যাকেজসমূহ:**\n{$listBn}\n✨ **ফ্রি সেটআপ + ৬+১ মাস ফ্রি অফার** ও ১–৩৬৫ দিনের কাস্টম ফ্লেক্সি বিলিং! অর্ডার করুন: [Packages](pages/packages.php)"
            : "🚀 **MK Net Fiber Plans:**\n{$listEn}\n✨ Includes **Free Setup, 6+1 Month Free Promo** & 1–365 day custom duration billing! Order at [Packages](pages/packages.php).";
    }

    private function handleCoverage(bool $bn): string
    {
        $covAreas = [];
        try {
            $cStmt = $this->pdo->query("SELECT DISTINCT district, upazila FROM coverage_areas WHERE status IN ('Available', 'Covered') ORDER BY district ASC LIMIT 4");
            while ($r = $cStmt->fetch(PDO::FETCH_ASSOC)) {
                $covAreas[] = htmlspecialchars($r['district'] . ' (' . $r['upazila'] . ')');
            }
        } catch (Throwable $e) {}

        $covText = !empty($covAreas) ? implode(', ', $covAreas) : "Dhaka, Chattogram & Bogura";
        return $bn
            ? "📍 **ফাইবার কভারেজ:** {$covText} সহ বিভিন্ন জোনে দ্রুতগতির সংযোগ চালু আছে। আপনার ঠিকানা যাচাই করুন: [Coverage Map](pages/coverage.php)!"
            : "📍 **Active Fiber Coverage:** Live across {$covText} & nearby zones with zero setup charge! Check your address at [Coverage Map](pages/coverage.php).";
    }
}
