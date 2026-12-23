@extends('public.legal.layout')

@section('title', 'Privacy Policy — Salasil Logistics')
@section('meta_description', 'Salasil Logistics Privacy Policy covering the Salasil Client and Salasil Driver mobile applications and web services.')

@section('hero')
    <div class="hero-badge">
        <span data-lang="en">Legal &amp; Privacy</span>
        <span data-lang="ar">الخصوصية وحماية البيانات</span>
    </div>
    <h1>
        <span data-lang="en">Privacy Policy</span>
        <span data-lang="ar">سياسة الخصوصية</span>
    </h1>
    <p class="hero-subtitle">
        <span data-lang="en">How Salasil Logistics collects, uses, protects, and manages your personal information across the Salasil Client and Salasil Driver mobile applications.</span>
        <span data-lang="ar">كيف تقوم شركة سلاسل للخدمات اللوجستية بجمع بياناتك الشخصية واستخدامها وحمايتها وإدارتها عبر تطبيقي سلاسل للعملاء وسلاسل للسائقين.</span>
    </p>
    <div class="hero-meta">
        <span>
            <span data-lang="en">Last Updated: {{ $lastUpdatedEn }}</span>
            <span data-lang="ar">آخر تحديث: {{ $lastUpdatedAr }}</span>
        </span>
        <span>•</span>
        <span>
            <span data-lang="en">Applies to: Salasil Client &amp; Salasil Driver Apps</span>
            <span data-lang="ar">تنطبق على: تطبيق سلاسل للعملاء وتطبيق سلاسل للسائقين</span>
        </span>
    </div>
@endsection

@section('content')
    <div class="doc-card">
        {{-- ENGLISH CONTENT --}}
        <div data-lang="en">
            <div class="section">
                <div class="section-heading">
                    <span class="section-num">1</span>
                    <h2>Overview &amp; Scope</h2>
                </div>
                <p>Salasil Logistics ("Salasil", "we", "our", or "us") respects your privacy and is committed to safeguarding your personal information. This Privacy Policy explains how we collect, use, store, and share information when you use the <strong>Salasil Client</strong> mobile application, the <strong>Salasil Driver</strong> mobile application, and our related online services (collectively, the "Services").</p>
                <p>By creating an account or using our Services, you acknowledge the practices described in this Privacy Policy.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">2</span>
                    <h2>Information We Collect</h2>
                </div>
                <p>We only collect information that is necessary to operate, secure, and improve our freight transportation and logistics platform:</p>
                <ul class="clean-list">
                    <li><strong>Account &amp; Profile Information:</strong> Full name, email address, phone number, country, preferred language, account role (Individual Client, Company Client, or Driver), and optional profile photo.</li>
                    <li><strong>Business &amp; Verification Documents:</strong> Company registration records, commercial licenses, driver identification, driving license, truck registration, and vehicle details submitted for account approval and transport compliance.</li>
                    <li><strong>Shipment &amp; Booking Details:</strong> Origin and destination cities, pickup and delivery map pins, shipment type, cargo nature, weight, dimensions, truck requirements, on-site shipper/receiver contact details, and shipping documents uploaded for an order.</li>
                    <li><strong>Location Information:</strong> Pickup and delivery addresses selected on the map by customers, and device location information provided by drivers when actively matching nearby freight requests or updating live shipment delivery status.</li>
                    <li><strong>Device &amp; Notification Data:</strong> Device platform (iOS/Android), app version, and push notification tokens (via Firebase Cloud Messaging / Apple Push Notification service) used strictly to deliver real-time order, approval, and shipment status alerts.</li>
                    <li><strong>Support Communications:</strong> Messages, attachments, and inquiries you submit when contacting our customer support team.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">3</span>
                    <h2>How We Use Your Information</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>Account Registration &amp; Verification:</strong> Creating your profile and reviewing submitted business or driver compliance documents.</li>
                    <li><strong>Freight Booking &amp; Dispatching:</strong> Matching shipment bookings with suitable trucks and verified drivers, and coordinating pickup and delivery operations.</li>
                    <li><strong>Live Shipment Tracking &amp; Notifications:</strong> Providing step-by-step order progress updates, fleet assignment status, and delivery confirmations via in-app alerts and push notifications.</li>
                    <li><strong>Document Exchange:</strong> Enabling customers and assigned drivers to securely share shipping papers, waybills, and delivery confirmations related to an active order.</li>
                    <li><strong>Customer Support &amp; Platform Security:</strong> Resolving support inquiries, preventing fraudulent activity, maintaining system reliability, and complying with applicable transport regulations.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">4</span>
                    <h2>Data Sharing &amp; Disclosure</h2>
                </div>
                <p><strong>We do not sell, rent, or trade your personal data to third parties or advertisers.</strong> We share information only in the following limited circumstances:</p>
                <ul class="clean-list">
                    <li><strong>Between Matched Customers &amp; Drivers:</strong> When an order is accepted or assigned, relevant pickup/delivery details, shipment instructions, and contact phone numbers are shared between the booking customer and the assigned driver or transport partner solely to complete the shipment.</li>
                    <li><strong>Essential Service Providers:</strong> Trusted infrastructure providers that host our servers, store uploaded shipment documents securely, render map views, or deliver push notifications (such as Apple Push Notification service and Google Firebase Cloud Messaging), bound by confidentiality obligations.</li>
                    <li><strong>Legal &amp; Regulatory Compliance:</strong> When disclosure is required by applicable law, court order, customs or transportation authorities, or to protect the safety and rights of Salasil and its users.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">5</span>
                    <h2>App Permissions We Request</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>Location Access:</strong> Used in the Client app to help pin pickup and delivery addresses on the map, and in the Driver app to match nearby trip requests and update active shipment progress. You may adjust location permissions anytime in your device settings.</li>
                    <li><strong>Camera &amp; Photo Library / Files:</strong> Used only when you choose to upload verification documents, shipping papers, profile photos, or delivery confirmations.</li>
                    <li><strong>Push Notifications:</strong> Used to alert you about account activation, driver acceptance, shipment status updates, and important service announcements.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">6</span>
                    <h2>Data Security &amp; Retention</h2>
                </div>
                <p>We protect your information using industry-standard security measures, including encrypted HTTPS/TLS connections in transit, secure password hashing, role-based access controls, and protected document storage.</p>
                <p>We retain personal data only for as long as your account remains active or as necessary to fulfill active logistics orders, resolve disputes, and comply with legal and commercial record-keeping obligations.</p>
            </div>

            <div class="section" id="account-deletion">
                <div class="section-heading">
                    <span class="section-num">7</span>
                    <h2>Your Rights &amp; Account Deletion</h2>
                </div>
                <p>You have the right to access, update, correct, or permanently delete your account and personal data at any time.</p>
                <div class="callout">
                    <div class="callout-title">How to Delete Your Account</div>
                    <strong>Directly Inside the App:</strong> Open the Salasil app, navigate to <strong>Profile &rarr; Delete Account</strong>, and confirm permanent deletion. Your account access is revoked immediately and associated personal data is permanently removed or anonymized, except where retention is required by law.<br><br>
                    <strong>By Email Request:</strong> You may also request account and data deletion by emailing <a href="mailto:{{ $supportEmail }}" style="color:#0369A1; font-weight:700;">{{ $supportEmail }}</a> from your registered email address. We process verified deletion requests promptly.
                </div>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">8</span>
                    <h2>Children's Privacy</h2>
                </div>
                <p>Salasil is a commercial logistics and freight transport platform intended strictly for adults aged 18 and older. We do not knowingly collect personal information from children under 18. If you believe a minor has provided personal data, please contact us so we can remove it immediately.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">9</span>
                    <h2>Changes to This Policy &amp; Contact Us</h2>
                </div>
                <p>We may update this Privacy Policy periodically to reflect operational, legal, or feature updates. Any changes will be posted on this page with an updated effective date.</p>
                <p>If you have any questions or privacy inquiries, please contact Salasil Logistics at:</p>
                <ul class="clean-list">
                    <li><strong>Email:</strong> <a href="mailto:{{ $supportEmail }}" style="color:var(--primary); text-decoration:none; font-weight:600;">{{ $supportEmail }}</a></li>
                    @if($supportCallEnabled)
                        <li><strong>Phone:</strong> <a href="{{ $supportPhoneHref }}" style="color:var(--primary); text-decoration:none; font-weight:600;" dir="ltr">{{ $supportPhone }}</a></li>
                    @endif
                    <li><strong>Support Center:</strong> <a href="{{ route('public.support') }}" style="color:var(--primary); text-decoration:none; font-weight:600;">{{ url('/support') }}</a></li>
                </ul>
            </div>
        </div>

        {{-- ARABIC CONTENT --}}
        <div data-lang="ar">
            <div class="section">
                <div class="section-heading">
                    <span class="section-num">1</span>
                    <h2>نظرة عامة ونطاق السياسة</h2>
                </div>
                <p>تحترم شركة سلاسل للخدمات اللوجستية («سلاسل» أو «نحن») خصوصيتك وتلتزم بحماية بياناتك الشخصية. توضح سياسة الخصوصية هذه كيفية جمع معلوماتك واستخدامها وحفظها ومشاركتها عند استخدامك لتطبيق <strong>سلاسل للعملاء (Salasil Client)</strong> أو تطبيق <strong>سلاسل للسائقين (Salasil Driver)</strong> والخدمات الإلكترونية المرتبطة بهما.</p>
                <p>بإنشاء حساب أو استخدام خدماتنا، فإنك تقرّ بالممارسات الموضحة في سياسة الخصوصية هذه.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">2</span>
                    <h2>المعلومات التي نجمعها</h2>
                </div>
                <p>نجمع فقط المعلومات الضرورية لتشغيل وتأمين وتحسين منصة الشحن والنقل اللوجستي:</p>
                <ul class="clean-list">
                    <li><strong>بيانات الحساب والملف الشخصي:</strong> الاسم الكامل، البريد الإلكتروني، رقم الهاتف، الدولة، اللغة المفضلة، نوع الحساب (عميل فرد، شركة، أو سائق)، والصورة الشخصية الاختيارية.</li>
                    <li><strong>مستندات التوثيق والأعمال:</strong> السجل التجاري والرخص للشركات، وبيانات الهوية ورخصة القيادة ودفتر الشاحنة ومواصفاتها للسائقين لأغراض مراجعة الحساب والامتثال لأنظمة النقل.</li>
                    <li><strong>تفاصيل الشحنات والحجوزات:</strong> مدن الانطلاق والوصول، نقاط التحميل والتفريغ على الخريطة، نوع الشحنة، طبيعة البضاعة، الوزن، الأبعاد، نوع وعدد الشاحنات، بيانات جهات الاتصال في موقعي التحميل والتسليم، ومستندات الشحن المرفقة بالطلب.</li>
                    <li><strong>بيانات الموقع الجغرافي:</strong> عناوين التحميل والتسليم التي يحددها العميل على الخريطة، وموقع جهاز السائق عند مطابقة طلبات النقل القريبة أو تحديث حالة توصيل الشحنة.</li>
                    <li><strong>بيانات الجهاز والإشعارات:</strong> نوع نظام التشغيل (iOS / Android)، إصدار التطبيق، ورمز الإشعارات (Push Token) لإرسال تنبيهات فورية حول تفعيل الحساب وحالة الطلبات والشحنات فقط.</li>
                    <li><strong>مراسلات الدعم الفني:</strong> الرسائل والمرفقات التي ترسلها عند التواصل مع فريق خدمة العملاء.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">3</span>
                    <h2>كيف نستخدم معلوماتك</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>إنشاء الحساب والتحقق منه:</strong> تسجيل حسابك ومراجعة مستندات التوثيق الخاصة بالشركات أو السائقين.</li>
                    <li><strong>حجز الشاحنات وتنظيم الرحلات:</strong> مطابقة طلبات الشحن مع الشاحنات المناسبة والسائقين المعتمدين وتنسيق عمليات التحميل والتسليم.</li>
                    <li><strong>تتبع الشحنات والإشعارات الفورية:</strong> عرض مراحل تقدم الطلب وتعيين السائقين وتأكيدات التسليم عبر التنبيهات داخل التطبيق والإشعارات الفورية.</li>
                    <li><strong>تبادل المستندات:</strong> تمكين العملاء والسائقين المعينين من مشاركة بوالص ومستندات الشحن بأمان ضمن الطلب النشط.</li>
                    <li><strong>الدعم الفني وحماية المنصة:</strong> الرد على الاستفسارات، منع الاستخدام غير المصرح به، تحسين استقرار الخدمة، والامتثال للأنظمة المعمول بها.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">4</span>
                    <h2>مشاركة البيانات والإفصاح عنها</h2>
                </div>
                <p><strong>نحن لا نبيع أو نؤجر أو نتاجر ببياناتك الشخصية أبداً لأي طرف ثالث أو جهات إعلانية.</strong> وتقتصر مشاركة البيانات على الحالات المحدودة التالية فقط:</p>
                <ul class="clean-list">
                    <li><strong>بين العميل والسائق المعين للطلب:</strong> عند قبول أو تعيين سائق لطلب شحن، تتم مشاركة تفاصيل التحميل والتسليم وتعليمات الشحنة وأرقام التواصل اللازمة لإتمام عملية النقل فقط.</li>
                    <li><strong>مزودو البنية التحتية التقنية:</strong> خدمات الاستضافة الآمنة، عرض الخرائط، وتوصيل الإشعارات (مثل Apple Push Notification service وFirebase Cloud Messaging) وفق التزامات سرية صارمة.</li>
                    <li><strong>الامتثال القانوني والتنظيمي:</strong> في حال طلب الإفصاح بموجب قانون سارٍ أو أمر قضائي أو من جهات النقل والجمارك المختصة.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">5</span>
                    <h2>أذونات التطبيق</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>إذن الموقع:</strong> يُستخدم في تطبيق العميل لتحديد نقاط التحميل والتسليم على الخريطة بسهولة، وفي تطبيق السائق لمطابقة الطلبات القريبة وتحديث مسار وحالة الشحنة النشطة. يمكنك التحكم في هذا الإذن في أي وقت من إعدادات جهازك.</li>
                    <li><strong>الكاميرا ومعرض الصور والملفات:</strong> تُستخدم فقط عندما تختار رفع مستندات التوثيق أو أوراق الشحن أو إثباتات التسليم.</li>
                    <li><strong>الإشعارات:</strong> تُستخدم لإرسال تنبيهات تفعيل الحساب، قبول الطلبات، وتحديثات مراحل الشحنة.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">6</span>
                    <h2>أمن البيانات ومدة الاحتفاظ بها</h2>
                </div>
                <p>نعتمد إجراءات أمان قياسية لحماية بياناتك، تشمل التشفير عبر بروتوكول HTTPS/TLS أثناء النقل، وتشفير كلمات المرور، وضوابط الصلاحيات، وحفظ المستندات في خوادم محمية.</p>
                <p>نحتفظ بالبيانات الشخصية فقط طوال فترة نشاط حسابك أو بالقدر اللازم لإتمام الطلبات القائمة والوفاء بالمتطلبات القانونية والتنظيمية.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">7</span>
                    <h2>حقوقك وحذف الحساب</h2>
                </div>
                <p>يحق لك الوصول إلى بياناتك الشخصية أو تحديثها أو تصحيحها أو طلب حذف حسابك وبياناتك نهائياً في أي وقت.</p>
                <div class="callout">
                    <div class="callout-title">كيفية حذف حسابك</div>
                    <strong>مباشرة من داخل التطبيق:</strong> افتح تطبيق سلاسل، ثم انتقل إلى <strong>الملف الشخصي &larr; حذف الحساب (Profile &rarr; Delete Account)</strong> وأكّد الحذف النهائي. يتم إيقاف الحساب فوراً وإزالة البيانات الشخصية المرتبطة به بشكل دائم، باستثناء ما يقتضي القانون الاحتفاظ به.<br><br>
                    <strong>عبر البريد الإلكتروني:</strong> يمكنك أيضاً إرسال طلب حذف الحساب إلى <a href="mailto:{{ $supportEmail }}" style="color:#0369A1; font-weight:700;" dir="ltr">{{ $supportEmail }}</a> من بريدك الإلكتروني المسجّل، وسنقوم بمعالجة الطلب بسرعة.
                </div>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">8</span>
                    <h2>خصوصية الأطفال</h2>
                </div>
                <p>منصة سلاسل مخصصة للخدمات اللوجستية والنقل التجاري للبالغين بعمر 18 عاماً فأكثر، ولا نجمع عن قصد أي بيانات شخصية من الأطفال دون سن 18 عاماً.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">9</span>
                    <h2>تحديثات السياسة والتواصل معنا</h2>
                </div>
                <p>قد نقوم بتحديث سياسة الخصوصية هذه من وقت لآخر، وسيتم نشر أي تعديل على هذه الصفحة مع تحديث تاريخ السريان.</p>
                <p>لأي استفسارات تتعلق بالخصوصية، يسعدنا تواصلك معنا عبر:</p>
                <ul class="clean-list">
                    <li><strong>البريد الإلكتروني:</strong> <a href="mailto:{{ $supportEmail }}" style="color:var(--primary); text-decoration:none; font-weight:600;" dir="ltr">{{ $supportEmail }}</a></li>
                    @if($supportCallEnabled)
                        <li><strong>الهاتف:</strong> <a href="{{ $supportPhoneHref }}" style="color:var(--primary); text-decoration:none; font-weight:600;" dir="ltr">{{ $supportPhone }}</a></li>
                    @endif
                    <li><strong>مركز الدعم الفني:</strong> <a href="{{ route('public.support') }}" style="color:var(--primary); text-decoration:none; font-weight:600;" dir="ltr">{{ url('/support') }}</a></li>
                </ul>
            </div>
        </div>
    </div>
@endsection
