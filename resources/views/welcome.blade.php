<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="SALASIL — Find a Truck for Your Shipment. Find a Driver. Forget the Payment Worries.">
    <title>SALASIL — Logistics Solution</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">

    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --bg: #070B18;
            --primary: #06B6D4;
            --primary-light: #38BDF8;
            --teal: #14B8A6;
            --text-main: #F8FAFC;
            --text-sub: #94A3B8;
            --card-bg: rgba(15, 23, 42, 0.6);
            --card-border: rgba(6, 182, 212, 0.18);
        }

        html, body {
            min-height: 100vh;
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: var(--bg);
            color: var(--text-main);
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }

        /* ── Background Glow ── */
        .bg-glow {
            position: fixed;
            inset: 0;
            z-index: 0;
            background:
                radial-gradient(ellipse 70% 50% at 50% -10%, rgba(6, 182, 212, 0.15) 0%, transparent 60%),
                radial-gradient(ellipse 50% 40% at 85% 90%, rgba(2, 132, 199, 0.08) 0%, transparent 60%),
                radial-gradient(ellipse 40% 40% at 15% 85%, rgba(20, 184, 166, 0.06) 0%, transparent 60%);
            pointer-events: none;
        }

        .bg-grid {
            position: fixed;
            inset: 0;
            z-index: 0;
            background-image:
                linear-gradient(rgba(6, 182, 212, 0.03) 1px, transparent 1px),
                linear-gradient(90deg, rgba(6, 182, 212, 0.03) 1px, transparent 1px);
            background-size: 48px 48px;
            pointer-events: none;
        }

        /* ── Container ── */
        .wrapper {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 860px;
            padding: 50px 24px;
            margin: auto;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        /* ── Logo ── */
        .logo-block {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 28px;
            text-decoration: none;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.1s forwards;
        }
        .logo-box {
            background: #FFFFFF;
            border-radius: 12px;
            padding: 6px 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 16px rgba(0,0,0,0.4);
        }
        .logo-box img { height: 36px; width: auto; display: block; }
        .logo-text {
            font-family: 'Outfit', sans-serif;
            font-size: 1.8rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #FFFFFF;
        }

        /* ── Main Headline ── */
        h1 {
            font-family: 'Outfit', sans-serif;
            font-size: clamp(2.2rem, 4.5vw, 3.4rem);
            font-weight: 900;
            letter-spacing: -0.03em;
            line-height: 1.18;
            max-width: 800px;
            margin-bottom: 18px;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.25s forwards;
        }
        .accent {
            background: linear-gradient(135deg, #38BDF8 0%, #14B8A6 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* ── Subtitle ── */
        .subtitle {
            font-size: clamp(1.05rem, 2vw, 1.25rem);
            color: var(--text-sub);
            max-width: 650px;
            line-height: 1.65;
            margin-bottom: 36px;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.35s forwards;
        }

        /* ── 3 Core Feature Items ── */
        .features-row {
            display: flex;
            flex-direction: column;
            gap: 12px;
            width: 100%;
            max-width: 680px;
            margin-bottom: 32px;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.45s forwards;
        }
        .feature-item {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 14px;
            padding: 14px 22px;
            display: flex;
            align-items: center;
            gap: 14px;
            text-align: left;
            font-size: 1.05rem;
            font-weight: 600;
            color: #FFFFFF;
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }
        .feature-item:hover {
            transform: translateX(6px);
            border-color: rgba(6, 182, 212, 0.5);
            background: rgba(15, 28, 56, 0.8);
            box-shadow: 0 4px 20px rgba(6, 182, 212, 0.15);
        }
        .feature-item span.emoji {
            font-size: 1.5rem;
            flex-shrink: 0;
        }

        /* ── Partner Highlight ── */
        .partner-box {
            width: 100%;
            max-width: 680px;
            background: linear-gradient(135deg, rgba(14, 26, 52, 0.7) 0%, rgba(8, 14, 30, 0.8) 100%);
            border: 1px solid rgba(6, 182, 212, 0.22);
            border-radius: 16px;
            padding: 22px 28px;
            margin-bottom: 32px;
            text-align: center;
            backdrop-filter: blur(10px);
            opacity: 0;
            animation: fadeUp 0.8s ease 0.55s forwards;
            position: relative;
        }
        .partner-box::before {
            content: '';
            position: absolute;
            top: 0; left: 20%; right: 20%;
            height: 2px;
            background: linear-gradient(90deg, transparent, #06B6D4, #14B8A6, transparent);
        }
        .partner-box p {
            font-size: 1.05rem;
            color: #E2E8F0;
            line-height: 1.65;
            font-weight: 400;
        }

        /* ── Brand Manifesto ── */
        .manifesto-box {
            margin-bottom: 36px;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.65s forwards;
        }
        .manifesto-lead {
            font-size: 1.1rem;
            color: var(--text-sub);
            margin-bottom: 6px;
        }
        .manifesto-title {
            font-family: 'Outfit', sans-serif;
            font-size: clamp(1.6rem, 3vw, 2.2rem);
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        /* ── CTA & App Store Download Section ── */
        .cta-box {
            width: 100%;
            max-width: 780px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 14px;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.75s forwards;
        }
        .cta-text {
            font-family: 'Outfit', sans-serif;
            font-size: 1.55rem;
            font-weight: 800;
            color: #38BDF8;
            letter-spacing: 0.02em;
        }
        .live-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 16px;
            border-radius: 999px;
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.32);
            color: #6EE7B7;
            font-family: 'Outfit', sans-serif;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 6px;
        }
        .live-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10B981;
            box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            animation: pulseDot 2s infinite;
        }
        @keyframes pulseDot {
            0%   { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70%  { box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        .apps-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            width: 100%;
            margin-top: 6px;
        }
        .app-card {
            position: relative;
            overflow: hidden;
            background: linear-gradient(155deg, rgba(15, 25, 48, 0.85) 0%, rgba(9, 15, 32, 0.92) 100%);
            border: 1px solid rgba(56, 189, 248, 0.22);
            border-radius: 20px;
            padding: 24px 22px 22px;
            text-align: left;
            backdrop-filter: blur(12px);
            display: flex;
            flex-direction: column;
            gap: 16px;
            transition: transform 0.3s ease, border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .app-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 16%;
            right: 16%;
            height: 2px;
            background: linear-gradient(90deg, transparent, #38BDF8, #06B6D4, transparent);
        }
        .app-card.driver-card {
            border-color: rgba(20, 184, 166, 0.24);
        }
        .app-card.driver-card::before {
            background: linear-gradient(90deg, transparent, #14B8A6, #10B981, transparent);
        }
        .app-card:hover {
            transform: translateY(-4px);
            border-color: rgba(56, 189, 248, 0.5);
            box-shadow: 0 14px 36px rgba(6, 182, 212, 0.16);
        }
        .app-card.driver-card:hover {
            border-color: rgba(20, 184, 166, 0.55);
            box-shadow: 0 14px 36px rgba(20, 184, 166, 0.16);
        }

        .app-card-head {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .app-icon-badge {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            background: linear-gradient(135deg, rgba(6, 182, 212, 0.22), rgba(56, 189, 248, 0.12));
            border: 1px solid rgba(56, 189, 248, 0.35);
            color: #38BDF8;
        }
        .driver-card .app-icon-badge {
            background: linear-gradient(135deg, rgba(20, 184, 166, 0.22), rgba(16, 185, 129, 0.12));
            border-color: rgba(20, 184, 166, 0.38);
            color: #2DD4BF;
        }
        .app-title-group {
            min-width: 0;
        }
        .app-role-tag {
            display: inline-block;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #38BDF8;
            margin-bottom: 3px;
        }
        .driver-card .app-role-tag {
            color: #2DD4BF;
        }
        .app-card-title {
            font-family: 'Outfit', sans-serif;
            font-size: 1.25rem;
            font-weight: 800;
            color: #FFFFFF;
            line-height: 1.2;
        }
        .app-card-desc {
            font-size: 0.88rem;
            color: #94A3B8;
            line-height: 1.55;
        }

        .app-store-stack {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: auto;
        }
        .store-btn {
            display: flex;
            align-items: center;
            gap: 13px;
            width: 100%;
            padding: 11px 15px;
            border-radius: 13px;
            background: rgba(7, 11, 24, 0.88);
            border: 1px solid rgba(148, 163, 184, 0.22);
            color: #FFFFFF;
            text-decoration: none;
            transition: all 0.25s ease;
        }
        .store-btn:hover {
            background: rgba(15, 23, 42, 1);
            border-color: rgba(56, 189, 248, 0.65);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.35), 0 0 0 1px rgba(56, 189, 248, 0.2);
        }
        .driver-card .store-btn:hover {
            border-color: rgba(45, 212, 191, 0.65);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.35), 0 0 0 1px rgba(45, 212, 191, 0.2);
        }
        .store-btn-icon {
            width: 26px;
            height: 26px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .store-btn-text {
            display: flex;
            flex-direction: column;
            line-height: 1.15;
            flex: 1;
            min-width: 0;
        }
        .store-btn-sub {
            font-size: 0.66rem;
            font-weight: 500;
            letter-spacing: 0.04em;
            color: #94A3B8;
            text-transform: uppercase;
        }
        .store-btn-name {
            font-family: 'Outfit', sans-serif;
            font-size: 1.02rem;
            font-weight: 700;
            color: #F8FAFC;
            margin-top: 1px;
        }
        .store-btn-arrow {
            color: #64748B;
            flex-shrink: 0;
            transition: transform 0.25s ease, color 0.25s ease;
        }
        .store-btn:hover .store-btn-arrow {
            color: #38BDF8;
            transform: translateX(3px);
        }
        .driver-card .store-btn:hover .store-btn-arrow {
            color: #2DD4BF;
        }

        /* ── Footer ── */
        .footer {
            margin-top: 44px;
            font-size: 0.78rem;
            color: #64748B;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.85s forwards;
        }
        .footer a {
            transition: color 0.2s ease;
        }
        .footer a:hover {
            color: #38BDF8 !important;
        }

        /* ── Animations ── */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(18px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 700px) {
            .apps-grid { grid-template-columns: 1fr; gap: 16px; }
        }
        @media (max-width: 600px) {
            .wrapper { padding: 36px 16px; }
            .feature-item { font-size: 0.95rem; padding: 12px 16px; }
            .partner-box { padding: 18px 20px; }
            .app-card { padding: 20px 18px; }
        }
    </style>
</head>
<body>

<div class="bg-glow"></div>
<div class="bg-grid"></div>

<div class="wrapper">

    <!-- Logo -->
    <a href="/" class="logo-block">
        <div class="logo-box">
            <img src="/logo.png" alt="SALASIL Logo" onerror="this.style.display='none'; this.nextElementSibling.style.display='block'">
            <span style="display:none; font-family:'Outfit',sans-serif; font-size:1.1rem; font-weight:900; color:#06B6D4;">SL</span>
        </div>
        <span class="logo-text">SALASIL</span>
    </a>

    <!-- Headline (Exact Copy) -->
    <h1>
        Find a Truck for Your Shipment. Find a Driver.<br>
        <span class="accent">Forget the Payment Worries.</span>
    </h1>

    <!-- Subtitle (Exact Copy) -->
    <p class="subtitle">
        With Salasil, you don’t just find a driver — you find a complete logistics solution.
    </p>

    <!-- 3 Items (Exact Copy) -->
    <div class="features-row">
        <div class="feature-item">
            <span class="emoji">🚛</span>
            <span>Find the right truck for your shipment.</span>
        </div>
        <div class="feature-item">
            <span class="emoji">🤝</span>
            <span>Connect with reliable drivers and transport partners.</span>
        </div>
        <div class="feature-item">
            <span class="emoji">💳</span>
            <span>Load Now. Pay Later.</span>
        </div>
    </div>

    <!-- Partner Statement (Exact Copy) -->
    <div class="partner-box">
        <p>
            If you’re our partner, you don’t have to worry about paying immediately. Salasil handles the payment solution so you can focus on your business.
        </p>
    </div>

    <!-- Brand Statement (Exact Copy) -->
    <div class="manifesto-box">
        <p class="manifesto-lead">Salasil is not just a marketplace for finding drivers.</p>
        <h2 class="manifesto-title">
            <span class="accent">Salasil is a logistics solution.</span>
        </h2>
    </div>

    <!-- CTA & Official Store Downloads -->
    <div class="cta-box" id="download-apps">
        <div class="cta-text">Load Now. Pay Later.</div>

        <div class="live-pill">
            <span class="live-dot"></span>
            <span>Available Now on App Store &amp; Google Play</span>
        </div>

        <div class="apps-grid">
            <!-- Card 1: Salasil Customer -->
            <div class="app-card customer-card">
                <div class="app-card-head">
                    <div class="app-icon-badge" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/>
                            <path d="m3.3 7 8.7 5 8.7-5"/>
                            <path d="M12 22V12"/>
                        </svg>
                    </div>
                    <div class="app-title-group">
                        <span class="app-role-tag">For Customers &amp; Businesses</span>
                        <h3 class="app-card-title">Salasil Customer</h3>
                    </div>
                </div>

                <p class="app-card-desc">
                    Book trucks in minutes, track shipments live, manage documents, and handle invoices seamlessly.
                </p>

                <div class="app-store-stack">
                    <!-- iOS App Store: Salasil Customer -->
                    <a href="https://apps.apple.com/us/app/salasil/id6827866453"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="store-btn"
                       aria-label="Download Salasil Customer on the Apple App Store">
                        <span class="store-btn-icon" aria-hidden="true">
                            <svg width="23" height="23" viewBox="0 0 24 24" fill="#FFFFFF">
                                <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 6.33c.64-.78 1.08-1.86.96-2.94-.93.04-2.06.62-2.72 1.4-.58.68-1.1 1.79-.96 2.84 1.04.08 2.09-.52 2.72-1.3z"/>
                            </svg>
                        </span>
                        <span class="store-btn-text">
                            <span class="store-btn-sub">Download on the</span>
                            <span class="store-btn-name">App Store</span>
                        </span>
                        <span class="store-btn-arrow" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </span>
                    </a>

                    <!-- Google Play: Salasil Customer -->
                    <a href="https://play.google.com/store/apps/details?id=info.salasil"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="store-btn"
                       aria-label="Get Salasil Customer on Google Play">
                        <span class="store-btn-icon" aria-hidden="true">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none">
                                <path d="M3.61 1.814L13.793 12 3.61 22.186a1.48 1.48 0 0 1-.46-1.084V2.898c0-.424.178-.808.46-1.084z" fill="#00D2FF"/>
                                <path d="M17.27 8.523L13.793 12 3.61 1.814c.387-.37.968-.47 1.503-.166l12.157 6.875z" fill="#00F076"/>
                                <path d="M20.474 10.335c.868.49.868 1.84 0 2.33l-3.204 1.812L13.793 12l3.477-3.477 3.204 1.812z" fill="#FFC900"/>
                                <path d="M13.793 12l3.477 3.477-12.157 6.875c-.535.304-1.116.204-1.503-.166L13.793 12z" fill="#FF3A44"/>
                            </svg>
                        </span>
                        <span class="store-btn-text">
                            <span class="store-btn-sub">Get it on</span>
                            <span class="store-btn-name">Google Play</span>
                        </span>
                        <span class="store-btn-arrow" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </span>
                    </a>
                </div>
            </div>

            <!-- Card 2: Salasil Driver -->
            <div class="app-card driver-card">
                <div class="app-card-head">
                    <div class="app-icon-badge" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/>
                            <path d="M15 18H9"/>
                            <path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/>
                            <circle cx="17" cy="18" r="2"/>
                            <circle cx="7" cy="18" r="2"/>
                        </svg>
                    </div>
                    <div class="app-title-group">
                        <span class="app-role-tag">For Drivers &amp; Fleet Partners</span>
                        <h3 class="app-card-title">Salasil Driver</h3>
                    </div>
                </div>

                <p class="app-card-desc">
                    Receive trip requests, manage your fleet, submit delivery proofs, and track your payouts effortlessly.
                </p>

                <div class="app-store-stack">
                    <!-- iOS App Store: Salasil Driver -->
                    <a href="https://apps.apple.com/us/app/salasil-driver/id6830998523"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="store-btn"
                       aria-label="Download Salasil Driver on the Apple App Store">
                        <span class="store-btn-icon" aria-hidden="true">
                            <svg width="23" height="23" viewBox="0 0 24 24" fill="#FFFFFF">
                                <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 6.33c.64-.78 1.08-1.86.96-2.94-.93.04-2.06.62-2.72 1.4-.58.68-1.1 1.79-.96 2.84 1.04.08 2.09-.52 2.72-1.3z"/>
                            </svg>
                        </span>
                        <span class="store-btn-text">
                            <span class="store-btn-sub">Download on the</span>
                            <span class="store-btn-name">App Store</span>
                        </span>
                        <span class="store-btn-arrow" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </span>
                    </a>

                    <!-- Google Play: Salasil Driver -->
                    <a href="https://play.google.com/store/apps/details?id=info.salasil.driver"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="store-btn"
                       aria-label="Get Salasil Driver on Google Play">
                        <span class="store-btn-icon" aria-hidden="true">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none">
                                <path d="M3.61 1.814L13.793 12 3.61 22.186a1.48 1.48 0 0 1-.46-1.084V2.898c0-.424.178-.808.46-1.084z" fill="#00D2FF"/>
                                <path d="M17.27 8.523L13.793 12 3.61 1.814c.387-.37.968-.47 1.503-.166l12.157 6.875z" fill="#00F076"/>
                                <path d="M20.474 10.335c.868.49.868 1.84 0 2.33l-3.204 1.812L13.793 12l3.477-3.477 3.204 1.812z" fill="#FFC900"/>
                                <path d="M13.793 12l3.477 3.477-12.157 6.875c-.535.304-1.116.204-1.503-.166L13.793 12z" fill="#FF3A44"/>
                            </svg>
                        </span>
                        <span class="store-btn-text">
                            <span class="store-btn-sub">Get it on</span>
                            <span class="store-btn-name">Google Play</span>
                        </span>
                        <span class="store-btn-arrow" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="footer">
        <div style="display:flex; justify-content:center; gap:18px; flex-wrap:wrap; margin-bottom:10px;">
            <a href="{{ url('/privacy-policy') }}" style="color:#94A3B8; text-decoration:none;">Privacy Policy</a>
            <span style="color:#334155;">•</span>
            <a href="{{ url('/terms') }}" style="color:#94A3B8; text-decoration:none;">Terms of Service</a>
            <span style="color:#334155;">•</span>
            <a href="{{ url('/support') }}" style="color:#94A3B8; text-decoration:none;">Support</a>
        </div>
        <p>© 2026 SALASIL Platform. All rights reserved.</p>
    </div>

</div>

</body>
</html>
