<footer class="mt-12 border-t border-neutral-200 bg-neutral-0 pb-20 md:pb-0">
    <div class="dk-container py-10">
        <div class="grid grid-cols-1 gap-8 md:grid-cols-2 lg:grid-cols-4">
            <div class="space-y-3">
                <a href="{{ route('home') }}" class="inline-flex no-underline" aria-label="{{ config('app.brand.fa') }}، صفحه اصلی">
                    <x-ui.logo />
                </a>
                <p class="m-0 max-w-xs text-sm leading-relaxed text-neutral-600">
                    بازار تخصصی مصالح ساختمانی، پارکت و دکوراسیون با قیمت‌گذاری شفاف بر اساس سطح کاربری و پیگیری ارسال تأمین‌کنندگان.
                </p>
            </div>

            <div>
                <h2 class="m-0 mb-3 text-sm font-bold text-neutral-900">خرید و کاتالوگ</h2>
                <ul class="m-0 list-none space-y-2 p-0 text-sm">
                    <li><a href="{{ route('home') }}" class="text-neutral-600 no-underline hover:text-brand-700">صفحه اصلی</a></li>
                    <li><a href="{{ route('catalog.index') }}" class="text-neutral-600 no-underline hover:text-brand-700">همهٔ محصولات</a></li>
                    <li><a href="{{ route('catalog.compare') }}" class="text-neutral-600 no-underline hover:text-brand-700">مقایسهٔ کالاها</a></li>
                    <li><a href="{{ route('catalog.index', ['sort' => 'newest']) }}" class="text-neutral-600 no-underline hover:text-brand-700">جدیدترین محصولات</a></li>
                </ul>
            </div>

            <div>
                <h2 class="m-0 mb-3 text-sm font-bold text-neutral-900">حساب کاربری</h2>
                <ul class="m-0 list-none space-y-2 p-0 text-sm">
                    @auth
                        <li><a href="{{ route('panel.redirect') }}" class="text-neutral-600 no-underline hover:text-brand-700">پنل من</a></li>
                        <li><a href="{{ route('profile.edit') }}" class="text-neutral-600 no-underline hover:text-brand-700">ویرایش پروفایل</a></li>
                        <li><a href="{{ route('merchant.profiles.index') }}" class="text-neutral-600 no-underline hover:text-brand-700">ثبت‌نام فروشگاه / تأمین‌کننده</a></li>
                    @else
                        <li><a href="{{ route('login') }}" class="text-neutral-600 no-underline hover:text-brand-700">ورود با گذرواژه</a></li>
                        <li><a href="{{ route('login.otp') }}" class="text-neutral-600 no-underline hover:text-brand-700">ورود با کد یک‌بارمصرف</a></li>
                        <li><a href="{{ route('register') }}" class="text-neutral-600 no-underline hover:text-brand-700">ثبت‌نام مشتری</a></li>
                    @endauth
                </ul>
            </div>

            <div>
                <h2 class="m-0 mb-3 text-sm font-bold text-neutral-900">اصول معامله در دکولایف</h2>
                <ul class="m-0 list-none space-y-2.5 p-0 text-sm text-neutral-600">
                    <li class="flex items-center gap-2">
                        <x-ui.icon name="shield-check" :size="16" class="text-brand-600" />
                        <span>قیمت دقیق به تومان بر اساس سطح فعال</span>
                    </li>
                    <li class="flex items-center gap-2">
                        <x-ui.icon name="truck" :size="16" class="text-brand-600" />
                        <span>تفکیک زیرسفارش و ثبت شمارهٔ بارنامه</span>
                    </li>
                    <li class="flex items-center gap-2">
                        <x-ui.icon name="award" :size="16" class="text-brand-600" />
                        <span>امتیاز خرید و تخفیف پلکانی فاکتور بعدی</span>
                    </li>
                </ul>
            </div>
        </div>

        <div class="mt-8 flex flex-col gap-2 border-t border-neutral-200 pt-5 text-xs text-neutral-600 sm:flex-row sm:items-center sm:justify-between">
            <span>© {{ \App\Shared\PersianFormat::digits(1405) }} {{ config('app.brand.fa') }} — همهٔ حقوق محفوظ است.</span>
            <span>همهٔ مبالغ به تومان و زمان‌ها به وقت تهران است.</span>
        </div>
    </div>
</footer>
