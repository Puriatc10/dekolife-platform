<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Application\CategoryService;
use App\Modules\Catalog\Application\ProductService;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Loyalty\Application\PointsLedger;
use App\Modules\Merchants\Application\MerchantProfileService;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Local demo dataset: a handful of Persian categories and products with placeholder images,
 * approved suppliers and a store, per-level prices, stock, seeded points (so the 4 %/5 % next
 * invoice tier shows), a marketer referral code and deterministic demo accounts.
 *
 * Refuses to run when APP_ENV is production — demo passwords are a local-only convenience.
 * Re-running is safe: every row upserts on its natural key and every service call is
 * idempotent.
 */
final class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo@1234';

    public const MARKETER_CODE = 'DEKODEMO';

    /** @var array<int, array{slug: string, name: string, sort: int}> */
    private const CATEGORIES = [
        ['slug' => 'parquet-laminate', 'name' => 'پارکت و لمینت', 'sort' => 1],
        ['slug' => 'tile-ceramic', 'name' => 'کاشی و سرامیک', 'sort' => 2],
        ['slug' => 'subfloor', 'name' => 'زیرسازی و کفسازی', 'sort' => 3],
        ['slug' => 'adhesive', 'name' => 'چسب و بندکشی', 'sort' => 4],
        ['slug' => 'accessories', 'name' => 'قرنیز و آکسسوری', 'sort' => 5],
    ];

    /** @var array<int, array{slug: string, name: string}> */
    private const BRANDS = [
        ['slug' => 'arda', 'name' => 'آرتا'],
        ['slug' => 'astara', 'name' => 'آستارا'],
        ['slug' => 'ceramica', 'name' => 'سرامیکا'],
        ['slug' => 'parsis', 'name' => 'پارسیس'],
        ['slug' => 'bono', 'name' => 'بونو'],
    ];

    /** @var array<int, array<string, mixed>> */
    private const PRODUCTS = [
        [
            'sku' => 'DEMO-1001', 'slug' => 'demo-parquet-8mm-arda',
            'name' => 'پارکت لمینت ۸ میلی‌متر آرتا کد ۱۰۲۱',
            'category' => 'parquet-laminate', 'brand' => 'arda', 'supplier' => 'a',
            'short' => 'پارکت لمینت ۸ میلی‌متری با روکش مقاوم و ثبت برند آرتا؛ مناسب فضاهای مسکونی.',
            'description' => "پارکت لمینت آرتا با ضخامت ۸ میلی‌متر و سیستم اتصال کلیک، برای اتاق خواب و پذیرایی مناسب است.\nابعاد تایل ۱۲۲۰ در ۱۹۰ میلی‌متر و سطح مقاوم در برابر خراش دارد.",
            'prices' => ['consumer' => 1_250_000, 'store' => 1_080_000, 'marketer' => 1_100_000, 'supplier' => 820_000],
            'stock' => 120,
            'specs' => [['label' => 'ضخامت', 'value' => '۸ میلی‌متر'], ['label' => 'ابعاد', 'value' => '۱۲۲۰ × ۱۹۰ میلی‌متر']],
            'image' => '01-demo-parquet-8mm-arda.svg',
        ],
        [
            'sku' => 'DEMO-1002', 'slug' => 'demo-parquet-10mm-arda',
            'name' => 'پارکت لمینت ۱۰ میلی‌متر آرتا کد ۲۰۵۰',
            'category' => 'parquet-laminate', 'brand' => 'arda', 'supplier' => 'a',
            'short' => 'پارکت لمینت ۱۰ میلی‌متری با عایق صدا و دوام بالا برای فضاهای پرتردد.',
            'description' => 'پارکت لمینت ۱۰ میلی‌متر آرتا با لایهٔ عایق صدا و مغزی HDF مرغوب تولید شده است.',
            'prices' => ['consumer' => 1_580_000, 'store' => 1_360_000, 'marketer' => 1_390_000, 'supplier' => 1_040_000],
            'stock' => 80,
            'specs' => [['label' => 'ضخامت', 'value' => '۱۰ میلی‌متر'], ['label' => 'کلاس مصرف', 'value' => '۳۲']],
            'image' => '02-demo-parquet-10mm-arda.svg',
        ],
        [
            'sku' => 'DEMO-1003', 'slug' => 'demo-parquet-spc-astara',
            'name' => 'پارکت SPC ضدآب آستارا',
            'category' => 'parquet-laminate', 'brand' => 'astara', 'supplier' => 'a',
            'short' => 'پارکت SPC کاملاً ضدآب با روکش سنگی؛ مناسب آشپزخانه و سرویس بهداشتی.',
            'description' => 'پارکت SPC آستارا هستهٔ سنگمصنوعی دارد و در برابر آب و رطوبت کاملاً مقاوم است.',
            'prices' => ['consumer' => 1_950_000, 'store' => 1_690_000, 'marketer' => 1_720_000, 'supplier' => 1_300_000],
            'stock' => 60,
            'specs' => [['label' => 'ضخامت', 'value' => '۵ میلی‌متر'], ['label' => 'مقاومت', 'value' => 'ضدآب ۱۰۰٪']],
            'image' => '03-demo-parquet-spc-astara.svg',
        ],
        [
            'sku' => 'DEMO-1004', 'slug' => 'demo-pvc-roll-hilan',
            'name' => 'کفپوش PVC رولی هیلان',
            'category' => 'parquet-laminate', 'brand' => 'astara', 'supplier' => 'a',
            'short' => 'کفپوش PVC رولی با نصب سریع و نگهداری آسان برای فضاهای اداری و تجاری.',
            'description' => 'کفپوش PVC رولی هیلان با عرض دو متر و لایهٔ محافظ، گزینه‌ای اقتصادی برای بازسازی کف است.',
            'prices' => ['consumer' => 780_000, 'store' => 680_000, 'marketer' => 700_000, 'supplier' => 520_000],
            'stock' => 200,
            'specs' => [['label' => 'عرض رول', 'value' => '۲ متر'], ['label' => 'ضخامت', 'value' => '۱٫۵ میلی‌متر']],
            'image' => '04-demo-pvc-roll-hilan.svg',
        ],
        [
            'sku' => 'DEMO-1005', 'slug' => 'demo-subfloor-foam',
            'name' => 'زیرپارکت فوم ۳ میلی‌متری',
            'category' => 'subfloor', 'brand' => 'parsis', 'supplier' => 'a',
            'short' => 'زیرپارکت فوم ۳ میلی‌متری برای نصب یکنواخت‌تر و کاهش صدای پای پارکت.',
            'description' => 'زیرپارکت فوم پارسیس عایق رطوبت سبک است و سطح را برای نصب پارکت یکنواخت می‌کند.',
            'prices' => ['consumer' => 190_000, 'store' => 160_000, 'marketer' => 168_000, 'supplier' => 120_000],
            'stock' => 500,
            'specs' => [['label' => 'ضخامت', 'value' => '۳ میلی‌متر'], ['label' => 'پوشش', 'value' => '۲۰ متر مربع']],
            'image' => '05-demo-subfloor-foam.svg',
        ],
        [
            'sku' => 'DEMO-1006', 'slug' => 'demo-skirting-mdf',
            'name' => 'قرنیز MDF روکش‌دار ۸ سانتی‌متری',
            'category' => 'accessories', 'brand' => 'arda', 'supplier' => 'a',
            'short' => 'قرنیز MDF با روکش PVC هم‌رنگ پارکت؛ طول ۲٫۴ متر.',
            'description' => 'قرنیز MDF روکش‌دار آرتا با مقطع ۸ سانتی‌متر و لبهٔ ضدآب برای پوشش درز دیوار و کف.',
            'prices' => ['consumer' => 240_000, 'store' => 205_000, 'marketer' => 215_000, 'supplier' => 155_000],
            'stock' => 300,
            'specs' => [['label' => 'طول', 'value' => '۲۴۰۰ میلی‌متر'], ['label' => 'ارتفاع', 'value' => '۸۰ میلی‌متر']],
            'image' => '06-demo-skirting-mdf.svg',
        ],
        [
            'sku' => 'DEMO-1007', 'slug' => 'demo-threshold-oak',
            'name' => 'آستانه در چوب بلوط',
            'category' => 'accessories', 'brand' => 'parsis', 'supplier' => 'a',
            'short' => 'آستانه در چوب بلوط برای پوشش درز میان دو کفپوش مختلف.',
            'description' => 'آستانه در چوب طبیعی بلوط با طول ۹۰ سانتی‌متر و پرداخت روغنی مات.',
            'prices' => ['consumer' => 320_000, 'store' => 270_000, 'marketer' => 285_000, 'supplier' => 210_000],
            'stock' => 150,
            'specs' => [['label' => 'جنس', 'value' => 'چوب بلوط'], ['label' => 'طول', 'value' => '۹۰ سانتی‌متر']],
            'image' => '07-demo-threshold-oak.svg',
        ],
        [
            'sku' => 'DEMO-1008', 'slug' => 'demo-parquet-glue-15kg',
            'name' => 'چسب پارکت پایه آب ۱۵ کیلویی',
            'category' => 'adhesive', 'brand' => 'bono', 'supplier' => 'a',
            'short' => 'چسب پایه آب با چسبندگی بالا برای نصب پارکت و کفپوش چوبی.',
            'description' => 'چسب پارکت بونو پایه آب، بدون بوی آزاردهنده و مناسب نصب روی سطح‌های سیمانی و چوبی.',
            'prices' => ['consumer' => 1_450_000, 'store' => 1_230_000, 'marketer' => 1_280_000, 'supplier' => 950_000],
            'stock' => 90,
            'specs' => [['label' => 'وزن', 'value' => '۱۵ کیلوگرم'], ['label' => 'پایه', 'value' => 'آب']],
            'image' => '08-demo-parquet-glue-15kg.svg',
        ],
        [
            'sku' => 'DEMO-2001', 'slug' => 'demo-porcelain-60x60',
            'name' => 'کاشی پرسلان ۶۰×۶۰ سرامیکا',
            'category' => 'tile-ceramic', 'brand' => 'ceramica', 'supplier' => 'b',
            'short' => 'کاشی پرسلان ۶۰×۶۰ با جذب آب کم و سطح مات؛ مناسب کف و دیوار.',
            'description' => 'پرسلان ۶۰×۶۰ سرامیکا با بدنهٔ متراکم و طراحی سنگ طبیعی، مقاوم در برابر سایش است.',
            'prices' => ['consumer' => 690_000, 'store' => 590_000, 'marketer' => 610_000, 'supplier' => 450_000],
            'stock' => 400,
            'specs' => [['label' => 'ابعاد', 'value' => '۶۰۰ × ۶۰۰ میلی‌متر'], ['label' => 'جذب آب', 'value' => 'کمتر از ۰٫۵٪']],
            'image' => '09-demo-porcelain-60x60.svg',
        ],
        [
            'sku' => 'DEMO-2002', 'slug' => 'demo-ceramic-floor-50x50',
            'name' => 'سرامیک کف ۵۰×۵۰ پارسیس',
            'category' => 'tile-ceramic', 'brand' => 'parsis', 'supplier' => 'b',
            'short' => 'سرامیک کف ۵۰×۵۰ با سطح ضدلغزش برای فضاهای مسکونی و عمومی.',
            'description' => 'سرامیک کف پارسیس با لعاب مات و ضریب اصطکاک مناسب برای فضاهای پرتردد.',
            'prices' => ['consumer' => 420_000, 'store' => 360_000, 'marketer' => 375_000, 'supplier' => 280_000],
            'stock' => 600,
            'specs' => [['label' => 'ابعاد', 'value' => '۵۰۰ × ۵۰۰ میلی‌متر'], ['label' => 'سطح', 'value' => 'ضدلغزش']],
            'image' => '10-demo-ceramic-floor-50x50.svg',
        ],
        [
            'sku' => 'DEMO-2003', 'slug' => 'demo-wall-tile-30x90',
            'name' => 'کاشی دیواری ۳۰×۹۰ سرامیکا',
            'category' => 'tile-ceramic', 'brand' => 'ceramica', 'supplier' => 'b',
            'short' => 'کاشی دیواری ۳۰×۹۰ با طراحی مدرن و درز کم برای آشپزخانه و حمام.',
            'description' => 'کاشی دیواری سرامیکا با ابعاد ۳۰×۹۰ سانتی‌متر و لعاب براق، جلوه‌ای یکپارچه روی دیوار ایجاد می‌کند.',
            'prices' => ['consumer' => 510_000, 'store' => 440_000, 'marketer' => 455_000, 'supplier' => 340_000],
            'stock' => 350,
            'specs' => [['label' => 'ابعاد', 'value' => '۳۰۰ × ۹۰۰ میلی‌متر'], ['label' => 'لعاب', 'value' => 'براق']],
            'image' => '11-demo-wall-tile-30x90.svg',
        ],
        [
            'sku' => 'DEMO-2004', 'slug' => 'demo-stair-tile-30x30',
            'name' => 'سرامیک پله ۳۰×۳۰',
            'category' => 'tile-ceramic', 'brand' => 'ceramica', 'supplier' => 'b',
            'short' => 'سرامیک پله ۳۰×۳۰ با لبهٔ ضدلغزش و مقاومت بالا در برابر ضربه.',
            'description' => 'سرامیک پله سرامیکا با گوشهٔ گرد و لبهٔ ضدلغزش برای پله‌های داخلی و خارجی.',
            'prices' => ['consumer' => 380_000, 'store' => 325_000, 'marketer' => 340_000, 'supplier' => 250_000],
            'stock' => 250,
            'specs' => [['label' => 'ابعاد', 'value' => '۳۰۰ × ۳۰۰ میلی‌متر'], ['label' => 'کاربرد', 'value' => 'پله']],
            'image' => '12-demo-stair-tile-30x30.svg',
        ],
        [
            'sku' => 'DEMO-2005', 'slug' => 'demo-tile-adhesive-25kg',
            'name' => 'چسب کاشی و سرامیک ۲۵ کیلویی',
            'category' => 'adhesive', 'brand' => 'bono', 'supplier' => 'b',
            'short' => 'چسب کاشی و سرامیک پودری ۲۵ کیلویی برای نصب کف و دیوار.',
            'description' => 'چسب کاشی بونو با مقاومت چسبندگی بالا و زمان کار مناسب برای نصب کاشی و پرسلان.',
            'prices' => ['consumer' => 560_000, 'store' => 480_000, 'marketer' => 500_000, 'supplier' => 370_000],
            'stock' => 220,
            'specs' => [['label' => 'وزن', 'value' => '۲۵ کیلوگرم'], ['label' => 'نوع', 'value' => 'پودری']],
            'image' => '13-demo-tile-adhesive-25kg.svg',
        ],
        [
            'sku' => 'DEMO-2006', 'slug' => 'demo-grout-5kg',
            'name' => 'دوغاب بندکشی ۵ کیلویی',
            'category' => 'adhesive', 'brand' => 'bono', 'supplier' => 'b',
            'short' => 'دوغاب بندکشی ۵ کیلویی نانو با مقاومت در برابر رطوبت و لکه.',
            'description' => 'دوغاب بندکشی بونو برای پرکردن درز کاشی و سرامیک با سطح یکدست و ضدلک.',
            'prices' => ['consumer' => 210_000, 'store' => 180_000, 'marketer' => 190_000, 'supplier' => 135_000],
            'stock' => 300,
            'specs' => [['label' => 'وزن', 'value' => '۵ کیلوگرم'], ['label' => 'ویژگی', 'value' => 'ضدلک']],
            'image' => '14-demo-grout-5kg.svg',
        ],
        [
            'sku' => 'DEMO-2007', 'slug' => 'demo-levelling-compound',
            'name' => 'پودر خودتراز کفسازی ۲۵ کیلویی',
            'category' => 'subfloor', 'brand' => 'parsis', 'supplier' => 'b',
            'short' => 'پودر خودتراز ۲۵ کیلویی برای تسطیح کف پیش از نصب پارکت و سرامیک.',
            'description' => 'پودر خودتراز پارسیس با روانی بالا، سطح کف را پیش از کفپوش‌کشی کاملاً تراز می‌کند.',
            'prices' => ['consumer' => 480_000, 'store' => 410_000, 'marketer' => 430_000, 'supplier' => 315_000],
            'stock' => 180,
            'specs' => [['label' => 'وزن', 'value' => '۲۵ کیلوگرم'], ['label' => 'ضخامت اجرا', 'value' => '۲ تا ۱۰ میلی‌متر']],
            'image' => '15-demo-levelling-compound.svg',
        ],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoSeeder در محیط production قابل اجرا نیست.');
        }

        $this->call(RolePermissionSeeder::class);

        $admin = $this->account('admin@dekolife.test', '09120000001', 'مدیر دمو', RoleCode::Admin);
        $store = $this->account('store@dekolife.test', '09120000002', 'فروشگاه دمو دکور', RoleCode::Store);
        $supplierA = $this->account('supplier@dekolife.test', '09120000003', 'پارس دکور', RoleCode::Supplier);
        $supplierB = $this->account('supplier2@dekolife.test', '09120000006', 'آریا سرام', RoleCode::Supplier);
        $marketer = $this->account('marketer@dekolife.test', '09120000004', 'بازاریاب دمو', RoleCode::Marketer);
        $consumer = $this->account('consumer@dekolife.test', '09120000005', 'مصرف‌کنندهٔ دمو', RoleCode::Consumer);

        $marketer->forceFill(['referral_code' => self::MARKETER_CODE])->save();
        $store->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();
        $consumer->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();

        $this->approvedProfile($admin, $store, 'store', $marketer, [
            'business_name' => 'فروشگاه دمو دکور',
            'owner_name' => 'مالک فروشگاه نمونه',
            'national_id' => '0312345674',
            'province' => 'تهران',
            'city' => 'تهران',
            'postal_code' => '1594733111',
            'address' => 'تهران، خیابان ولیعصر، پلاک ۱۲',
            'phone' => '02188880000',
        ]);

        $this->approvedProfile($admin, $supplierA, 'supplier', null, [
            'business_name' => 'پارس دکور',
            'owner_name' => 'مدیر پارس دکور',
            'national_id' => '1234567891',
            'province' => 'تهران',
            'city' => 'تهران',
            'postal_code' => '1934567890',
            'address' => 'شهرک صنعتی عباس‌آباد، سالن ۳',
            'phone' => '02177770001',
        ]);

        $this->approvedProfile($admin, $supplierB, 'supplier', null, [
            'business_name' => 'آریا سرام',
            'owner_name' => 'مدیر آریا سرام',
            'national_id' => '0456789121',
            'province' => 'یزد',
            'city' => 'میبد',
            'postal_code' => '8971234567',
            'address' => 'شهرک صنعتی میبد، بلوک ۵',
            'phone' => '03577770002',
        ]);

        $this->seedCatalog($supplierA, $supplierB);

        $ledger = app(PointsLedger::class);
        $ledger->award($store, 120, 'demo_seed', 'demo:seed:points:store');
        $ledger->award($consumer, 45, 'demo_seed', 'demo:seed:points:consumer');

        if ($this->command !== null) {
            $this->command->table(
                ['نقش', 'نام', 'ورود با ایمیل', 'موبایل', 'گذرواژه'],
                [
                    ['مدیر', $admin->name, $admin->email, $admin->mobile, self::PASSWORD],
                    ['تأمین‌کننده ۱', $supplierA->name, $supplierA->email, $supplierA->mobile, self::PASSWORD],
                    ['تأمین‌کننده ۲', $supplierB->name, $supplierB->email, $supplierB->mobile, self::PASSWORD],
                    ['فروشگاه (خریدار)', $store->name, $store->email, $store->mobile, self::PASSWORD],
                    ['مصرف‌کننده', $consumer->name, $consumer->email, $consumer->mobile, self::PASSWORD],
                    ['بازاریاب', $marketer->name, $marketer->email, $marketer->mobile, self::PASSWORD],
                ],
            );
            $this->command->info('لینک معرف بازاریاب: /r/'.self::MARKETER_CODE);
        }
    }

    private function account(string $email, string $mobile, string $name, RoleCode ...$roles): User
    {
        /** @var User $user */
        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'mobile' => $mobile,
                'password' => Hash::make(self::PASSWORD),
                'must_change_password' => false,
                'is_active' => true,
                'mobile_verified_at' => now(),
            ],
        );

        foreach ($roles as $role) {
            $user->assignRole($role);
        }

        return $user->refresh();
    }

    /**
     * @param  array<string, string>  $data
     */
    private function approvedProfile(
        User $admin,
        User $user,
        string $type,
        ?User $marketer,
        array $data,
    ): void {
        $existing = MerchantProfile::query()
            ->where('user_id', $user->getKey())
            ->where('type', $type)
            ->first();

        if ($existing?->isApproved() === true) {
            return;
        }

        $service = app(MerchantProfileService::class);
        $profile = $existing !== null && $existing->isPending()
            ? $existing
            : $service->submit($user, $type, $data, $marketer);

        $service->approve($profile, $admin);
    }

    private function seedCatalog(User $supplierA, User $supplierB): void
    {
        $categoryService = app(CategoryService::class);
        $productService = app(ProductService::class);

        $categories = [];

        foreach (self::CATEGORIES as $row) {
            $category = Category::query()->where('slug', $row['slug'])->first();

            if ($category === null) {
                $category = $categoryService->create([
                    'slug' => $row['slug'],
                    'name_fa' => $row['name'],
                    'sort_order' => $row['sort'],
                ]);
            }

            $categories[$row['slug']] = $category;
        }

        $brands = [];

        foreach (self::BRANDS as $row) {
            /** @var Brand $brand */
            $brand = Brand::query()->updateOrCreate(
                ['slug' => $row['slug']],
                ['name_fa' => $row['name'], 'is_active' => true],
            );

            $brands[$row['slug']] = $brand;
        }

        foreach (self::PRODUCTS as $row) {
            $supplier = $row['supplier'] === 'a' ? $supplierA : $supplierB;

            /** @var array<string, array{amount: int}> $prices */
            $prices = [];

            foreach ($row['prices'] as $role => $amount) {
                $prices[$role] = ['amount' => $amount];
            }

            $payload = [
                'category_id' => $categories[$row['category']]->getKey(),
                'brand_id' => $brands[$row['brand']]->getKey(),
                'sku' => $row['sku'],
                'slug' => $row['slug'],
                'name' => $row['name'],
                'short_description' => $row['short'],
                'description' => $row['description'],
                'status' => Product::STATUS_PUBLISHED,
                'prices' => $prices,
                'stock' => $row['stock'],
                'media' => [[
                    'type' => 'image',
                    'url' => '/demo/products/'.$row['image'],
                    'alt' => $row['name'],
                ]],
                'specs' => $row['specs'],
            ];

            $existing = Product::query()->where('sku', $row['sku'])->first();

            if ($existing === null) {
                $productService->create($supplier, $payload);
            } else {
                $productService->update($existing, $payload);
            }
        }
    }
}
