# PHP Laravel Simple E-commerce API — শেখার ও AI দিয়ে Build করার Guide

এই document অনুসরণ করে বর্তমান Node.js/Express.js project-এর ধারণাগুলো ব্যবহার করে নতুন একটি **simple Laravel REST API** তৈরি করা যাবে। Projectটি শেখার জন্য ছোট রাখা হবে, কিন্তু authentication, authorization, validation, file upload এবং order-এর গুরুত্বপূর্ণ নিয়মগুলো সঠিকভাবে থাকবে।

## 1. Project scope

### Role

- `super_admin`: Seeder দিয়ে তৈরি হবে। Category ও product manage করতে পারবে।
- `user`: Public registration থেকে তৈরি হবে। নিজের profile update ও order করতে পারবে।

> Registration request থেকে কখনো `role` নেওয়া যাবে না। নতুন account সবসময় `user` হবে।

### Feature

1. Register, login, logout, forgot/reset password এবং profile update
2. Super admin-এর category CRUD
3. Super admin-এর product CRUD
4. Login ছাড়াই product list ও details দেখা
5. Product list-এ pagination, search, category filter, price filter ও sorting
6. শুধু logged-in user-এর order তৈরি ও নিজের order দেখা
7. Image, video, PDF ও document upload
8. `.env` দিয়ে local অথবা Cloudinary storage নির্বাচন

### Scope-এর বাইরে

- Payment gateway
- Cart table
- Coupon, review, notification, queue, Redis
- Multiple admin level
- Product variant
- Delivery provider integration

প্রথম project শেষ হওয়ার আগে scope-এর বাইরের feature যোগ না করাই ভালো।

---

## 2. Node.js থেকে Laravel concept mapping

| Node.js/Express.js | Laravel |
|---|---|
| Route file | `routes/api.php` |
| Controller | `app/Http/Controllers/Api` |
| Service | `app/Services` |
| Zod validation | Form Request |
| Mongoose model | Eloquent Model |
| Auth middleware | Sanctum `auth:sanctum` |
| Role middleware | Custom `role` middleware |
| Multer upload | Form Request file validation + Storage |
| QueryBuilder | Eloquent scopes/query builder |
| MongoDB schema | Migration + MySQL tables |
| Default admin script | Database Seeder |
| Global error handler | Laravel exception rendering |

Laravel-এ feature অনুযায়ী file আলাদা থাকবে, কিন্তু framework-এর conventional folder structure অনুসরণ করা হবে।

---

## 3. Recommended technology

- PHP `8.2+`
- Latest stable Laravel (`12+` compatible structure)
- MySQL `8+`
- Laravel Sanctum for API token authentication
- Laravel Password Broker for forgot/reset password
- Laravel Storage for local/Cloudinary abstraction
- PHPUnit/Pest-এর মধ্যে project-এ default যেটি থাকে
- Postman for manual API testing

---

## 4. New project create করা

```bash
composer create-project laravel/laravel simple-shop-api
cd simple-shop-api
php artisan install:api
```

Cloudinary adapter install করতে হবে:

```bash
composer require cloudinary-labs/cloudinary-laravel
```

`.env`-এ MySQL configure করুন:

```dotenv
APP_NAME="Simple Shop API"
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=simple_shop
DB_USERNAME=root
DB_PASSWORD=
```

তারপর:

```bash
php artisan migrate
php artisan serve
```

---

## 5. Final folder structure

```text
app/
├── Enums/
│   ├── OrderStatus.php
│   └── UserRole.php
├── Http/
│   ├── Controllers/Api/
│   │   ├── AuthController.php
│   │   ├── CategoryController.php
│   │   ├── OrderController.php
│   │   ├── ProductController.php
│   │   └── ProfileController.php
│   ├── Middleware/
│   │   └── EnsureUserHasRole.php
│   ├── Requests/
│   │   ├── Auth/
│   │   │   ├── ForgotPasswordRequest.php
│   │   │   ├── LoginRequest.php
│   │   │   ├── RegisterRequest.php
│   │   │   └── ResetPasswordRequest.php
│   │   ├── Category/
│   │   │   ├── StoreCategoryRequest.php
│   │   │   └── UpdateCategoryRequest.php
│   │   ├── Order/
│   │   │   └── StoreOrderRequest.php
│   │   ├── Product/
│   │   │   ├── StoreProductRequest.php
│   │   │   └── UpdateProductRequest.php
│   │   └── UpdateProfileRequest.php
│   └── Resources/
│       ├── CategoryResource.php
│       ├── OrderResource.php
│       ├── ProductResource.php
│       └── UserResource.php
├── Models/
│   ├── Category.php
│   ├── Media.php
│   ├── Order.php
│   ├── OrderItem.php
│   ├── Product.php
│   └── User.php
└── Services/
    ├── MediaStorageService.php
    └── OrderService.php
config/
├── filesystems.php
└── media.php
database/
├── factories/
├── migrations/
└── seeders/
    ├── DatabaseSeeder.php
    └── SuperAdminSeeder.php
routes/
└── api.php
tests/Feature/
├── AuthTest.php
├── CategoryTest.php
├── OrderTest.php
└── ProductTest.php
```

### প্রতিটি layer-এর দায়িত্ব

- **Controller:** Request গ্রহণ, service/model call এবং response return করবে।
- **Form Request:** Validation ও request-level authorization করবে।
- **Service:** File storage, order transaction-এর মতো business logic রাখবে।
- **Model:** Relation, cast ও reusable query scope রাখবে।
- **Resource:** API response-এর field নির্ধারণ করবে।
- **Middleware:** Route access control করবে।
- **Migration:** Database structure তৈরি করবে।
- **Seeder:** Initial super admin তৈরি করবে।

Controller-এ বড় business logic লেখা যাবে না।

---

## 6. Database design

### `users`

| Column | Type | Rule |
|---|---|---|
| `id` | bigint | Primary key |
| `name` | string | Required |
| `email` | string | Unique |
| `phone` | string nullable | Unique when present |
| `password` | string | Hashed |
| `role` | string | `super_admin` or `user` |
| `avatar_disk` | string nullable | File যে disk-এ আছে |
| `avatar_path` | string nullable | Stored path/public ID |
| timestamps | timestamps | Laravel default |

### `categories`

| Column | Type | Rule |
|---|---|---|
| `id` | bigint | Primary key |
| `name` | string | Unique |
| `slug` | string | Unique |
| `description` | text nullable | Optional |
| `image_disk` | string nullable | Original storage disk |
| `image_path` | string nullable | Stored file path |
| `is_active` | boolean | Default `true` |
| timestamps | timestamps | Laravel default |

### `products`

| Column | Type | Rule |
|---|---|---|
| `id` | bigint | Primary key |
| `category_id` | foreignId | Category relation |
| `name` | string | Required |
| `slug` | string | Unique |
| `description` | longText nullable | Optional |
| `price` | decimal(12,2) | Must be non-negative |
| `stock` | unsignedInteger | Default `0` |
| `is_active` | boolean | Default `true` |
| timestamps | timestamps | Laravel default |

### `media`

একটি polymorphic table ব্যবহার করলে product-এর image, video, PDF ও document একই নিয়মে রাখা যায়।

| Column | Type | Rule |
|---|---|---|
| `id` | bigint | Primary key |
| `mediable_type` | string | Product/other model class |
| `mediable_id` | bigint | Related model ID |
| `disk` | string | `uploads` or `cloudinary` |
| `path` | string | Local path or Cloudinary public path |
| `url` | text | Client-facing URL |
| `original_name` | string | Uploaded file name |
| `mime_type` | string | MIME type |
| `media_type` | string | `image`, `video`, `pdf`, `document` |
| `size` | unsignedBigInteger | Bytes |
| timestamps | timestamps | Laravel default |

### `orders`

| Column | Type | Rule |
|---|---|---|
| `id` | bigint | Primary key |
| `order_number` | string | Unique, server-generated |
| `user_id` | foreignId | Required logged-in user |
| `status` | string | Default `pending` |
| `total` | decimal(12,2) | Server-calculated |
| `shipping_name` | string | Required |
| `shipping_phone` | string | Required |
| `shipping_address` | text | Required |
| timestamps | timestamps | Laravel default |

### `order_items`

| Column | Type | Rule |
|---|---|---|
| `id` | bigint | Primary key |
| `order_id` | foreignId | Cascade delete |
| `product_id` | foreignId | Product reference |
| `product_name` | string | Purchase-time snapshot |
| `unit_price` | decimal(12,2) | Purchase-time snapshot |
| `quantity` | unsignedInteger | Minimum `1` |
| `subtotal` | decimal(12,2) | `unit_price × quantity` |

> Client থেকে পাঠানো price বা total বিশ্বাস করা যাবে না। Database-এর current product price দিয়ে server total calculate করবে।

---

## 7. Enum

```php
<?php

namespace App\Enums;

enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case USER = 'user';
}
```

```php
<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case CANCELLED = 'cancelled';
    case COMPLETED = 'completed';
}
```

Model-এর `$casts`-এ enum ব্যবহার করতে হবে।

---

## 8. Authentication design

Laravel Sanctum token ব্যবহার করুন।

### Register

`POST /api/v1/auth/register`

```json
{
  "name": "Example User",
  "email": "user@example.com",
  "phone": "01700000000",
  "password": "password123",
  "password_confirmation": "password123"
}
```

Implementation rules:

- `role` hard-code করে `UserRole::USER` দিতে হবে।
- Password model cast অথবা `Hash::make()` দিয়ে hash করতে হবে।
- Successful registration-এর পরে Sanctum token return করা যাবে।

### Login

`POST /api/v1/auth/login`

- Email/password validate করুন।
- Invalid credential হলে `422` return করুন।
- Successful হলে plain-text Sanctum token শুধু একবার return করুন।

### Logout

`POST /api/v1/auth/logout`

- `auth:sanctum` required।
- শুধু current access token delete করুন।

### Forgot password

`POST /api/v1/auth/forgot-password`

```json
{ "email": "user@example.com" }
```

Laravel `Password::sendResetLink()` ব্যবহার করুন। Mail `.env` configure করতে হবে। Development-এ `MAIL_MAILER=log` ব্যবহার করলে reset link log file-এ পাওয়া যাবে।

### Reset password

`POST /api/v1/auth/reset-password`

```json
{
  "token": "reset-token",
  "email": "user@example.com",
  "password": "new-password123",
  "password_confirmation": "new-password123"
}
```

`Password::reset()` ব্যবহার করুন এবং password reset-এর সময় `remember_token` regenerate করুন।

### Profile

- `GET /api/v1/profile`
- `PATCH /api/v1/profile`

User নিজের `name`, `phone`, `password` এবং optional avatar update করতে পারবে। Password optional হলে confirmation rule ব্যবহার করুন। Avatar replace সফল হওয়ার পরে old avatar delete করুন। Database update ব্যর্থ হলে newly uploaded file cleanup করুন।

---

## 9. Authorization

Middleware create করুন:

```bash
php artisan make:middleware EnsureUserHasRole
```

Middleware route parameter থেকে allowed role নেবে। উদাহরণ:

```php
public function handle(Closure $next, string ...$roles)
{
    $user = request()->user();

    abort_unless($user && in_array($user->role->value, $roles, true), 403);

    return $next(request());
}
```

Laravel version অনুযায়ী `bootstrap/app.php`-এ alias register করুন:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias([
        'role' => \App\Http\Middleware\EnsureUserHasRole::class,
    ]);
})
```

Super admin route-এ দুইটি middleware থাকবে:

```php
Route::middleware(['auth:sanctum', 'role:super_admin'])->group(function () {
    // category and product write routes
});
```

---

## 10. Super admin seeder

```bash
php artisan make:seeder SuperAdminSeeder
```

Seeder `.env` value ব্যবহার করবে:

```dotenv
SUPER_ADMIN_NAME="Super Admin"
SUPER_ADMIN_EMAIL=admin@example.com
SUPER_ADMIN_PASSWORD=change-this-password
```

`config/admin.php` create করে env value config-এর মাধ্যমে পড়ুন। Application code-এর মধ্যে সরাসরি `env()` ব্যবহার করবেন না। Seeder-এ `updateOrCreate()` ব্যবহার করুন, যাতে বারবার seed করলে duplicate না হয়।

```bash
php artisan db:seed --class=SuperAdminSeeder
```

Production-এ strong password দিন এবং `.env` কখনো Git-এ commit করবেন না।

---

## 11. Category module

### Public

- `GET /api/v1/categories`
- `GET /api/v1/categories/{category:slug}`

শুধু active category return করবে।

### Super admin

- `POST /api/v1/admin/categories`
- `PATCH /api/v1/admin/categories/{category}`
- `DELETE /api/v1/admin/categories/{category}`

Validation example:

```php
return [
    'name' => ['required', 'string', 'max:120', Rule::unique('categories')->ignore($category)],
    'description' => ['nullable', 'string', 'max:2000'],
    'is_active' => ['sometimes', 'boolean'],
    'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
];
```

- Slug server-side `Str::slug()` দিয়ে তৈরি করুন।
- একই slug থাকলে deterministic unique suffix যোগ করুন।
- Category delete করার আগে product আছে কি না check করুন। Product থাকলে `409 Conflict` দিন অথবা soft delete design নিন। এই simple project-এ `409` সবচেয়ে পরিষ্কার।

---

## 12. Product module

### Public endpoint

- `GET /api/v1/products`
- `GET /api/v1/products/{product:slug}`

Supported query:

```text
?search=shirt
&category=men
&min_price=100
&max_price=1000
&sort=price_asc
&page=1
&per_page=12
```

Allowed sort:

- `latest`
- `price_asc`
- `price_desc`
- `name_asc`

Validation rules:

- `page`: integer, minimum `1`
- `per_page`: integer, minimum `1`, maximum `100`
- `min_price`, `max_price`: numeric, minimum `0`
- `max_price >= min_price`
- `sort`: allow-list only

Product model-এ reusable scopes রাখুন:

```php
public function scopeActive(Builder $query): Builder
{
    return $query->where('is_active', true);
}

public function scopeSearch(Builder $query, ?string $search): Builder
{
    return $query->when($search, fn (Builder $query, string $term) =>
        $query->where(fn (Builder $query) => $query
            ->where('name', 'like', "%{$term}%")
            ->orWhere('description', 'like', "%{$term}%"))
    );
}
```

Controller-এ query build করে শেষে:

```php
$products = $query->paginate($request->integer('per_page', 12))->withQueryString();
```

Response-এ Laravel paginator-এর `data`, `links` ও `meta` থাকবে। সব list memory-তে এনে PHP দিয়ে filter করা যাবে না; database query দিয়েই filter/paginate করতে হবে।

### Super admin endpoint

- `POST /api/v1/admin/products`
- `PATCH /api/v1/admin/products/{product}`
- `DELETE /api/v1/admin/products/{product}`

Product create/update `multipart/form-data` হবে। Example fields:

```text
category_id: 1
name: Basic T-shirt
description: Cotton product
price: 450
stock: 25
is_active: 1
files[]: image.jpg
files[]: demo.mp4
files[]: manual.pdf
```

---

## 13. Local এবং Cloudinary upload

### Environment

```dotenv
# uploads অথবা cloudinary
FILESYSTEM_DISK=uploads

CLOUDINARY_URL=cloudinary://API_KEY:API_SECRET@CLOUD_NAME
```

### Local disk

`config/filesystems.php`-এ disk যোগ করুন:

```php
'uploads' => [
    'driver' => 'local',
    'root' => public_path('uploads'),
    'url' => env('APP_URL').'/uploads',
    'visibility' => 'public',
    'throw' => true,
],
```

এতে local file Node.js-এর `public/uploads`-এর মতো Laravel project-এর `public/uploads`-এ save হবে। Standard Laravel approach চাইলে `public` disk ও `php artisan storage:link` ব্যবহার করা যায়; তবে এই guide requirement অনুযায়ী direct `public/uploads` disk ব্যবহার করছে।

Cloudinary package-এর documentation অনুযায়ী `cloudinary` disk configure করুন। Package version বদলালে config syntax বদলাতে পারে, তাই installed version-এর README অনুসরণ করতে হবে। Application code শুধু Laravel `Storage` contract ব্যবহার করবে।

### Media validation

```php
'files' => ['nullable', 'array', 'max:5'],
'files.*' => [
    'file',
    'mimetypes:image/jpeg,image/png,image/webp,video/mp4,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'max:51200',
],
```

`max:51200` প্রায় 50 MB per file। Web server/PHP-এর `upload_max_filesize` এবং `post_max_size`-ও যথেষ্ট বড় হতে হবে।

### `MediaStorageService` rules

Service-এর method:

```php
storeMany(Model $owner, array $files, string $folder): Collection
delete(Media $media): void
replaceSingle(Model $owner, UploadedFile $file, string $folder): Media
```

প্রতিটি stored media record-এ অবশ্যই `disk` রাখতে হবে। পরে `.env` local থেকে Cloudinary হলেও পুরনো file তার original disk থেকেই delete করতে হবে:

```php
Storage::disk($media->disk)->delete($media->path);
```

গুরুত্বপূর্ণ নিয়ম:

1. File store হওয়ার পরে database write ব্যর্থ হলে uploaded file delete করুন।
2. Database update সফল হওয়ার আগে old file delete করবেন না।
3. Product delete হলে transaction/cleanup flow দিয়ে related media delete করুন।
4. Original filename দিয়ে file save করবেন না; random UUID/ULID name ব্যবহার করুন।
5. MIME type ও size server-side validate করুন। Extension একা বিশ্বাস করবেন না।
6. Cloudinary credential response বা log-এ প্রকাশ করবেন না।

---

## 14. Order module

### Endpoint

- `POST /api/v1/orders` — logged-in user only
- `GET /api/v1/orders` — নিজের orders
- `GET /api/v1/orders/{order}` — নিজের single order

Request:

```json
{
  "shipping_name": "Example User",
  "shipping_phone": "01700000000",
  "shipping_address": "Dhaka, Bangladesh",
  "items": [
    { "product_id": 1, "quantity": 2 },
    { "product_id": 5, "quantity": 1 }
  ]
}
```

Validation:

```php
return [
    'shipping_name' => ['required', 'string', 'max:120'],
    'shipping_phone' => ['required', 'string', 'max:30'],
    'shipping_address' => ['required', 'string', 'max:1000'],
    'items' => ['required', 'array', 'min:1'],
    'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
    'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
];
```

### `OrderService` algorithm

`DB::transaction()` ব্যবহার করুন:

1. Product IDs query করুন এবং `lockForUpdate()` দিন।
2. Product active এবং stock যথেষ্ট কি না check করুন।
3. Database price দিয়ে প্রতিটি subtotal calculate করুন।
4. Server-side total calculate করুন।
5. Unique order number তৈরি করুন, যেমন `ORD-20261206-ABC123`।
6. Authenticated user ID দিয়ে order create করুন।
7. Price ও product name snapshot সহ order items create করুন।
8. Product stock decrement করুন।
9. Order relations load করে resource return করুন।

Order ownership check করতে Policy অথবা scoped query ব্যবহার করুন:

```php
$order = $request->user()->orders()->with('items')->findOrFail($id);
```

শুধু route model binding করে যেকোনো user-এর order return করা যাবে না।

---

## 15. API routes

```php
<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::prefix('auth')->group(function (): void {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('reset-password', [AuthController::class, 'resetPassword']);
        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('categories/{category:slug}', [CategoryController::class, 'show']);
    Route::get('products', [ProductController::class, 'index']);
    Route::get('products/{product:slug}', [ProductController::class, 'show']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('profile', [ProfileController::class, 'show']);
        Route::patch('profile', [ProfileController::class, 'update']);
        Route::apiResource('orders', OrderController::class)->only(['index', 'store', 'show']);
    });

    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'role:super_admin'])
        ->group(function (): void {
            Route::apiResource('categories', CategoryController::class)->except(['index', 'show']);
            Route::apiResource('products', ProductController::class)->except(['index', 'show']);
        });
});
```

Public এবং admin write endpoint একই controller ব্যবহার করতে পারে, কারণ authorization route middleware-এ পরিষ্কারভাবে দেওয়া আছে। Project বড় হলে `Admin` namespace আলাদা করা যাবে।

---

## 16. Standard API response

Success:

```json
{
  "success": true,
  "message": "Product created successfully.",
  "data": {}
}
```

Validation error-এ Laravel-এর standard `422` response রাখা ভালো। Authentication failure `401`, permission failure `403`, missing resource `404`, relation conflict `409` হবে।

API Resource ব্যবহার করলে password, internal file path বা sensitive field accidentally response-এ যাবে না।

---

## 17. Artisan file creation commands

```bash
php artisan make:model Category -mf
php artisan make:model Product -mf
php artisan make:model Media -m
php artisan make:model Order -mf
php artisan make:model OrderItem -m

php artisan make:controller Api/AuthController
php artisan make:controller Api/ProfileController
php artisan make:controller Api/CategoryController --api
php artisan make:controller Api/ProductController --api
php artisan make:controller Api/OrderController --api

php artisan make:request Auth/RegisterRequest
php artisan make:request Auth/LoginRequest
php artisan make:request Category/StoreCategoryRequest
php artisan make:request Category/UpdateCategoryRequest
php artisan make:request Product/StoreProductRequest
php artisan make:request Product/UpdateProductRequest
php artisan make:request Order/StoreOrderRequest

php artisan make:resource UserResource
php artisan make:resource CategoryResource
php artisan make:resource ProductResource
php artisan make:resource OrderResource

php artisan make:middleware EnsureUserHasRole
php artisan make:seeder SuperAdminSeeder
```

`ForgotPasswordRequest`, `ResetPasswordRequest` ও `UpdateProfileRequest`-ও একই pattern-এ create করতে হবে।

---

## 18. Build order

একবারে পুরো project generate না করে নিচের phase অনুসরণ করুন। প্রতিটি phase-এর পরে test করুন।

### Phase 1 — Foundation

1. Laravel project ও API install
2. MySQL connection
3. User role enum ও user migration
4. Sanctum register/login/logout
5. Super admin seeder
6. Auth feature tests

### Phase 2 — Account

1. Forgot/reset password
2. Profile get/update
3. Avatar storage
4. Authorization tests

### Phase 3 — Catalog

1. Category migration/model/resource/CRUD
2. Product migration/model/resource/CRUD
3. Public pagination/search/filter/sort
4. Super admin route protection
5. Catalog tests

### Phase 4 — Media

1. Local `uploads` disk
2. `media` table
3. `MediaStorageService`
4. Product multi-file upload
5. Cloudinary disk
6. Upload rollback/replace/delete tests

### Phase 5 — Order

1. Order ও order item migrations
2. Authenticated order creation
3. Price/stock transaction
4. User-owned order listing/details
5. Order tests

### Phase 6 — Final verification

```bash
php artisan migrate:fresh --seed
php artisan test
php artisan route:list --path=api/v1
```

তারপর local এবং Cloudinary—দুই mode-এ অন্তত একটি file upload manually test করুন।

---

## 19. AI-কে দেওয়ার master prompt

নিচের prompt নতুন Laravel repository open করে AI agent-কে দিন:

```text
Build a simple learning-focused Laravel REST API in this repository.

Stack:
- Latest stable Laravel compatible with PHP 8.2+
- MySQL
- Laravel Sanctum token authentication
- Laravel Password Broker
- Laravel Storage with FILESYSTEM_DISK=uploads or cloudinary

Roles:
- super_admin: created only by an idempotent seeder using config-backed environment values
- user: every public registration creates this role; never accept a role from the client

Features:
1. Register, login, logout, forgot password, reset password, get/update profile
2. Public active category list/details
3. Super-admin-only category create/update/delete
4. Public active product list/details with pagination, search, category, min/max price and allow-listed sorting
5. Super-admin-only product create/update/delete
6. Product media supports images, MP4 video, PDF, DOC and DOCX
7. Storage provider is selected by FILESYSTEM_DISK. Local files go to public/uploads. Cloudinary credentials come only from environment configuration.
8. Store disk/path/url metadata for every media file so old files remain deletable after changing providers.
9. Only authenticated users can create and view their own orders.
10. Order totals and item prices are calculated from database values inside a transaction. Lock product rows, validate active state and stock, snapshot name/price, and decrement stock.

Architecture:
- Conventional Laravel folders
- Thin controllers
- Form Requests for validation
- API Resources for responses
- Eloquent scopes for product filtering
- MediaStorageService and OrderService for business logic
- PHP enums for roles and order statuses
- Role middleware registered in bootstrap/app.php
- Feature tests for authorization and core behavior

Rules:
- Inspect the installed Laravel and package versions before coding.
- Follow existing project conventions.
- Do not expose secrets or sensitive model fields.
- Do not trust client price, total, role, file extension, or ownership IDs.
- Keep the implementation simple; do not add cart, payment, Redis, queues, variants, reviews, coupons or unrelated features.
- Work phase by phase. After every phase, run the smallest relevant tests and fix failures before continuing.
- Update .env.example without real credentials.
- At completion run migrations from a clean database, all tests, and route:list.
```

AI-কে একসাথে সব code লিখতে না দিয়ে `Build order` section-এর একটি phase করে implement করতে বললে ভুল কম হবে এবং code শেখা সহজ হবে।

---

## 20. Phase prompt examples

### Authentication phase

```text
Implement only Phase 1 authentication and super admin seeding from the project guide. Add migrations, enums, requests, resources, controllers, routes and focused feature tests. Public registration must always create a user role. Use Sanctum tokens. Run the targeted tests and report changed files and commands.
```

### Catalog phase

```text
Implement only category and product catalog features from the guide. Product reads are public, writes require super_admin. Add database-level pagination, search, category and price filters, and allow-listed sorting. Use Form Requests, Resources and Eloquent scopes. Add focused authorization and filtering tests.
```

### Upload phase

```text
Implement the media upload phase. Support local public/uploads and Cloudinary selected by FILESYSTEM_DISK. Persist the original disk and path for safe deletion after provider changes. Validate MIME and size for image, MP4, PDF, DOC and DOCX. Ensure failed database writes clean up new files and replacements delete old files only after success. Add focused tests using Storage::fake().
```

### Order phase

```text
Implement authenticated user orders only. The client sends product_id and quantity, never trusted prices. Use a database transaction and row locks, validate active products and stock, snapshot product name and price, calculate totals server-side, decrement stock, and prevent users from reading another user's order. Add focused tests.
```

---

## 21. Minimum test checklist

### Authentication

- User can register, login and logout.
- Duplicate email fails.
- Registration payload-এর `role=super_admin` ignored/rejected হয়।
- Invalid login fails.
- Unauthenticated profile request returns `401`.
- User can update only own profile.

### Authorization

- Normal user cannot create/update/delete category or product (`403`).
- Super admin can manage category and product.
- Guest can view public products.

### Product

- Pagination meta is correct.
- Search works by name/description.
- Category এবং price filters work.
- Invalid sort rejected.
- Inactive product public list-এ আসে না।

### Upload

- Allowed files upload হয়।
- Invalid MIME/oversized file fails.
- Failed model creation newly uploaded file delete করে।
- File replacement old file delete করে এবং new metadata রাখে।
- Stored `disk` ব্যবহার করে delete হয়।

### Order

- Guest order করতে পারে না (`401`).
- Server database price ব্যবহার করে।
- Insufficient stock fails এবং কোনো partial order তৈরি হয় না।
- Successful order stock decrement করে।
- User অন্য user-এর order দেখতে পারে না (`404` বা `403`, project-wide consistent হতে হবে)।

---

## 22. Common mistakes

1. Controller-এ validation ও সব business logic লেখা
2. Public registration-এ role নেওয়া
3. Client-এর order total বিশ্বাস করা
4. Product list এনে memory-তে pagination করা
5. `per_page` unlimited রাখা
6. Query-এর sort column সরাসরি client থেকে নেওয়া
7. শুধু file extension validate করা
8. Storage provider বদলানোর পরে old file কোন disk-এ ছিল তা না রাখা
9. Database save-এর আগে old image delete করা
10. `.env` commit করা
11. API Resource ছাড়া পুরো model return করে sensitive field expose করা
12. Order ownership verify না করা
13. Product stock update transaction/lock ছাড়া করা
14. একবারে অপ্রয়োজনীয় অনেক feature যোগ করা

---

## 23. Definition of done

Project complete হবে যখন:

- Clean database-এ migration ও seeder সফল
- Super admin login করতে পারে
- User register/login/profile update করতে পারে
- Password reset flow কাজ করে
- Guest paginated/filterable product list দেখতে পারে
- User login ছাড়া order করতে পারে না
- Authenticated user valid order করতে ও নিজের order দেখতে পারে
- Normal user admin endpoint access করতে পারে না
- Category/product media local mode-এ upload/delete হয়
- Cloudinary mode-এ upload/delete হয়
- Provider switch-এর পরেও পুরনো media সঠিক disk থেকে delete হয়
- সব automated test pass করে
- `.env.example`-এ প্রয়োজনীয় key আছে, কিন্তু real secret নেই

এই structure শেষ করলে Laravel-এর route, middleware, controller, Form Request, service, model, relation, migration, seeder, resource, storage এবং feature test—সব গুরুত্বপূর্ণ basic concept একটি ছোট project-এর মধ্যেই শেখা যাবে।
