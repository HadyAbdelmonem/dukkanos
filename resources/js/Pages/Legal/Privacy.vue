<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import LegalFooter from "../../Components/LegalFooter.vue";

// Privacy policy (18 Dec 2026). Public page, same shell as the terms.
// Arabic-first content, so the article sets its own dir.
const updated = "18 ديسمبر 2026";

function goBack(): void {
    if (window.history.length > 1) {
        window.history.back();
    } else {
        router.visit("/login");
    }
}
</script>

<template>
    <Head :title="$t('app.footer.privacy')" />

    <div dir="rtl" class="min-h-screen bg-slate-100 px-4 py-6 sm:py-10">
        <div class="mx-auto w-full max-w-3xl">
            <div class="mb-4 flex items-center justify-between gap-3">
                <Link href="/login" class="flex items-center gap-2 text-slate-700">
                    <span
                        class="grid h-8 w-8 place-items-center rounded-lg bg-[#63bce6] text-sm font-extrabold text-[#0b1521]"
                    >
                        D
                    </span>
                    <span class="text-sm font-bold">دكان</span>
                </Link>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    @click="goBack"
                >
                    رجوع
                </button>
            </div>

            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-9">
                <h1 class="text-2xl font-bold text-slate-900 sm:text-3xl">سياسة الخصوصية</h1>
                <p class="mt-2 text-xs font-semibold text-slate-500">آخر تحديث: {{ updated }}</p>

                <p class="mt-5 rounded-xl bg-slate-50 p-4 text-sm leading-7 text-slate-700">
                    هذه السياسة تشرح أي بيانات نجمعها في «دكان»، ولماذا، ومن يراها، وكيف نحفظها،
                    وما تستطيع فعله بشأنها. تُقدَّم الخدمة من
                    <span class="rounded bg-amber-100 px-1 font-semibold text-amber-900">[الاسم التجاري المسجّل]</span>
                    («نحن»)، وللتواصل بشأن الخصوصية:
                    <a href="mailto:DukkanOS2027@gmail.com" dir="ltr" class="font-semibold text-slate-900 underline">DukkanOS2027@gmail.com</a>.
                </p>

                <div class="mt-8 flex flex-col gap-8">
                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">١. ما الذي نجمعه</h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>
                                    <span class="font-semibold text-slate-900">بيانات الحساب:</span>
                                    الاسم، البريد الإلكتروني، كلمة المرور محفوظة بصيغة مشفّرة لا يمكن
                                    قراءتها، ورمز التحقق المؤقت المرسل إلى بريدك.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">بيانات المحل:</span>
                                    اسم المحل والنشاط والعملة والمنطقة الزمنية وإعدادات الضريبة
                                    والفروع والاشتراك.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">البيانات التشغيلية التي تدخلها:</span>
                                    المنتجات والأسعار والمخزون والمبيعات والمشتريات والمصروفات
                                    والقيود، وبيانات عملائك ومورديك (الأسماء وأرقام الهواتف
                                    والبريد والأرصدة والمستحقات)، وبيانات موظفيك وأدوارهم.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">بيانات تقنية:</span>
                                    عنوان IP، نوع الجهاز والمتصفح، وقت الدخول والخروج، وسجل
                                    الأجهزة — لأغراض الأمان ومنع الدخول غير المصرح به — إضافة إلى
                                    سجل النشاط داخل النظام (من عدّل ماذا ومتى).
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">بيانات لا نجمعها:</span>
                                    لا نخزّن أرقام بطاقات الدفع داخل النظام؛ الدفع يتم بالاتفاق
                                    المباشر معك خارج النظام.
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">٢. لماذا نجمعها</h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>لتشغيل الخدمة وتقديم وظائفها التي طلبتها (فواتير، مخزون، تقارير، قيود).</li>
                                <li>لتأمين الحساب: التحقق من البريد، حماية الدخول، وكشف الاستخدام المشبوه.</li>
                                <li>لتقديم الدعم الفني عند تواصلك معنا.</li>
                                <li>لإدارة الاشتراك والتفعيل والفوترة، وإرسال تنبيهات انتهاء التجربة أو الاشتراك.</li>
                                <li>للوفاء بالتزامات قانونية أو الاستجابة لطلب قضائي ملزم.</li>
                                <li>لتطوير الخدمة عبر إحصاءات مجمّعة لا تُظهر بيانات محل بعينه.</li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">
                            ٣. من المتحكم ومن المعالج
                        </h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>
                                    <span class="font-semibold text-slate-900">بيانات عملائك ومورديك:</span>
                                    أنت — مالك المحل — المتحكم فيها، لأنك من يجمعها ويحدد الغرض منها.
                                    نحن معالج بالنيابة عنك، ونستخدمها فقط لتشغيل النظام بحسب
                                    تعليماتك.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">بيانات حسابك ومحلّك واشتراكك:</span>
                                    نحن المتحكم فيها، لأنها لازمة لإدارتك كعميل عندنا.
                                </li>
                                <li>
                                    إذا وصلك طلب من أحد عملائك بخصوص بياناته، وجّهه إليه أولًا؛ فهو
                                    المتحكم فيها. ونساعدك في تنفيذه عند الحاجة.
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">٤. من يرى ماذا</h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>
                                    <span class="font-semibold text-slate-900">أنت وموظفوك:</span>
                                    بحسب الصلاحيات التي تمنحها لكل دور. أنت من يحدد من يرى الأرباح
                                    أو التكاليف أو بيانات العملاء.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">مالك المنصة:</span>
                                    يصل إلى بيانات الحساب والمحل للدعم الفني أو للفوترة أو لسبب
                                    قانوني ملزم فقط، وبالحد الأدنى اللازم، ويُسجَّل هذا الوصول في
                                    سجل النشاط.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">الجهات الرسمية:</span>
                                    عند وجود طلب قانوني ملزم فقط.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">ما لا نفعله:</span>
                                    لا نبيع بياناتك، ولا نشاركها مع جهات إعلانية أو وسطاء بيانات،
                                    ولا نستخدم بيانات عملائك لأي غرض تسويقي.
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">
                            ٥. أطراف ثالثة نستخدمها
                        </h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <p>
                                نستخدم عددًا محدودًا من مقدمي الخدمة لتشغيل النظام، وكلهم يرون
                                البيانات بالقدر اللازم لتأدية خدمتهم فقط، وملتزمون بعدم استخدامها
                                لغير ذلك:
                            </p>
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>
                                    <span class="font-semibold text-slate-900">مزود الاستضافة</span>
                                    (alwaysdata): يستضيف الخادم وقاعدة البيانات، أي أنه يحفظ بيانات
                                    المحل فعليًا.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">مزود البريد الإلكتروني</span>
                                    (Google — حساب بريد مخصص للخدمة): يرسل رسائل التحقق من البريد
                                    وتنبيهات التجربة والاشتراك، ويرى بريدك واسمك ومحتوى هذه الرسائل.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">Cloudflare</span>:
                                    يقع أمام الموقع لتأمين الاتصال وتسريعه، ويمر عبره عنوان IP
                                    وبيانات الطلب التقنية.
                                </li>
                            </ul>
                            <p>
                                لا نشارك بياناتك مع أي طرف آخر لأغراض تسويقية، ولا نبيعها. وإذا
                                أضفنا مزودًا جديدًا يمس بياناتك جوهريًا سنحدّث هذه السياسة.
                            </p>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">
                            ٦. أين تُخزَّن وكيف تُحمى
                        </h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>
                                    تُخزَّن البيانات على خوادم استضافة مشتركة داخل الاتحاد الأوروبي
                                    (فرنسا)، ويتم الوصول إليها عبر اتصال مشفّر HTTPS.
                                </li>
                                <li>كلمات المرور تُحفظ مشفّرة (hash) ولا يمكن لأحد — بما فينا نحن — قراءتها أو استرجاعها.</li>
                                <li>
                                    الوصول إلى قاعدة البيانات مقصور على مالك المنصة عبر مفاتيح
                                    دخول محفوظة، مع صلاحيات محدودة لكل مستخدم داخل النظام.
                                </li>
                                <li>
                                    نأخذ نسخًا احتياطية يومية لقاعدة البيانات والبرنامج، محفوظة
                                    لمدة سبعة أيام، ومحمية بنفس مستوى الحماية.
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">
                            ٧. الكوكيز والتخزين المحلي
                        </h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <p>نستخدم عددًا محدودًا من الكوكيز، وكلها لأغراض تشغيلية:</p>
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>
                                    <span class="font-semibold text-slate-900">كوكي الجلسة:</span>
                                    ليبقى دخولك قائمًا أثناء التنقل بين الصفحات.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">كوكي الحماية من الطلبات المزيفة (CSRF):</span>
                                    لحماية النماذج من إرسال غير مصرح به.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">كوكي «تذكّرني»:</span>
                                    إذا اخترته، ليتذكر الجهاز عند العودة.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">كوكي المظهر:</span>
                                    ليحفظ اختيارك بين الوضع الليلي والنهاري.
                                </li>
                            </ul>
                            <p>
                                لا نستخدم كوكيز إعلانية ولا أدوات تتبّع لجهات خارجية، ولا نتبعك
                                في مواقع أخرى. يمكنك حذف الكوكيز من متصفحك في أي وقت، لكن حذف كوكي
                                الجلسة سيخرجك من الحساب.
                            </p>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">٨. مدة الاحتفاظ</h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>
                                    بيانات الحساب والمحل: طوال مدة الاشتراك، ثم ثلاثون يومًا بعد
                                    الإلغاء أو التعليق، وبعدها تُحذف نهائيًا بعد تحذير على البريد
                                    المسجّل.
                                </li>
                                <li>رموز التحقق: ثلاثون دقيقة ثم تنتهي صلاحيتها.</li>
                                <li>سجلات الدخول والأجهزة: تُحفظ لأغراض الأمان ثم تُحذف مع الحساب.</li>
                                <li>سجل النشاط داخل النظام: جزء من بيانات المحل ويُحذف معها.</li>
                                <li>النسخ الاحتياطية: سبعة أيام ثم تُستبدل بنسخ أحدث.</li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">
                            ٩. حقوقك كمالك حساب
                        </h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>
                                    <span class="font-semibold text-slate-900">الاطلاع والتصدير:</span>
                                    ترى بياناتك داخل النظام وتصدّرها في أي وقت بصيغ CSV وExcel وPDF.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">التصحيح:</span>
                                    تعدّل بيانات حسابك ومحلّك مباشرة، أو تطلب منا تصحيح ما لا تستطيع
                                    تعديله.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">الحذف:</span>
                                    تطلب حذف حسابك وبياناته.
                                </li>
                                <li>
                                    <span class="font-semibold text-slate-900">الاعتراض والشكوى:</span>
                                    تعترض على معالجة معينة أو تقدّم شكوى.
                                </li>
                            </ul>
                            <p>
                                <span class="font-semibold text-slate-900">لطلب التصدير أو الحذف:</span>
                                راسلنا على
                                <a
                                    href="mailto:DukkanOS2027@gmail.com"
                                    dir="ltr"
                                    class="font-semibold text-slate-900 underline"
                                >
                                    DukkanOS2027@gmail.com
                                </a>
                                من البريد المسجّل في الحساب، واذكر اسم المحل. نتحقق من ملكيتك
                                للحساب أولًا لحمايتك، ثم نرسل لك نسخة كاملة من بياناتك أو ننفّذ
                                الحذف، ونؤكد لك بالبريد عند الانتهاء. المدة القصوى للرد ثلاثون يومًا.
                            </p>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">
                            ١٠. إذا وقع اختراق للبيانات
                        </h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <p>
                                لا يوجد نظام آمن بنسبة مئة في المئة. إذا وقع اختراق يمس بياناتك،
                                نبلغك دون تأخير غير مبرر على البريد المسجّل، ونوضح ما نعرفه: ماذا
                                حدث، وما البيانات المتأثرة، وما فعلناه لوقف الاختراق، وما ننصحك به
                                لحماية حسابك. ونبلغ الجهات المختصة عند وجوب ذلك قانونًا.
                            </p>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">
                            ١١. الأمان بكلمات بسيطة
                        </h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>استخدم كلمة مرور طويلة لا تستخدمها في مواقع أخرى.</li>
                                <li>لا تشارك كلمة المرور أو رمز التحقق مع أي شخص، ولو ادّعى أنه من الدعم.</li>
                                <li>امنح كل موظف حسابه الخاص بأقل صلاحية تكفيه، ولا تستخدم حسابًا مشتركًا.</li>
                                <li>احذف وصول أي موظف ينهي عمله في نفس اليوم.</li>
                                <li>أبلغنا فورًا على بريد الدعم عند أي شك في دخول غير مصرح به.</li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">
                            ١٢. التغييرات على هذه السياسة
                        </h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <p>
                                قد نحدّث هذه السياسة عند تغيّر الخدمة أو القانون. ننشر النسخة
                                الجديدة هنا مع تاريخ التحديث، ونرسل إشعارًا على بريد الحساب قبل أي
                                تغيير جوهري يمس ما نجمعه أو مع من نشاركه.
                            </p>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">١٣. التواصل</h2>
                        <div class="mt-2 flex flex-col gap-3 text-sm leading-7 text-slate-700">
                            <p>لأي سؤال أو طلب بخصوص بياناتك:</p>
                            <ul class="list-disc space-y-1.5 ps-5">
                                <li>
                                    البريد الإلكتروني:
                                    <a
                                        href="mailto:DukkanOS2027@gmail.com"
                                        dir="ltr"
                                        class="font-semibold text-slate-900 underline"
                                    >
                                        DukkanOS2027@gmail.com
                                    </a>
                                </li>
                                <li>
                                    مقدم الخدمة:
                                    <span class="rounded bg-amber-100 px-1 font-semibold text-amber-900">[الاسم التجاري المسجّل]</span>
                                </li>
                                <li>
                                    العنوان:
                                    <span class="rounded bg-amber-100 px-1 font-semibold text-amber-900">[العنوان]</span>
                                </li>
                                <li>
                                    الهاتف:
                                    <span class="rounded bg-amber-100 px-1 font-semibold text-amber-900">[رقم الهاتف]</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>

                <div class="mt-8 border-t border-slate-200 pt-5">
                    <Link
                        href="/terms"
                        class="text-sm font-semibold text-slate-900 underline decoration-slate-300 underline-offset-2"
                    >
                        اقرأ أيضًا: شروط الاستخدام
                    </Link>
                </div>
            </article>

            <LegalFooter />
        </div>
    </div>
</template>
