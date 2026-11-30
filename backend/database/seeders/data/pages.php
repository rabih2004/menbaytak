<?php

/*
| Starting texts for the CMS pages (Admin → Content → Pages). They are drafts written from the
| product plan and must be reviewed by a lawyer before launch (Lebanon Law 81/2018); staff edit
| them in the admin, and the seeder never overwrites a page once it has been edited.
*/

$draftEn = '<p><em>Draft — under legal review. This text will be finalised before launch.</em></p>';
$draftAr = '<p><em>مسودة قيد المراجعة القانونية. سيُعتمد النص النهائي قبل الإطلاق.</em></p>';

return [

    'drive-with-us' => [
        'title' => ['en' => 'Drive with Men Baytak', 'ar' => 'اعمل سائقاً مع من بيتك'],
        'body' => [
            'en' => <<<'HTML'
<p>Deliver home-cooked meals in your neighbourhood, choose your own hours, and keep <strong>100% of every delivery fee and tip</strong>. You pay one monthly subscription — no commission on your trips.</p>
<h2>What you need</h2>
<ul>
<li>A smartphone (Android or iPhone) and a mobile number</li>
<li>A national ID or passport that has not expired</li>
<li>A motorcycle, car or bicycle — and a valid driving licence for motor vehicles</li>
<li>To be 18 or older</li>
</ul>
<h2>How to join</h2>
<ul>
<li><strong>Download the Men Baytak Driver app</strong> and sign in with your phone number.</li>
<li><strong>Add your details and vehicle:</strong> vehicle type, plate number and a photo of the vehicle.</li>
<li><strong>Verify your identity:</strong> scan your ID (front and back) or passport and take a live selfie. Your photos are stored privately and seen only by our verification team.</li>
<li><strong>Optional:</strong> upload a criminal-record certificate to earn the "Background checked" badge.</li>
<li><strong>Review:</strong> our team checks your file, usually within two working days, and tells you the result in the app.</li>
<li><strong>Go live:</strong> accept the driver code of conduct, activate your subscription, and switch online.</li>
</ul>
<h2>How you earn</h2>
<p>Job offers show the pickup and drop-off distance, the fee and whether cash must be collected before you accept. Your earnings, trips, tips and cash balance are always visible in the app.</p>
<p>Questions? Contact us from the app's support section.</p>
HTML,
            'ar' => <<<'HTML'
<p>وصّل وجبات البيت في منطقتك، اختر ساعات عملك بنفسك، واحتفظ <strong>بكامل رسوم التوصيل والبقشيش</strong>. تدفع اشتراكاً شهرياً واحداً، بلا عمولة على رحلاتك.</p>
<h2>ماذا تحتاج</h2>
<ul>
<li>هاتف ذكي (أندرويد أو آيفون) ورقم موبايل</li>
<li>هوية أو جواز سفر ساري المفعول</li>
<li>دراجة نارية أو سيارة أو دراجة هوائية، ورخصة قيادة سارية للمركبات الآلية</li>
<li>أن يكون عمرك 18 سنة أو أكثر</li>
</ul>
<h2>كيف تنضم</h2>
<ul>
<li><strong>حمّل تطبيق سائق من بيتك</strong> وسجّل الدخول برقم هاتفك.</li>
<li><strong>أدخل بياناتك ومركبتك:</strong> نوع المركبة ورقم اللوحة وصورة لها.</li>
<li><strong>وثّق هويتك:</strong> صوّر هويتك (الوجهين) أو جواز سفرك والتقط صورة شخصية مباشرة. تُحفظ صورك بشكل خاص ولا يراها إلا فريق التحقق.</li>
<li><strong>اختياري:</strong> ارفع إفادة السجل العدلي لتحصل على شارة "تم التحقق من السجل".</li>
<li><strong>المراجعة:</strong> يراجع فريقنا ملفك، عادةً خلال يومي عمل، ونبلغك بالنتيجة في التطبيق.</li>
<li><strong>ابدأ العمل:</strong> وافق على مدونة سلوك السائق، فعّل اشتراكك، وانتقل إلى وضع الاتصال.</li>
</ul>
<h2>كيف تربح</h2>
<p>يعرض كل طلب توصيل مسافة الاستلام والتسليم والأجرة، وما إذا كان عليك تحصيل مبلغ نقدي، قبل أن تقبله. أرباحك ورحلاتك والبقشيش ورصيدك النقدي ظاهرة دائماً في التطبيق.</p>
<p>لديك سؤال؟ تواصل معنا من قسم الدعم في التطبيق.</p>
HTML,
        ],
    ],

    'driver-code-of-conduct' => [
        'title' => ['en' => 'Driver code of conduct', 'ar' => 'مدونة سلوك السائق'],
        'body' => [
            'en' => $draftEn.<<<'HTML'
<p>Customers open their door to you and trust you with food cooked in someone's home. These rules keep that trust. You accept them before going online for the first time.</p>
<h2>Your account is yours alone</h2>
<ul>
<li>Only you may use your driver account. Never lend it or share your login.</li>
<li>We may ask for a live selfie when you go online. A mismatch suspends the account.</li>
<li>Keep your ID, licence and vehicle details up to date. Expired documents pause your account until you upload new ones.</li>
</ul>
<h2>Handling food</h2>
<ul>
<li>Carry orders in a clean, closed delivery bag. Keep hot and cold items apart where possible.</li>
<li>Never open a sealed bag or touch the food.</li>
<li>Collect the order with the order code shown in the kitchen app, and hand it over only with the customer's 4-digit PIN (or the doorstep photo for "leave at door").</li>
</ul>
<h2>Respect and safety</h2>
<ul>
<li>Be polite to cooks and customers. No harassment, discrimination or aggressive behaviour of any kind.</li>
<li>Obey traffic laws, wear a helmet on two wheels, and never use the phone while riding or driving.</li>
<li>Never drive under the influence of alcohol or drugs.</li>
<li>Use the in-app call and chat. Do not keep or use customers' or cooks' phone numbers or addresses for anything else.</li>
<li>In an emergency, use the SOS button in the app.</li>
</ul>
<h2>Cash</h2>
<ul>
<li>Collect exactly the amount shown in the app and give the correct change.</li>
<li>Settle the cash you hold through Whish, OMT or at our office before reaching your cash limit.</li>
</ul>
<h2>Ratings and enforcement</h2>
<p>Customers rate every delivery. If your rating or completion rate falls below the published thresholds you will receive a warning; if it does not improve, your account is suspended. Serious breaches — fraud, theft, violence, food tampering, account sharing — lead to immediate suspension.</p>
HTML,
            'ar' => $draftAr.<<<'HTML'
<p>يفتح الزبائن أبوابهم لك ويأتمنونك على طعام مطبوخ في بيت أحدهم. هذه القواعد تحفظ هذه الثقة، وتوافق عليها قبل أول اتصال لك بالتطبيق.</p>
<h2>حسابك لك وحدك</h2>
<ul>
<li>لا يستخدم حساب السائق إلا أنت. لا تُعِره ولا تشارك بيانات دخولك.</li>
<li>قد نطلب صورة شخصية مباشرة عند الاتصال. عدم التطابق يوقف الحساب.</li>
<li>حافظ على هويتك ورخصتك وبيانات مركبتك محدّثة. انتهاء الوثائق يوقف حسابك مؤقتاً حتى ترفع الجديدة.</li>
</ul>
<h2>التعامل مع الطعام</h2>
<ul>
<li>انقل الطلبات في حقيبة توصيل نظيفة ومغلقة، وافصل الساخن عن البارد قدر الإمكان.</li>
<li>لا تفتح كيساً مختوماً ولا تلمس الطعام أبداً.</li>
<li>استلم الطلب برمز الطلب الظاهر في تطبيق المطبخ، ولا تسلّمه إلا برمز الزبون المؤلف من 4 أرقام (أو صورة عند الباب في خيار "اتركه عند الباب").</li>
</ul>
<h2>الاحترام والسلامة</h2>
<ul>
<li>كن مهذباً مع الطبّاخين والزبائن. يُمنع أي تحرش أو تمييز أو سلوك عدواني.</li>
<li>التزم بقانون السير، وارتدِ الخوذة على الدراجة، ولا تستخدم الهاتف أثناء القيادة.</li>
<li>لا تقُد أبداً تحت تأثير الكحول أو المخدرات.</li>
<li>استخدم الاتصال والمحادثة داخل التطبيق. لا تحتفظ بأرقام أو عناوين الزبائن والطبّاخين ولا تستخدمها لأي غرض آخر.</li>
<li>في حالات الطوارئ استخدم زر الاستغاثة في التطبيق.</li>
</ul>
<h2>النقد</h2>
<ul>
<li>حصّل المبلغ الظاهر في التطبيق بالضبط وأعد الباقي الصحيح.</li>
<li>سدّد النقد الذي بحوزتك عبر Whish أو OMT أو في مكتبنا قبل بلوغ سقفك النقدي.</li>
</ul>
<h2>التقييمات والإجراءات</h2>
<p>يقيّم الزبائن كل توصيلة. إذا انخفض تقييمك أو نسبة إنجازك عن الحدود المعلنة تتلقى إنذاراً، وإذا لم يتحسن يُوقف حسابك. المخالفات الجسيمة، كالاحتيال والسرقة والعنف والعبث بالطعام ومشاركة الحساب، توقف الحساب فوراً.</p>
HTML,
        ],
    ],

    'food-safety-pledge' => [
        'title' => ['en' => 'Food-safety pledge', 'ar' => 'تعهد سلامة الغذاء'],
        'body' => [
            'en' => $draftEn.<<<'HTML'
<p>Every kitchen signs this pledge before it can sell. By signing, I commit to the following:</p>
<ul>
<li>I cook in a clean kitchen, wash my hands before handling food, and keep pets out of the cooking area.</li>
<li>I store raw and cooked food apart, keep perishable food refrigerated, and never sell food past its safe time.</li>
<li>I list every allergen in each dish truthfully and keep the dish description accurate.</li>
<li>I pack orders in clean, food-safe containers and close every bag with the tamper-evident seal.</li>
<li>I do not cook or pack food when I am ill.</li>
<li>I accept kitchen inspections (by photos or a visit) and follow any home-food permits or health rules that apply to me.</li>
<li>I understand that a food-safety report pauses my kitchen until it is reviewed, and that serious breaches end my account.</li>
</ul>
HTML,
            'ar' => $draftAr.<<<'HTML'
<p>يوقّع كل مطبخ هذا التعهد قبل أن يبدأ البيع. بتوقيعي ألتزم بما يلي:</p>
<ul>
<li>أطبخ في مطبخ نظيف، وأغسل يديّ قبل لمس الطعام، وأُبقي الحيوانات الأليفة خارج مكان الطبخ.</li>
<li>أحفظ الطعام النيء بعيداً عن المطبوخ، وأبرّد الأطعمة القابلة للتلف، ولا أبيع طعاماً تجاوز وقته الآمن.</li>
<li>أذكر كل مسببات الحساسية في كل طبق بصدق، وأحافظ على وصف الطبق دقيقاً.</li>
<li>أغلّف الطلبات في عبوات نظيفة صالحة للطعام، وأغلق كل كيس بالختم الذي يُظهر أي عبث.</li>
<li>لا أطبخ ولا أغلّف الطعام وأنا مريض.</li>
<li>أقبل التفتيش على المطبخ (بالصور أو بزيارة)، وألتزم بأي تراخيص أو شروط صحية تنطبق على الطبخ المنزلي.</li>
<li>أعلم أن أي بلاغ عن سلامة الغذاء يوقف مطبخي مؤقتاً حتى تتم مراجعته، وأن المخالفات الجسيمة تنهي حسابي.</li>
</ul>
HTML,
        ],
    ],

    'privacy' => [
        'title' => ['en' => 'Privacy policy', 'ar' => 'سياسة الخصوصية'],
        'body' => [
            'en' => $draftEn.<<<'HTML'
<p>Men Baytak connects customers, home cooks and drivers. This policy explains what we collect, why, and the choices you have.</p>
<h2>What we collect</h2>
<ul>
<li><strong>Account:</strong> your name, phone number, email (if you sign in with Google or Apple) and language.</li>
<li><strong>Orders:</strong> delivery addresses and map pins, order contents, payments, ratings and support messages.</li>
<li><strong>Cooks and drivers:</strong> identity documents, a selfie for identity checks, vehicle details and, for drivers, location while online.</li>
<li><strong>Device:</strong> device type, app version, push-notification token and IP address, for security and to deliver notifications.</li>
</ul>
<h2>How we use it</h2>
<ul>
<li>To take, prepare, deliver and support your orders.</li>
<li>To verify cooks and drivers and keep the platform safe, including fraud prevention.</li>
<li>To send order updates and, if you agree, offers.</li>
<li>To meet legal, tax and accounting obligations.</li>
</ul>
<h2>Who sees what</h2>
<ul>
<li>The kitchen sees your first name, order and delivery area. The driver sees your exact address only after picking up your order.</li>
<li>You see the driver's first name, photo, vehicle and plate. Phone numbers are masked in calls and chat.</li>
<li>Identity documents are visible only to our verification staff, through short-lived links, and every view is logged.</li>
<li>We use service providers for maps, notifications, SMS, identity checks, payments and hosting. They process data only on our instructions.</li>
</ul>
<h2>Location</h2>
<p>Drivers' location is collected only while they are online and shared with a customer only during that customer's active delivery. Trip trails are deleted after 90 days unless needed for an open dispute.</p>
<h2>How long we keep data</h2>
<p>We keep data while your account is active and as long as the law or open disputes require. Documents of rejected applicants are deleted after a fixed period.</p>
<h2>Your rights</h2>
<p>You can see and update your details in the app, sign out other devices, and delete your account from Account settings at any time. To ask for a copy of your data or to raise a concern, contact support.</p>
HTML,
            'ar' => $draftAr.<<<'HTML'
<p>تربط من بيتك بين الزبائن والطبّاخين المنزليين والسائقين. توضح هذه السياسة ما نجمعه ولماذا، والخيارات المتاحة لك.</p>
<h2>ما الذي نجمعه</h2>
<ul>
<li><strong>الحساب:</strong> اسمك ورقم هاتفك وبريدك الإلكتروني (عند الدخول بحساب Google أو Apple) ولغتك.</li>
<li><strong>الطلبات:</strong> عناوين التوصيل ونقاطها على الخريطة، ومحتوى الطلبات، والمدفوعات، والتقييمات، ورسائل الدعم.</li>
<li><strong>الطبّاخون والسائقون:</strong> وثائق الهوية، وصورة شخصية للتحقق، وبيانات المركبة، وموقع السائق أثناء الاتصال.</li>
<li><strong>الجهاز:</strong> نوع الجهاز وإصدار التطبيق ورمز الإشعارات وعنوان IP، لأغراض الأمان وإيصال الإشعارات.</li>
</ul>
<h2>كيف نستخدمها</h2>
<ul>
<li>لاستلام طلباتك وتحضيرها وتوصيلها ودعمها.</li>
<li>للتحقق من الطبّاخين والسائقين وحماية المنصة، بما في ذلك منع الاحتيال.</li>
<li>لإرسال تحديثات الطلبات، والعروض إذا وافقت على ذلك.</li>
<li>للالتزام بالموجبات القانونية والضريبية والمحاسبية.</li>
</ul>
<h2>من يرى ماذا</h2>
<ul>
<li>يرى المطبخ اسمك الأول وطلبك ومنطقة التوصيل. ولا يرى السائق عنوانك الدقيق إلا بعد استلام طلبك.</li>
<li>ترى أنت اسم السائق الأول وصورته ومركبته ورقم لوحته. وتبقى أرقام الهواتف مخفية في الاتصال والمحادثة.</li>
<li>لا يطّلع على وثائق الهوية إلا فريق التحقق، عبر روابط قصيرة الصلاحية، ويُسجَّل كل اطلاع.</li>
<li>نستعين بمزوّدي خدمات للخرائط والإشعارات والرسائل والتحقق من الهوية والدفع والاستضافة، ولا يعالجون البيانات إلا وفق تعليماتنا.</li>
</ul>
<h2>الموقع</h2>
<p>لا يُجمع موقع السائق إلا أثناء اتصاله، ولا يُشارك مع الزبون إلا خلال توصيل طلبه الجاري. تُحذف مسارات الرحلات بعد 90 يوماً ما لم تكن مرتبطة بنزاع مفتوح.</p>
<h2>مدة الاحتفاظ بالبيانات</h2>
<p>نحتفظ بالبيانات ما دام حسابك فعّالاً، وللمدة التي يفرضها القانون أو النزاعات المفتوحة. وتُحذف وثائق المتقدمين المرفوضين بعد مدة محددة.</p>
<h2>حقوقك</h2>
<p>يمكنك الاطلاع على بياناتك وتعديلها في التطبيق، وتسجيل الخروج من الأجهزة الأخرى، وحذف حسابك من إعدادات الحساب في أي وقت. لطلب نسخة من بياناتك أو لتقديم شكوى، تواصل مع الدعم.</p>
HTML,
        ],
    ],

    'terms-customer' => [
        'title' => ['en' => 'Terms for customers', 'ar' => 'شروط الاستخدام للزبائن'],
        'body' => [
            'en' => $draftEn.<<<'HTML'
<h2>The service</h2>
<p>Men Baytak is a marketplace. Each meal is cooked and sold by an independent home kitchen and delivered by an independent driver or by the kitchen itself. We run the platform, payments and support.</p>
<h2>Orders and prices</h2>
<ul>
<li>Prices are in US dollars; amounts in Lebanese pounds are shown for reference at the rate displayed at checkout.</li>
<li>Your total shows the food, the delivery fee, any discount and any tip before you confirm.</li>
<li>One order comes from one kitchen. Scheduled orders are prepared for the time you chose.</li>
</ul>
<h2>Cancellations and refunds</h2>
<ul>
<li>You can cancel for free until the kitchen accepts your order. After that, contact support from the order page.</li>
<li>If something is wrong with your order, report it from the order page with a photo within the time shown. Approved refunds go to your wallet instantly or back to your original payment method.</li>
</ul>
<h2>Delivery</h2>
<p>Give the driver your 4-digit PIN only when you receive your order. Make sure your address pin and directions are accurate; a failed delivery caused by wrong details may not be refunded.</p>
<h2>Allergies</h2>
<p>Kitchens list the allergens in each dish, but home kitchens may handle many ingredients. If you have a severe allergy, message the cook in the order notes before ordering.</p>
<h2>Reviews</h2>
<p>You can rate an order once, within 7 days of delivery. Reviews must be honest and respectful; reviews that break the rules are hidden, never edited.</p>
<h2>Your account</h2>
<p>Keep your phone secure. You can delete your account at any time from the app.</p>
HTML,
            'ar' => $draftAr.<<<'HTML'
<h2>الخدمة</h2>
<p>من بيتك سوق إلكتروني. كل وجبة يطبخها ويبيعها مطبخ منزلي مستقل، ويوصلها سائق مستقل أو المطبخ نفسه. ونحن نشغّل المنصة والمدفوعات والدعم.</p>
<h2>الطلبات والأسعار</h2>
<ul>
<li>الأسعار بالدولار الأميركي، وتُعرض المبالغ بالليرة اللبنانية للاطلاع وفق السعر الظاهر عند الدفع.</li>
<li>يُظهر لك المجموع ثمن الطعام ورسوم التوصيل وأي خصم وأي بقشيش قبل التأكيد.</li>
<li>الطلب الواحد من مطبخ واحد. وتُحضَّر الطلبات المجدولة للموعد الذي اخترته.</li>
</ul>
<h2>الإلغاء والاسترداد</h2>
<ul>
<li>يمكنك الإلغاء مجاناً حتى يقبل المطبخ طلبك. بعد ذلك تواصل مع الدعم من صفحة الطلب.</li>
<li>إذا كانت هناك مشكلة في طلبك، أبلغ عنها من صفحة الطلب مع صورة ضمن المهلة الظاهرة. يُعاد المبلغ المعتمد إلى محفظتك فوراً أو إلى وسيلة الدفع الأصلية.</li>
</ul>
<h2>التوصيل</h2>
<p>لا تعطِ السائق رمزك المؤلف من 4 أرقام إلا عند استلام طلبك. تأكد من دقة موقعك على الخريطة والإرشادات، فقد لا يُسترد ثمن توصيل فشل بسبب معلومات خاطئة.</p>
<h2>الحساسية</h2>
<p>تذكر المطابخ مسببات الحساسية في كل طبق، لكن المطابخ المنزلية قد تتعامل مع مكونات كثيرة. إذا كانت لديك حساسية شديدة، راسل الطبّاخ في ملاحظات الطلب قبل الطلب.</p>
<h2>التقييمات</h2>
<p>يمكنك تقييم الطلب مرة واحدة خلال 7 أيام من التوصيل. يجب أن تكون التقييمات صادقة ومحترمة، وتُخفى التقييمات المخالفة ولا تُعدَّل أبداً.</p>
<h2>حسابك</h2>
<p>حافظ على أمان هاتفك. ويمكنك حذف حسابك في أي وقت من التطبيق.</p>
HTML,
        ],
    ],

    'terms-kitchen' => [
        'title' => ['en' => 'Terms for kitchens', 'ar' => 'شروط الاستخدام للمطابخ'],
        'body' => [
            'en' => $draftEn.<<<'HTML'
<h2>Your store</h2>
<p>You sell your own food through Men Baytak as an independent seller. You are responsible for your menu, prices, descriptions, allergen information, capacity and the food itself.</p>
<h2>Verification</h2>
<p>Before selling, you verify your identity, add photos of your kitchen and sign the food-safety pledge. We may inspect your kitchen by photos or a visit.</p>
<h2>Subscription</h2>
<ul>
<li>You pay a monthly subscription for your plan, on the web dashboard or offline (cash, OMT, bank). There is no in-app purchase.</li>
<li>If a payment is missed, a grace period applies; after it, your store is hidden until you pay. Your data is kept.</li>
</ul>
<h2>Orders and payouts</h2>
<ul>
<li>Accept or reject new orders quickly; unanswered orders are rejected automatically.</li>
<li>Your share of each order is recorded in your statement and paid out weekly by Whish or bank transfer.</li>
<li>Refunds caused by the kitchen (missing items, quality issues) may be deducted from your payouts.</li>
</ul>
<h2>Conduct</h2>
<p>Follow the food-safety pledge. A food-safety report pauses your store until it is reviewed. Fake reviews, misleading listings or contacting customers outside the platform may lead to suspension.</p>
HTML,
            'ar' => $draftAr.<<<'HTML'
<h2>متجرك</h2>
<p>تبيع طعامك عبر من بيتك كبائع مستقل، وأنت مسؤول عن قائمتك وأسعارك وأوصافك ومعلومات مسببات الحساسية وطاقتك اليومية والطعام نفسه.</p>
<h2>التحقق</h2>
<p>قبل البيع، توثّق هويتك، وتضيف صوراً لمطبخك، وتوقّع تعهد سلامة الغذاء. وقد نتفقد مطبخك بالصور أو بزيارة.</p>
<h2>الاشتراك</h2>
<ul>
<li>تدفع اشتراكاً شهرياً لباقتك، عبر لوحة التحكم على الموقع أو خارجها (نقداً أو OMT أو تحويل مصرفي). لا يوجد شراء داخل التطبيق.</li>
<li>إذا فاتتك دفعة، تُمنح مهلة سماح، وبعدها يُخفى متجرك حتى تدفع، مع الاحتفاظ ببياناتك.</li>
</ul>
<h2>الطلبات والمستحقات</h2>
<ul>
<li>اقبل الطلبات الجديدة أو ارفضها بسرعة، فالطلبات التي لا يُرد عليها تُرفض تلقائياً.</li>
<li>تُسجَّل حصتك من كل طلب في كشف حسابك وتُدفع أسبوعياً عبر Whish أو تحويل مصرفي.</li>
<li>قد تُقتطع من مستحقاتك المبالغ المستردة بسبب المطبخ (أصناف ناقصة أو مشاكل في الجودة).</li>
</ul>
<h2>السلوك</h2>
<p>التزم بتعهد سلامة الغذاء. أي بلاغ عن سلامة الغذاء يوقف متجرك مؤقتاً حتى تتم مراجعته. التقييمات المزيفة أو الأوصاف المضللة أو التواصل مع الزبائن خارج المنصة قد تؤدي إلى إيقاف الحساب.</p>
HTML,
        ],
    ],

    'terms-driver' => [
        'title' => ['en' => 'Terms for drivers', 'ar' => 'شروط الاستخدام للسائقين'],
        'body' => [
            'en' => $draftEn.<<<'HTML'
<h2>Independent work</h2>
<p>You deliver through Men Baytak as an independent driver. You choose when to go online and which jobs to accept, and you are responsible for your vehicle, insurance, licence and fuel.</p>
<h2>Verification</h2>
<p>You must pass identity verification (ID or passport and a live selfie) and an admin review before receiving jobs, and keep your documents valid. Random selfie checks may be requested when you go online.</p>
<h2>Subscription and earnings</h2>
<ul>
<li>You pay a monthly subscription outside the app stores and keep 100% of delivery fees and tips.</li>
<li>Cash collected from customers is recorded against your balance. Above your cash limit, you stop receiving cash orders until you settle.</li>
</ul>
<h2>Conduct</h2>
<p>You follow the driver code of conduct. Low ratings or completion lead to a warning and then suspension; serious breaches lead to immediate suspension.</p>
<h2>Location</h2>
<p>The app collects your location only while you are online, to offer you jobs and show customers their delivery. You can go offline at any time.</p>
HTML,
            'ar' => $draftAr.<<<'HTML'
<h2>عمل مستقل</h2>
<p>توصل عبر من بيتك كسائق مستقل. تختار متى تتصل وأي طلبات تقبل، وأنت مسؤول عن مركبتك وتأمينها ورخصتك ووقودك.</p>
<h2>التحقق</h2>
<p>يجب أن تجتاز التحقق من الهوية (هوية أو جواز سفر وصورة شخصية مباشرة) ومراجعة الإدارة قبل تلقي الطلبات، وأن تحافظ على وثائقك سارية. وقد تُطلب منك صورة شخصية عشوائية عند الاتصال.</p>
<h2>الاشتراك والأرباح</h2>
<ul>
<li>تدفع اشتراكاً شهرياً خارج متاجر التطبيقات، وتحتفظ بكامل رسوم التوصيل والبقشيش.</li>
<li>يُسجَّل النقد الذي تحصّله من الزبائن على رصيدك. وعند تجاوز سقفك النقدي تتوقف عنك الطلبات النقدية حتى تسدّد.</li>
</ul>
<h2>السلوك</h2>
<p>تلتزم بمدونة سلوك السائق. يؤدي انخفاض التقييم أو نسبة الإنجاز إلى إنذار ثم إيقاف، وتؤدي المخالفات الجسيمة إلى إيقاف فوري.</p>
<h2>الموقع</h2>
<p>لا يجمع التطبيق موقعك إلا أثناء اتصالك، لعرض الطلبات عليك وإظهار التوصيل للزبائن. ويمكنك قطع الاتصال في أي وقت.</p>
HTML,
        ],
    ],

    'kyc-consent' => [
        'title' => ['en' => 'Consent for ID and selfie processing', 'ar' => 'الموافقة على معالجة الهوية والصورة الشخصية'],
        'body' => [
            'en' => $draftEn.<<<'HTML'
<p>To keep customers safe, every cook and driver verifies their identity. By continuing, you agree that:</p>
<ul>
<li>We collect images of your ID or passport and a live selfie, and read the text on your document (name, number, expiry).</li>
<li>An identity-verification provider may compare your selfie with your document photo and check that the selfie is live. It processes these images only for this check.</li>
<li>Your images are stored in private, encrypted storage and viewed only by our verification staff; every view is logged.</li>
<li>If your application is rejected, your documents are deleted after a fixed period. While your account is active, we keep them as long as the law and disputes require.</li>
<li>You can withdraw this consent by deleting your account, but you cannot sell or deliver without verification.</li>
</ul>
HTML,
            'ar' => $draftAr.<<<'HTML'
<p>حفاظاً على سلامة الزبائن، يوثّق كل طبّاخ وسائق هويته. بالمتابعة توافق على ما يلي:</p>
<ul>
<li>نجمع صور هويتك أو جواز سفرك وصورة شخصية مباشرة، ونقرأ النص المدوّن في وثيقتك (الاسم والرقم وتاريخ الانتهاء).</li>
<li>قد يقارن مزوّد خدمة تحقق من الهوية صورتك الشخصية بصورة الوثيقة ويتأكد من أنها ملتقطة مباشرة، ولا يعالج هذه الصور إلا لهذا الغرض.</li>
<li>تُحفظ صورك في مساحة تخزين خاصة ومشفّرة، ولا يطّلع عليها إلا فريق التحقق، ويُسجَّل كل اطلاع.</li>
<li>إذا رُفض طلبك، تُحذف وثائقك بعد مدة محددة. وما دام حسابك فعّالاً نحتفظ بها للمدة التي يفرضها القانون والنزاعات.</li>
<li>يمكنك سحب هذه الموافقة بحذف حسابك، لكن لا يمكنك البيع أو التوصيل دون تحقق.</li>
</ul>
HTML,
        ],
    ],
];
