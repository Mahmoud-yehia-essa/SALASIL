<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SALASIL</title>
</head>
<body style="margin:0;padding:0;background-color:#F1F5F9;font-family:Tahoma,Arial,sans-serif;direction:{{ $isRtl ? 'rtl' : 'ltr' }};text-align:{{ $isRtl ? 'right' : 'left' }};">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F1F5F9;padding:32px 14px;">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#FFFFFF;border-radius:18px;overflow:hidden;border:1px solid #E2E8F0;">
                <!-- Header with Logo -->
                <tr>
                    <td style="background:#0C2C5B;padding:28px 32px;text-align:center;">
                        <div style="display:inline-block;background:#FFFFFF;border-radius:14px;padding:10px 18px;margin-bottom:14px;">
                            <img src="{{ $logoUrl }}" alt="SALASIL" width="140" style="display:block;max-width:140px;height:auto;border:0;" />
                        </div>
                        <div style="font-size:13px;color:#BFDBFE;letter-spacing:0.3px;">
                            @if($lang === 'ar')
                                منصة سلاسل للخدمات اللوجستية والنقل الذكي
                            @elseif($lang === 'ur')
                                سلاسل اسمارٹ لاجسٹکس اور ٹرانسپورٹ پلیٹ فارم
                            @else
                                Smart Freight &amp; Scheduled Logistics Platform
                            @endif
                        </div>
                    </td>
                </tr>

                <!-- Status Banner -->
                <tr>
                    <td style="background:#FFFBEB;padding:14px 32px;border-bottom:1px solid #FDE68A;text-align:center;">
                        <span style="display:inline-block;background:#FEF3C7;color:#92400E;border:1px solid #F59E0B;border-radius:999px;padding:6px 16px;font-size:12px;font-weight:700;">
                            @if($lang === 'ar')
                                &#9203; تم استلام التسجيل &bull; بانتظار اعتماد الإدارة
                            @elseif($lang === 'ur')
                                &#9203; رجسٹریشن موصول ہو گئی &bull; انتظامی منظوری کے انتظار میں
                            @else
                                &#9203; Registration Received &bull; Pending Admin Approval
                            @endif
                        </span>
                    </td>
                </tr>

                <!-- Body -->
                <tr>
                    <td style="padding:32px;color:#1E293B;font-size:15px;line-height:1.8;">
                        @if($lang === 'ar')
                            <h2 style="margin:0 0 14px;color:#0C2C5B;font-size:21px;">مرحباً {{ $fullName }}،</h2>
                            @if($isDriver)
                                <p style="margin:0 0 14px;color:#334155;">شكراً لانضمامك إلى <strong>سلاسل كابتن</strong>! تم إنشاء حسابك بنجاح واستلام بياناتك ومستنداتك.</p>
                                <p style="margin:0 0 20px;color:#334155;">حسابك حالياً <strong>قيد المراجعة وفي انتظار اعتماد الإدارة</strong>. فور إتمام التحقق وتفعيل الحساب سنرسل لك بريداً إلكترونياً لتأكيد الاعتماد والبدء باستقبال الرحلات.</p>
                            @else
                                <p style="margin:0 0 14px;color:#334155;">شكراً لتسجيلك في <strong>سلاسل للخدمات اللوجستية</strong>! تم إنشاء حسابك بنجاح.</p>
                                <p style="margin:0 0 20px;color:#334155;">حسابك حالياً <strong>في انتظار مراجعة واعتماد الإدارة</strong>. بمجرد اعتماد حسابك ستصلك رسالة ترحيبية بتفعيل الحساب لتتمكن من حجز الرحلات المجدولة وإدارة شحناتك بكل سهولة.</p>
                            @endif

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin-bottom:22px;">
                                <tr>
                                    <td style="padding:18px 20px;font-size:13px;color:#475569;line-height:1.9;">
                                        <div><strong style="color:#0C2C5B;">رمز الحساب:</strong> {{ $clientCode }}</div>
                                        <div><strong style="color:#0C2C5B;">البريد الإلكتروني:</strong> {{ $email }}</div>
                                        <div><strong style="color:#0C2C5B;">نوع الحساب:</strong> {{ $isDriver ? 'كابتن / سائق' : ($isCompany ? 'عميل شركة' : 'عميل فرد') }}</div>
                                        <div><strong style="color:#0C2C5B;">حالة الحساب:</strong> <span style="color:#B45309;font-weight:700;">قيد انتظار اعتماد الإدارة</span></div>
                                    </td>
                                </tr>
                            </table>

                            <div style="background:#EFF6FF;border-right:4px solid #3A77BB;border-radius:8px;padding:14px 16px;font-size:13px;color:#1E3A8A;">
                                لا تحتاج إلى أي إجراء إضافي الآن — يمكنك متابعة حالة الطلب من داخل التطبيق في أي وقت.
                            </div>

                        @elseif($lang === 'ur')
                            <h2 style="margin:0 0 14px;color:#0C2C5B;font-size:21px;">خوش آمدید {{ $fullName }}،</h2>
                            @if($isDriver)
                                <p style="margin:0 0 14px;color:#334155;"><strong>سلاسل کیپٹن</strong> میں شامل ہونے کا شکریہ! آپ کا ڈرائیور اکاؤنٹ کامیابی سے رجسٹر ہو گیا ہے اور آپ کی تفصیلات موصول ہو چکی ہیں۔</p>
                                <p style="margin:0 0 20px;color:#334155;">آپ کا اکاؤنٹ فی الحال <strong>انتظامی جائزے اور منظوری کے انتظار میں</strong> ہے۔ تصدیق مکمل ہوتے ہی آپ کو ایک تصدیقی ای میل موصول ہوگی جس کے بعد آپ ٹرپس قبول کر سکیں گے۔</p>
                            @else
                                <p style="margin:0 0 14px;color:#334155;"><strong>سلاسل لاجسٹکس</strong> میں رجسٹر ہونے کا شکریہ! آپ کا اکاؤنٹ کامیابی سے بن گیا ہے۔</p>
                                <p style="margin:0 0 20px;color:#334155;">آپ کا اکاؤنٹ فی الحال <strong>انتظامی منظوری کے انتظار میں</strong> ہے۔ منظوری کے فوراً بعد آپ کو ایک خوش آمدید ای میل موصول ہوگی اور آپ شیڈولڈ ٹرپس اور شپمنٹس بُک کر سکیں گے۔</p>
                            @endif

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin-bottom:22px;">
                                <tr>
                                    <td style="padding:18px 20px;font-size:13px;color:#475569;line-height:1.9;">
                                        <div><strong style="color:#0C2C5B;">اکاؤنٹ کوڈ:</strong> {{ $clientCode }}</div>
                                        <div><strong style="color:#0C2C5B;">ای میل:</strong> {{ $email }}</div>
                                        <div><strong style="color:#0C2C5B;">اکاؤنٹ کی قسم:</strong> {{ $isDriver ? 'ڈرائیور / کیپٹن' : ($isCompany ? 'کمپنی کسٹمر' : 'انفرادی کسٹمر') }}</div>
                                        <div><strong style="color:#0C2C5B;">اکاؤنٹ اسٹیٹس:</strong> <span style="color:#B45309;font-weight:700;">انتظامی منظوری کے انتظار میں</span></div>
                                    </td>
                                </tr>
                            </table>

                            <div style="background:#EFF6FF;border-right:4px solid #3A77BB;border-radius:8px;padding:14px 16px;font-size:13px;color:#1E3A8A;">
                                فی الحال آپ کی طرف سے کسی مزید کارروائی کی ضرورت نہیں ہے — آپ ایپ میں کسی بھی وقت اپنا اسٹیٹس چیک کر سکتے ہیں۔
                            </div>

                        @else
                            <h2 style="margin:0 0 14px;color:#0C2C5B;font-size:21px;">Hello {{ $fullName }},</h2>
                            @if($isDriver)
                                <p style="margin:0 0 14px;color:#334155;">Thank you for registering with <strong>Salasil Captain</strong>! Your driver account has been created and your profile details have been received.</p>
                                <p style="margin:0 0 20px;color:#334155;">Your account is currently <strong>pending administration review and approval</strong>. As soon as our team completes verification, we will send you an official confirmation email so you can start accepting trips.</p>
                            @else
                                <p style="margin:0 0 14px;color:#334155;">Thank you for registering with <strong>Salasil Logistics</strong>! Your account has been created successfully.</p>
                                <p style="margin:0 0 20px;color:#334155;">Your account is currently <strong>awaiting administration approval</strong>. Once approved, we will send you an activation welcome email so you can book scheduled trips and manage shipments seamlessly.</p>
                            @endif

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin-bottom:22px;">
                                <tr>
                                    <td style="padding:18px 20px;font-size:13px;color:#475569;line-height:1.9;">
                                        <div><strong style="color:#0C2C5B;">Account Code:</strong> {{ $clientCode }}</div>
                                        <div><strong style="color:#0C2C5B;">Email:</strong> {{ $email }}</div>
                                        <div><strong style="color:#0C2C5B;">Account Type:</strong> {{ $isDriver ? 'Captain / Driver' : ($isCompany ? 'Company Customer' : 'Individual Customer') }}</div>
                                        <div><strong style="color:#0C2C5B;">Current Status:</strong> <span style="color:#B45309;font-weight:700;">Pending Admin Approval</span></div>
                                    </td>
                                </tr>
                            </table>

                            <div style="background:#EFF6FF;border-left:4px solid #3A77BB;border-radius:8px;padding:14px 16px;font-size:13px;color:#1E3A8A;">
                                No further action is required from you right now — you can check your approval status directly inside the app anytime.
                            </div>
                        @endif
                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td style="background:#F8FAFC;padding:20px 32px;text-align:center;color:#64748B;font-size:12px;border-top:1px solid #E2E8F0;">
                        <div style="font-weight:700;color:#0C2C5B;margin-bottom:4px;">SALASIL LOGISTICS</div>
                        <div>&copy; {{ date('Y') }} Salasil.info &mdash; All rights reserved.</div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
