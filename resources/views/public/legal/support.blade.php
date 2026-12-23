@extends('public.legal.layout')

@section('title', 'Support & Help Center — Salasil Logistics')
@section('meta_description', 'Get help with the Salasil Client and Salasil Driver apps — contact support, explore guides, and read frequently asked questions.')

@section('hero')
    <div class="hero-badge">
        <span data-lang="en">Customer &amp; Driver Support</span>
        <span data-lang="ar">مركز الدعم والمساعدة</span>
    </div>
    <h1>
        <span data-lang="en">How can we help you?</span>
        <span data-lang="ar">كيف يمكننا مساعدتك؟</span>
    </h1>
    <p class="hero-subtitle">
        <span data-lang="en">Need assistance with account approval, booking trucks, tracking shipments, or managing your Salasil app account? Reach our support team directly or browse common answers below.</span>
        <span data-lang="ar">هل تحتاج مساعدة في تفعيل الحساب، حجز الشاحنات، تتبع الشحنات، أو إدارة حسابك في تطبيق سلاسل؟ تواصل مع فريق الدعم مباشرة أو تصفح الأسئلة الشائعة أدناه.</span>
    </p>
@endsection

@section('content')
    {{-- Direct Contact Cards --}}
    <div class="grid-3">
        @if($supportEmailEnabled)
            <a href="mailto:{{ $supportEmail }}" class="contact-card">
                <div class="contact-icon icon-blue" aria-hidden="true">&#9993;</div>
                <div class="contact-label">
                    <span data-lang="en">Email Support</span>
                    <span data-lang="ar">البريد الإلكتروني</span>
                </div>
                <div class="contact-value">{{ $supportEmail }}</div>
                <div class="contact-hint">
                    <span data-lang="en">Replies within 24 hours</span>
                    <span data-lang="ar">الرد خلال 24 ساعة</span>
                </div>
            </a>
        @endif

        @if($supportCallEnabled)
            <a href="{{ $supportPhoneHref }}" class="contact-card">
                <div class="contact-icon icon-sky" aria-hidden="true">&#9742;</div>
                <div class="contact-label">
                    <span data-lang="en">Phone Support</span>
                    <span data-lang="ar">الاتصال الهاتفي</span>
                </div>
                <div class="contact-value">{{ $supportPhone }}</div>
                <div class="contact-hint">
                    <span data-lang="en">Direct logistics assistance</span>
                    <span data-lang="ar">مساعدة مباشرة لفريق العمليات</span>
                </div>
            </a>
        @endif

        @if($supportWhatsappEnabled && $supportWhatsappHref !== '')
            <a href="{{ $supportWhatsappHref }}" target="_blank" rel="noopener noreferrer" class="contact-card">
                <div class="contact-icon icon-teal" aria-hidden="true">&#128172;</div>
                <div class="contact-label">
                    <span data-lang="en">WhatsApp</span>
                    <span data-lang="ar">واتساب</span>
                </div>
                <div class="contact-value">{{ $supportWhatsapp }}</div>
                <div class="contact-hint">
                    <span data-lang="en">Fast chat support</span>
                    <span data-lang="ar">تواصل سريع عبر واتساب</span>
                </div>
            </a>
        @endif
    </div>

    <div class="doc-card">
        {{-- ENGLISH SUPPORT CONTENT --}}
        <div data-lang="en">
            <div class="section">
                <div class="section-heading">
                    <span class="section-num">1</span>
                    <h2>Quick Guides</h2>
                </div>
                <div class="grid-2" style="margin-top: 12px;">
                    <div class="guide-card">
                        <h3>Account Verification</h3>
                        <p>After registering, our team reviews your details and uploaded documents. Once approved, you receive an instant push notification and your app opens automatically.</p>
                    </div>
                    <div class="guide-card">
                        <h3>Booking a Truck</h3>
                        <p>From the Home screen, choose your origin, destination, shipment type, shipment nature, truck type, and number of trucks, then tap <strong>Search Trips</strong> to book.</p>
                    </div>
                    <div class="guide-card">
                        <h3>Tracking Shipments</h3>
                        <p>Open the <strong>Orders</strong> tab and select <strong>Track Order</strong> to monitor live milestones, driver assignment status, contact options, and shipping documents.</p>
                    </div>
                    <div class="guide-card">
                        <h3>Deleting Your Account</h3>
                        <p>Open <strong>Profile &rarr; Delete Account</strong> inside the app to permanently remove your account, or email <a href="mailto:{{ $supportEmail }}" style="color:var(--primary); font-weight:600; text-decoration:none;">{{ $supportEmail }}</a> for assistance.</p>
                    </div>
                </div>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">2</span>
                    <h2>Frequently Asked Questions</h2>
                </div>

                <div class="faq-list">
                    <details class="faq-item" open>
                        <summary>Why is my new account showing "Account Under Review"?</summary>
                        <div class="faq-body">
                            For cargo safety and transport compliance, every new individual, corporate, or driver account is reviewed by the Salasil administration team. You will receive a push notification as soon as your account is activated, and you can tap "Refresh Status" anytime to check progress.
                        </div>
                    </details>

                    <details class="faq-item">
                        <summary>How can I track my shipment or multi-truck fleet?</summary>
                        <div class="faq-body">
                            Go to the <strong>Orders</strong> tab, select your active order, and tap <strong>Track Order</strong>. You can see the live status timeline for every assigned truck, view driver details, share shipping documents, and receive automatic push alerts at each delivery milestone.
                        </div>
                    </details>

                    <details class="faq-item">
                        <summary>Can I upload company or shipping documents from the app?</summary>
                        <div class="faq-body">
                            Yes. You can manage corporate verification files under <strong>Profile &rarr; Company Documents</strong>, attach order documents during trip booking, or share additional files directly with assigned drivers from the Orders screen.
                        </div>
                    </details>

                    <details class="faq-item">
                        <summary>What languages does Salasil support?</summary>
                        <div class="faq-body">
                            Both the Salasil Client and Salasil Driver apps support <strong>English</strong>, <strong>Arabic</strong>, and <strong>Urdu</strong>. You can switch languages anytime from <strong>Profile &rarr; Language</strong>.
                        </div>
                    </details>

                    <details class="faq-item">
                        <summary>How do I reset my password or delete my account?</summary>
                        <div class="faq-body">
                            To reset a forgotten password, tap <strong>Forgot Password</strong> on the login screen and enter the verification code sent to your email. To permanently delete your account, go to <strong>Profile &rarr; Delete Account</strong> inside the app or email <a href="mailto:{{ $supportEmail }}" style="color:var(--primary); font-weight:600;">{{ $supportEmail }}</a>.
                        </div>
                    </details>
                </div>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">3</span>
                    <h2>Legal &amp; Privacy Resources</h2>
                </div>
                <p>Looking for our data protection practices or usage policies? Review our <a href="{{ route('public.privacy') }}" style="color:var(--primary); font-weight:600; text-decoration:none;">Privacy Policy</a> and <a href="{{ route('public.terms') }}" style="color:var(--primary); font-weight:600; text-decoration:none;">Terms of Service</a>.</p>
            </div>
        </div>

        {{-- ARABIC SUPPORT CONTENT --}}
        <div data-lang="ar">
            <div class="section">
                <div class="section-heading">
                    <span class="section-num">1</span>
                    <h2>أدلة سريعة</h2>
                </div>
                <div class="grid-2" style="margin-top: 12px;">
                    <div class="guide-card">
                        <h3>تفعيل ومراجعة الحساب</h3>
                        <p>بعد التسجيل، يراجع فريق الإدارة بياناتك ومستنداتك. وفور التفعيل يصلك إشعار مباشر ويفتح التطبيق تلقائياً لاستخدام كافة الخدمات.</p>
                    </div>
                    <div class="guide-card">
                        <h3>حجز الشاحنات</h3>
                        <p>من الشاشة الرئيسية اختر مدينة الانطلاق والوصول، ونوع وطبيعة الشحنة، ونوع وعدد الشاحنات، ثم اضغط <strong>بحث عن الرحلات</strong> لإتمام الحجز.</p>
                    </div>
                    <div class="guide-card">
                        <h3>تتبع الشحنات والأسطول</h3>
                        <p>افتح تبويب <strong>الطلبات (Orders)</strong> واضغط <strong>تتبع الطلب</strong> لمتابعة حالة كل شاحنة، وبيانات السائق، ومشاركة مستندات الشحن لحظياً.</p>
                    </div>
                    <div class="guide-card">
                        <h3>حذف الحساب</h3>
                        <p>انتقل إلى <strong>الملف الشخصي &larr; حذف الحساب</strong> داخل التطبيق لحذف حسابك نهائياً، أو راسلنا على <a href="mailto:{{ $supportEmail }}" style="color:var(--primary); font-weight:600; text-decoration:none;" dir="ltr">{{ $supportEmail }}</a>.</p>
                    </div>
                </div>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">2</span>
                    <h2>الأسئلة الشائعة</h2>
                </div>

                <div class="faq-list">
                    <details class="faq-item" open>
                        <summary>لماذا يظهر حسابي الجديد بحالة «الحساب قيد المراجعة»؟</summary>
                        <div class="faq-body">
                            حرصاً على موثوقية عمليات الشحن والامتثال، تتم مراجعة جميع حسابات الأفراد والشركات والسائقين الجدد من قِبل فريق إدارة سلاسل. بمجرد التفعيل سيصلك إشعار فوري، ويمكنك الضغط على «تحديث الحالة» في أي وقت.
                        </div>
                    </details>

                    <details class="faq-item">
                        <summary>كيف يمكنني تتبع شحنتي أو متابعة أكثر من شاحنة في نفس الطلب؟</summary>
                        <div class="faq-body">
                            من تبويب <strong>الطلبات</strong> اختر طلبك واضغط <strong>تتبع الطلب</strong>، وستظهر لك المراحل الزمنية لكل شاحنة معيّنة وبيانات السائق وخيارات التواصل وإرسال المستندات مع تنبيهات فورية عند كل مرحلة.
                        </div>
                    </details>

                    <details class="faq-item">
                        <summary>هل يمكنني رفع مستندات الشركة أو أوراق الشحن من التطبيق؟</summary>
                        <div class="faq-body">
                            نعم، يمكنك إدارة مستندات الشركة من <strong>الملف الشخصي &larr; مستندات الشركة</strong>، كما يمكنك إرفاق مستندات الشحنة أثناء الحجز أو إرسالها مباشرة للسائق من شاشة الطلبات.
                        </div>
                    </details>

                    <details class="faq-item">
                        <summary>ما هي اللغات التي يدعمها تطبيق سلاسل؟</summary>
                        <div class="faq-body">
                            يدعم كل من تطبيق سلاسل للعملاء وتطبيق سلاسل للسائق اللغات <strong>العربية</strong> و<strong>الإنجليزية</strong> و<strong>الأردية</strong>، ويمكن التبديل بينها في أي وقت من <strong>الملف الشخصي &larr; اللغة</strong>.
                        </div>
                    </details>

                    <details class="faq-item">
                        <summary>كيف أستعيد كلمة المرور أو أحذف حسابي نهائياً؟</summary>
                        <div class="faq-body">
                            لاستعادة كلمة المرور اضغط <strong>نسيت كلمة المرور</strong> في شاشة تسجيل الدخول وأدخل رمز التحقق المرسل لبريدك الإلكتروني. ولحذف حسابك نهائياً افتح <strong>الملف الشخصي &larr; حذف الحساب</strong> داخل التطبيق أو تواصل معنا على <a href="mailto:{{ $supportEmail }}" style="color:var(--primary); font-weight:600;" dir="ltr">{{ $supportEmail }}</a>.
                        </div>
                    </details>
                </div>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">3</span>
                    <h2>الصفحات القانونية والخصوصية</h2>
                </div>
                <p>للاطلاع على كيفية حماية بياناتك وسياسات الاستخدام، يرجى مراجعة <a href="{{ route('public.privacy') }}" style="color:var(--primary); font-weight:600; text-decoration:none;">سياسة الخصوصية</a> و<a href="{{ route('public.terms') }}" style="color:var(--primary); font-weight:600; text-decoration:none;">شروط الاستخدام</a>.</p>
            </div>
        </div>
    </div>
@endsection
