# Ember Roasters demo

A small coffee shop built on the admin: categories, tags, products, customers and four months of orders, with a dashboard. The documentation's screenshots come from it, and it is a quick way to see every common field and widget working with realistic data.

The folders mirror a Laravel app, and every class is in the `App` namespace, so the files copy straight into a project.

| Path | What it holds |
| --- | --- |
| `app/Admin` | `BannerResource`, `CategoryResource`, `TagResource`, `ProductResource`, `CustomerResource`, `OrderResource` and the `Dashboard` |
| `app/Providers/AdminServiceProvider.php` | The sidebar groups: Sales, Catalog and Marketing |
| `app/Models`, `app/Enums`, `app/Policies` | The models, the `ProductStatus`, `Roast` and `OrderStatus` enums, and policies that allow every admin |
| `database/migrations` | The `categories`, `tags`, `product_tag`, `products`, `customers`, `orders`, `bundle_items` and `banners` tables, and the columns behind specifications, interests, the customer's source and nested categories |
| `database/seeders` | `ShopSeeder` and the product photos in `images/`, 600 px WebP |
| `public/images` | The Ember Roasters logo |
| `lang/vendor/admin/de` | A complete German translation of the admin's interface |
| `app/Admin/Fields`, `resources/admin` | `StarRating`, a field type made with `admin:field`, and `ShopLink`, a link beside the dashboard heading added to the `dashboard.actions` slot |
| `resources/admin/views`, `resources/views/admin` | Screens of its own: a Vue welcome page before the banner form, and a Blade page for each tag listing its products |

## Try it

Use a fresh Laravel app with the admin installed, because the demo creates tables named `categories`, `banners`, `products`, `customers` and `orders`, and classes with the same names.

`examples/` is left out of the package Composer installs, so copy it from the public repository:

```bash
git clone --depth 1 https://github.com/webtop-us/admin.git /tmp/webtop-us-admin
cp -rn /tmp/webtop-us-admin/examples/ember-roasters/{app,database,lang,public,resources} .
php artisan migrate
php artisan db:seed --class=ShopSeeder
npx vite build --config resources/admin/vite.config.js
```

`admin:install` already created `app/Providers/AdminServiceProvider.php`, which `cp -n` keeps, so copy the `Admin::navigationGroups()` call from the example's provider into yours. Without it, the sidebar still groups the resources, with folder icons and Marketing open.

The last line builds the star rating field, the shop link and the banner welcome page. It needs `vite`, `@vitejs/plugin-vue` and `vue` installed as dev dependencies. Without it, the staff rating shows as a text input the shop link is missing and creating a banner shows a message that its view is not built, and everything else works.

To match the screenshots, add to `.env`:

```env
APP_NAME="Ember Roasters"
ADMIN_LOGO=images/ember-logo.svg
```

Product taglines are translatable, in English, German and French. Set the content languages in `config/admin.php` to see all three, and offer the admin itself in English and German:

```php
'locales' => ['en' => 'English', 'de' => 'Deutsch'],
'content_locales' => ['en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français'],
```

The admin itself ships in English only. The example brings a complete German translation in `lang/vendor/admin/de`, which you can also use as a starting point for other languages.

The seeder stores photos on the `public` disk. The admin shows them through its own signed links, so `storage:link` is not needed.

## The data

The seeder is repeatable: it seeds its random numbers, so every run creates the same 25 products and 60 customers. Products use soft deletes, and two discontinued ones start in the recycle bin.

It also adds three staff logins, all with the password `password`: Sara Iqbal (`sara@example.com`, Shop manager), Leo Brandt (`leo@example.com`, Packer) and Tom Novak (`tom@example.com`, Accountant). Their roles show what each job may do once `ADMIN_ROLES=true`. Leo has two-factor login turned on, which asks for a code while `ADMIN_TWO_FACTOR=true`. Create your own super admin with `php artisan admin:make-user --super`. Orders cover the 120 days up to today, growing slowly, with busier weekends, so the dashboard's charts and comparisons always have recent data. Older orders are delivered, the last few days are paid or shipped, and today's are pending.

Orders and products show the list tools: filters, record actions such as Mark as shipped and Refund, bulk actions, CSV and Excel exports, and a history. Products can be duplicated. An order's shipping methods depend on its customer: pickup is only offered in Germany, where the roastery is. Banners pick their image from a shared media library, a `media` folder on the public disk that the seeder fills with campaign and press photos. The seeder writes a short history for Kochere Washed and for the latest shipped order, through the admin's own audit recorder, so the History page has something to show.
