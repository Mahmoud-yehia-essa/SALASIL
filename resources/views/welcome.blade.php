<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="SALASIL — Find a Truck for Your Shipment. Find a Driver. Forget the Payment Worries. Download Salasil Customer & Salasil Driver on App Store and Google Play.">
    <title>SALASIL — Logistics Solution</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --bg: #070B18;
            --primary: #06B6D4;
            --primary-light: #38BDF8;
            --teal: #14B8A6;
            --emerald: #10B981;
            --text-main: #F8FAFC;
            --text-sub: #94A3B8;
            --card-bg: rgba(15, 23, 42, 0.65);
            --card-border: rgba(6, 182, 212, 0.18);
        }

        html { scroll-behavior: smooth; }

        html, body {
            min-height: 100vh;
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: var(--bg);
            color: var(--text-main);
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        /* ── Background Glow ── */
        .bg-glow {
            position: fixed;
            inset: 0;
            z-index: 0;
            background:
                radial-gradient(ellipse 75% 50% at 50% -10%, rgba(6, 182, 212, 0.18) 0%, transparent 60%),
                radial-gradient(ellipse 50% 45% at 88% 85%, rgba(16, 185, 129, 0.10) 0%, transparent 60%),
                radial-gradient(ellipse 45% 40% at 12% 75%, rgba(56, 189, 248, 0.08) 0%, transparent 60%);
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
            max-width: 940px;
            padding: 44px 24px max(54px, env(safe-area-inset-bottom));
            margin: 0 auto;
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
            margin-bottom: 22px;
            text-decoration: none;
            -webkit-tap-highlight-color: transparent;
            opacity: 0;
            animation: fadeUp 0.7s ease 0.08s forwards;
        }
        .logo-box {
            background: #FFFFFF;
            border-radius: 12px;
            padding: 6px 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.45);
        }
        .logo-box img { height: 34px; width: auto; display: block; }
        .logo-text {
            font-family: 'Outfit', sans-serif;
            font-size: 1.75rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #FFFFFF;
        }

        /* ── Main Headline ── */
        h1 {
            font-family: 'Outfit', sans-serif;
            font-size: clamp(1.75rem, 4.4vw, 3.2rem);
            font-weight: 900;
            letter-spacing: -0.03em;
            line-height: 1.16;
            max-width: 820px;
            margin-bottom: 14px;
            opacity: 0;
            animation: fadeUp 0.7s ease 0.16s forwards;
        }
        .accent {
            background: linear-gradient(135deg, #38BDF8 0%, #14B8A6 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* ── Subtitle ── */
        .subtitle {
            font-size: clamp(0.95rem, 1.8vw, 1.18rem);
            color: var(--text-sub);
            max-width: 650px;
            line-height: 1.6;
            margin-bottom: 28px;
            opacity: 0;
            animation: fadeUp 0.7s ease 0.24s forwards;
        }

        /* ══════════════════════════════════════════════════
           FLAGSHIP DOWNLOAD APPS SHOWCASE (ABOVE THE FOLD)
           ══════════════════════════════════════════════════ */
        .apps-showcase-shell {
            width: 100%;
            max-width: 880px;
            padding: 2px;
            border-radius: 26px;
            background: linear-gradient(135deg, rgba(56, 189, 248, 0.55) 0%, rgba(20, 184, 166, 0.22) 50%, rgba(16, 185, 129, 0.55) 100%);
            box-shadow:
                0 24px 64px rgba(2, 8, 23, 0.75),
                0 0 48px rgba(6, 182, 212, 0.14);
            margin-bottom: 36px;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.32s forwards;
        }
        .apps-showcase-inner {
            background: linear-gradient(180deg, rgba(11, 18, 36, 0.96) 0%, rgba(7, 11, 24, 0.98) 100%);
            border-radius: 24px;
            padding: 26px 26px 26px;
            backdrop-filter: blur(18px);
        }

        .showcase-header {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            margin-bottom: 22px;
        }
        .showcase-title {
            font-family: 'Outfit', sans-serif;
            font-size: clamp(1.32rem, 2.8vw, 1.92rem);
            font-weight: 800;
            color: #FFFFFF;
            letter-spacing: -0.02em;
            line-height: 1.2;
        }
        .showcase-sub {
            font-size: clamp(0.84rem, 1.6vw, 0.95rem);
            color: #94A3B8;
            line-height: 1.5;
            max-width: 520px;
        }

        .apps-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            width: 100%;
        }

        /* Individual App Card */
        .app-card {
            position: relative;
            overflow: hidden;
            border-radius: 20px;
            padding: 22px 22px 20px;
            text-align: left;
            display: flex;
            flex-direction: column;
            gap: 18px;
            transition: transform 0.3s ease, box-shadow 0.3s ease, border-color 0.3s ease;
        }
        .app-card.customer-card {
            background:
                radial-gradient(circle at 100% 0%, rgba(56, 189, 248, 0.16) 0%, transparent 55%),
                linear-gradient(160deg, rgba(15, 28, 54, 0.92) 0%, rgba(9, 16, 34, 0.96) 100%);
            border: 1px solid rgba(56, 189, 248, 0.34);
        }
        .app-card.driver-card {
            background:
                radial-gradient(circle at 100% 0%, rgba(16, 185, 129, 0.16) 0%, transparent 55%),
                linear-gradient(160deg, rgba(11, 34, 42, 0.92) 0%, rgba(8, 19, 30, 0.96) 100%);
            border: 1px solid rgba(45, 212, 191, 0.34);
        }
        @media (hover: hover) {
            .app-card:hover { transform: translateY(-4px); }
            .app-card.customer-card:hover {
                border-color: rgba(56, 189, 248, 0.72);
                box-shadow: 0 18px 40px rgba(6, 182, 212, 0.22);
            }
            .app-card.driver-card:hover {
                border-color: rgba(45, 212, 191, 0.72);
                box-shadow: 0 18px 40px rgba(16, 185, 129, 0.22);
            }
        }

        /* Glossy App Icon Squircle + Header */
        .app-card-head {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .app-squircle {
            position: relative;
            width: 58px;
            height: 58px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 10px 24px rgba(0, 0, 0, 0.45);
        }
        .customer-card .app-squircle {
            background: linear-gradient(145deg, #FFFFFF 0%, #E0F2FE 100%);
            border: 2px solid rgba(56, 189, 248, 0.65);
        }
        .driver-card .app-squircle {
            background: linear-gradient(145deg, #0D2E38 0%, #071923 100%);
            border: 2px solid rgba(45, 212, 191, 0.65);
        }
        .app-squircle img {
            width: 38px;
            height: 38px;
            object-fit: contain;
            display: block;
        }
        .driver-card .app-squircle .squircle-logo-wrap {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .driver-card .app-squircle img {
            width: 28px;
            height: 28px;
        }
        .squircle-corner-badge {
            position: absolute;
            right: -6px;
            bottom: -6px;
            width: 23px;
            height: 23px;
            border-radius: 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #0B1224;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.4);
        }
        .customer-card .squircle-corner-badge {
            background: linear-gradient(135deg, #0284C7, #38BDF8);
            color: #FFFFFF;
        }
        .driver-card .squircle-corner-badge {
            background: linear-gradient(135deg, #059669, #14B8A6);
            color: #FFFFFF;
        }

        .app-title-group {
            min-width: 0;
            flex: 1;
        }
        .app-role-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 0.66rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 5px;
        }
        .customer-card .app-role-pill {
            background: rgba(56, 189, 248, 0.16);
            color: #7DD3FC;
            border: 1px solid rgba(56, 189, 248, 0.35);
        }
        .driver-card .app-role-pill {
            background: rgba(45, 212, 191, 0.16);
            color: #5EEAD4;
            border: 1px solid rgba(45, 212, 191, 0.35);
        }
        .app-card-title {
            font-family: 'Outfit', sans-serif;
            font-size: 1.36rem;
            font-weight: 800;
            color: #FFFFFF;
            line-height: 1.15;
            letter-spacing: -0.01em;
        }

        /* ── High-Contrast Official Store Buttons ── */
        .app-store-stack {
            display: flex;
            flex-direction: column;
            gap: 11px;
            margin-top: auto;
        }

        .store-btn {
            display: flex;
            align-items: center;
            gap: 13px;
            width: 100%;
            min-height: 56px;
            padding: 12px 16px;
            border-radius: 15px;
            text-decoration: none;
            touch-action: manipulation;
            -webkit-tap-highlight-color: transparent;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease, background 0.2s ease;
        }
        .store-btn:active {
            transform: scale(0.98);
        }

        /* Apple App Store Button — Ultra-Crisp High-Contrast White */
        .store-btn.apple-btn {
            background: #FFFFFF;
            color: #070B18;
            border: 1.5px solid #FFFFFF;
            box-shadow: 0 8px 22px rgba(0, 0, 0, 0.28);
        }
        @media (hover: hover) {
            .store-btn.apple-btn:hover {
                transform: translateY(-2px);
                background: #F0F9FF;
                border-color: #38BDF8;
                box-shadow: 0 12px 28px rgba(56, 189, 248, 0.30);
            }
            .driver-card .store-btn.apple-btn:hover {
                background: #ECFDF5;
                border-color: #10B981;
                box-shadow: 0 12px 28px rgba(16, 185, 129, 0.30);
            }
        }
        .apple-btn .store-btn-sub { color: #475569; }
        .apple-btn .store-btn-name { color: #070B18; }
        .apple-btn .platform-chip { background: #0F172A; color: #FFFFFF; }
        .apple-btn .store-btn-arrow { color: #0F172A; }

        /* Google Play Button — Vibrant Luminous Slate with Official 4-Color Play Icon */
        .store-btn.google-btn {
            background: linear-gradient(135deg, #111C36 0%, #0A1124 100%);
            color: #FFFFFF;
            border: 1.5px solid rgba(56, 189, 248, 0.45);
            box-shadow: 0 8px 22px rgba(0, 0, 0, 0.35);
        }
        .driver-card .store-btn.google-btn {
            background: linear-gradient(135deg, #0D262F 0%, #081822 100%);
            border-color: rgba(45, 212, 191, 0.45);
        }
        @media (hover: hover) {
            .store-btn.google-btn:hover {
                transform: translateY(-2px);
                border-color: #38BDF8;
                background: linear-gradient(135deg, #162647 0%, #0D1833 100%);
                box-shadow: 0 12px 28px rgba(6, 182, 212, 0.28);
            }
            .driver-card .store-btn.google-btn:hover {
                border-color: #2DD4BF;
                background: linear-gradient(135deg, #11343F 0%, #0B222D 100%);
                box-shadow: 0 12px 28px rgba(20, 184, 166, 0.28);
            }
            .store-btn:hover .store-btn-arrow { transform: translateX(3px); }
            .google-btn:hover .store-btn-arrow { color: #FFFFFF; }
        }
        .google-btn .store-btn-sub { color: #94A3B8; }
        .google-btn .store-btn-name { color: #FFFFFF; }
        .google-btn .platform-chip {
            background: rgba(16, 185, 129, 0.18);
            color: #6EE7B7;
            border: 1px solid rgba(16, 185, 129, 0.35);
        }
        .google-btn .store-btn-arrow { color: #94A3B8; }

        .store-btn-icon {
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .store-btn-text {
            display: flex;
            flex-direction: column;
            line-height: 1.12;
            flex: 1;
            min-width: 0;
        }
        .store-btn-sub {
            font-size: 0.64rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .store-btn-name {
            font-family: 'Outfit', sans-serif;
            font-size: 1.12rem;
            font-weight: 800;
            margin-top: 1px;
            white-space: nowrap;
        }
        .store-btn-right {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }
        .platform-chip {
            font-family: 'Outfit', sans-serif;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            padding: 4px 9px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .store-btn-arrow {
            display: flex;
            align-items: center;
            transition: transform 0.2s ease, color 0.2s ease;
        }

        /* ── 3 Core Feature Items ── */
        .features-row {
            display: flex;
            flex-direction: column;
            gap: 12px;
            width: 100%;
            max-width: 720px;
            margin-bottom: 28px;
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
            font-size: 1.02rem;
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
            font-size: 1.45rem;
            flex-shrink: 0;
        }

        /* ── Partner Highlight ── */
        .partner-box {
            width: 100%;
            max-width: 720px;
            background: linear-gradient(135deg, rgba(14, 26, 52, 0.7) 0%, rgba(8, 14, 30, 0.82) 100%);
            border: 1px solid rgba(6, 182, 212, 0.22);
            border-radius: 16px;
            padding: 22px 28px;
            margin-bottom: 30px;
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
            font-size: 1.03rem;
            color: #E2E8F0;
            line-height: 1.65;
            font-weight: 400;
        }

        /* ── Brand Manifesto & Bottom Repeat Quick Strip ── */
        .manifesto-box {
            margin-bottom: 24px;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.65s forwards;
        }
        .manifesto-lead {
            font-size: 1.08rem;
            color: var(--text-sub);
            margin-bottom: 6px;
        }
        .manifesto-title {
            font-family: 'Outfit', sans-serif;
            font-size: clamp(1.55rem, 3vw, 2.15rem);
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        .bottom-cta-bar {
            width: 100%;
            max-width: 720px;
            background: rgba(15, 23, 42, 0.72);
            border: 1px solid rgba(56, 189, 248, 0.22);
            border-radius: 18px;
            padding: 18px 22px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 14px;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.75s forwards;
        }
        .cta-text {
            font-family: 'Outfit', sans-serif;
            font-size: 1.4rem;
            font-weight: 800;
            color: #38BDF8;
            letter-spacing: 0.02em;
        }
        .quick-links-row {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px;
            width: 100%;
        }
        .quick-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 9px 14px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 700;
            text-decoration: none;
            color: #F8FAFC;
            background: rgba(7, 11, 24, 0.9);
            border: 1px solid rgba(148, 163, 184, 0.28);
            touch-action: manipulation;
            -webkit-tap-highlight-color: transparent;
            transition: all 0.2s ease;
            white-space: nowrap;
        }
        .quick-pill:active { transform: scale(0.97); }
        @media (hover: hover) {
            .quick-pill:hover {
                transform: translateY(-2px);
                border-color: #38BDF8;
                color: #FFFFFF;
                box-shadow: 0 6px 16px rgba(6, 182, 212, 0.22);
            }
            .quick-pill.driver-pill:hover {
                border-color: #2DD4BF;
                box-shadow: 0 6px 16px rgba(20, 184, 166, 0.22);
            }
        }

        /* ── Footer ── */
        .footer {
            margin-top: 38px;
            font-size: 0.78rem;
            color: #64748B;
            opacity: 0;
            animation: fadeUp 0.8s ease 0.85s forwards;
        }
        .footer a { transition: color 0.2s ease; }
        .footer a:hover { color: #38BDF8 !important; }

        /* ── Animations ── */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(18px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* ── Responsive Tablet & Mobile Polish ── */
        @media (max-width: 760px) {
            .apps-grid { grid-template-columns: 1fr; gap: 14px; }
            .apps-showcase-shell { border-radius: 22px; padding: 1.5px; margin-bottom: 28px; }
            .apps-showcase-inner { border-radius: 20.5px; padding: 20px 16px 18px; }
            .showcase-header { margin-bottom: 16px; }
        }
        @media (max-width: 600px) {
            .wrapper { padding: 24px 14px max(38px, env(safe-area-inset-bottom)); }
            .logo-block { margin-bottom: 16px; gap: 10px; }
            .logo-box { padding: 5px 11px; border-radius: 10px; }
            .logo-box img { height: 28px; }
            .logo-text { font-size: 1.45rem; }
            h1 { margin-bottom: 10px; line-height: 1.2; }
            .subtitle { margin-bottom: 20px; line-height: 1.55; }

            .apps-showcase-inner { padding: 18px 13px 15px; }
            .app-card { border-radius: 17px; padding: 16px 14px; gap: 14px; }
            .app-card-head { gap: 12px; }
            .app-squircle { width: 50px; height: 50px; border-radius: 13px; }
            .app-squircle img { width: 32px; height: 32px; }
            .driver-card .app-squircle img { width: 24px; height: 24px; }
            .squircle-corner-badge { width: 20px; height: 20px; right: -5px; bottom: -5px; }
            .app-role-pill { font-size: 0.62rem; padding: 2px 8px; margin-bottom: 4px; }
            .app-card-title { font-size: 1.2rem; }

            .app-store-stack { gap: 9px; }
            .store-btn { min-height: 52px; padding: 10px 13px; gap: 11px; border-radius: 13px; }
            .store-btn-icon { width: 24px; height: 24px; }
            .store-btn-icon svg { width: 22px; height: 22px; }
            .store-btn-sub { font-size: 0.6rem; }
            .store-btn-name { font-size: 1.04rem; }
            .platform-chip { font-size: 0.63rem; padding: 3px 8px; }

            .features-row { gap: 10px; margin-bottom: 22px; }
            .feature-item { font-size: 0.92rem; padding: 12px 15px; gap: 11px; border-radius: 12px; }
            .feature-item span.emoji { font-size: 1.3rem; }
            .partner-box { padding: 16px 16px; border-radius: 14px; margin-bottom: 24px; }
            .partner-box p { font-size: 0.93rem; }
            .manifesto-box { margin-bottom: 20px; }
            .manifesto-lead { font-size: 0.96rem; }

            .bottom-cta-bar { padding: 16px 14px; border-radius: 16px; gap: 12px; }
            .cta-text { font-size: 1.25rem; }
            .quick-links-row {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
            }
            .quick-pill {
                width: 100%;
                padding: 10px 8px;
                border-radius: 12px;
                font-size: 0.74rem;
                gap: 5px;
            }
            .footer { margin-top: 30px; }
        }
        @media (max-width: 360px) {
            .store-btn-arrow { display: none; }
            .quick-pill { font-size: 0.69rem; padding: 9px 6px; }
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

    <!-- ═══ FLAGSHIP OFFICIAL APPS SHOWCASE (IMMEDIATELY VISIBLE ABOVE THE FOLD) ═══ -->
    <section class="apps-showcase-shell" id="download-apps" aria-label="Download Salasil Official Mobile Apps">
        <div class="apps-showcase-inner">
            <div class="showcase-header">
                <h2 class="showcase-title">Download the Official <span class="accent">Salasil Apps</span></h2>
                <p class="showcase-sub">Choose your app below and download directly from the Apple App Store or Google Play.</p>
            </div>

            <div class="apps-grid">
                <!-- CARD 1: SALASIL CUSTOMER -->
                <div class="app-card customer-card">
                    <div class="app-card-head">
                        <div class="app-squircle">
                            <img src="/logo.png" alt="Salasil Customer App Icon" onerror="this.style.display='none'">
                            <span class="squircle-corner-badge" aria-hidden="true">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/>
                                    <path d="m3.3 7 8.7 5 8.7-5"/>
                                    <path d="M12 22V12"/>
                                </svg>
                            </span>
                        </div>
                        <div class="app-title-group">
                            <span class="app-role-pill">Customers &amp; Companies</span>
                            <h3 class="app-card-title">Salasil Customer</h3>
                        </div>
                    </div>

                    <div class="app-store-stack">
                        <!-- iOS: Salasil Customer -->
                        <a href="https://apps.apple.com/us/app/salasil/id6827866453"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="store-btn apple-btn"
                           aria-label="Download Salasil Customer on the Apple App Store">
                            <span class="store-btn-icon" aria-hidden="true">
                                <svg width="26" height="26" viewBox="0 0 24 24" fill="#070B18">
                                    <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 6.33c.64-.78 1.08-1.86.96-2.94-.93.04-2.06.62-2.72 1.4-.58.68-1.1 1.79-.96 2.84 1.04.08 2.09-.52 2.72-1.3z"/>
                                </svg>
                            </span>
                            <span class="store-btn-text">
                                <span class="store-btn-sub">Download on the</span>
                                <span class="store-btn-name">App Store</span>
                            </span>
                            <span class="store-btn-right">
                                <span class="platform-chip">iOS</span>
                                <span class="store-btn-arrow" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </span>
                            </span>
                        </a>

                        <!-- Google Play: Salasil Customer -->
                        <a href="https://play.google.com/store/apps/details?id=info.salasil"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="store-btn google-btn"
                           aria-label="Get Salasil Customer on Google Play">
                            <span class="store-btn-icon" aria-hidden="true">
                                <svg width="25" height="25" viewBox="0 0 24 24" fill="none">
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
                            <span class="store-btn-right">
                                <span class="platform-chip">Android</span>
                                <span class="store-btn-arrow" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </span>
                            </span>
                        </a>
                    </div>
                </div>

                <!-- CARD 2: SALASIL DRIVER -->
                <div class="app-card driver-card">
                    <div class="app-card-head">
                        <div class="app-squircle">
                            <span class="squircle-logo-wrap">
                                <img src="/logo.png" alt="Salasil Driver App Icon" onerror="this.style.display='none'">
                            </span>
                            <span class="squircle-corner-badge" aria-hidden="true">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/>
                                    <path d="M15 18H9"/>
                                    <path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/>
                                    <circle cx="17" cy="18" r="2"/>
                                    <circle cx="7" cy="18" r="2"/>
                                </svg>
                            </span>
                        </div>
                        <div class="app-title-group">
                            <span class="app-role-pill">Drivers &amp; Fleet Partners</span>
                            <h3 class="app-card-title">Salasil Driver</h3>
                        </div>
                    </div>

                    <div class="app-store-stack">
                        <!-- iOS: Salasil Driver -->
                        <a href="https://apps.apple.com/us/app/salasil-driver/id6830998523"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="store-btn apple-btn"
                           aria-label="Download Salasil Driver on the Apple App Store">
                            <span class="store-btn-icon" aria-hidden="true">
                                <svg width="26" height="26" viewBox="0 0 24 24" fill="#070B18">
                                    <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 6.33c.64-.78 1.08-1.86.96-2.94-.93.04-2.06.62-2.72 1.4-.58.68-1.1 1.79-.96 2.84 1.04.08 2.09-.52 2.72-1.3z"/>
                                </svg>
                            </span>
                            <span class="store-btn-text">
                                <span class="store-btn-sub">Download on the</span>
                                <span class="store-btn-name">App Store</span>
                            </span>
                            <span class="store-btn-right">
                                <span class="platform-chip">iOS</span>
                                <span class="store-btn-arrow" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </span>
                            </span>
                        </a>

                        <!-- Google Play: Salasil Driver -->
                        <a href="https://play.google.com/store/apps/details?id=info.salasil.driver"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="store-btn google-btn"
                           aria-label="Get Salasil Driver on Google Play">
                            <span class="store-btn-icon" aria-hidden="true">
                                <svg width="25" height="25" viewBox="0 0 24 24" fill="none">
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
                            <span class="store-btn-right">
                                <span class="platform-chip">Android</span>
                                <span class="store-btn-arrow" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </span>
                            </span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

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

    <!-- Bottom Quick-Access Bar -->
    <div class="bottom-cta-bar">
        <div class="cta-text">Load Now. Pay Later.</div>
        <div class="quick-links-row">
            <a href="https://apps.apple.com/us/app/salasil/id6827866453" target="_blank" rel="noopener noreferrer" class="quick-pill">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="#FFFFFF" aria-hidden="true"><path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 6.33c.64-.78 1.08-1.86.96-2.94-.93.04-2.06.62-2.72 1.4-.58.68-1.1 1.79-.96 2.84 1.04.08 2.09-.52 2.72-1.3z"/></svg>
                Customer · App Store
            </a>
            <a href="https://play.google.com/store/apps/details?id=info.salasil" target="_blank" rel="noopener noreferrer" class="quick-pill">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3.61 1.814L13.793 12 3.61 22.186a1.48 1.48 0 0 1-.46-1.084V2.898c0-.424.178-.808.46-1.084z" fill="#00D2FF"/><path d="M17.27 8.523L13.793 12 3.61 1.814c.387-.37.968-.47 1.503-.166l12.157 6.875z" fill="#00F076"/><path d="M20.474 10.335c.868.49.868 1.84 0 2.33l-3.204 1.812L13.793 12l3.477-3.477 3.204 1.812z" fill="#FFC900"/><path d="M13.793 12l3.477 3.477-12.157 6.875c-.535.304-1.116.204-1.503-.166L13.793 12z" fill="#FF3A44"/></svg>
                Customer · Google Play
            </a>
            <a href="https://apps.apple.com/us/app/salasil-driver/id6830998523" target="_blank" rel="noopener noreferrer" class="quick-pill driver-pill">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="#FFFFFF" aria-hidden="true"><path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 6.33c.64-.78 1.08-1.86.96-2.94-.93.04-2.06.62-2.72 1.4-.58.68-1.1 1.79-.96 2.84 1.04.08 2.09-.52 2.72-1.3z"/></svg>
                Driver · App Store
            </a>
            <a href="https://play.google.com/store/apps/details?id=info.salasil.driver" target="_blank" rel="noopener noreferrer" class="quick-pill driver-pill">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3.61 1.814L13.793 12 3.61 22.186a1.48 1.48 0 0 1-.46-1.084V2.898c0-.424.178-.808.46-1.084z" fill="#00D2FF"/><path d="M17.27 8.523L13.793 12 3.61 1.814c.387-.37.968-.47 1.503-.166l12.157 6.875z" fill="#00F076"/><path d="M20.474 10.335c.868.49.868 1.84 0 2.33l-3.204 1.812L13.793 12l3.477-3.477 3.204 1.812z" fill="#FFC900"/><path d="M13.793 12l3.477 3.477-12.157 6.875c-.535.304-1.116.204-1.503-.166L13.793 12z" fill="#FF3A44"/></svg>
                Driver · Google Play
            </a>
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
