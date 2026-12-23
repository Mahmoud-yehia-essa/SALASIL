<!DOCTYPE html>
<html lang="{{ $initialLang ?? 'en' }}" dir="{{ ($initialLang ?? 'en') === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0F172A">
    <meta name="description" content="@yield('meta_description', 'Salasil Logistics — Freight Booking & Shipment Tracking Platform.')">
    <title>@yield('title', 'Salasil Logistics')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&family=Outfit:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg-page: #F8FAFC;
            --surface: #FFFFFF;
            --surface-soft: #F1F5F9;
            --hero-bg: #0B1224;
            --primary: #2563EB;
            --primary-dark: #1D4ED8;
            --accent: #0EA5E9;
            --teal: #14B8A6;
            --text-main: #0F172A;
            --text-secondary: #475569;
            --text-muted: #64748B;
            --border: #E2E8F0;
            --radius-lg: 20px;
            --radius-md: 14px;
            --shadow-card: 0 10px 30px rgba(15, 23, 42, 0.06);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--bg-page);
            color: var(--text-main);
            line-height: 1.72;
            -webkit-font-smoothing: antialiased;
        }

        html[dir="rtl"] body {
            font-family: 'Cairo', -apple-system, BlinkMacSystemFont, sans-serif;
            line-height: 1.85;
        }

        /* Bilingual Visibility */
        html[lang="en"] [data-lang="ar"] { display: none !important; }
        html[lang="ar"] [data-lang="en"] { display: none !important; }

        /* Top Navigation */
        .topbar {
            position: sticky;
            top: 0;
            z-index: 50;
            background: rgba(11, 18, 36, 0.94);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid rgba(148, 163, 184, 0.14);
        }

        .topbar-inner {
            max-width: 1080px;
            margin: 0 auto;
            padding: 14px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 11px;
            text-decoration: none;
        }

        .brand-logo {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 5px 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.25);
        }

        .brand-logo img {
            height: 28px;
            width: auto;
            display: block;
        }

        .brand-name {
            font-family: 'Outfit', 'Cairo', sans-serif;
            font-size: 1.25rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #FFFFFF;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 4px;
            flex-wrap: wrap;
        }

        .nav-link {
            color: #CBD5E1;
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 600;
            padding: 8px 13px;
            border-radius: 10px;
            transition: background 0.18s ease, color 0.18s ease;
        }

        .nav-link:hover {
            color: #FFFFFF;
            background: rgba(255, 255, 255, 0.08);
        }

        .nav-link.active {
            color: #FFFFFF;
            background: rgba(14, 165, 233, 0.22);
            box-shadow: inset 0 0 0 1px rgba(56, 189, 248, 0.35);
        }

        .lang-switch {
            display: inline-flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(148, 163, 184, 0.22);
            border-radius: 999px;
            padding: 3px;
            margin-inline-start: 6px;
        }

        .lang-btn {
            border: none;
            background: transparent;
            color: #CBD5E1;
            font-family: inherit;
            font-size: 0.78rem;
            font-weight: 700;
            padding: 5px 12px;
            border-radius: 999px;
            cursor: pointer;
            transition: all 0.18s ease;
        }

        .lang-btn.active {
            background: linear-gradient(135deg, #2563EB, #0EA5E9);
            color: #FFFFFF;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.4);
        }

        /* Hero Header */
        .hero {
            position: relative;
            background: var(--hero-bg);
            color: #FFFFFF;
            padding: 52px 20px 76px;
            overflow: hidden;
        }

        .hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                radial-gradient(ellipse 65% 75% at 50% -15%, rgba(14, 165, 233, 0.24) 0%, transparent 65%),
                radial-gradient(ellipse 40% 50% at 90% 90%, rgba(20, 184, 166, 0.12) 0%, transparent 60%);
            pointer-events: none;
        }

        .hero-inner {
            position: relative;
            z-index: 1;
            max-width: 920px;
            margin: 0 auto;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(14, 165, 233, 0.14);
            border: 1px solid rgba(56, 189, 248, 0.3);
            color: #7DD3FC;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            padding: 6px 14px;
            border-radius: 999px;
            margin-bottom: 16px;
        }

        html[dir="rtl"] .hero-badge {
            letter-spacing: 0;
            text-transform: none;
            font-size: 0.84rem;
        }

        .hero h1 {
            font-family: 'Outfit', 'Cairo', sans-serif;
            font-size: clamp(1.85rem, 3.8vw, 2.75rem);
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.2;
            margin-bottom: 12px;
        }

        .hero-subtitle {
            color: #CBD5E1;
            font-size: 1.02rem;
            max-width: 680px;
        }

        .hero-meta {
            display: flex;
            align-items: center;
            gap: 18px;
            flex-wrap: wrap;
            margin-top: 20px;
            font-size: 0.85rem;
            color: #94A3B8;
        }

        .hero-meta span {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        /* Main Container */
        .main-container {
            max-width: 920px;
            margin: -38px auto 64px;
            padding: 0 20px;
            position: relative;
            z-index: 2;
        }

        .doc-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-card);
            padding: 36px 40px;
        }

        .section {
            padding: 24px 0;
            border-bottom: 1px solid #F1F5F9;
        }

        .section:first-child {
            padding-top: 4px;
        }

        .section:last-child {
            border-bottom: none;
            padding-bottom: 4px;
        }

        .section-heading {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .section-num {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            background: #EFF6FF;
            color: var(--primary);
            font-family: 'Outfit', 'Cairo', sans-serif;
            font-size: 0.9rem;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .section h2 {
            font-family: 'Outfit', 'Cairo', sans-serif;
            font-size: 1.24rem;
            font-weight: 700;
            color: var(--text-main);
            line-height: 1.35;
        }

        .section p {
            color: var(--text-secondary);
            font-size: 0.96rem;
            margin-bottom: 10px;
        }

        .section p:last-child {
            margin-bottom: 0;
        }

        .clean-list {
            list-style: none;
            margin: 12px 0 4px;
            display: grid;
            gap: 9px;
        }

        .clean-list li {
            position: relative;
            padding-inline-start: 22px;
            color: var(--text-secondary);
            font-size: 0.95rem;
        }

        .clean-list li::before {
            content: '';
            position: absolute;
            top: 10px;
            inset-inline-start: 0;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--accent));
        }

        .clean-list strong {
            color: var(--text-main);
            font-weight: 600;
        }

        .callout {
            margin-top: 14px;
            padding: 18px 20px;
            border-radius: var(--radius-md);
            background: #F0F9FF;
            border: 1px solid #BAE6FD;
            color: #0C4A6E;
            font-size: 0.94rem;
        }

        .callout-title {
            font-weight: 700;
            color: #0369A1;
            margin-bottom: 6px;
            font-size: 0.98rem;
        }

        .callout-danger {
            background: #FEF2F2;
            border-color: #FECACA;
            color: #7F1D1D;
        }

        .callout-danger .callout-title {
            color: #B91C1C;
        }

        /* Contact Cards & Support Grids */
        .grid-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .contact-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 22px 20px;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05);
            display: flex;
            flex-direction: column;
            gap: 8px;
            text-decoration: none;
            color: inherit;
            transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .contact-card:hover {
            transform: translateY(-2px);
            border-color: #93C5FD;
            box-shadow: 0 12px 28px rgba(37, 99, 235, 0.1);
        }

        .contact-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            margin-bottom: 4px;
        }

        .icon-blue { background: #EFF6FF; color: #2563EB; }
        .icon-teal { background: #ECFDF5; color: #059669; }
        .icon-sky  { background: #F0F9FF; color: #0284C7; }

        .contact-label {
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-muted);
        }

        html[dir="rtl"] .contact-label {
            text-transform: none;
            letter-spacing: 0;
        }

        .contact-value {
            font-family: 'Outfit', 'Cairo', sans-serif;
            font-size: 1.04rem;
            font-weight: 700;
            color: var(--text-main);
            direction: ltr;
            text-align: start;
            word-break: break-word;
        }

        html[dir="rtl"] .contact-value {
            text-align: right;
        }

        .contact-hint {
            font-size: 0.84rem;
            color: var(--text-muted);
        }

        .guide-card {
            background: var(--surface-soft);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 18px 20px;
        }

        .guide-card h3 {
            font-family: 'Outfit', 'Cairo', sans-serif;
            font-size: 1.02rem;
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 6px;
        }

        .guide-card p {
            font-size: 0.9rem;
            color: var(--text-secondary);
            margin: 0;
        }

        /* Accordion FAQ */
        .faq-list {
            display: grid;
            gap: 10px;
            margin-top: 12px;
        }

        .faq-item {
            border: 1px solid var(--border);
            border-radius: 13px;
            background: var(--surface);
            overflow: hidden;
        }

        .faq-item summary {
            list-style: none;
            cursor: pointer;
            padding: 16px 20px;
            font-weight: 700;
            font-size: 0.96rem;
            color: var(--text-main);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .faq-item summary::-webkit-details-marker {
            display: none;
        }

        .faq-item summary::after {
            content: '+';
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--primary);
            flex-shrink: 0;
            transition: transform 0.2s ease;
        }

        .faq-item[open] summary::after {
            content: '−';
        }

        .faq-item[open] summary {
            background: #F8FAFC;
            border-bottom: 1px solid var(--border);
        }

        .faq-body {
            padding: 15px 20px 18px;
            font-size: 0.93rem;
            color: var(--text-secondary);
        }

        /* Footer */
        .site-footer {
            border-top: 1px solid var(--border);
            background: var(--surface);
            padding: 28px 20px;
            color: var(--text-muted);
            font-size: 0.86rem;
        }

        .footer-inner {
            max-width: 1080px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
        }

        .footer-links {
            display: flex;
            align-items: center;
            gap: 18px;
            flex-wrap: wrap;
        }

        .footer-links a {
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 600;
        }

        .footer-links a:hover {
            color: var(--primary);
        }

        @media (max-width: 768px) {
            .doc-card {
                padding: 24px 20px;
            }
            .grid-3, .grid-2 {
                grid-template-columns: 1fr;
            }
            .hero {
                padding: 38px 18px 64px;
            }
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="topbar-inner">
        <a href="{{ url('/') }}" class="brand">
            <div class="brand-logo">
                <img src="{{ asset('logo.png') }}" alt="Salasil Logo"
                     onerror="this.onerror=null; this.src='{{ asset('backend/assets/images/salasil-logo.png') }}';">
            </div>
            <span class="brand-name">SALASIL</span>
        </a>

        <div class="nav-right">
            <nav class="nav-links" aria-label="Legal & Support Navigation">
                <a href="{{ route('public.privacy') }}" class="nav-link {{ ($activePage ?? '') === 'privacy' ? 'active' : '' }}">
                    <span data-lang="en">Privacy Policy</span>
                    <span data-lang="ar">سياسة الخصوصية</span>
                </a>
                <a href="{{ route('public.terms') }}" class="nav-link {{ ($activePage ?? '') === 'terms' ? 'active' : '' }}">
                    <span data-lang="en">Terms of Service</span>
                    <span data-lang="ar">شروط الاستخدام</span>
                </a>
                <a href="{{ route('public.support') }}" class="nav-link {{ ($activePage ?? '') === 'support' ? 'active' : '' }}">
                    <span data-lang="en">Support</span>
                    <span data-lang="ar">الدعم الفني</span>
                </a>
            </nav>

            <div class="lang-switch" role="group" aria-label="Language Switcher">
                <button type="button" class="lang-btn" id="btn-lang-en" onclick="setSalasilLang('en')">EN</button>
                <button type="button" class="lang-btn" id="btn-lang-ar" onclick="setSalasilLang('ar')">العربية</button>
            </div>
        </div>
    </div>
</header>

<section class="hero">
    <div class="hero-inner">
        @yield('hero')
    </div>
</section>

<main class="main-container">
    @yield('content')
</main>

<footer class="site-footer">
    <div class="footer-inner">
        <div>
            <span data-lang="en">&copy; {{ date('Y') }} Salasil Logistics. All rights reserved.</span>
            <span data-lang="ar">&copy; {{ date('Y') }} سلاسل للخدمات اللوجستية. جميع الحقوق محفوظة.</span>
        </div>
        <div class="footer-links">
            <a href="{{ route('public.privacy') }}">
                <span data-lang="en">Privacy Policy</span>
                <span data-lang="ar">سياسة الخصوصية</span>
            </a>
            <a href="{{ route('public.terms') }}">
                <span data-lang="en">Terms of Service</span>
                <span data-lang="ar">شروط الاستخدام</span>
            </a>
            <a href="{{ route('public.support') }}">
                <span data-lang="en">Support &amp; Help</span>
                <span data-lang="ar">الدعم والمساعدة</span>
            </a>
        </div>
    </div>
</footer>

<script>
    function setSalasilLang(lang) {
        var valid = (lang === 'ar') ? 'ar' : 'en';
        document.documentElement.setAttribute('lang', valid);
        document.documentElement.setAttribute('dir', valid === 'ar' ? 'rtl' : 'ltr');
        var btnEn = document.getElementById('btn-lang-en');
        var btnAr = document.getElementById('btn-lang-ar');
        if (btnEn) btnEn.classList.toggle('active', valid === 'en');
        if (btnAr) btnAr.classList.toggle('active', valid === 'ar');
        try { localStorage.setItem('salasil_public_lang', valid); } catch (e) {}
    }

    (function initLang() {
        var params = new URLSearchParams(window.location.search);
        var urlLang = params.get('lang');
        var saved = null;
        try { saved = localStorage.getItem('salasil_public_lang'); } catch (e) {}
        var initial = (urlLang === 'ar' || urlLang === 'en') ? urlLang : (saved || '{{ $initialLang ?? "en" }}');
        setSalasilLang(initial);
    })();
</script>
</body>
</html>
