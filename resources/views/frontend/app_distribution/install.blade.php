<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Install {{ $app->app_name }} ({{ strtoupper($app->platform) }}) — SALASIL</title>

    <link rel="stylesheet" href="{{ asset('backend/assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('backend/assets/css/icons.css') }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">

    <style>
        :root {
            --bg-dark:     #090E1A;
            --card-bg:     #111B2E;
            --card-border: rgba(255, 255, 255, 0.09);
            --cyan:        #06B6D4;
            --cyan-light:  #38BDF8;
            --android:     #10B981;
            --ios:         #3B82F6;
        }

        body {
            background: radial-gradient(circle at top center, #13223D 0%, var(--bg-dark) 62%);
            color: #F8FAFC;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            min-height: 100vh;
            padding: 28px 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .install-card {
            background: linear-gradient(155deg, rgba(24, 35, 56, 0.97) 0%, rgba(13, 21, 38, 0.99) 100%);
            border: 1px solid var(--card-border);
            border-radius: 26px;
            max-width: 560px;
            width: 100%;
            overflow: hidden;
            box-shadow: 0 30px 70px rgba(0, 0, 0, 0.65);
        }

        .install-header {
            background: linear-gradient(135deg, rgba(6, 182, 212, 0.16) 0%, rgba(56, 189, 248, 0.06) 100%);
            border-bottom: 1px solid rgba(6, 182, 212, 0.22);
            padding: 22px 26px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .logo-wrap {
            background: #FFFFFF;
            border-radius: 12px;
            padding: 6px 12px;
            display: inline-flex;
            align-items: center;
            box-shadow: 0 4px 16px rgba(0,0,0,0.3);
        }
        .logo-wrap img {
            max-height: 28px;
            width: auto;
            display: block;
        }

        .platform-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 50px;
            font-size: 0.78rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .platform-pill.android { background: rgba(16, 185, 129, 0.18); color: #34D399; border: 1.5px solid rgba(16, 185, 129, 0.45); }
        .platform-pill.ios     { background: rgba(56, 189, 248, 0.18); color: #38BDF8; border: 1.5px solid rgba(56, 189, 248, 0.45); }

        .install-body {
            padding: 28px 26px;
        }

        .app-icon-hero {
            width: 78px;
            height: 78px;
            border-radius: 22px;
            margin: 0 auto 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 42px;
            color: #FFFFFF;
        }
        .app-icon-hero.android {
            background: linear-gradient(135deg, #10B981, #059669);
            box-shadow: 0 14px 32px rgba(16, 185, 129, 0.35);
        }
        .app-icon-hero.ios {
            background: linear-gradient(135deg, #38BDF8, #2563EB);
            box-shadow: 0 14px 32px rgba(56, 189, 248, 0.35);
        }

        .meta-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin: 22px 0;
        }
        .meta-box {
            background: rgba(255, 255, 255, 0.035);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 14px;
            padding: 12px 14px;
        }
        .meta-label {
            font-size: 0.72rem;
            color: #94A3B8;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 700;
            margin-bottom: 3px;
        }
        .meta-value {
            font-size: 0.9rem;
            font-weight: 700;
            color: #F8FAFC;
            word-break: break-all;
        }

        .btn-install-primary {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            padding: 15px 20px;
            border-radius: 16px;
            font-size: 1.05rem;
            font-weight: 800;
            text-decoration: none;
            color: #FFFFFF !important;
            border: none;
            transition: all 0.25s ease;
        }
        .btn-install-primary.android {
            background: linear-gradient(135deg, #10B981 0%, #059669 100%);
            box-shadow: 0 12px 30px rgba(16, 185, 129, 0.38);
        }
        .btn-install-primary.ios {
            background: linear-gradient(135deg, #06B6D4 0%, #2563EB 100%);
            box-shadow: 0 12px 30px rgba(37, 99, 235, 0.42);
        }
        .btn-install-primary:hover {
            transform: translateY(-2px);
            filter: brightness(1.07);
        }

        .notes-card {
            background: rgba(245, 158, 11, 0.08);
            border: 1px solid rgba(245, 158, 11, 0.25);
            border-radius: 14px;
            padding: 14px 16px;
            margin-bottom: 20px;
            font-size: 0.88rem;
            color: #FDE68A;
        }

        .guide-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 14px;
            padding: 14px 16px;
            font-size: 0.82rem;
            color: #94A3B8;
        }

        .qr-panel {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 16px;
            padding: 16px;
            margin-top: 20px;
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .qr-white-box {
            background: #FFFFFF;
            padding: 8px;
            border-radius: 12px;
            flex-shrink: 0;
        }

        .install-footer {
            border-top: 1px solid rgba(255, 255, 255, 0.07);
            padding: 14px 26px;
            text-align: center;
            font-size: 0.76rem;
            color: #64748B;
        }
    </style>
</head>
<body>

<div class="install-card">
    {{-- Header --}}
    <div class="install-header">
        <div class="logo-wrap">
            <img src="{{ asset('backend/assets/images/salasil-logo.svg') }}" alt="SALASIL">
        </div>
        <span class="platform-pill {{ $app->platform }}">
            @if($app->platform === 'android')
                <i class="bx bxl-android fs-5"></i> Android Build
            @else
                <i class="bx bxl-apple fs-5"></i> iOS Build
            @endif
        </span>
    </div>

    <div class="install-body">
        {{-- Disabled or Missing Build State --}}
        @if(!$app->is_active || !$fileExists)
            <div class="text-center py-4">
                <i class="bx bx-block text-danger" style="font-size: 56px;"></i>
                <h4 class="fw-bold mt-3">Build Unavailable</h4>
                <p class="text-secondary mb-0">
                    @if(!$app->is_active)
                        This installation link has been disabled by the administrator.
                    @else
                        The installation package file is no longer available on the server.
                    @endif
                </p>
            </div>

        {{-- Password Protected State --}}
        @elseif($needsPassword)
            <div class="text-center mb-4">
                <div class="app-icon-hero {{ $app->platform }}">
                    <i class="bx bx-lock-alt"></i>
                </div>
                <h4 class="fw-bold mb-1">{{ $app->app_name }}</h4>
                <p class="text-secondary small mb-0">This build is protected. Enter the password to access the installation link.</p>
            </div>

            @if($errors->has('password'))
                <div class="alert alert-danger rounded-3 py-2 small">
                    <i class="bx bx-error-circle me-1"></i> {{ $errors->first('password') }}
                </div>
            @endif

            <form method="POST" action="{{ route('app.distribution.unlock', $app->token) }}">
                @csrf
                <div class="mb-3">
                    <input type="password" name="password" class="form-control form-control-lg bg-dark text-white border-secondary rounded-3" placeholder="Enter build password..." required autofocus>
                </div>
                <button type="submit" class="btn-install-primary {{ $app->platform }}">
                    <i class="bx bx-lock-open-alt fs-4"></i> Unlock Installation
                </button>
            </form>

        {{-- Main Installation Content --}}
        @else
            <div class="text-center">
                <div class="app-icon-hero {{ $app->platform }}">
                    @if($app->platform === 'android')
                        <i class="bx bxl-android"></i>
                    @else
                        <i class="bx bxl-apple"></i>
                    @endif
                </div>
                <h3 class="fw-bold mb-1">{{ $app->app_name }}</h3>
                <div class="text-secondary small">
                    @if($app->version)
                        Version <strong class="text-white">{{ $app->version }}</strong>
                        @if($app->build_number)
                            <span>(Build {{ $app->build_number }})</span>
                        @endif
                    @else
                        Direct Wireless Installation
                    @endif
                </div>
            </div>

            {{-- Metadata Grid --}}
            <div class="meta-grid">
                <div class="meta-box">
                    <div class="meta-label">Platform</div>
                    <div class="meta-value">{{ $app->platform === 'ios' ? 'iOS (.ipa)' : 'Android (.apk)' }}</div>
                </div>
                <div class="meta-box">
                    <div class="meta-label">Package Size</div>
                    <div class="meta-value">{{ $app->formatted_size }}</div>
                </div>
                <div class="meta-box">
                    <div class="meta-label">Uploaded</div>
                    <div class="meta-value">{{ $app->created_at->format('d M Y · H:i') }}</div>
                </div>
                <div class="meta-box">
                    <div class="meta-label">Downloads</div>
                    <div class="meta-value">{{ number_format($app->downloads_count) }}</div>
                </div>
                @if($app->bundle_identifier)
                <div class="meta-box" style="grid-column: span 2;">
                    <div class="meta-label">{{ $app->platform === 'ios' ? 'Bundle Identifier' : 'Package ID' }}</div>
                    <div class="meta-value font-monospace small text-info">{{ $app->bundle_identifier }}</div>
                </div>
                @endif
            </div>

            {{-- Release Notes --}}
            @if($app->notes)
                <div class="notes-card">
                    <div class="fw-bold mb-1"><i class="bx bx-notepad me-1"></i> Release Notes</div>
                    <div style="white-space: pre-line;">{{ $app->notes }}</div>
                </div>
            @endif

            {{-- Smart Warnings for iOS --}}
            @if($app->platform === 'ios')
                @if($isIosNonSafari)
                    <div class="alert alert-warning rounded-3 small mb-3">
                        <i class="bx bx-compass me-1 fw-bold"></i>
                        <strong>Open in Safari:</strong> You appear to be viewing this page inside an in-app or non-Safari browser. Please tap the menu and select <strong>Open in Safari</strong> to install on iOS.
                    </div>
                @endif

                @if(!$isHttps)
                    <div class="alert alert-info rounded-3 small mb-3">
                        <i class="bx bx-info-circle me-1"></i>
                        <strong>HTTPS Notice:</strong> Direct iOS Over-The-Air (<code>itms-services://</code>) requires an <strong>HTTPS</strong> URL on live servers. You can still download the <code>.ipa</code> directly below.
                    </div>
                @endif
            @endif

            {{-- Primary Install Action --}}
            @if($app->platform === 'android')
                <a href="{{ route('app.distribution.download', $app->token) }}" class="btn-install-primary android mb-3">
                    <i class="bx bx-download fs-4"></i> Download & Install APK
                </a>
                <div class="guide-card">
                    <div class="fw-bold text-white mb-1"><i class="bx bx-help-circle text-success me-1"></i> Android Installation Steps</div>
                    <ol class="mb-0 ps-3">
                        <li>Tap <strong>Download & Install APK</strong> above.</li>
                        <li>Open the downloaded <code>.apk</code> file from your notifications or Files app.</li>
                        <li>If prompted, allow <strong>Install from Unknown Sources</strong> for your browser and tap <strong>Install</strong>.</li>
                    </ol>
                </div>
            @else
                <a href="{{ $itmsUrl }}" class="btn-install-primary ios mb-2" id="iosOtaInstallBtn">
                    <i class="bx bx-cloud-download fs-4"></i> Install Application (iOS OTA)
                </a>
                <a href="{{ route('app.distribution.download', $app->token) }}" class="btn btn-outline-secondary w-100 rounded-3 btn-sm mb-3 text-light border-secondary">
                    <i class="bx bx-download me-1"></i> Download Raw .IPA File
                </a>
                <div class="guide-card">
                    <div class="fw-bold text-white mb-1"><i class="bx bx-help-circle text-info me-1"></i> iOS Installation Steps</div>
                    <ol class="mb-0 ps-3">
                        <li>Open this link in <strong>Safari</strong> on your iPhone or iPad.</li>
                        <li>Tap <strong>Install Application (iOS OTA)</strong> and confirm <strong>Install</strong> on the popup prompt.</li>
                        <li>Return to your Home Screen to watch the app download and install.</li>
                        <li>If using an Enterprise build, trust the developer profile in <em>Settings &gt; General &gt; VPN &amp; Device Management</em>.</li>
                    </ol>
                </div>
            @endif

            {{-- QR Code & Copy Link Box --}}
            <div class="qr-panel">
                <div class="qr-white-box" id="publicQrBox"></div>
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-bold small text-white mb-1">Install on another phone?</div>
                    <div class="small text-secondary mb-2">Scan this QR code with your phone's camera or copy the link below.</div>
                    <button type="button" id="copyPublicLinkBtn" class="btn btn-sm btn-outline-info rounded-pill px-3 fw-semibold">
                        <i class="bx bx-copy me-1"></i> Copy Install Link
                    </button>
                </div>
            </div>
        @endif
    </div>

    <div class="install-footer">
        Powered by <strong>SALASIL</strong> Over-The-Air App Distribution
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const shareUrl = "{{ $app->share_url }}";
    const qrBox = document.getElementById('publicQrBox');
    if (qrBox && typeof QRCode !== 'undefined') {
        new QRCode(qrBox, {
            text: shareUrl,
            width: 96,
            height: 96,
            colorDark: '#0F172A',
            colorLight: '#FFFFFF',
            correctLevel: QRCode.CorrectLevel.M
        });
    }

    const copyBtn = document.getElementById('copyPublicLinkBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            navigator.clipboard.writeText(shareUrl).then(() => {
                const orig = copyBtn.innerHTML;
                copyBtn.innerHTML = '<i class="bx bx-check me-1"></i> Copied!';
                setTimeout(() => { copyBtn.innerHTML = orig; }, 2000);
            });
        });
    }
});
</script>

</body>
</html>
