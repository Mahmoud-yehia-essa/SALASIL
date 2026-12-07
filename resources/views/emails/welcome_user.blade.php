<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SALASIL</title>
</head>
<body style="margin:0;padding:0;background-color:#F4F7FB;font-family:Tahoma,Arial,sans-serif;direction:{{ $isRtl ? 'rtl' : 'ltr' }};text-align:{{ $isRtl ? 'right' : 'left' }};">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F4F7FB;padding:28px 14px;">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #E4E7EC;">
                <tr>
                    <td style="background:#0C2C5B;padding:28px 32px;text-align:center;">
                        <div style="font-size:24px;font-weight:700;color:#FFFFFF;letter-spacing:1px;">SALASIL</div>
                        <div style="font-size:13px;color:#BFDBFE;margin-top:6px;">
                            @if($lang === 'ar')
                                منصة سلاسل للخدمات اللوجستية والنقل
                            @elseif($lang === 'ur')
                                سلاسل لاجسٹکس اور ٹرانسپورٹ پلیٹ فارم
                            @else
                                Smart Freight &amp; Scheduled Logistics Platform
                            @endif
                        </div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:32px;color:#101828;font-size:15px;line-height:1.75;">
                        @if($lang === 'ar')
                            <h2 style="margin:0 0 12px;color:#0C2C5B;font-size:20px;">مرحباً {{ $fullName }}،</h2>
                            @if($isDriver)
                                <p style="margin:0 0 16px;color:#344054;">أهلاً بك في <strong>سلاسل كابتن</strong>! تم تسجيل حسابك كسائق بنجاح وحسابك حالياً قيد المراجعة والتوثيق.</p>
                                <p style="margin:0 0 20px;color:#344054;">بمجرد اعتماد مستنداتك ستتمكن من استقبال طلبات الرحلات المجدولة والشحنات، وتنفيذها ومتابعة أرباحك مباشرة من التطبيق.</p>
                            @else
                                <p style="margin:0 0 16px;color:#344054;">أهلاً بك في <strong>سلاسل للخدمات اللوجستية</strong>! تم إنشاء حسابك بنجاح.</p>
                                <p style="margin:0 0 20px;color:#344054;">يمكنك الآن حجز الرحلات المجدولة أو إنشاء طلبات شحن مخصصة وتتبع شحناتك خطوة بخطوة بكل سهولة.</p>
                            @endif
                            <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;padding:16px;margin-bottom:20px;">
                                <div style="font-size:13px;color:#64748B;">رمز الحساب: <strong style="color:#0C2C5B;">{{ $clientCode }}</strong></div>
                                <div style="font-size:13px;color:#64748B;margin-top:4px;">البريد الإلكتروني: <strong style="color:#0C2C5B;">{{ $email }}</strong></div>
                            </div>
                        @elseif($lang === 'ur')
                            <h2 style="margin:0 0 12px;color:#0C2C5B;font-size:20px;">خوش آمدید {{ $fullName }}،</h2>
                            @if($isDriver)
                                <p style="margin:0 0 16px;color:#344054;"><strong>سلاسل کیپٹن</strong> میں خوش آمدید! آپ کا ڈرائیور اکاؤنٹ کامیابی سے رجسٹر ہو گیا ہے اور فی الحال تصدیق کے مرحلے میں ہے۔</p>
                                <p style="margin:0 0 20px;color:#344054;">دستاویزات کی منظوری کے بعد آپ شیڈولڈ ٹرپس اور شپمنٹس قبول کر سکیں گے اور اپنی کمائی براہ راست ایپ میں دیکھ سکیں گے۔</p>
                            @else
                                <p style="margin:0 0 16px;color:#344054;"><strong>سلاسل لاجسٹکس</strong> میں خوش آمدید! آپ کا اکاؤنٹ کامیابی سے رجسٹر ہو گیا ہے۔</p>
                                <p style="margin:0 0 20px;color:#344054;">اب آپ شیڈولڈ ٹرپس بُک کر سکتے ہیں، کسٹم شپمنٹ درخواستیں بنا سکتے ہیں اور اپنی شپمنٹس کو آسانی سے ٹریک کر سکتے ہیں۔</p>
                            @endif
                            <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;padding:16px;margin-bottom:20px;">
                                <div style="font-size:13px;color:#64748B;">اکاؤنٹ کوڈ: <strong style="color:#0C2C5B;">{{ $clientCode }}</strong></div>
                                <div style="font-size:13px;color:#64748B;margin-top:4px;">ای میل: <strong style="color:#0C2C5B;">{{ $email }}</strong></div>
                            </div>
                        @else
                            <h2 style="margin:0 0 12px;color:#0C2C5B;font-size:20px;">Welcome {{ $fullName }},</h2>
                            @if($isDriver)
                                <p style="margin:0 0 16px;color:#344054;">Welcome to <strong>Salasil Captain</strong>! Your driver account has been registered successfully and is currently under verification review.</p>
                                <p style="margin:0 0 20px;color:#344054;">Once your documents are approved, you will be able to accept scheduled trips, manage deliveries, and track your earnings directly in the app.</p>
                            @else
                                <p style="margin:0 0 16px;color:#344054;">Welcome to <strong>Salasil Logistics</strong>! Your account has been registered successfully.</p>
                                <p style="margin:0 0 20px;color:#344054;">You can now book scheduled trips, create custom shipping requests, and track your shipments in real time with ease.</p>
                            @endif
                            <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;padding:16px;margin-bottom:20px;">
                                <div style="font-size:13px;color:#64748B;">Account Code: <strong style="color:#0C2C5B;">{{ $clientCode }}</strong></div>
                                <div style="font-size:13px;color:#64748B;margin-top:4px;">Email: <strong style="color:#0C2C5B;">{{ $email }}</strong></div>
                            </div>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="background:#F8FAFC;padding:18px 32px;text-align:center;color:#98A2B3;font-size:12px;border-top:1px solid #EAECF0;">
                        &copy; {{ date('Y') }} Salasil Logistics. All rights reserved.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
