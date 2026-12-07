<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SALASIL</title>
</head>
<body style="margin:0;padding:0;background-color:#EEF2F7;font-family:Tahoma,Arial,sans-serif;direction:{{ $isRtl ? 'rtl' : 'ltr' }};text-align:{{ $isRtl ? 'right' : 'left' }};">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#EEF2F7;padding:34px 14px;">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#FFFFFF;border-radius:20px;overflow:hidden;border:1px solid #DCE3EC;">
                <!-- Hero Header with Logo -->
                <tr>
                    <td style="background:linear-gradient(135deg,#0C2C5B 0%,#1E4E8C 60%,#3A77BB 100%);background-color:#0C2C5B;padding:34px 32px 28px;text-align:center;">
                        <div style="display:inline-block;background:#FFFFFF;border-radius:16px;padding:12px 22px;margin-bottom:16px;">
                            <img src="{{ $logoUrl }}" alt="SALASIL" width="150" style="display:block;max-width:150px;height:auto;border:0;" />
                        </div>
                        <div style="margin-bottom:10px;">
                            <span style="display:inline-block;background:#DCFCE7;color:#166534;border-radius:999px;padding:6px 16px;font-size:12px;font-weight:700;">
                                @if($lang === 'ar')
                                    &#10004; تم اعتماد وتفعيل الحساب رسمياً
                                @elseif($lang === 'ur')
                                    &#10004; اکاؤنٹ باضابطہ طور پر منظور اور فعال ہو گیا
                                @else
                                    &#10004; Account Officially Approved &amp; Activated
                                @endif
                            </span>
                        </div>
                        <h1 style="margin:8px 0 0;color:#FFFFFF;font-size:24px;line-height:1.4;font-weight:700;">
                            @if($lang === 'ar')
                                {{ $isDriver ? 'انطلقت رحلتك معنا يا كابتن!' : 'أهلاً بك في عالم سلاسل!' }}
                            @elseif($lang === 'ur')
                                {{ $isDriver ? 'کیپٹن، آپ کا سفر شروع ہو چکا ہے!' : 'سلاسل کی دنیا میں خوش آمدید!' }}
                            @else
                                {{ $isDriver ? 'Your Journey on the Road Begins, Captain!' : 'Welcome Aboard Salasil Logistics!' }}
                            @endif
                        </h1>
                    </td>
                </tr>

                <!-- Creative Body -->
                <tr>
                    <td style="padding:34px 32px 28px;color:#1E293B;font-size:15px;line-height:1.85;">
                        @if($lang === 'ar')
                            <h2 style="margin:0 0 14px;color:#0C2C5B;font-size:20px;">مرحباً {{ $fullName }}،</h2>
                            @if($isDriver)
                                <p style="margin:0 0 14px;color:#334155;">يسعدنا إبلاغك بأن فريق الإدارة قد <strong>اعتمد حسابك ككابتن في سلاسل</strong> بنجاح! كل خطوة تقطعها معنا تصنع فارقاً حقيقياً في سلاسة النقل وتوصيل الثقة.</p>
                                <p style="margin:0 0 22px;color:#334155;">أنت الآن جزء من شبكة نخبة السائقين لدينا — افتح التطبيق، استقبل طلبات الرحلات المجدولة والشحنات، وتابع أرباحك بكل وضوح وشفافية.</p>
                            @else
                                <p style="margin:0 0 14px;color:#334155;">خبر سار! تم <strong>اعتماد وتفعيل حسابك في سلاسل للخدمات اللوجستية</strong> رسمياً. يسعدنا أن نكون شريكك الموثوق في كل شحنة وكل مسار.</p>
                                <p style="margin:0 0 22px;color:#334155;">الآن أصبح الطريق ممهداً أمامك لتجربة شحن ذكية وسلسة — احجز رحلاتك المجدولة أو أرسل طلبات شحن مخصصة وتابعها لحظة بلحظة حتى الوصول.</p>
                            @endif

                            <!-- Highlights -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:14px;margin-bottom:22px;">
                                <tr>
                                    <td style="padding:18px 20px;">
                                        <div style="font-size:14px;font-weight:700;color:#0C2C5B;margin-bottom:10px;">
                                            {{ $isDriver ? 'ماذا يمكنك فعله الآن:' : 'مزاياك الجاهزة الآن:' }}
                                        </div>
                                        @if($isDriver)
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; استقبال وقبول الرحلات المجدولة وطلبات الشحن فوراً</div>
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; تحديث مراحل الرحلة وإثبات التسليم الإلكتروني بسهولة</div>
                                            <div style="font-size:13px;color:#334155;">&#10022; متابعة مستحقاتك وأرباحك في محفظتك أولاً بأول</div>
                                        @else
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; حجز الرحلات المجدولة بين المدن والدول بمرونة تامة</div>
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; إنشاء طلبات شحن مخصصة مع عروض أسعار فورية وواضحة</div>
                                            <div style="font-size:13px;color:#334155;">&#10022; تتبع مباشر للشحنات والتواصل السريع مع فريق الدعم</div>
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#EFF6FF;border:1px solid #BFDBFE;border-radius:12px;">
                                <tr>
                                    <td style="padding:16px 20px;font-size:13px;color:#1E3A8A;line-height:1.9;">
                                        <div><strong>رمز العضوية:</strong> {{ $clientCode }}</div>
                                        <div><strong>البريد المسجل:</strong> {{ $email }}</div>
                                        <div><strong>الحالة:</strong> <span style="color:#15803D;font-weight:700;">مفعّل ومعتمد</span></div>
                                    </td>
                                </tr>
                            </table>

                        @elseif($lang === 'ur')
                            <h2 style="margin:0 0 14px;color:#0C2C5B;font-size:20px;">خوش آمدید {{ $fullName }}،</h2>
                            @if($isDriver)
                                <p style="margin:0 0 14px;color:#334155;">ہمیں آپ کو یہ خوشخبری سناتے ہوئے بے حد مسرت ہو رہی ہے کہ انتظامیہ نے <strong>سلاسل کیپٹن میں آپ کا اکاؤنٹ منظور</strong> کر لیا ہے! اب آپ ہماری پروفیشنل ڈرائیور کمیونٹی کا باقاعدہ حصہ ہیں۔</p>
                                <p style="margin:0 0 22px;color:#334155;">ابھی ایپ کھولیں، شیڈولڈ ٹرپس اور شپمنٹس قبول کریں، اور اپنی کمائی و کارکردگی کو براہ راست مانیٹر کریں۔</p>
                            @else
                                <p style="margin:0 0 14px;color:#334155;">خوشخبری! <strong>سلاسل لاجسٹکس</strong> میں آپ کا اکاؤنٹ باضابطہ طور پر منظور اور فعال ہو چکا ہے۔ ہر شپمنٹ اور ہر منزل پر آپ کا اعتماد ہماری پہلی ترجیح ہے۔</p>
                                <p style="margin:0 0 22px;color:#334155;">اب آپ اسمارٹ اور آسان لاجسٹکس کے لیے بالکل تیار ہیں — شیڈولڈ ٹرپس بُک کریں، کسٹم شپمنٹ درخواستیں بنائیں، اور ریئل ٹائم میں ٹریک کریں۔</p>
                            @endif

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:14px;margin-bottom:22px;">
                                <tr>
                                    <td style="padding:18px 20px;">
                                        <div style="font-size:14px;font-weight:700;color:#0C2C5B;margin-bottom:10px;">
                                            {{ $isDriver ? 'اب آپ یہ تمام سہولیات استعمال کر سکتے ہیں:' : 'آپ کے لیے دستیاب سہولیات:' }}
                                        </div>
                                        @if($isDriver)
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; شیڈولڈ ٹرپس اور شپمنٹس فوری قبول کریں</div>
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; ٹرپ اسٹیٹس اپ ڈیٹ کریں اور ڈیجیٹل ثبوتِ ترسیل اپ لوڈ کریں</div>
                                            <div style="font-size:13px;color:#334155;">&#10022; اپنے والیٹ اور کمائی کی مکمل تفصیلات دیکھیں</div>
                                        @else
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; شہروں اور ممالک کے درمیان شیڈولڈ ٹرپس آسانی سے بُک کریں</div>
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; کسٹم شپمنٹس بنائیں اور شفاف کوٹیشن حاصل کریں</div>
                                            <div style="font-size:13px;color:#334155;">&#10022; لائیو ٹریکنگ اور فوری سپورٹ سے فائدہ اٹھائیں</div>
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#EFF6FF;border:1px solid #BFDBFE;border-radius:12px;">
                                <tr>
                                    <td style="padding:16px 20px;font-size:13px;color:#1E3A8A;line-height:1.9;">
                                        <div><strong>ممبر کوڈ:</strong> {{ $clientCode }}</div>
                                        <div><strong>رجسٹرڈ ای میل:</strong> {{ $email }}</div>
                                        <div><strong>اسٹیٹس:</strong> <span style="color:#15803D;font-weight:700;">منظور شدہ اور فعال</span></div>
                                    </td>
                                </tr>
                            </table>

                        @else
                            <h2 style="margin:0 0 14px;color:#0C2C5B;font-size:20px;">Dear {{ $fullName }},</h2>
                            @if($isDriver)
                                <p style="margin:0 0 14px;color:#334155;">Great news — our administration has <strong>officially approved your Salasil Captain account</strong>! Every mile you drive powers seamless commerce and delivers trust across borders.</p>
                                <p style="margin:0 0 22px;color:#334155;">You are now part of our trusted fleet network. Open the app to accept scheduled trips, manage deliveries, and track your earnings effortlessly.</p>
                            @else
                                <p style="margin:0 0 14px;color:#334155;">Exciting news — your <strong>Salasil Logistics account is officially approved and active</strong>! We’re thrilled to be your trusted partner for every route and every shipment.</p>
                                <p style="margin:0 0 22px;color:#334155;">The road ahead is open: book scheduled trips in seconds, launch custom freight requests, and follow every delivery with live transparency.</p>
                            @endif

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:14px;margin-bottom:22px;">
                                <tr>
                                    <td style="padding:18px 20px;">
                                        <div style="font-size:14px;font-weight:700;color:#0C2C5B;margin-bottom:10px;">
                                            {{ $isDriver ? 'What’s unlocked for you now:' : 'Ready for you right now:' }}
                                        </div>
                                        @if($isDriver)
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; Accept scheduled trips and freight invitations in real time</div>
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; Update trip milestones &amp; upload digital Proof of Delivery</div>
                                            <div style="font-size:13px;color:#334155;">&#10022; Track your payouts and wallet balance transparently</div>
                                        @else
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; Book scheduled cross-city &amp; cross-border trips with ease</div>
                                            <div style="font-size:13px;color:#334155;margin-bottom:6px;">&#10022; Submit custom shipment requests with clear quotations</div>
                                            <div style="font-size:13px;color:#334155;">&#10022; Enjoy real-time shipment tracking and dedicated support</div>
                                        @endif
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#EFF6FF;border:1px solid #BFDBFE;border-radius:12px;">
                                <tr>
                                    <td style="padding:16px 20px;font-size:13px;color:#1E3A8A;line-height:1.9;">
                                        <div><strong>Member Code:</strong> {{ $clientCode }}</div>
                                        <div><strong>Registered Email:</strong> {{ $email }}</div>
                                        <div><strong>Status:</strong> <span style="color:#15803D;font-weight:700;">Approved &amp; Active</span></div>
                                    </td>
                                </tr>
                            </table>
                        @endif
                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td style="background:#F8FAFC;padding:22px 32px;text-align:center;color:#64748B;font-size:12px;border-top:1px solid #E2E8F0;">
                        <div style="font-weight:700;color:#0C2C5B;margin-bottom:4px;">SALASIL LOGISTICS</div>
                        <div>&copy; {{ date('Y') }} Salasil.info &mdash; Moving Smart Freight Forward.</div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
