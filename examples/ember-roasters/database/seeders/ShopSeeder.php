<?php

namespace Database\Seeders;

use App\Admin\OrderResource;
use App\Admin\ProductResource;
use App\Enums\OrderStatus;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use WebtopUs\Admin\Audit\AuditEvent;
use WebtopUs\Admin\Audit\AuditRecorder;
use WebtopUs\Admin\Models\AdminRole;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\TwoFactor\Totp;
use WebtopUs\Admin\TwoFactor\TwoFactor;
use WebtopUs\Admin\TwoFactor\TwoFactorMethod;

/**
 * Seeds Ember Roasters, the demo coffee shop used for the documentation's screenshots.
 */
class ShopSeeder extends Seeder
{
    private const STORY = <<<'MARKDOWN'
        ## From the washing station

        Grown by **640 smallholders** around Kochere, and dried slowly on raised beds.

        - Picked by hand from November to January
        - Roasted in Hamburg every _Tuesday_

        | Brew | Grams |
        | --- | ---: |
        | Filter | 15 |
        | AeroPress | 14 |

        [How we buy coffee](https://emberroasters.example/sourcing)
        MARKDOWN;

    private const LANGUAGES = [
        'AT' => 'de', 'BE' => 'nl', 'HR' => 'hr', 'CZ' => 'cs', 'DK' => 'da', 'FI' => 'fi', 'FR' => 'fr', 'DE' => 'de', 'IE' => 'en', 'IT' => 'it',
        'NL' => 'nl', 'NO' => 'nb', 'PL' => 'pl', 'PT' => 'pt', 'RO' => 'ro', 'ES' => 'es', 'SE' => 'sv', 'CH' => 'de', 'GB' => 'en',
    ];

    private const TIMEZONES = [
        'AT' => 'Europe/Vienna', 'BE' => 'Europe/Brussels', 'HR' => 'Europe/Zagreb', 'CZ' => 'Europe/Prague', 'DK' => 'Europe/Copenhagen',
        'FI' => 'Europe/Helsinki', 'FR' => 'Europe/Paris', 'DE' => 'Europe/Berlin', 'IE' => 'Europe/Dublin', 'IT' => 'Europe/Rome',
        'NL' => 'Europe/Amsterdam', 'NO' => 'Europe/Oslo', 'PL' => 'Europe/Warsaw', 'PT' => 'Europe/Lisbon', 'RO' => 'Europe/Bucharest',
        'ES' => 'Europe/Madrid', 'SE' => 'Europe/Stockholm', 'CH' => 'Europe/Zurich', 'GB' => 'Europe/London',
    ];

    /**
     * Seed categories, tags, products, customers and four months of orders.
     */
    public function run(): void
    {
        mt_srand(20261128);

        $categories = $this->categories();
        $tags = $this->tags();
        $products = $this->products($categories, $tags);
        $customers = $this->customers();

        $this->orders($products, $customers);
        $this->banners();
        $staff = $this->staff();
        $this->history($staff);
    }

    /**
     * A short history for the first product and the latest shipped order, as staff would have left it, for the History screen.
     *
     * The records are wound back to their first values, then changed step by step to the seeded ones, so every entry is real.
     *
     * @param  array<string, AdminUser>  $staff
     */
    private function history(array $staff): void
    {
        $resource = app(ProductResource::class);
        $product = Product::query()->orderBy('id')->firstOrFail();
        $final = $product->only(['status', 'is_featured', 'price', 'stock']);

        $steps = [
            [18, null, ['status' => 'draft', 'is_featured' => false, 'price' => '15.50', 'stock' => 120], AuditEvent::Created, []],
            [16, $staff['sara'], ['status' => 'active', 'is_featured' => true], AuditEvent::Updated, []],
            [9, $staff['sara'], ['price' => $final['price']], AuditEvent::Updated, []],
            [2, $staff['leo'], ['stock' => $final['stock']], AuditEvent::Updated, ['inline' => 'stock']],
        ];

        foreach ($steps as [$daysAgo, $user, $values, $event, $meta]) {
            Carbon::setTestNow(now()->subDays($daysAgo)->setTime(9 + $daysAgo % 7, 10 + $daysAgo));
            $before = $event === AuditEvent::Created ? null : AuditRecorder::snapshot($resource, $product);
            $product->forceFill($values)->saveQuietly();
            AuditRecorder::record($resource, $product, $event, $before, AuditRecorder::snapshot($resource, $product), meta: $meta, user: $user ?? $staff['sara']);
            Carbon::setTestNow();
        }

        $order = Order::query()->where('status', OrderStatus::Shipped)->latest()->firstOrFail();
        $orders = app(OrderResource::class);
        $shippedOn = $order->shipped_on;

        Carbon::setTestNow(CarbonImmutable::parse($order->created_at)->addHours(20)->min(now()->subHour()));
        $order->forceFill(['status' => OrderStatus::Paid, 'shipped_on' => null])->saveQuietly();
        $before = AuditRecorder::snapshot($orders, $order);
        $order->forceFill(['status' => OrderStatus::Shipped, 'shipped_on' => $shippedOn])->saveQuietly();
        AuditRecorder::record($orders, $order, AuditEvent::Action, $before, AuditRecorder::snapshot($orders, $order), 'ship', user: $staff['leo']);
        Carbon::setTestNow();
    }

    /**
     * Three staff logins with roles, for the roles and two-factor screens. Leo has two-factor turned on.
     *
     * @return array<string, AdminUser> keyed by first name, in lower case
     */
    private function staff(): array
    {
        $roles = [
            'Shop manager' => [
                'categories.view', 'categories.create', 'categories.update', 'categories.delete',
                'products.view', 'products.create', 'products.update', 'products.delete', 'products.restore', 'products.forceDelete',
                'tags.view', 'tags.create', 'tags.update', 'tags.delete',
                'orders.view', 'orders.update', 'customers.view', 'customers.update',
                'banners.view', 'banners.create', 'banners.update', 'banners.delete', 'files.manage',
            ],
            'Packer' => ['orders.view', 'orders.update', 'products.view', 'customers.view'],
            'Accountant' => ['orders.view', 'customers.view', 'logs.view'],
        ];

        $created = [];
        $staff = [];

        foreach ($roles as $name => $permissions) {
            $created[$name] = AdminRole::create(['name' => $name, 'is_super' => false, 'permissions' => $permissions]);
        }

        $people = [
            ['Sara Iqbal', 'sara@example.com', 'Shop manager'],
            ['Leo Brandt', 'leo@example.com', 'Packer'],
            ['Tom Novak', 'tom@example.com', 'Accountant'],
        ];

        foreach ($people as [$name, $email, $role]) {
            $user = new AdminUser;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ])->save();
            $user->adminRoles()->attach($created[$role]->id);

            if ($email === 'leo@example.com') {
                TwoFactor::enable($user, TwoFactorMethod::Authenticator, Totp::generateSecret());
            }

            $staff[Str::lower(Str::before($name, ' '))] = $user;
        }

        return $staff;
    }

    /**
     * A shared media library on the public disk, and the banners that pick from it, for the FileManager field.
     */
    private function banners(): void
    {
        $library = [
            'media/banners/autumn-harvest.webp' => 'kochere-washed-beans.webp',
            'media/banners/brew-better-at-home.webp' => 'pour-over-starter-kit.webp',
            'media/banners/decaf-week.webp' => 'sugarcane-decaf.webp',
            'media/banners/espresso-days.webp' => 'ember-espresso.webp',
            'media/campaigns/winter-2026/solstice-blend.webp' => 'winter-solstice-blend.webp',
            'media/campaigns/winter-2026/gift-box.webp' => 'discovery-box.webp',
            'media/campaigns/winter-2026/hand-grinder.webp' => 'hand-grinder-pro.webp',
            'media/press/huila-farm-visit.webp' => 'huila-la-esperanza-beans.webp',
            'media/press/guji-cupping.webp' => 'guji-hambela-natural-beans.webp',
            'media/roastery/bags-on-the-bench.webp' => 'night-owl.webp',
            'media/roastery/kenya-green-beans.webp' => 'nyeri-gatomboya-beans.webp',
            'media/roastery/cerrado-close-up.webp' => 'cerrado-mineiro-beans.webp',
        ];

        Storage::disk('public')->deleteDirectory('media');

        foreach ($library as $path => $source) {
            $this->storeImage($path, $source);
        }

        $today = CarbonImmutable::now();

        $banners = [
            ['Autumn harvest is in', 'home', 'media/banners/autumn-harvest.webp', 'https://emberroasters.example/collections/new-harvest', true, $today->subDays(20), $today->addDays(25)],
            ['Brew better at home', 'shop', 'media/banners/brew-better-at-home.webp', 'https://emberroasters.example/collections/brewing-gear', true, $today->subDays(45), null],
            ['Winter Solstice Blend', 'home', 'media/campaigns/winter-2026/solstice-blend.webp', 'https://emberroasters.example/products/winter-solstice-blend', false, $today->addDays(14), $today->addDays(60)],
            ['Gifts for coffee lovers', 'newsletter', 'media/campaigns/winter-2026/gift-box.webp', 'https://emberroasters.example/collections/gift-sets', false, $today->addDays(5), $today->addDays(35)],
            ['Decaf week', 'shop', 'media/banners/decaf-week.webp', 'https://emberroasters.example/collections/decaf', false, $today->subDays(90), $today->subDays(83)],
        ];

        foreach ($banners as [$title, $placement, $image, $link, $isActive, $startsOn, $endsOn]) {
            Banner::create([
                'title' => $title,
                'placement' => $placement,
                'image' => $image,
                'link' => $link,
                'is_active' => $isActive,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn?->toDateString(),
            ]);
        }
    }

    /**
     * The shop's one-line tagline. The first coffees are translated, the rest are in English only, as in a shop still working through its translations.
     *
     * @param  list<string>  $notes
     * @return array<string, string>
     */
    private function tagline(int $index, array $notes): array
    {
        return [
            0 => ['en' => 'Jasmine and bergamot, bright as a spring morning', 'de' => 'Jasmin und Bergamotte, hell wie ein Frühlingsmorgen', 'fr' => 'Jasmin et bergamote, lumineux comme un matin de printemps'],
            1 => ['en' => 'Red apple and caramel, our everyday favourite', 'de' => 'Roter Apfel und Karamell, unser Liebling für jeden Tag', 'fr' => 'Pomme rouge et caramel, notre favori de tous les jours'],
            2 => ['en' => 'Blackcurrant and grapefruit, bold and juicy', 'de' => 'Schwarze Johannisbeere und Grapefruit, kräftig und saftig', 'fr' => 'Cassis et pamplemousse, intense et juteux'],
            3 => ['en' => 'Peach and honey from the hills of Marcala', 'de' => 'Pfirsich und Honig aus den Hügeln von Marcala'],
        ][$index] ?? ['en' => ucfirst("{$notes[0]}, {$notes[1]} and {$notes[2]}")];
    }

    /**
     * @return array<string, Category>
     */
    private function categories(): array
    {
        $rows = [
            ['Single origin', 'Coffees from one farm or washing station, roasted to show where they come from.', '#b45309'],
            ['House blends', 'Balanced, dependable coffees for every day, built from seasonal lots.', '#7c3aed'],
            ['Espresso', 'Roasted a little longer for sweetness and body under pressure.', '#be123c'],
            ['Decaf', 'Sugarcane and Swiss Water decaffeinated coffees that still taste of something.', '#0f766e'],
            ['Brewing gear', 'Drippers, grinders, kettles and scales we use in the roastery.', '#334155'],
            ['Gift sets', 'Boxed coffees and gear, wrapped and ready to send.', '#1d4ed8'],
        ];

        $categories = [];

        foreach ($rows as $order => [$name, $description, $color]) {
            $categories[$name] = Category::create([
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $description,
                'color' => $color,
                'sort_order' => ($order + 1) * 10,
                'is_visible' => $name !== 'Gift sets',
            ]);
        }

        $this->nestCategories($categories);

        return $categories;
    }

    /**
     * Group the shop menu three levels deep: Coffee holds the four coffee categories, and Single origin its regions.
     * The products stay in the seeded six, which keep their ids.
     *
     * @param  array<string, Category>  $categories
     */
    private function nestCategories(array $categories): void
    {
        $coffee = Category::create([
            'name' => 'Coffee',
            'slug' => 'coffee',
            'description' => 'Every coffee we roast, whole bean or ground to order.',
            'color' => '#92400e',
            'sort_order' => 10,
        ]);

        $regions = [
            ['Africa', 'Ethiopia, Kenya and Rwanda: bright, floral and fruity.', '#c2410c'],
            ['Latin America', 'Colombia, Brazil and Honduras: sweet, round and chocolatey.', '#a16207'],
            ['Asia Pacific', 'Sumatra and beyond: earthy, spicy and heavy.', '#15803d'],
        ];

        foreach ($regions as $order => [$name, $description, $color]) {
            Category::create([
                'parent_id' => $categories['Single origin']->id,
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $description,
                'color' => $color,
                'sort_order' => ($order + 1) * 10,
            ]);
        }

        foreach (['Single origin', 'House blends', 'Espresso', 'Decaf'] as $order => $name) {
            $categories[$name]->update(['parent_id' => $coffee->id, 'sort_order' => ($order + 1) * 10]);
        }

        $categories['Brewing gear']->update(['sort_order' => 20]);
        $categories['Gift sets']->update(['sort_order' => 30]);

        $this->moreCategories($categories);
    }

    /**
     * Fill the shop menu past one list page: 27 top level categories, 25 to a page, many with their own, three levels deep.
     * None of them hold products.
     *
     * @param  array<string, Category>  $categories
     */
    private function moreCategories(array $categories): void
    {
        $this->categoryTree([
            ['Pour over', 'Cones, filters and servers for a clean, bright cup.', '#0369a1', [
                ['Drippers', 'Ceramic, glass and plastic cones.', '#0284c7'],
                ['Servers', 'Glass carafes to brew into.', '#0ea5e9'],
            ]],
            ['Immersion', 'French presses and cold brew makers.', '#4338ca'],
            ['Kettles', 'Gooseneck kettles for a steady pour.', '#475569'],
            ['Scales', 'Scales with timers, to brew by weight.', '#64748b'],
        ], $categories['Brewing gear']->id);

        $this->categoryTree([
            ['Tea', 'Loose leaf teas for the days coffee is not the answer.', '#4d7c0f', [
                ['Green tea', 'Sencha, gyokuro and Chinese pan-fired greens.', '#65a30d'],
                ['Black tea', 'Assam, Darjeeling and breakfast blends.', '#78350f'],
                ['Oolong', 'Rolled and twisted teas from Taiwan and Fujian.', '#a16207'],
                ['Herbal infusions', 'Rooibos, mint and chamomile, with no caffeine.', '#16a34a'],
            ]],
            ['Grinders', 'Burr grinders for every budget and brew method.', '#57534e', [
                ['Hand grinders', 'Quiet, portable and precise.', '#78716c'],
                ['Electric grinders', 'For filter, espresso or both.', '#44403c'],
                ['Burrs and parts', 'Replacement burrs, hoppers and dosing cups.', '#a8a29e'],
            ]],
            ['Espresso machines', 'Home machines we have tested on our own bar.', '#9f1239', [
                ['Single boiler', 'A first machine for espresso at home.', '#be123c'],
                ['Dual boiler', 'Brew and steam at the same time.', '#e11d48'],
                ['Lever machines', 'No pump, all by hand.', '#881337'],
            ]],
            ['Cups and mugs', 'Something to drink it from.', '#c2410c', [
                ['Ceramic mugs', 'Thrown by potters near the roastery.', '#ea580c'],
                ['Glassware', 'Double-walled glasses for espresso and milk drinks.', '#fb923c'],
                ['Travel cups', 'Leak-proof and keeps it hot.', '#9a3412'],
            ]],
            ['Filters and papers', 'Paper and cloth filters for every brewer.', '#d6d3d1'],
            ['Storage', 'Keep beans fresh after opening.', '#0f766e', [
                ['Canisters', 'Airtight tins with a one-way valve.', '#14b8a6'],
                ['Vacuum jars', 'Pump the air out for longer freshness.', '#115e59'],
            ]],
            ['Cleaning and care', 'Keep machines and grinders working.', '#0891b2', [
                ['Descalers', 'For kettles and espresso machines.', '#06b6d4'],
                ['Brushes and tools', 'Group head brushes and grinder cleaners.', '#155e75'],
            ]],
            ['Water', 'Mineral packets and filters for better brewing water.', '#2563eb'],
            ['Milk and alternatives', 'For lattes and flat whites.', '#f5f5f4', [
                ['Oat drinks', 'Barista editions that steam well.', '#d6d3d1'],
                ['Barista milk', 'Whole milk from a local dairy.', '#e7e5e4'],
            ]],
            ['Syrups and sauces', 'Vanilla, caramel and chocolate.', '#b45309'],
            ['Chocolate and snacks', 'Something sweet with your coffee.', '#7c2d12', [
                ['Chocolate bars', 'Bean to bar, from makers we know.', '#451a03'],
                ['Biscuits', 'Baked for dunking.', '#d97706'],
            ]],
            ['Books', 'On coffee, from farm to cup.', '#6d28d9'],
            ['Apparel', 'Wear the roastery.', '#18181b', [
                ['T-shirts', 'Organic cotton, printed locally.', '#27272a'],
                ['Hoodies', 'For early roasting shifts.', '#3f3f46'],
                ['Caps and beanies', 'One size fits most.', '#52525b'],
            ]],
            ['Gift cards', 'Let them choose.', '#db2777'],
            ['Subscriptions', 'Fresh coffee on a schedule.', '#7e22ce', [
                ['Monthly coffee', 'A new single origin every month.', '#9333ea'],
                ['Office plans', 'Enough coffee for the whole team.', '#6b21a8'],
            ]],
            ['Wholesale', 'Coffee for businesses.', '#1e3a8a', [
                ['Cafés', 'Espresso blends and training for coffee shops.', '#1e40af'],
                ['Restaurants', 'After-dinner espresso and filter.', '#1d4ed8'],
                ['Offices', 'Bulk bags and machine service.', '#3b82f6'],
            ]],
            ['Classes and events', 'Learn at the roastery.', '#be185d', [
                ['Cupping sessions', 'Taste this season\'s coffees with the roasters.', '#db2777'],
                ['Barista courses', 'From the first shot to latte art.', '#9d174d', [
                    ['Beginner courses', 'Grinding, dosing and pulling a shot.', '#ec4899'],
                    ['Latte art', 'Hearts, tulips and rosettas.', '#f472b6'],
                ]],
                ['Roastery tours', 'See where it all happens.', '#831843'],
            ]],
            ['Seasonal', 'Here for a few weeks a year.', '#ca8a04', [
                ['Winter specials', 'Spiced blends and festive gift boxes.', '#a16207'],
                ['Summer cold brew', 'Ready-to-drink and concentrates.', '#eab308'],
            ]],
            ['Limited releases', 'Small lots, gone when they are gone.', '#dc2626'],
            ['Samplers', 'Three or four coffees in small bags.', '#f97316'],
            ['Instant and cold brew', 'Coffee with no brewing.', '#0d9488', [
                ['Cold brew concentrate', 'Mix with water or milk.', '#14b8a6'],
                ['Instant coffee', 'Freeze-dried specialty coffee for travel.', '#2dd4bf'],
            ]],
            ['Accessories', 'The small things on the bar.', '#525252', [
                ['Tampers', 'Flat and convex, in every basket size.', '#737373'],
                ['Milk jugs', 'Steel pitchers for steaming.', '#a3a3a3'],
                ['Knock boxes', 'For the spent pucks.', '#404040'],
            ]],
            ['Spare parts', 'Gaskets, shower screens and baskets.', '#71717a'],
            ['Clearance', 'Last pieces and older models.', '#ef4444'],
        ], null, 40);
    }

    /**
     * Create categories under one parent, each followed by its own children.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3?: list<mixed>}>  $rows
     */
    private function categoryTree(array $rows, ?int $parentId, int $firstPosition = 10): void
    {
        foreach ($rows as $index => $row) {
            $category = Category::create([
                'parent_id' => $parentId,
                'name' => $row[0],
                'slug' => Str::slug($row[0]),
                'description' => $row[1],
                'color' => $row[2],
                'sort_order' => $firstPosition + $index * 10,
            ]);

            $this->categoryTree($row[3] ?? [], $category->id);
        }
    }

    /**
     * @return array<string, Tag>
     */
    private function tags(): array
    {
        $tags = [];

        foreach (['New harvest' => 'sprout', 'Limited' => 'hourglass', 'Bestseller' => 'trophy', 'Organic' => 'leaf', 'Fairtrade' => 'handshake', 'Staff pick' => 'heart', 'Filter' => 'funnel', 'Milk friendly' => 'milk'] as $name => $icon) {
            $tags[$name] = Tag::create(['name' => $name, 'slug' => Str::slug($name), 'icon' => $icon]);
        }

        return $tags;
    }

    /**
     * @param  array<string, Category>  $categories
     * @param  array<string, Tag>  $tags
     * @return list<Product>
     */
    private function products(array $categories, array $tags): array
    {
        $coffees = [
            ['Kochere Washed', 'Single origin', 'light', 'Yirgacheffe, Ethiopia', 'washed', ['jasmine', 'bergamot', 'lemon'], '16.50', null, ['New harvest', 'Filter', 'Staff pick']],
            ['Huila La Esperanza', 'Single origin', 'medium', 'Huila, Colombia', 'washed', ['red apple', 'caramel', 'cocoa'], '15.00', null, ['Bestseller', 'Fairtrade']],
            ['Nyeri Gatomboya', 'Single origin', 'light', 'Nyeri, Kenya', 'washed', ['blackcurrant', 'grapefruit', 'tomato'], '19.00', null, ['Limited', 'Filter']],
            ['Finca El Puente', 'Single origin', 'light', 'Marcala, Honduras', 'honey', ['peach', 'honey', 'black tea'], '17.50', null, ['Organic']],
            ['Guji Hambela Natural', 'Single origin', 'light', 'Guji, Ethiopia', 'natural', ['blueberry', 'strawberry', 'dark chocolate'], '18.00', '21.00', ['Limited', 'Staff pick']],
            ['Cerrado Mineiro', 'Single origin', 'medium', 'Minas Gerais, Brazil', 'natural', ['hazelnut', 'milk chocolate', 'brown sugar'], '13.50', null, ['Milk friendly']],
            ['Kerinci Honey', 'Single origin', 'medium', 'Sumatra, Indonesia', 'honey', ['cedar', 'molasses', 'orange'], '16.00', null, []],
            ['Gakenke Hills', 'Single origin', 'light', 'Northern Province, Rwanda', 'washed', ['cranberry', 'cola', 'raw sugar'], '17.00', null, ['New harvest']],
            ['Ember House', 'House blends', 'medium', 'Brazil and Colombia', 'washed', ['toffee', 'almond', 'cocoa'], '12.00', null, ['Bestseller', 'Milk friendly']],
            ['Morning Shift', 'House blends', 'medium', 'Colombia and Ethiopia', 'washed', ['orange', 'brown sugar', 'nougat'], '12.50', null, ['Filter']],
            ['Night Owl', 'House blends', 'dark', 'Brazil and Sumatra', 'natural', ['dark chocolate', 'smoke', 'black cherry'], '12.00', null, ['Milk friendly']],
            ['Harbour Blend', 'House blends', 'medium', 'Honduras and Peru', 'washed', ['milk chocolate', 'red apple', 'pecan'], '11.50', '13.00', ['Organic', 'Fairtrade']],
            ['Ember Espresso', 'Espresso', 'medium', 'Brazil, Colombia and Ethiopia', 'natural', ['cherry', 'praline', 'cocoa nib'], '14.00', null, ['Bestseller', 'Milk friendly']],
            ['Velvet Crema', 'Espresso', 'dark', 'Brazil and India', 'natural', ['dark chocolate', 'molasses', 'walnut'], '13.50', null, ['Milk friendly']],
            ['Bright Shot', 'Espresso', 'light', 'Kenya and Ethiopia', 'washed', ['raspberry', 'lime', 'cane sugar'], '15.50', null, ['Staff pick']],
            ['Sugarcane Decaf', 'Decaf', 'medium', 'Tolima, Colombia', 'washed', ['caramel', 'plum', 'vanilla'], '14.50', null, ['Fairtrade']],
            ['Swiss Water Decaf', 'Decaf', 'dark', 'Cajamarca, Peru', 'washed', ['cocoa', 'roasted nuts', 'dates'], '14.00', null, ['Organic']],
            ['Sidama Decaf', 'Decaf', 'light', 'Sidama, Ethiopia', 'natural', ['apricot', 'black tea', 'honey'], '16.00', null, ['New harvest']],
        ];

        $gear = [
            ['Ceramic V60 Dripper', 'Brewing gear', '28.00', null, 42],
            ['Hand Grinder Pro', 'Brewing gear', '149.00', '169.00', 8],
            ['Gooseneck Kettle 0.9 L', 'Brewing gear', '64.00', null, 17],
            ['Brew Scale with Timer', 'Brewing gear', '45.00', null, 0],
            ['Paper Filters, 100 pack', 'Brewing gear', '7.50', null, 260],
            ['Discovery Box', 'Gift sets', '39.00', null, 25],
            ['Pour-over Starter Kit', 'Gift sets', '79.00', '92.00', 11],
        ];

        $brewGuide = [
            ['method' => 'Pour over', 'dose' => 15, 'water' => 250, 'time' => '3:00', 'notes' => '<p>Bloom with 40 g of water for 40 seconds, then pour slowly in circles.</p>'],
            ['method' => 'AeroPress', 'dose' => 14, 'water' => 200, 'time' => '1:45', 'notes' => '<p>Inverted, stir three times, press gently for 30 seconds.</p>'],
            ['method' => 'French press', 'dose' => 30, 'water' => 500, 'time' => '4:00', 'notes' => '<p>Break the crust at four minutes, skim, then plunge.</p>'],
        ];

        $products = [];
        $sku = 1000;

        foreach ($coffees as $index => [$name, $category, $roast, $origin, $process, $notes, $price, $compareAt, $tagNames]) {
            $slug = Str::slug($name);
            $product = Product::create([
                'category_id' => $categories[$category]->id,
                'name' => $name,
                'slug' => $slug,
                'tagline' => $this->tagline($index, $notes),
                'sku' => 'EMB-'.(++$sku),
                'status' => $index === 7 ? 'draft' : ($index === 17 ? 'archived' : 'active'),
                'roast' => $roast,
                'origin' => $origin,
                'process' => $process,
                'tasting_notes' => $notes,
                'rating' => [5, 4, 5, 4, 5, 3, 4, null, 4, 4, 3, 4, 5, 3, 4, 4, 3, null][$index],
                'price' => $price,
                'compare_at_price' => $compareAt,
                'stock' => [64, 120, 18, 40, 9, 85, 33, 0, 210, 140, 96, 75, 180, 60, 22, 48, 37, 0][$index],
                'weight_grams' => 250,
                'is_featured' => in_array($index, [0, 4, 8, 12], true),
                'description' => $this->coffeeDescription($name, $origin, $notes),
                'image' => $this->storeImage("products/{$slug}.webp", "{$slug}.webp"),
                'gallery' => $index < 6 ? [
                    ['path' => $this->storeImage("products/gallery/{$slug}-back.webp", "{$slug}-back.webp"), 'alt' => "Back label of the {$name} bag"],
                    ['path' => $this->storeImage("products/gallery/{$slug}-beans.webp", "{$slug}-beans.webp"), 'alt' => "Roasted {$name} beans"],
                ] : [],
                'brew_guide' => $index < 10 ? $brewGuide : [],
                'intensity' => match ($roast) {
                    'light' => 3 + $index % 2,
                    'medium' => 5 + $index % 2,
                    default => 8 + $index % 2,
                },
                'story' => $index < 6 ? self::STORY : null,
                'shop_data' => $index < 6 ? ['layout' => 'wide', 'badges' => ['origin', 'roast'], 'seo' => ['index' => true]] : null,
                'best_before' => CarbonImmutable::now()->startOfMonth()->addMonths(6 + $index % 4)->format('Y-m'),
                'specifications' => ['Altitude' => (1500 + $index % 6 * 100).' m', 'Harvest' => $index % 2 === 0 ? 'October to January' : 'May to August', 'Bag' => 'Compostable, resealable'],
                'released_on' => CarbonImmutable::now()->subDays(20 + $index * 23)->toDateString(),
                'units_sold' => 0,
            ]);

            $product->tags()->attach(collect($tagNames)->map(fn (string $tag): int => $tags[$tag]->id)->all());
            $products[] = $product;
        }

        foreach ($gear as [$name, $category, $price, $compareAt, $stock]) {
            $slug = Str::slug($name);
            $products[] = Product::create([
                'category_id' => $categories[$category]->id,
                'name' => $name,
                'slug' => $slug,
                'tagline' => ['en' => 'The same one we use on the roastery bar'],
                'sku' => 'EMB-'.(++$sku),
                'status' => 'active',
                'price' => $price,
                'compare_at_price' => $compareAt,
                'stock' => $stock,
                'weight_grams' => 0,
                'is_featured' => false,
                'description' => "<p>{$name}, the same one we use on the roastery bar. Ships within two working days.</p>",
                'image' => $this->storeImage("products/{$slug}.webp", "{$slug}.webp"),
                'gallery' => [],
                'brew_guide' => [],
                'released_on' => CarbonImmutable::now()->subDays(200)->toDateString(),
                'units_sold' => 0,
            ]);
        }

        $byName = collect($products)->keyBy('name');
        $byName['Discovery Box']->contents()->attach([
            $byName['Kochere Washed']->id => ['quantity' => 1, 'grind' => 'filter'],
            $byName['Huila La Esperanza']->id => ['quantity' => 2, 'grind' => 'whole'],
            $byName['Ember House']->id => ['quantity' => 1, 'grind' => 'espresso'],
        ]);

        $this->discontinued($categories);

        return $products;
    }

    /**
     * Two products the shop no longer sells, deleted a few weeks ago, so the recycle bin has something in it.
     *
     * @param  array<string, Category>  $categories
     */
    private function discontinued(array $categories): void
    {
        $rows = [
            ['Winter Solstice Blend', 'House blends', 'EMB-0981', '13.00', 'Our blend for last winter: Brazil and Ethiopia, roasted for cinnamon and dark chocolate.', 24, ['roast' => 'medium', 'origin' => 'Brazil and Ethiopia', 'process' => 'natural', 'tasting_notes' => ['dark chocolate', 'orange', 'almond']]],
            ['Cold Brew Starter Pack', 'Gift sets', 'EMB-0992', '34.00', 'A jar, filters and a bag of Ember House, packed for summer. Replaced by the Pour-over Starter Kit.', 9, []],
        ];

        foreach ($rows as [$name, $category, $sku, $price, $description, $deletedDaysAgo, $coffee]) {
            $slug = Str::slug($name);
            $product = Product::create([
                'category_id' => $categories[$category]->id,
                'name' => $name,
                'slug' => $slug,
                'sku' => $sku,
                'status' => 'archived',
                'price' => $price,
                'stock' => 0,
                'weight_grams' => 250,
                'description' => "<p>{$description}</p>",
                'image' => $this->storeImage("products/{$slug}.webp", "{$slug}.webp"),
                'gallery' => [],
                'brew_guide' => [],
                'released_on' => CarbonImmutable::now()->subDays(300)->toDateString(),
                ...$coffee,
            ]);

            $product->delete();
            $product->forceFill(['deleted_at' => CarbonImmutable::now()->subDays($deletedDaysAgo)->setTime(16, 20)])->saveQuietly();
        }
    }

    /**
     * @param  list<string>  $notes
     */
    private function coffeeDescription(string $name, string $origin, array $notes): string
    {
        $flavours = implode(', ', array_slice($notes, 0, -1)).' and '.end($notes);

        return "<p><strong>{$name}</strong> comes from {$origin}. In the cup we taste {$flavours}.</p>"
            .'<p>We roast every Tuesday and Thursday, and ship within a day of roasting. Rest the coffee for a week for the sweetest cup.</p>'
            .'<ul><li>250 g whole bean, or ground to order</li><li>Recyclable valve bag</li></ul>';
    }

    /**
     * Copy a product photo from database/seeders/images to the public disk, or return null when it is missing.
     */
    private function storeImage(string $path, string $source): ?string
    {
        $file = database_path("seeders/images/{$source}");

        if (! File::exists($file)) {
            return null;
        }

        Storage::disk('public')->put($path, File::get($file));

        return $path;
    }

    /**
     * @return list<Customer>
     */
    private function customers(): array
    {
        $people = [
            ['Sofia Lindqvist', 'SE', 'Stockholm', null], ['Mateo Rossi', 'IT', 'Milan', 'Caffè Rossi'], ['Hannah Becker', 'DE', 'Berlin', null],
            ['Lucas Moreau', 'FR', 'Lyon', null], ['Emma de Vries', 'NL', 'Utrecht', 'De Vries Bakery'], ['Oliver Hughes', 'GB', 'Bristol', null],
            ['Ana Ferreira', 'PT', 'Porto', null], ['Jonas Weber', 'DE', 'Hamburg', 'Weber & Söhne'], ['Chloé Martin', 'FR', 'Paris', null],
            ['Nils Andersen', 'DK', 'Copenhagen', null], ['Aino Virtanen', 'FI', 'Helsinki', null], ['Pablo García', 'ES', 'Valencia', 'Café del Puerto'],
            ['Marta Kowalska', 'PL', 'Kraków', null], ['Tomás Novák', 'CZ', 'Prague', null], ['Isla Campbell', 'GB', 'Edinburgh', null],
            ['Leon Fischer', 'AT', 'Vienna', null], ['Giulia Bianchi', 'IT', 'Turin', null], ['Daan Jansen', 'NL', 'Amsterdam', 'Jansen Studio'],
            ['Elena Popescu', 'RO', 'Cluj-Napoca', null], ['Liam O’Brien', 'IE', 'Dublin', null], ['Freya Nilsen', 'NO', 'Bergen', null],
            ['Max Hoffmann', 'DE', 'Munich', null], ['Inès Laurent', 'BE', 'Ghent', 'Laurent Coffee Bar'], ['Kasper Holm', 'DK', 'Aarhus', null],
            ['Lucía Romero', 'ES', 'Seville', null], ['Arthur Dubois', 'FR', 'Bordeaux', null], ['Mia Schneider', 'CH', 'Zurich', null],
            ['Noah Wagner', 'DE', 'Cologne', null], ['Zofia Nowak', 'PL', 'Gdańsk', null], ['Erik Johansson', 'SE', 'Gothenburg', 'Fika Collective'],
            ['Clara Costa', 'PT', 'Lisbon', null], ['Henry Walker', 'GB', 'Manchester', null], ['Lotte Peeters', 'BE', 'Antwerp', null],
            ['Felix Braun', 'AT', 'Graz', null], ['Sara Conti', 'IT', 'Bologna', 'Bottega Conti'], ['Mikkel Berg', 'NO', 'Oslo', null],
            ['Eva Horvat', 'HR', 'Zagreb', null], ['Julien Petit', 'FR', 'Nantes', null], ['Amelia Clarke', 'GB', 'Leeds', null],
            ['Ruben Smit', 'NL', 'Rotterdam', null], ['Lea Keller', 'CH', 'Basel', null], ['Diego Navarro', 'ES', 'Madrid', null],
            ['Ida Laine', 'FI', 'Tampere', null], ['Paul Richter', 'DE', 'Leipzig', 'Richter Rösterei'], ['Nora Byrne', 'IE', 'Cork', null],
            ['Viktor Svoboda', 'CZ', 'Brno', null], ['Alice Moretti', 'IT', 'Florence', null], ['Ben Thompson', 'GB', 'London', 'Thompson & Co.'],
            ['Maja Petersen', 'DK', 'Odense', null], ['Hugo Lambert', 'FR', 'Lille', null], ['Lina Hofmann', 'DE', 'Frankfurt', null],
            ['Teodor Ionescu', 'RO', 'Bucharest', null], ['Olivia Evans', 'GB', 'Cardiff', null], ['Sem Bakker', 'NL', 'The Hague', null],
            ['Greta Moser', 'AT', 'Salzburg', null], ['Iker Etxeberria', 'ES', 'Bilbao', 'Kafe Bilbo'], ['Astrid Lund', 'SE', 'Malmö', null],
            ['Filip Dvořák', 'CZ', 'Ostrava', null], ['Rosa Marino', 'IT', 'Naples', null], ['Elias Koch', 'DE', 'Stuttgart', null],
        ];

        $customers = [];

        foreach ($people as $index => [$name, $country, $city, $company]) {
            $email = Str::of(Str::ascii($name))->lower()->replace(['’', "'"], '')->replace(' ', '.')->append('@example.com')->toString();

            $customers[] = Customer::create([
                'name' => $name,
                'email' => $email,
                'phone' => '+'.(30 + $index % 20).' '.mt_rand(600, 799).' '.mt_rand(100, 999).' '.mt_rand(100, 999),
                'company' => $company,
                'country' => $country,
                'city' => $city,
                'marketing_opt_in' => $index % 3 !== 0,
                'interests' => array_slice([['espresso', 'single origin', 'workshops'], ['filter', 'single origin', 'brewing gear'], ['decaf', 'gifts', 'filter']][$index % 3], 0, 2 + $index % 2),
                'source' => 'shop',
                'language' => self::LANGUAGES[$country],
                'timezone' => self::TIMEZONES[$country],
                'partner_since' => $company !== null ? 2016 + $index % 9 : null,
                'notes' => $company !== null ? 'Wholesale customer. Invoices go to the accounts address on file.' : null,
                'created_at' => CarbonImmutable::now()->subDays(130 - intdiv($index * 125, count($people)))->setTime(mt_rand(8, 20), mt_rand(0, 59)),
            ]);
        }

        return $customers;
    }

    /**
     * Four months of orders, growing slowly, with busier weekends.
     *
     * @param  list<Product>  $products
     * @param  list<Customer>  $customers
     */
    private function orders(array $products, array $customers): void
    {
        $sellable = array_values(array_filter($products, fn (Product $product): bool => $product->status->value === 'active'));
        $popularity = array_map(fn (Product $product): int => match (true) {
            str_contains($product->name, 'Ember') || $product->name === 'Huila La Esperanza' => 9,
            $product->category?->name === 'Brewing gear' || $product->category?->name === 'Gift sets' => 2,
            default => 4,
        }, $sellable);

        $sold = [];
        $number = 10400;
        $now = CarbonImmutable::now();

        for ($daysAgo = 120; $daysAgo >= 0; $daysAgo--) {
            $day = $now->subDays($daysAgo);
            $perDay = 3 + intdiv(120 - $daysAgo, 30) + ($day->isWeekend() ? 2 : 0) + mt_rand(0, 3);

            for ($i = 0; $i < $perDay; $i++) {
                $placedAt = $daysAgo === 0
                    ? $this->earlierToday($now)
                    : $day->setTime(mt_rand(7, 22), mt_rand(0, 59), mt_rand(0, 59));

                $eligible = array_values(array_filter($customers, fn (Customer $customer): bool => $customer->created_at <= $placedAt));
                $customer = $eligible[mt_rand(0, max(0, count($eligible) - 1))] ?? $customers[0];

                $items = [];

                foreach (range(1, mt_rand(1, 3)) as $line) {
                    $product = $this->weightedPick($sellable, $popularity);
                    $quantity = mt_rand(1, 10) > 8 ? 2 : 1;
                    $items[$product->id] = [
                        'product' => $product->name,
                        'sku' => $product->sku,
                        'quantity' => ($items[$product->id]['quantity'] ?? 0) + $quantity,
                        'unit_price' => (string) $product->price,
                    ];
                }

                $subtotal = array_sum(array_map(fn (array $item): float => $item['quantity'] * (float) $item['unit_price'], $items));
                $shippingMethod = $subtotal >= 40 ? 'standard' : ['standard', 'standard', 'express', 'pickup'][mt_rand(0, 3)];

                if ($shippingMethod === 'pickup' && $customer->country !== 'DE') {
                    $shippingMethod = 'standard';
                }
                $shipping = match ($shippingMethod) {
                    'pickup' => 0.0,
                    'express' => 9.90,
                    default => $subtotal >= 40 ? 0.0 : 4.90,
                };

                $status = $this->statusFor($daysAgo);

                Order::create([
                    'number' => 'EMB-'.(++$number),
                    'customer_id' => $customer->id,
                    'status' => $status,
                    'payment_method' => ['card', 'card', 'card', 'paypal', 'bank_transfer'][mt_rand(0, 4)],
                    'shipping_method' => $shippingMethod,
                    'items' => array_values($items),
                    'subtotal' => number_format($subtotal, 2, '.', ''),
                    'shipping' => number_format($shipping, 2, '.', ''),
                    'total' => number_format($subtotal + $shipping, 2, '.', ''),
                    'shipped_on' => in_array($status, [OrderStatus::Shipped, OrderStatus::Delivered], true) ? $placedAt->addDays(1)->toDateString() : null,
                    'notes' => mt_rand(1, 12) === 1 ? 'Please leave the parcel with the neighbour if nobody is home.' : null,
                    'review' => $status === OrderStatus::Delivered && $number % 3 !== 0 ? [5, 4, 5, 3, 5][$number % 5] : null,
                    'created_at' => $placedAt,
                    'updated_at' => $placedAt,
                ]);

                foreach ($items as $productId => $item) {
                    $sold[$productId] = ($sold[$productId] ?? 0) + $item['quantity'];
                }
            }
        }

        foreach ($sold as $productId => $units) {
            Product::query()->whereKey($productId)->update(['units_sold' => $units]);
        }
    }

    /**
     * A time between the shop opening at 07:00 and now, so today has orders whenever the seeder runs.
     */
    private function earlierToday(CarbonImmutable $now): CarbonImmutable
    {
        $opening = $now->startOfDay()->setTime(7, 0);
        $start = $now->lessThan($opening) ? $now->startOfDay() : $opening;

        return $start->addSeconds(mt_rand(0, max(0, (int) $start->diffInSeconds($now))));
    }

    /**
     * Older orders are delivered, recent ones are still on their way.
     */
    private function statusFor(int $daysAgo): OrderStatus
    {
        $roll = mt_rand(1, 100);

        if ($roll <= 3) {
            return OrderStatus::Cancelled;
        }

        if ($roll <= 5) {
            return OrderStatus::Refunded;
        }

        return match (true) {
            $daysAgo === 0 => $roll <= 50 ? OrderStatus::Pending : OrderStatus::Paid,
            $daysAgo <= 2 => $roll <= 40 ? OrderStatus::Paid : OrderStatus::Shipped,
            $daysAgo <= 6 => $roll <= 60 ? OrderStatus::Shipped : OrderStatus::Delivered,
            default => OrderStatus::Delivered,
        };
    }

    /**
     * @param  list<Product>  $products
     * @param  list<int>  $weights
     */
    private function weightedPick(array $products, array $weights): Product
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($products as $index => $product) {
            $roll -= $weights[$index];

            if ($roll <= 0) {
                return $product;
            }
        }

        return $products[0];
    }
}
