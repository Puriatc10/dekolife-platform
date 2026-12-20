<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Admin\Http\Middleware\EnsureAdminTwoFactor;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Shared\PersianFormat;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Captures every implemented panel as static HTML and builds the review portal that is
 * published to GitHub Pages by .github/workflows/preview.yml.
 *
 * The capture happens *inside* the application (the HTTP kernel renders each route as an
 * authenticated user) rather than by driving a browser: it needs no Playwright download, it
 * is deterministic, and the HTML it writes is the same markup a visitor would receive. The
 * generated portal adds the demo accounts, the live path of every screen and one-click links
 * to the captured snapshots.
 */
final class CapturePreviewCommand extends Command
{
    protected $signature = 'preview:capture
                            {--out=storage/app/preview : output directory, relative to the project root}
                            {--label= : phase/milestone label shown in the portal}
                            {--base-url=http://localhost:8080 : base URL of the running demo for live links}
                            {--commit= : commit hash shown in the portal (falls back to git rev-parse)}
                            {--commit-date= : commit date shown in the portal}';

    protected $description = 'Render every panel to static HTML and build the GitHub Pages review portal';

    /** Demo password seeded by Database\\Seeders\\DemoSeeder for every test account. */
    public const DEMO_PASSWORD = 'Demo@1234';

    public const REFERRAL_CODE = 'DEKODEMO';

    /**
     * Test accounts created by DemoSeeder. Kept here so the portal lists them even before a
     * user row is read; the live row fills in the display name and mobile when present.
     *
     * @var array<int, array{key: string, role_label: string, email: string, mobile: string, name: string, panel: string, panel_label: string, note: string}>
     */
    private const USERS = [
        [
            'key' => 'admin',
            'role_label' => 'مدیر سامانه',
            'name' => 'مدیر دمو',
            'email' => 'admin@dekolife.test',
            'mobile' => '09120000001',
            'panel' => '/admin',
            'panel_label' => 'پنل مدیریت',
            'note' => 'ورود نیازمند کد دومرحله‌ای (TOTP)',
        ],
        [
            'key' => 'supplier',
            'role_label' => 'تأمین‌کننده ۱',
            'name' => 'پارس دکور',
            'email' => 'supplier@dekolife.test',
            'mobile' => '09120000003',
            'panel' => '/supplier',
            'panel_label' => 'پنل تأمین‌کننده',
            'note' => 'دارای محصولات، موجودی و زیرسفارش‌های دمو',
        ],
        [
            'key' => 'supplier2',
            'role_label' => 'تأمین‌کننده ۲',
            'name' => 'آریا سرام',
            'email' => 'supplier2@dekolife.test',
            'mobile' => '09120000006',
            'panel' => '/supplier',
            'panel_label' => 'پنل تأمین‌کننده',
            'note' => 'تأمین‌کنندهٔ دوم برای بررسی چندفروشنده‌ای',
        ],
        [
            'key' => 'store',
            'role_label' => 'فروشگاه (همکار)',
            'name' => 'فروشگاه دمو دکور',
            'email' => 'store@dekolife.test',
            'mobile' => '09120000002',
            'panel' => '/store',
            'panel_label' => 'پنل فروشگاه',
            'note' => '۱۲۰ امتیاز؛ سبد خرید با تخفیف ۵٪ فاکتور بعدی',
        ],
        [
            'key' => 'consumer',
            'role_label' => 'مصرف‌کننده',
            'name' => 'مصرف‌کنندهٔ دمو',
            'email' => 'consumer@dekolife.test',
            'mobile' => '09120000005',
            'panel' => '/account',
            'panel_label' => 'پنل خریدار',
            'note' => '۴۵ امتیاز؛ سبد خرید با تخفیف ۴٪ فاکتور بعدی',
        ],
        [
            'key' => 'marketer',
            'role_label' => 'بازاریاب',
            'name' => 'بازاریاب دمو',
            'email' => 'marketer@dekolife.test',
            'mobile' => '09120000004',
            'panel' => '/marketer',
            'panel_label' => 'پنل بازاریاب',
            'note' => 'کد معرف DEKODEMO و لینک /r/DEKODEMO',
        ],
    ];

    /**
     * Every implemented screen, grouped by panel. Parameterised routes (order/product ids)
     * are reached from the list screens in the interactive demo and are not captured here.
     *
     * @var array<int, array{key: string, title: string, summary: string, account: string, active_role: string, panel_path: string, paths: array<int, array{label: string, uri: string, note: string, verified2fa?: bool, mustChange?: bool}>}>
     */
    private const PANELS = [
        [
            'key' => 'guest',
            'title' => 'فروشگاه عمومی و احراز هویت',
            'summary' => 'ویترین، کاتالوگ، مقایسه، ورود و ثبت‌نام — بدون نیاز به حساب',
            'account' => '',
            'active_role' => 'consumer',
            'panel_path' => '/',
            'paths' => [
                ['label' => 'صفحهٔ اصلی فروشگاه', 'uri' => '/', 'note' => 'ویترین، دسته‌بندی‌ها و کالاهای دمو'],
                ['label' => 'فهرست کالاها', 'uri' => '/catalog', 'note' => 'جست‌وجو، فیلتر و مرتب‌سازی کاتالوگ'],
                ['label' => 'دسته‌بندی پارکت و لمینت', 'uri' => '/catalog/parquet-laminate', 'note' => 'صفحهٔ یک دسته‌بندی'],
                ['label' => 'صفحهٔ کالای نمونه', 'uri' => '/products/demo-parquet-8mm-arda', 'note' => 'قیمت مصرف‌کننده و جزئیات کالا'],
                ['label' => 'مقایسهٔ کالاها', 'uri' => '/compare', 'note' => 'جدول مقایسهٔ کالاهای انتخابی'],
                ['label' => 'ورود با ایمیل', 'uri' => '/login', 'note' => 'ورود حساب‌های تستی با گذرواژه'],
                ['label' => 'ورود با موبایل (OTP)', 'uri' => '/login/otp', 'note' => 'کد آزمایشی در کادر زرد صفحه یا demo:otp'],
                ['label' => 'ثبت‌نام با موبایل', 'uri' => '/register', 'note' => 'ثبت‌نام مصرف‌کننده با کد پیامکی'],
                ['label' => 'بازیابی گذرواژه', 'uri' => '/password/forgot', 'note' => 'بازیابی با کد پیامکی'],
                ['label' => 'لندینگ لینک بازاریاب', 'uri' => '/r/'.self::REFERRAL_CODE, 'note' => 'ورود از لینک معرف و ثبت انتساب'],
            ],
        ],
        [
            'key' => 'consumer',
            'title' => 'پنل خریدار (مصرف‌کننده)',
            'summary' => 'حساب، سفارش‌ها، سبد خرید، پروفایل و درخواست همکاری',
            'account' => 'consumer@dekolife.test',
            'active_role' => 'consumer',
            'panel_path' => '/account',
            'paths' => [
                ['label' => 'خلاصهٔ حساب', 'uri' => '/account', 'note' => 'امتیاز، سطح تخفیف و سفارش‌ها'],
                ['label' => 'سفارش‌های من', 'uri' => '/account/orders', 'note' => 'لیست سفارش‌های خریدار'],
                ['label' => 'سبد خرید', 'uri' => '/cart', 'note' => 'سبد خرید و تخفیف فاکتور بعدی'],
                ['label' => 'انتخاب سطح فعال', 'uri' => '/panel', 'note' => 'هدایت به پنل سطح فعال'],
                ['label' => 'ویرایش پروفایل', 'uri' => '/account/profile', 'note' => 'نام، ایمیل و تغییر موبایل با کد'],
                ['label' => 'درخواست فروشگاه/تأمین‌کننده', 'uri' => '/merchant/profiles', 'note' => 'وضعیت درخواست‌های همکاری'],
                ['label' => 'فرم درخواست فروشگاه', 'uri' => '/merchant/profiles/new?type=store', 'note' => 'ثبت پروفایل کسب‌وکار برای تأیید مدیر'],
            ],
        ],
        [
            'key' => 'store',
            'title' => 'پنل فروشگاه (همکار)',
            'summary' => 'داشبورد فروشگاه، سفارش‌ها و خرید با قیمت سطح همکار',
            'account' => 'store@dekolife.test',
            'active_role' => 'store',
            'panel_path' => '/store',
            'paths' => [
                ['label' => 'داشبورد فروشگاه', 'uri' => '/store', 'note' => 'خلاصهٔ سفارش‌ها، امتیاز و قیمت سطح فروشگاه'],
                ['label' => 'سفارش‌های من', 'uri' => '/store/orders', 'note' => 'سفارش‌های خرید همکار'],
                ['label' => 'سبد خرید', 'uri' => '/cart', 'note' => 'سبد خرید با قیمت سطح فروشگاه'],
                ['label' => 'درخواست‌های فروشگاه', 'uri' => '/merchant/profiles', 'note' => 'پروفایل کسب‌وکار تأییدشده'],
                ['label' => 'ویرایش پروفایل', 'uri' => '/account/profile', 'note' => 'اطلاعات حساب کاربری'],
            ],
        ],
        [
            'key' => 'supplier',
            'title' => 'پنل تأمین‌کننده',
            'summary' => 'داشبورد، زیرسفارش‌ها، مدیریت کالاها و ثبت کالای جدید',
            'account' => 'supplier@dekolife.test',
            'active_role' => 'supplier',
            'panel_path' => '/supplier',
            'paths' => [
                ['label' => 'داشبورد تأمین‌کننده', 'uri' => '/supplier', 'note' => 'شمارندهٔ کالاها و زیرسفارش‌ها'],
                ['label' => 'زیرسفارش‌های من', 'uri' => '/supplier/sub-orders', 'note' => 'تأیید، ثبت بارنامه و ارسال'],
                ['label' => 'محصولات من', 'uri' => '/supplier/products', 'note' => 'فهرست کالاهای متعلق به تأمین‌کننده'],
                ['label' => 'محصول جدید', 'uri' => '/supplier/products/create', 'note' => 'فرم ایجاد کالا با قیمت‌های سطحی'],
                ['label' => 'پروفایل کسب‌وکار', 'uri' => '/merchant/profiles', 'note' => 'پروفایل تأییدشدهٔ پارس دکور'],
                ['label' => 'ویرایش پروفایل', 'uri' => '/account/profile', 'note' => 'اطلاعات حساب کاربری'],
            ],
        ],
        [
            'key' => 'marketer',
            'title' => 'پنل بازاریاب',
            'summary' => 'داشبورد، لینک و QR معرفی و کمیسیون‌های فروش',
            'account' => 'marketer@dekolife.test',
            'active_role' => 'marketer',
            'panel_path' => '/marketer',
            'paths' => [
                ['label' => 'داشبورد بازاریاب', 'uri' => '/marketer', 'note' => 'شمارندهٔ معرفی‌ها و کمیسیون‌ها'],
                ['label' => 'لینک و QR معرفی', 'uri' => '/marketer/referral', 'note' => 'لینک /r/DEKODEMO و کد QR'],
                ['label' => 'کمیسیون‌های من', 'uri' => '/marketer/commissions', 'note' => 'فهرست کمیسیون‌های ثبت‌شده'],
                ['label' => 'درخواست همکار', 'uri' => '/merchant/profiles', 'note' => 'پروفایل‌های معرفی‌شده'],
                ['label' => 'ویرایش پروفایل', 'uri' => '/account/profile', 'note' => 'اطلاعات حساب کاربری'],
            ],
        ],
        [
            'key' => 'admin',
            'title' => 'پنل مدیریت',
            'summary' => 'تأیید فروشگاه‌ها، کاربران، کاتالوگ، سفارش‌ها و امور مالی',
            'account' => 'admin@dekolife.test',
            'active_role' => 'admin',
            'panel_path' => '/admin',
            'paths' => [
                ['label' => 'چالش دومرحله‌ای', 'uri' => '/admin/2fa', 'note' => 'صفحهٔ ثبت/ورود کد TOTP'],
                ['label' => 'داشبورد مدیریت', 'uri' => '/admin', 'note' => 'خلاصهٔ وضعیت سامانه', 'verified2fa' => true],
                ['label' => 'تأیید فروشگاه‌ها و تأمین‌کنندگان', 'uri' => '/admin/merchants', 'note' => 'صف بررسی پروفایل‌های کسب‌وکار', 'verified2fa' => true],
                ['label' => 'کاربران', 'uri' => '/admin/users', 'note' => 'فهرست کاربران و وضعیت آن‌ها', 'verified2fa' => true],
                ['label' => 'سفارش‌ها', 'uri' => '/admin/orders', 'note' => 'فهرست سفارش‌های سامانه', 'verified2fa' => true],
                ['label' => 'زیرسفارش‌ها', 'uri' => '/admin/sub-orders', 'note' => 'وضعیت ارسال و لغو زیرسفارش', 'verified2fa' => true],
                ['label' => 'پرداخت‌ها', 'uri' => '/admin/payments', 'note' => 'تراکنش‌های پرداخت', 'verified2fa' => true],
                ['label' => 'بازپرداخت‌ها', 'uri' => '/admin/refunds', 'note' => 'فهرست بازپرداخت‌ها', 'verified2fa' => true],
                ['label' => 'شمارنده‌ها', 'uri' => '/admin/counters', 'note' => 'شمارنده‌های عملیاتی', 'verified2fa' => true],
                ['label' => 'دسته‌بندی‌های کاتالوگ', 'uri' => '/admin/catalog/categories', 'note' => 'درخت دسته‌بندی‌ها و ویژگی‌ها', 'verified2fa' => true],
                ['label' => 'برندهای کاتالوگ', 'uri' => '/admin/catalog/brands', 'note' => 'مدیریت برندها', 'verified2fa' => true],
                ['label' => 'محصولات کاتالوگ', 'uri' => '/admin/catalog/products', 'note' => 'فهرست همهٔ کالاها', 'verified2fa' => true],
                ['label' => 'محصول جدید', 'uri' => '/admin/catalog/products/create', 'note' => 'فرم ایجاد کالا', 'verified2fa' => true],
                ['label' => 'تغییر اجباری گذرواژه', 'uri' => '/password/change', 'note' => 'دروازهٔ تغییر گذرواژهٔ موقت', 'mustChange' => true],
            ],
        ],
    ];

    private int $lastStatus = 0;

    private string $baseUrl = 'http://localhost:8080';

    public function handle(Kernel $kernel): int
    {
        $out = $this->resolveOutputPath();
        $this->baseUrl = rtrim((string) $this->option('base-url'), '/') ?: 'http://localhost:8080';
        $this->prepareDirectory($out);

        // Render with an in-memory session: no session rows, no cookies, no side effects.
        config(['session.driver' => 'array']);

        $users = $this->resolveUsers();
        $panelDefinitions = $this->withCatalogPages(self::PANELS);
        $routeMap = $this->buildRouteMap($panelDefinitions);
        $panels = [];

        foreach ($panelDefinitions as $panel) {
            $user = $panel['account'] === '' ? null : User::query()->where('email', $panel['account'])->first();

            if ($panel['account'] !== '' && $user === null) {
                throw new RuntimeException("Preview needs the seeded account [{$panel['account']}]; run `php artisan db:seed` first.");
            }

            $pages = [];

            foreach ($panel['paths'] as $page) {
                $file = $panel['key'].'/'.$this->slugForUri($page['uri']).'.html';

                if (! is_dir($out.'/'.$panel['key'])) {
                    mkdir($out.'/'.$panel['key'], 0775, true);
                }

                $html = $this->render(
                    $kernel,
                    $user,
                    $panel['active_role'],
                    $page['uri'],
                    (bool) ($page['verified2fa'] ?? false),
                    (bool) ($page['mustChange'] ?? false),
                );

                file_put_contents($out.'/'.$file, $this->makeSnapshotNavigable($html, $page['uri'], $file, $routeMap));

                $pages[] = [
                    'label' => $page['label'],
                    'uri' => $page['uri'],
                    'note' => $page['note'],
                    'file' => $file,
                    'status' => $this->lastStatus,
                ];

                $this->line(sprintf('  %-9s %-42s %s', $panel['key'], $page['uri'], $this->lastStatus));
            }

            $panels[] = [
                'key' => $panel['key'],
                'title' => $panel['title'],
                'summary' => $panel['summary'],
                'account' => $panel['account'],
                'panel_path' => $panel['panel_path'],
                'pages' => $pages,
            ];
        }

        $this->publishAssets($out);

        $commit = trim((string) $this->option('commit'));
        $commit = $commit !== '' ? $commit : (trim((string) @shell_exec('git rev-parse --short HEAD 2>/dev/null')) ?: 'نامشخص');
        $commitDate = trim((string) $this->option('commit-date'));
        $commitDate = $commitDate !== '' ? $commitDate : (trim((string) @shell_exec('git log -1 --format=%cI 2>/dev/null')) ?: '');
        $capturedAt = now()->toIso8601String();
        $label = (string) $this->option('label') ?: 'فاز جاری';

        $manifest = [
            'label' => $label,
            'generated_at' => $capturedAt,
            'commit' => $commit,
            'commit_date' => $commitDate,
            'base_url' => $this->baseUrl,
            'password' => self::DEMO_PASSWORD,
            'referral_code' => self::REFERRAL_CODE,
            'users' => $users,
            'panels' => $panels,
        ];

        file_put_contents(
            $out.'/manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
        );
        file_put_contents($out.'/index.html', $this->portal($manifest));
        file_put_contents($out.'/.nojekyll', '');

        $this->info(sprintf('Captured %d screens across %d panels into %s', $this->countPages($panels), count($panels), $out));

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{key: string, role_label: string, name: string, email: string, mobile: string, panel: string, panel_label: string, note: string}>
     */
    private function resolveUsers(): array
    {
        $resolved = [];

        foreach (self::USERS as $account) {
            $user = User::query()->where('email', $account['email'])->first();

            $resolved[] = [
                'key' => $account['key'],
                'role_label' => $account['role_label'],
                'name' => $user instanceof User ? $user->name : $account['name'],
                'email' => $account['email'],
                'mobile' => $user instanceof User && $user->mobile !== null ? $user->mobile : $account['mobile'],
                'panel' => $account['panel'],
                'panel_label' => $account['panel_label'],
                'note' => $account['note'],
            ];
        }

        return $resolved;
    }

    private function render(
        Kernel $kernel,
        ?User $user,
        string $activeRole,
        string $uri,
        bool $verified2fa,
        bool $mustChange = false,
        int $depth = 0,
    ): string {
        Auth::guard('web')->forgetUser();
        Auth::guard('admin')->forgetUser();

        // Reset per-page session flags so a verified 2FA capture cannot leak into a challenge
        // page captured later (and vice versa).
        session()->forget([
            EnsureAdminTwoFactor::SESSION_KEY,
            User::ACTIVE_ROLE_SESSION_KEY,
        ]);

        if ($user instanceof User) {
            // Bind the user to the guard directly instead of Auth::login(): the capture runs
            // in the console, and a session-based login would be re-resolved by StartSession
            // when the request is handled, producing a 302 back to /login.
            Auth::guard('web')->setUser($user);

            // Seeded demo accounts carry the first-login flag off; the gate is captured
            // separately on /password/change via $mustChange.
            $user->forceFill(['must_change_password' => $mustChange]);

            $user->switchActiveRole(RoleCode::from($activeRole));
        }

        if ($verified2fa) {
            session([EnsureAdminTwoFactor::SESSION_KEY => true]);
        }

        $request = Request::create($uri, 'GET');
        $request->setLaravelSession(app('session.store'));
        $request->setUserResolver(static fn () => $user);

        $response = $kernel->handle($request);
        $this->lastStatus = $response->getStatusCode();

        // A redirect is a real answer (/panel sends the visitor to their active panel), so
        // follow a few hops and capture the destination instead of storing an empty body.
        if ($response->isRedirection() && $depth < 3) {
            $location = (string) $response->headers->get('Location');
            $parts = parse_url($location);
            $target = ($parts['path'] ?? null) ?: null;

            if ($target !== null && $target !== '/' && $target !== $uri) {
                $query = isset($parts['query']) ? '?'.$parts['query'] : '';

                return $this->render($kernel, $user, $activeRole, $target.$query, $verified2fa, $mustChange, $depth + 1);
            }
        }

        return (string) $response->getContent();
    }

    private function slugForUri(string $uri): string
    {
        $parts = parse_url($uri);
        $path = trim($parts['path'] ?? '', '/');
        $query = $parts['query'] ?? '';

        $raw = $path === '' ? 'home' : str_replace('/', '-', $path);

        if ($query !== '') {
            $raw .= '-'.str_replace(['=', '&'], '-', $query);
        }

        $slug = Str::slug($raw);

        return $slug !== '' ? $slug : 'page';
    }

    /**
     * @param  array<int, array{key: string, title: string, summary: string, account: string, active_role: string, panel_path: string, paths: array<int, array{label: string, uri: string, note: string, verified2fa?: bool, mustChange?: bool}>}>  $panels
     * @return array<int, array{key: string, title: string, summary: string, account: string, active_role: string, panel_path: string, paths: array<int, array{label: string, uri: string, note: string, verified2fa?: bool, mustChange?: bool}>}>
     */
    private function withCatalogPages(array $panels): array
    {
        foreach ($panels as $index => $panel) {
            if ($panel['key'] !== 'guest') {
                continue;
            }

            $existing = array_map(static fn (array $page): string => $page['uri'], $panel['paths']);

            foreach (Category::query()->where('is_active', true)->orderBy('sort_order')->get() as $category) {
                $uri = '/catalog/'.$category->slug;

                if (in_array($uri, $existing, true)) {
                    continue;
                }

                $panel['paths'][] = [
                    'label' => 'دسته‌بندی '.$category->name_fa,
                    'uri' => $uri,
                    'note' => 'صفحهٔ دسته‌بندی '.$category->name_fa,
                ];
                $existing[] = $uri;
            }

            foreach (Product::query()->published()->orderBy('id')->get() as $product) {
                $uri = '/products/'.$product->slug;

                if (in_array($uri, $existing, true)) {
                    continue;
                }

                $panel['paths'][] = [
                    'label' => $product->name,
                    'uri' => $uri,
                    'note' => 'صفحهٔ کالا با قیمت سطح مصرف‌کننده',
                ];
                $existing[] = $uri;
            }

            $panels[$index] = $panel;
        }

        return $panels;
    }

    /**
     * Map every captured route to its snapshot file so internal links inside a captured page
     * can point at another captured page on GitHub Pages instead of the local demo server.
     *
     * @param  array<int, array{key: string, title: string, summary: string, account: string, active_role: string, panel_path: string, paths: array<int, array{label: string, uri: string, note: string, verified2fa?: bool, mustChange?: bool}>}>  $panels
     * @return array{exact: array<string, string>, by_path: array<string, array<string, string>>}
     */
    private function buildRouteMap(array $panels): array
    {
        $exact = [];
        $byPath = [];

        foreach ($panels as $panel) {
            foreach ($panel['paths'] as $page) {
                $file = $panel['key'].'/'.$this->slugForUri($page['uri']).'.html';
                $exact[$page['uri']] = $file;

                $path = parse_url($page['uri'], PHP_URL_PATH);
                $path = is_string($path) && $path !== '' ? $path : '/';
                $byPath[$path][$panel['key']] = $file;
            }
        }

        return ['exact' => $exact, 'by_path' => $byPath];
    }

    /**
     * Make a captured page fully browsable on GitHub Pages: asset URLs become relative,
     * internal links point at the matching captured snapshot (so registration, login and
     * panel navigation actually work), and a floating bar links back to the portal.
     *
     * @param  array{exact: array<string, string>, by_path: array<string, array<string, string>>}  $routeMap
     */
    private function makeSnapshotNavigable(string $html, string $uri, string $file, array $routeMap): string
    {
        $currentPanel = explode('/', $file)[0] ?? 'guest';

        $html = (string) preg_replace_callback(
            '#\b(href|src|action|poster)=(["\'])(.*?)\2#i',
            function (array $match) use ($file, $currentPanel, $routeMap): string {
                $attr = strtolower($match[1]);
                $quote = $match[2];
                $raw = html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $rewritten = $this->rewriteSnapshotUrl($raw, $attr, $file, $currentPanel, $routeMap);

                return $attr.'='.$quote.$this->h($rewritten).$quote;
            },
            $html,
        );

        // Inline backgrounds: url(/demo/...) and url(http://localhost/demo/...).
        $html = (string) preg_replace_callback(
            '#url\((["\']?)(?:https?://(?:localhost|127\.0\.0\.1)(?::\d+)?)?/(?!/)([^)"\']*)\1\)#i',
            static fn (array $m): string => 'url('.$m[1].'../'.ltrim($m[2], '/').$m[1].')',
            $html,
        );

        $html = (string) preg_replace('#https?://(?:localhost|127\.0\.0\.1)(?::\d+)?/#i', '../', $html);

        $bar = sprintf(
            '<div id="dk-preview-nav" style="position:fixed;bottom:14px;left:14px;z-index:2147483647;display:flex;gap:8px;align-items:center;background:#0f332c;color:#fff;padding:7px 11px;border-radius:10px;font:12px Vazirmatn,Tahoma,sans-serif;box-shadow:0 8px 24px rgba(0,0,0,.22)">'
            .'<a href="../index.html" style="color:#fff;text-decoration:none;font-weight:600">← فهرست پنل‌ها</a>'
            .'<span style="opacity:.45">|</span>'
            .'<span style="color:#d7eee7">نسخهٔ استاتیک</span>'
            .'<code dir="ltr" style="color:#7fc4b1;font:11px ui-monospace,Consolas,monospace">%s</code>'
            .'</div>'
            .'<script>(function(){var toast;document.querySelectorAll("form").forEach(function(form){form.addEventListener("submit",function(event){event.preventDefault();if(!toast){toast=document.createElement("div");toast.id="dk-static-toast";toast.style.cssText="position:fixed;bottom:64px;left:14px;z-index:2147483647;background:#111827;color:#fff;padding:8px 14px;border-radius:8px;font:12px Vazirmatn,Tahoma,sans-serif;box-shadow:0 8px 24px rgba(0,0,0,.25)";toast.textContent="این نسخهٔ استاتیک است؛ فرم‌ها فقط در اجرای محلی کار می‌کنند.";document.body.appendChild(toast);}toast.style.display="block";clearTimeout(window.__dkStaticToast);window.__dkStaticToast=setTimeout(function(){toast.style.display="none";},2800);});});})();</script>',
            $this->h($uri),
        );

        $result = preg_replace('#</body>#i', $bar.'</body>', $html, 1, $count);

        return $count === 1 ? (string) $result : $html;
    }

    /**
     * @param  array{exact: array<string, string>, by_path: array<string, array<string, string>>}  $routeMap
     */
    private function rewriteSnapshotUrl(string $value, string $attr, string $file, string $currentPanel, array $routeMap): string
    {
        $trimmed = trim($value);

        if ($trimmed === ''
            || str_starts_with($trimmed, '#')
            || str_starts_with($trimmed, 'mailto:')
            || str_starts_with($trimmed, 'tel:')
            || str_starts_with($trimmed, 'javascript:')
            || str_starts_with($trimmed, 'data:')) {
            return $value;
        }

        if (preg_match('#^https?://(?:localhost|127\.0\.0\.1)(?::\d+)?(/.*)?$#i', $trimmed, $match) === 1) {
            $pathAndQuery = $match[1] ?? '/';
        } elseif (str_starts_with($trimmed, '//') || preg_match('#^https?://#i', $trimmed) === 1) {
            return $value;
        } elseif (str_starts_with($trimmed, '/')) {
            $pathAndQuery = $trimmed;
        } else {
            return $value;
        }

        $fragment = '';

        if (($hashPos = strpos($pathAndQuery, '#')) !== false) {
            $fragment = substr($pathAndQuery, $hashPos);
            $pathAndQuery = substr($pathAndQuery, 0, $hashPos);
        }

        $parts = parse_url($pathAndQuery);
        $path = $parts['path'] ?? '/';
        $query = $parts['query'] ?? '';

        if ($path === '') {
            $path = '/';
        }

        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        if (in_array($attr, ['src', 'poster'], true) || $this->isAssetPath($path)) {
            $relative = '../'.ltrim($path, '/');

            if ($attr !== 'href' || $this->isAssetPath($path)) {
                return $relative.($query !== '' ? '?'.$query : '').$fragment;
            }
        }

        $normalized = $path.($query !== '' ? '?'.$query : '');
        $target = $routeMap['exact'][$normalized] ?? null;

        if ($target === null && isset($routeMap['by_path'][$path])) {
            $candidates = $routeMap['by_path'][$path];
            $target = $candidates[$currentPanel] ?? null;

            if ($target === null) {
                $first = array_key_first($candidates);
                $target = $first !== null ? $candidates[$first] : null;
            }
        }

        if ($target !== null) {
            return $this->relativeSnapshotPath($file, $target).$fragment;
        }

        if ($attr === 'src' || $attr === 'poster') {
            return $value;
        }

        // Unknown internal route (for example POST-only targets): fall back to the portal
        // rather than producing a 404 inside the hosted static site.
        return '../index.html'.$fragment;
    }

    private function isAssetPath(string $path): bool
    {
        foreach (['/build', '/fonts', '/demo', '/icons', '/favicon'] as $prefix) {
            if ($path === ltrim($prefix, '/') || str_starts_with($path, rtrim($prefix, '/').'/')) {
                return true;
            }
        }

        return false;
    }

    private function relativeSnapshotPath(string $fromFile, string $toFile): string
    {
        $fromDir = dirname($fromFile);
        $toDir = dirname($toFile);

        if ($fromDir === $toDir) {
            return basename($toFile);
        }

        return str_repeat('../', substr_count($fromDir, '/') + 1).$toFile;
    }

    private function publishAssets(string $out): void
    {
        foreach (['build', 'fonts', 'demo', 'icons'] as $directory) {
            $source = public_path($directory);

            if (is_dir($source)) {
                File::copyDirectory($source, $out.'/'.$directory);
            }
        }

        // Built CSS keeps the absolute /fonts/... URLs from resources/css/tokens.css. From
        // preview/build/assets/app.css the portal root is two levels up, so rewrite them.
        foreach (glob($out.'/build/assets/*.css') ?: [] as $cssFile) {
            $css = (string) file_get_contents($cssFile);
            $css = (string) preg_replace("#url\\((['\"]?)/(?!/)#i", 'url($1../../', $css);
            file_put_contents($cssFile, $css);
        }

        foreach (glob($out.'/build/assets/*.js') ?: [] as $jsFile) {
            $js = (string) file_get_contents($jsFile);
            $js = (string) str_replace('/build/assets/', './', $js);
            file_put_contents($jsFile, $js);
        }
    }

    /**
     * @param  array<int, array{key: string, title: string, summary: string, account: string, panel_path: string, pages: array<int, array{label: string, uri: string, note: string, file: string, status: int}>}>  $panels
     */
    private function countPages(array $panels): int
    {
        $count = 0;

        foreach ($panels as $panel) {
            $count += count($panel['pages']);
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function portal(array $manifest): string
    {
        /** @var array<int, array{key: string, role_label: string, name: string, email: string, mobile: string, panel: string, panel_label: string, note: string}> $users */
        $users = is_array($manifest['users'] ?? null) ? $manifest['users'] : [];
        /** @var array<int, array{key: string, title: string, summary: string, account: string, panel_path: string, pages: array<int, array{label: string, uri: string, note: string, file: string, status: int}>}> $panels */
        $panels = is_array($manifest['panels'] ?? null) ? $manifest['panels'] : [];

        $label = (string) ($manifest['label'] ?? 'فاز جاری');
        $commit = (string) ($manifest['commit'] ?? 'unknown');
        $baseUrl = (string) ($manifest['base_url'] ?? $this->baseUrl);
        $password = (string) ($manifest['password'] ?? self::DEMO_PASSWORD);
        $referral = '/r/'.(string) ($manifest['referral_code'] ?? self::REFERRAL_CODE);
        $totalPages = $this->countPages($panels);
        $failed = 0;

        foreach ($panels as $panel) {
            foreach ($panel['pages'] as $page) {
                if ($page['status'] !== 200) {
                    $failed++;
                }
            }
        }

        $capturedAt = PersianFormat::date(now(), true);
        $rootFiles = [];

        foreach ($panels as $panel) {
            $root = $panel['pages'][0]['file'] ?? null;

            foreach ($panel['pages'] as $page) {
                if ($page['uri'] === $panel['panel_path']) {
                    $root = $page['file'];
                    break;
                }
            }

            if ($root !== null) {
                $rootFiles[$panel['key']] = $root;
            }
        }

        $usersRows = '';

        foreach ($users as $user) {
            $snapshotPanel = $user['key'] === 'supplier2' ? 'supplier' : $user['key'];
            $snapshotFile = $rootFiles[$snapshotPanel] ?? 'guest/home.html';

            $usersRows .= sprintf(
                '<tr data-user="%s">'
                .'<td><span class="role role-%s">%s</span><div class="tiny muted">%s</div></td>'
                .'<td class="strong">%s</td>'
                .'<td><span class="inline-copy"><code dir="ltr">%s</code><button type="button" class="copy-mini" data-copy="%s" aria-label="کپی ایمیل">کپی</button></span></td>'
                .'<td><code dir="ltr">%s</code></td>'
                .'<td><span class="inline-copy"><code dir="ltr">%s</code><button type="button" class="copy-mini" data-copy="%s" aria-label="کپی گذرواژه">کپی</button></span></td>'
                .'<td><span class="inline-copy"><code dir="ltr">%s</code><button type="button" class="copy-mini" data-copy="%s" aria-label="کپی مسیر پنل">کپی</button></span><div class="tiny muted">%s</div></td>'
                .'<td><a class="btn btn-sm" href="%s">مشاهده پنل</a></td>'
                .'</tr>',
                $this->h($user['key']),
                $this->h($user['key']),
                $this->h($user['role_label']),
                $this->h($user['panel_label']),
                $this->h($user['name']),
                $this->h($user['email']),
                $this->h($user['email']),
                $this->h($user['mobile']),
                $this->h($password),
                $this->h($password),
                $this->h($user['panel']),
                $this->h($user['panel']),
                $this->h($user['note']),
                $this->h($snapshotFile),
            );
        }

        $toc = '';
        $panelsHtml = '';

        foreach ($panels as $panel) {
            $toc .= sprintf(
                '<a class="toc-chip" href="#panel-%s"><span>%s</span><span class="count">%s</span></a>',
                $this->h($panel['key']),
                $this->h($panel['title']),
                $this->faNumber(count($panel['pages'])),
            );

            $account = $panel['account'] === '' ? 'بدون ورود (مهمان)' : $panel['account'];
            $accountHtml = $panel['account'] === ''
                ? '<span class="account-badge guest">بدون نیاز به ورود</span>'
                : sprintf(
                    '<span class="account-badge">ورود: <code dir="ltr">%s</code></span>'
                    .'<span class="account-badge">گذرواژه: <code dir="ltr">%s</code></span>',
                    $this->h($account),
                    $this->h($password),
                );

            $rootFile = $rootFiles[$panel['key']] ?? ($panel['pages'][0]['file'] ?? 'index.html');
            $rows = '';

            foreach ($panel['pages'] as $page) {
                $ok = $page['status'] === 200;

                $rows .= sprintf(
                    '<tr>'
                    .'<td class="strong"><a class="snapshot-link" href="%s">%s</a></td>'
                    .'<td><span class="inline-copy"><a class="path-link" href="%s" dir="ltr"><code>%s</code></a><button type="button" class="copy-mini" data-copy="%s" aria-label="کپی مسیر">کپی</button></span></td>'
                    .'<td class="muted">%s</td>'
                    .'<td><a class="snapshot-link" href="%s">باز کردن در گیت‌هاب پیج</a></td>'
                    .'<td><span class="status %s">%s</span></td>'
                    .'</tr>',
                    $this->h($page['file']),
                    $this->h($page['label']),
                    $this->h($page['file']),
                    $this->h($page['uri']),
                    $this->h($page['uri']),
                    $this->h($page['note']),
                    $this->h($page['file']),
                    $ok ? 'ok' : 'bad',
                    $this->faNumber($page['status']),
                );
            }

            $panelsHtml .= sprintf(
                '<article class="panel-card card" id="panel-%s" data-panel>'
                .'<header class="panel-head">'
                .'<div class="panel-title"><h3>%s</h3><p>%s</p><div class="account-row">%s</div></div>'
                .'<a class="btn btn-sm" href="%s">مشاهده پنل در گیت‌هاب پیج</a>'
                .'</header>'
                .'<div class="table-wrap"><table><thead><tr><th>صفحه</th><th>مسیر واقعی (نسخهٔ محلی)</th><th>توضیح</th><th>مشاهده در گیت‌هاب پیج</th><th>کد</th></tr></thead><tbody>%s</tbody></table></div>'
                .'</article>',
                $this->h($panel['key']),
                $this->h($panel['title']),
                $this->h($panel['summary']),
                $accountHtml,
                $this->h($rootFile),
                $rows,
            );
        }

        $statusSummary = $failed === 0
            ? '<span class="status ok">همه سالم</span>'
            : sprintf('<span class="status bad">%s خطا</span>', $this->faNumber($failed));

        $repoUrl = 'https://github.com/Puriatc10/dekolife-platform';
        $workflowUrl = $repoUrl.'/actions/workflows/preview.yml';
        $template = $this->portalTemplate();

        return strtr($template, [
            '{{label}}' => $this->h($label),
            '{{commit}}' => $this->h($commit),
            '{{commitDate}}' => $this->h(($manifest['commit_date'] ?? '') !== '' ? (string) $manifest['commit_date'] : '—'),
            '{{capturedAt}}' => $this->h($capturedAt),
            '{{baseUrl}}' => $this->h($baseUrl),
            '{{password}}' => $this->h($password),
            '{{referral}}' => $this->h($referral),
            '{{repoUrl}}' => $this->h($repoUrl),
            '{{workflowUrl}}' => $this->h($workflowUrl),
            '{{panelCount}}' => $this->faNumber(count($panels)),
            '{{userCount}}' => $this->faNumber(count($users)),
            '{{pageCount}}' => $this->faNumber($totalPages),
            '{{statusSummary}}' => $statusSummary,
            '{{usersRows}}' => $usersRows,
            '{{toc}}' => $toc,
            '{{panels}}' => $panelsHtml,
            '{{demoOtpCommand}}' => $this->h('docker compose exec -T app php artisan demo:otp'),
            '{{demoTotpCommand}}' => $this->h('docker compose exec -T app php artisan demo:totp'),
            '{{devUpCommand}}' => $this->h('bash scripts/dev-up.sh'),
        ]);
    }

    private function faNumber(int|string $value): string
    {
        return PersianFormat::digits($value);
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function portalTemplate(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>پیشخوان بررسی پنل‌ها — دکولایف</title>
<style>
@font-face {
    font-family: 'Vazirmatn';
    font-style: normal;
    font-weight: 100 900;
    font-display: swap;
    src: url('./fonts/vazirmatn/vazirmatn-arabic.woff2') format('woff2');
}
@font-face {
    font-family: 'Vazirmatn';
    font-style: normal;
    font-weight: 100 900;
    font-display: swap;
    src: url('./fonts/vazirmatn/vazirmatn-latin-ext.woff2') format('woff2');
    unicode-range: U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C4, U+2113, U+2C60-2C7F, U+A720-A7FF;
}
:root {
    color-scheme: light;
    --brand-50:#eff8f5; --brand-100:#d7eee7; --brand-200:#afddcf; --brand-300:#7fc4b1;
    --brand-400:#4fa691; --brand-500:#2a8a74; --brand-600:#1b715e; --brand-700:#175a4c;
    --brand-800:#14483e; --brand-900:#0f332c;
    --accent-50:#fdf6ec; --accent-100:#f9e7c9; --accent-200:#f1ce95; --accent-400:#d4922c;
    --accent-500:#b87a17; --accent-700:#774c0d;
    --n0:#ffffff; --n25:#fcfcfd; --n50:#f7f8fa; --n100:#f1f2f5; --n200:#e4e6eb;
    --n300:#d0d3da; --n400:#a8adb8; --n500:#7c8391; --n600:#5a616e; --n700:#3f4550;
    --n800:#2a2f38; --n900:#171b21;
    --success-bg:#e8f6ee; --success-border:#a7d9be; --success-text:#146b45;
    --danger-bg:#fdecea; --danger-border:#f0beb8; --danger-text:#b02a18;
    --warning-bg:#fff4e0; --warning-border:#ebd09b; --warning-text:#8c6510;
    --radius-sm:8px; --radius-md:12px; --radius-lg:16px;
    --shadow-1:0 1px 2px rgba(23,27,33,.06),0 1px 3px rgba(23,27,33,.04);
    --shadow-2:0 4px 12px rgba(23,27,33,.08);
    --font-sans:'Vazirmatn', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif;
    --font-mono:ui-monospace, SFMono-Regular, Consolas, 'Liberation Mono', monospace;
}
* { box-sizing: border-box; }
html { scroll-behavior: smooth; }
body { margin:0; font-family:var(--font-sans); background:var(--n50); color:var(--n700); font-size:14px; line-height:1.8; -webkit-font-smoothing:antialiased; }
a { color:var(--brand-700); text-decoration:none; }
a:hover { text-decoration:underline; }
code { font-family:var(--font-mono); font-size:12px; background:var(--brand-50); color:var(--brand-800); border:1px solid var(--brand-100); border-radius:6px; padding:1px 7px; white-space:nowrap; }
.wrap { max-width:1180px; margin:0 auto; padding:0 20px; }
.page-header { background:var(--brand-900); color:#fff; border-bottom:3px solid var(--accent-200); }
.header-inner { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:14px; padding-top:20px; padding-bottom:20px; }
.brand { display:flex; align-items:center; gap:12px; }
.brand strong { display:block; font-size:17px; font-weight:800; line-height:1.4; }
.brand span { display:block; font-size:12px; color:var(--brand-200); }
.header-meta { display:flex; flex-wrap:wrap; gap:8px; }
.chip { display:inline-flex; align-items:center; gap:6px; background:rgba(255,255,255,.08); border:1px solid rgba(255,255,255,.16); border-radius:999px; padding:4px 12px; font-size:12px; color:#e9f5f1; }
.chip code { background:transparent; border:0; color:var(--accent-100); padding:0; }
main { padding:26px 20px 60px; }
.card { background:var(--n0); border:1px solid var(--n200); border-radius:var(--radius-lg); box-shadow:var(--shadow-1); }
.intro { display:grid; grid-template-columns:minmax(0,1.55fr) minmax(240px,1fr); gap:24px; padding:24px; margin-bottom:24px; border-top:4px solid var(--brand-600); }
.eyebrow { margin:0 0 4px; font-size:12px; font-weight:700; color:var(--brand-600); letter-spacing:.02em; }
h1 { margin:0 0 8px; font-size:clamp(22px,3vw,30px); line-height:1.45; color:var(--n900); font-weight:800; text-wrap:balance; }
h2 { margin:0; font-size:19px; color:var(--n900); font-weight:800; }
h3 { margin:0 0 4px; font-size:16px; color:var(--n900); font-weight:800; }
.intro p { margin:0 0 12px; color:var(--n600); max-width:68ch; }
.live-row { display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin:14px 0 10px; font-size:13px; }
.quick-links { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 10px; }
.live-url { direction:ltr; font-family:var(--font-mono); font-size:12px; background:var(--brand-50); border:1px solid var(--brand-200); color:var(--brand-800); border-radius:8px; padding:5px 10px; }
.hint { font-size:12px; color:var(--n500); margin:6px 0 0 !important; }
.hint code { font-size:11px; }
.stats { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; align-content:start; }
.stat { background:var(--n25); border:1px solid var(--n200); border-radius:var(--radius-md); padding:12px 14px; }
.stat b { display:block; font-size:24px; font-weight:900; color:var(--brand-700); line-height:1.4; }
.stat span { display:block; font-size:12px; color:var(--n500); }
.section { margin-top:28px; }
.section-head { display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:12px; margin-bottom:12px; }
.section-head p { margin:4px 0 0; font-size:12.5px; color:var(--n500); }
.btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:38px; padding:7px 14px; border-radius:var(--radius-sm); background:var(--brand-600); color:#fff; border:1px solid var(--brand-600); font:600 12.5px var(--font-sans); cursor:pointer; text-decoration:none; }
.btn:hover { background:var(--brand-700); border-color:var(--brand-700); text-decoration:none; }
.btn-ghost { background:var(--n0); color:var(--n700); border-color:var(--n300); }
.btn-ghost:hover { background:var(--n50); border-color:var(--n400); }
.btn-sm { min-height:32px; padding:4px 10px; font-size:12px; }
.copy-btn, .copy-mini { display:inline-flex; align-items:center; border:1px solid var(--n300); background:var(--n0); color:var(--n600); border-radius:6px; cursor:pointer; font-family:var(--font-sans); line-height:1.4; }
.copy-btn { padding:5px 11px; font-size:12px; }
.copy-mini { padding:1px 7px; font-size:11px; margin-inline-start:6px; vertical-align:middle; }
.copy-btn:hover, .copy-mini:hover { border-color:var(--brand-400); color:var(--brand-700); background:var(--brand-50); }
.copy-btn.copied, .copy-mini.copied { background:var(--success-bg); border-color:var(--success-border); color:var(--success-text); }
.table-wrap { overflow-x:auto; border-radius:var(--radius-lg); }
table { width:100%; border-collapse:collapse; min-width:700px; }
th, td { text-align:right; padding:10px 12px; border-bottom:1px solid var(--n100); vertical-align:top; font-size:12.5px; }
th { background:var(--n100); color:var(--n700); font-weight:700; font-size:11.5px; white-space:nowrap; }
tbody tr:last-child td { border-bottom:0; }
tbody tr:hover { background:var(--n25); }
.muted { color:var(--n500); }
.tiny { font-size:11px; line-height:1.7; margin-top:2px; }
.strong { font-weight:700; color:var(--n800); }
.inline-copy { display:inline-flex; align-items:center; flex-wrap:wrap; gap:2px; }
.path-link code { background:var(--n50); border-color:var(--n200); color:var(--n800); }
.path-link:hover code { border-color:var(--brand-300); color:var(--brand-800); }
.role { display:inline-flex; align-items:center; border-radius:999px; padding:2px 10px; font-size:11.5px; font-weight:700; background:var(--brand-50); color:var(--brand-800); border:1px solid var(--brand-200); white-space:nowrap; }
.role-admin { background:var(--brand-800); color:#fff; border-color:var(--brand-800); }
.role-marketer { background:var(--accent-50); color:var(--accent-700); border-color:var(--accent-200); }
.role-supplier, .role-supplier2 { background:var(--n100); color:var(--n700); border-color:var(--n300); }
.status { display:inline-flex; align-items:center; border-radius:999px; padding:1px 9px; font-size:11.5px; font-weight:700; white-space:nowrap; }
.status.ok { background:var(--success-bg); color:var(--success-text); border:1px solid var(--success-border); }
.status.bad { background:var(--danger-bg); color:var(--danger-text); border:1px solid var(--danger-border); }
.notes-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:12px; margin-top:12px; }
.note-card { padding:14px 16px; }
.note-card h3 { font-size:13.5px; margin-bottom:4px; }
.note-card p { margin:0 0 8px; font-size:12px; color:var(--n600); }
.note-card code { white-space:normal; word-break:break-word; }
.filters { display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
.filter-box input { width:min(320px,75vw); min-height:38px; border:1px solid var(--n300); border-radius:var(--radius-sm); padding:6px 12px; font:13px var(--font-sans); color:var(--n800); background:var(--n0); }
.filter-box input:focus { outline:2px solid var(--brand-300); outline-offset:1px; border-color:var(--brand-500); }
.toc { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 14px; }
.toc-chip { display:inline-flex; align-items:center; gap:8px; background:var(--n0); border:1px solid var(--n200); border-radius:999px; padding:5px 12px; font-size:12px; font-weight:600; color:var(--n700); }
.toc-chip:hover { border-color:var(--brand-400); color:var(--brand-800); text-decoration:none; background:var(--brand-50); }
.toc-chip .count { display:inline-flex; align-items:center; justify-content:center; min-width:20px; height:20px; background:var(--brand-50); color:var(--brand-700); border-radius:999px; font-size:11px; }
.panel-card { margin-bottom:14px; overflow:hidden; }
.panel-head { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:flex-start; gap:12px; padding:16px 18px; background:linear-gradient(90deg, var(--n25), var(--n0)); border-bottom:1px solid var(--n100); }
.panel-title p { margin:0 0 6px; font-size:12px; color:var(--n500); }
.account-row { display:flex; flex-wrap:wrap; gap:6px; }
.account-badge { display:inline-flex; align-items:center; gap:4px; font-size:11.5px; color:var(--n600); background:var(--n0); border:1px solid var(--n200); border-radius:999px; padding:2px 9px; }
.account-badge code { background:var(--n50); border-color:var(--n200); color:var(--n700); font-size:11px; }
.account-badge.guest { color:var(--brand-700); border-color:var(--brand-200); background:var(--brand-50); }
.panel-card table { min-width:820px; }
.panel-card .table-wrap { border-radius:0 0 var(--radius-lg) var(--radius-lg); }
.snapshot-link { font-weight:600; white-space:nowrap; }
.footer { margin-top:34px; padding:18px 0 0; border-top:1px solid var(--n200); font-size:12px; color:var(--n500); display:flex; flex-wrap:wrap; justify-content:space-between; gap:10px; }
.footer a { font-weight:600; }
[hidden] { display:none !important; }
@media (max-width: 820px) {
    .intro { grid-template-columns:1fr; }
    .stats { grid-template-columns:repeat(4,minmax(0,1fr)); }
    main { padding:18px 12px 48px; }
    .wrap { padding:0 12px; }
}
@media (max-width: 560px) {
    .stats { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .header-inner { padding-top:14px; padding-bottom:14px; }
    .panel-head { padding:14px; }
    .intro { padding:16px; }
}
@media print {
    .filters, .copy-btn, .copy-mini, .btn { display:none !important; }
    body { background:#fff; }
    .card { box-shadow:none; }
}
</style>
</head>
<body>
<header class="page-header">
    <div class="wrap header-inner">
        <div class="brand">
            <svg width="38" height="38" viewBox="0 0 36 36" fill="none" aria-hidden="true">
                <rect width="36" height="36" rx="9" fill="#1B715E"/>
                <path d="M10 10h9v7h-9z" fill="#FFFFFF" fill-opacity="0.95"/>
                <path d="M21 10h5v16h-5z" fill="#F1CE95"/>
                <path d="M10 19h9v7h-9z" fill="#FFFFFF" fill-opacity="0.72"/>
            </svg>
            <div>
                <strong>پیشخوان بررسی پنل‌های دکولایف</strong>
                <span>نسخهٔ استاتیک برای GitHub Pages — همهٔ پنل‌ها، نشانی‌ها و حساب‌های تستی</span>
            </div>
        </div>
        <div class="header-meta">
            <span class="chip">فاز: {{label}}</span>
            <span class="chip">کامیت <code dir="ltr">{{commit}}</code></span>
            <span class="chip">ساخت: {{capturedAt}}</span>
        </div>
    </div>
</header>

<main class="wrap">
    <section class="intro card">
        <div>
            <p class="eyebrow">راهنمای بررسی محصول</p>
            <h1>هر پنل، یک حساب تستی و نمایش کامل روی گیت‌هاب پیج</h1>
            <p>
                این صفحه فهرست کامل پنل‌های پیاده‌سازی‌شدهٔ دکولایف است. همهٔ لینک‌ها شما را به نسخهٔ استاتیک همان
                صفحه در همین GitHub Pages می‌برند؛ صفحات با دادهٔ دمو و کد همین کامیت رندر شده‌اند و بین خودشان
                قابل پیمایش‌اند. فرم‌ها و ثبت‌نام واقعی فقط در اجرای محلی فعال‌اند.
            </p>
            <div class="live-row">
                <span class="strong">نشانی اجرای محلی (اختیاری):</span>
                <span class="live-url" dir="ltr">{{baseUrl}}</span>
                <button type="button" class="copy-btn" data-copy="{{baseUrl}}">کپی نشانی</button>
            </div>
            <div class="quick-links">
                <a class="btn btn-sm" href="guest/register.html">ثبت‌نام</a>
                <a class="btn btn-sm btn-ghost" href="guest/login.html">ورود</a>
                <a class="btn btn-sm btn-ghost" href="guest/home.html">فروشگاه</a>
                <a class="btn btn-sm btn-ghost" href="{{repoUrl}}" target="_blank" rel="noopener">مخزن گیت‌هاب</a>
            </div>
            <p class="hint">
                برای اجرای نسخهٔ تعاملی روی سیستم خود: <code dir="ltr">{{devUpCommand}}</code> — میل‌پیتر: <code dir="ltr">http://localhost:8025</code>
            </p>
        </div>
        <div class="stats" aria-label="خلاصهٔ پوشش">
            <div class="stat"><b>{{panelCount}}</b><span>پنل و سطح</span></div>
            <div class="stat"><b>{{userCount}}</b><span>حساب تستی</span></div>
            <div class="stat"><b>{{pageCount}}</b><span>صفحهٔ ثبت‌شده</span></div>
            <div class="stat"><b>{{statusSummary}}</b><span>وضعیت رندر</span></div>
        </div>
    </section>

    <section class="section" id="accounts">
        <div class="section-head">
            <div>
                <h2>حساب‌های تستی</h2>
                <p>همهٔ حساب‌ها با <code dir="ltr">{{password}}</code> ساخته می‌شوند و فقط در محیط محلی/دمو فعال‌اند.</p>
            </div>
            <button type="button" class="copy-btn" data-copy="{{password}}">کپی گذرواژهٔ همه</button>
        </div>
        <div class="table-wrap card">
            <table>
                <thead>
                <tr>
                    <th>نقش</th>
                    <th>نام</th>
                    <th>ورود (ایمیل)</th>
                    <th>موبایل</th>
                    <th>گذرواژه</th>
                    <th>آدرس پنل</th>
                    <th>عملیات</th>
                </tr>
                </thead>
                <tbody>
                {{usersRows}}
                </tbody>
            </table>
        </div>
        <div class="notes-grid">
            <div class="note-card card">
                <h3>کد پیامکی (OTP)</h3>
                <p>در صفحهٔ «تأیید شماره موبایل» کد در کادر زرد «کد آزمایشی» نمایش داده می‌شود؛ آخرین کد را با این دستور هم می‌بینید:</p>
                <code dir="ltr">{{demoOtpCommand}}</code>
            </div>
            <div class="note-card card">
                <h3>کد دومرحله‌ای مدیر</h3>
                <p>در اولین ورود، صفحهٔ <code dir="ltr">/admin/2fa</code> کلید ثبت را نشان می‌دهد. برای دموی سریع:</p>
                <code dir="ltr">{{demoTotpCommand}}</code>
            </div>
            <div class="note-card card">
                <h3>لینک بازاریاب و QR</h3>
                <p>کد معرف دمو <code dir="ltr">DEKODEMO</code> است. <a href="guest/r-dekodemo.html">مشاهدهٔ صفحهٔ ثبت‌نام با لینک معرف</a> — مسیر محلی: <code dir="ltr">{{referral}}</code> و QR در صفحهٔ «لینک و QR معرفی» پنل بازاریاب.</p>
                <p>پرداخت آزمایشی فقط در محیط <span dir="ltr">local</span> با درگاه <span dir="ltr">fake</span> فعال است.</p>
            </div>
        </div>
    </section>

    <section class="section" id="panels">
        <div class="section-head">
            <div>
                <h2>فهرست پنل‌ها و صفحه‌ها</h2>
                <p>ستون «مسیر واقعی» نشانی همان صفحه در استک محلی است؛ روی هر صفحه یا دکمهٔ پنل کلیک کنید تا نسخهٔ استاتیک آن در همین گیت‌هاب پیج باز شود.</p>
            </div>
            <div class="filters">
                <label class="filter-box">
                    <span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">جست‌وجو در پنل‌ها</span>
                    <input id="panel-filter" type="search" placeholder="جست‌وجو: پنل، صفحه یا مسیر…" autocomplete="off">
                </label>
            </div>
        </div>
        <nav class="toc" aria-label="پرش سریع به پنل‌ها">{{toc}}</nav>
        {{panels}}
    </section>

    <footer class="footer">
        <span>ساخته‌شده با <code dir="ltr">php artisan preview:capture</code> — کامیت <code dir="ltr">{{commit}}</code> ({{commitDate}})</span>
        <span><a href="{{workflowUrl}}" target="_blank" rel="noopener">گردش‌کار CI انتشار</a> · <a href="{{repoUrl}}" target="_blank" rel="noopener">مخزن</a></span>
    </footer>
</main>

<script>
(function () {
    var filter = document.getElementById('panel-filter');

    if (filter) {
        filter.addEventListener('input', function () {
            var query = filter.value.trim().toLowerCase();

            document.querySelectorAll('[data-panel]').forEach(function (panel) {
                var visible = 0;

                panel.querySelectorAll('tbody tr').forEach(function (row) {
                    var match = query === '' || row.textContent.toLowerCase().indexOf(query) !== -1;
                    row.hidden = !match;

                    if (match) {
                        visible++;
                    }
                });

                panel.hidden = visible === 0;
            });
        });
    }

    function fallbackCopy(value) {
        var area = document.createElement('textarea');
        area.value = value;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();

        try {
            document.execCommand('copy');
        } catch (error) {
            /* clipboard unavailable */
        }

        document.body.removeChild(area);
    }

    function copyValue(value) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(value).catch(function () {
                fallbackCopy(value);
            });
        }

        fallbackCopy(value);
        return Promise.resolve();
    }

    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            copyValue(button.getAttribute('data-copy') || '').then(function () {
                var original = button.textContent;
                button.textContent = 'کپی شد';
                button.classList.add('copied');

                window.setTimeout(function () {
                    button.textContent = original;
                    button.classList.remove('copied');
                }, 1400);
            });
        });
    });
})();
</script>
</body>
</html>
HTML;
    }

    private function resolveOutputPath(): string
    {
        $path = (string) $this->option('out');

        return Str::startsWith($path, '/') ? $path : base_path($path);
    }

    private function prepareDirectory(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0775, true);
        }

        // Clear previous captures so a removed screen or stale asset cannot linger in the portal.
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $target = $path.DIRECTORY_SEPARATOR.$entry;

            if (is_dir($target)) {
                File::deleteDirectory($target);
            } else {
                @unlink($target);
            }
        }
    }
}
