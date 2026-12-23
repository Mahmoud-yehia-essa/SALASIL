@extends('public.legal.layout')

@section('title', 'Terms of Service — Salasil Logistics')
@section('meta_description', 'Terms of Service governing the use of the Salasil Client and Salasil Driver logistics applications.')

@section('hero')
    <div class="hero-badge">
        <span data-lang="en">Legal Terms</span>
        <span data-lang="ar">الشروط والأحكام</span>
    </div>
    <h1>
        <span data-lang="en">Terms of Service</span>
        <span data-lang="ar">شروط الاستخدام</span>
    </h1>
    <p class="hero-subtitle">
        <span data-lang="en">Please read these Terms of Service carefully before using the Salasil Client or Salasil Driver mobile applications and logistics platform.</span>
        <span data-lang="ar">يرجى قراءة شروط الاستخدام هذه بعناية قبل استخدام تطبيقي سلاسل للعملاء أو سلاسل للسائقين ومنصة الخدمات اللوجستية.</span>
    </p>
    <div class="hero-meta">
        <span>
            <span data-lang="en">Last Updated: {{ $lastUpdatedEn }}</span>
            <span data-lang="ar">آخر تحديث: {{ $lastUpdatedAr }}</span>
        </span>
        <span>•</span>
        <span>
            <span data-lang="en">Salasil Logistics Platform</span>
            <span data-lang="ar">منصة سلاسل للخدمات اللوجستية</span>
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
                    <h2>Acceptance of Terms</h2>
                </div>
                <p>By downloading, registering on, or using the <strong>Salasil Client</strong> app, the <strong>Salasil Driver</strong> app, or our website (collectively, the "Services"), you agree to be bound by these Terms of Service and our <a href="{{ route('public.privacy') }}" style="color:var(--primary); font-weight:600; text-decoration:none;">Privacy Policy</a>. If you are using the Services on behalf of a business or transport company, you confirm that you have authority to bind that entity to these Terms.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">2</span>
                    <h2>Account Registration &amp; Verification</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>Eligibility:</strong> You must be at least 18 years old and legally capable of entering into binding agreements.</li>
                    <li><strong>Accurate Information:</strong> You agree to provide truthful, current, and complete information during registration and keep your profile and documents up to date.</li>
                    <li><strong>Administrative Review:</strong> New customer and driver accounts undergo administrative review and verification prior to activation to ensure safety and logistics compliance.</li>
                    <li><strong>Account Security:</strong> You are responsible for maintaining the confidentiality of your login credentials and all activity conducted under your account.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">3</span>
                    <h2>Shipment Bookings &amp; Customer Responsibilities</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>Accurate Cargo Details:</strong> Customers must accurately specify origin and destination locations, cargo type, nature, weight (in tons), dimensions, required truck type and count, and handling instructions.</li>
                    <li><strong>Pickup &amp; Delivery Readiness:</strong> Customers must provide valid on-site shipper and recipient contact numbers and ensure cargo is ready for loading and unloading at the agreed schedule.</li>
                    <li><strong>Documentation:</strong> Where required for commercial or cross-border shipments, customers are responsible for providing accurate commercial invoices, packing lists, or customs documentation.</li>
                    <li><strong>Order Changes &amp; Cancellations:</strong> Orders may be canceled or reassigned according to the active status options available in the app prior to driver dispatch or acceptance.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">4</span>
                    <h2>Driver &amp; Carrier Obligations</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>Valid Credentials:</strong> Drivers and transport partners must maintain valid driving licenses, commercial permits, vehicle registrations, and roadworthy trucks matching the specifications registered on Salasil.</li>
                    <li><strong>Safe Transport &amp; Timeliness:</strong> Drivers must handle cargo with professional care, follow applicable traffic and road safety regulations, and update shipment milestones promptly inside the app.</li>
                    <li><strong>Accurate Fleet Assignment:</strong> Drivers and fleet managers must only accept orders they have the verified truck capacity and availability to fulfill.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">5</span>
                    <h2>Prohibited Cargo &amp; Acceptable Use</h2>
                </div>
                <p>You agree not to use Salasil to transport illegal, stolen, restricted, hazardous, or undeclared dangerous goods, or any items prohibited by applicable local or international transport regulations. You also agree not to misuse the platform, attempt unauthorized access, scrape data, or impersonate another user or carrier.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">6</span>
                    <h2>Intellectual Property</h2>
                </div>
                <p>All trademarks, logos, app designs, software, and content within the Salasil platform are the exclusive property of Salasil Logistics or its licensors and may not be copied, modified, or redistributed without prior written permission.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">7</span>
                    <h2>Limitation of Liability</h2>
                </div>
                <p>Salasil provides a technology platform connecting shippers with drivers and transport carriers. While we verify registered accounts and strive to maintain reliable, uninterrupted service, Salasil is not liable for indirect, incidental, or consequential damages, delays caused by traffic, weather, customs inspections, force majeure events, or inaccurate shipment information provided by users.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">8</span>
                    <h2>Suspension, Termination &amp; Account Deletion</h2>
                </div>
                <p>Salasil reserves the right to suspend or terminate accounts that violate these Terms, submit falsified documents, or compromise platform safety. You may permanently delete your account at any time directly from <strong>Profile &rarr; Delete Account</strong> inside the app or by contacting support.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">9</span>
                    <h2>Updates &amp; Contact Information</h2>
                </div>
                <p>We may update these Terms of Service from time to time. Continued use of the Services following any update constitutes acceptance of the revised Terms.</p>
                <p>For questions regarding these Terms, contact us at <a href="mailto:{{ $supportEmail }}" style="color:var(--primary); font-weight:600; text-decoration:none;">{{ $supportEmail }}</a> or visit our <a href="{{ route('public.support') }}" style="color:var(--primary); font-weight:600; text-decoration:none;">Support Center</a>.</p>
            </div>
        </div>

        {{-- ARABIC CONTENT --}}
        <div data-lang="ar">
            <div class="section">
                <div class="section-heading">
                    <span class="section-num">1</span>
                    <h2>الموافقة على الشروط</h2>
                </div>
                <p>بتحميلك أو تسجيلك في تطبيق <strong>سلاسل للعملاء</strong> أو تطبيق <strong>سلاسل للسائقين</strong> أو استخدام موقعنا الإلكتروني، فإنك توافق على الالتزام بشروط الاستخدام هذه وبـ <a href="{{ route('public.privacy') }}" style="color:var(--primary); font-weight:600; text-decoration:none;">سياسة الخصوصية</a>. وإذا كنت تستخدم المنصة نيابةً عن شركة أو مؤسسة نقل، فإنك تقرّ بامتلاكك الصلاحية القانونية لإلزامها بهذه الشروط.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">2</span>
                    <h2>تسجيل الحساب والتحقق منه</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>الأهلية:</strong> يجب أن يكون عمر المستخدم 18 عاماً على الأقل ومؤهلاً قانونياً لإبرام العقود.</li>
                    <li><strong>دقة البيانات:</strong> يلتزم المستخدم بتقديم بيانات صحيحة وكاملة ومحدّثة أثناء التسجيل، وتحديث مستنداته عند تغيرها.</li>
                    <li><strong>المراجعة الإدارية:</strong> تخضع حسابات العملاء والسائقين الجدد للمراجعة والتحقق من قِبل الإدارة قبل التفعيل لضمان جودة الخدمة وسلامة النقل.</li>
                    <li><strong>أمان الحساب:</strong> يتحمل المستخدم مسؤولية الحفاظ على سرية بيانات الدخول وكافة الأنشطة التي تتم عبر حسابه.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">3</span>
                    <h2>حجز الشحنات والتزامات العميل</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>دقة مواصفات الشحنة:</strong> يلتزم العميل بإدخال تفاصيل دقيقة لموقعي التحميل والتسليم، ونوع وطبيعة البضاعة، والوزن بالطن، والأبعاد، ونوع وعدد الشاحنات المطلوبة.</li>
                    <li><strong>جاهزية التحميل والتسليم:</strong> يلتزم العميل بتوفير أرقام تواصل صحيحة لمسؤولي التحميل والاستلام وضمان جاهزية البضاعة في الموعد المحدد.</li>
                    <li><strong>مستندات الشحن:</strong> يتحمل العميل مسؤولية توفير الفواتير التجارية أو بوالص الشحن والمستندات الجمركية المطلوبة عند الحاجة.</li>
                    <li><strong>تعديل أو إلغاء الطلبات:</strong> يمكن للعميل إلغاء الطلب أو إدارة تعيين السائق وفق الخيارات المتاحة داخل التطبيق قبل قبول السائق أو بدء التنفيذ.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">4</span>
                    <h2>التزامات السائقين وشركات النقل</h2>
                </div>
                <ul class="clean-list">
                    <li><strong>صلاحية التراخيص:</strong> يلتزم السائقون وشركات النقل بالحفاظ على سريان رخص القيادة والتصاريح ودفاتر الشاحنات وصلاحية المركبات للعمل وفق المواصفات المسجلة.</li>
                    <li><strong>سلامة النقل وتحديث الحالة:</strong> يلتزم السائق بالمحافظة على سلامة البضاعة، والالتزام بقوانين السير والسلامة المرورية، وتحديث مراحل الرحلة داخل التطبيق بدقة وفي الوقت المناسب.</li>
                    <li><strong>الالتزام بالقدرة التشغيلية:</strong> يُشترط عدم قبول أي رحلة إلا عند توفر الشاحنة المناسبة والاستعداد الفعلي لتنفيذها.</li>
                </ul>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">5</span>
                    <h2>البضائع المحظورة والاستخدام المقبول</h2>
                </div>
                <p>يُحظر استخدام منصة سلاسل لنقل أي مواد غير قانونية أو مسروقة أو خطرة غير مصرّح بها أو محظورة بموجب أنظمة النقل المحلية أو الدولية. كما يُحظر إساءة استخدام المنصة أو محاولة الوصول غير المصرح به أو انتحال صفة أي مستخدم أو ناقل آخر.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">6</span>
                    <h2>الملكية الفكرية</h2>
                </div>
                <p>جميع العلامات التجارية والشعارات والتصاميم والبرمجيات والمحتوى داخل منصة سلاسل هي ملك حصري لشركة سلاسل للخدمات اللوجستية، ولا يجوز نسخها أو تعديلها أو إعادة توزيعها دون إذن خطي مسبق.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">7</span>
                    <h2>حدود المسؤولية</h2>
                </div>
                <p>توفر سلاسل منصة تقنية لربط العملاء بالسائقين وشركات النقل. ومع حرصنا على مراجعة الحسابات واستقرار الخدمة، لا تتحمل سلاسل المسؤولية عن الأضرار غير المباشرة أو التأخيرات الناتجة عن حركة المرور أو الأحوال الجوية أو إجراءات التفتيش الجمركي أو القوة القاهرة أو عدم دقة البيانات المقدمة من المستخدمين.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">8</span>
                    <h2>تعليق الحساب أو إنهاؤه أو حذفه</h2>
                </div>
                <p>تحتفظ سلاسل بالحق في تعليق أو إنهاء أي حساب يخالف هذه الشروط أو يقدم مستندات غير صحيحة. كما يمكن للمستخدم حذف حسابه نهائياً في أي وقت من داخل التطبيق عبر <strong>الملف الشخصي &larr; حذف الحساب</strong> أو عبر التواصل مع الدعم الفني.</p>
            </div>

            <div class="section">
                <div class="section-heading">
                    <span class="section-num">9</span>
                    <h2>التعديلات والتواصل</h2>
                </div>
                <p>يجوز لنا تحديث شروط الاستخدام من وقت لآخر، ويُعد استمرارك في استخدام الخدمة بعد التحديث موافقةً على الشروط المعدّلة.</p>
                <p>للاستفسارات، تواصل معنا عبر البريد الإلكتروني <a href="mailto:{{ $supportEmail }}" style="color:var(--primary); font-weight:600; text-decoration:none;" dir="ltr">{{ $supportEmail }}</a> أو قم بزيارة <a href="{{ route('public.support') }}" style="color:var(--primary); font-weight:600; text-decoration:none;">مركز الدعم الفني</a>.</p>
            </div>
        </div>
    </div>
@endsection
