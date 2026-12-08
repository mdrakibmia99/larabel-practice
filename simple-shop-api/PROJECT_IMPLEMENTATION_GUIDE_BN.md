# Simple Shop API — সম্পূর্ণ বাংলা Implementation Guide

এই document-এ projectটি শুরু থেকে শেষ পর্যন্ত **কী করা হয়েছে**, **কীভাবে করা হয়েছে** এবং **কেন করা হয়েছে**—তা ধাপে ধাপে ব্যাখ্যা করা হয়েছে। ভবিষ্যতে projectটি পরিবর্তন, debug বা নতুন feature যোগ করার আগে এই document পড়লে পুরো architecture দ্রুত বোঝা যাবে।

---

## সূচিপত্র

1. Project-এর উদ্দেশ্য
2. Technology stack
3. Development environment প্রস্তুতি
4. Laravel version নির্বাচন
5. Project architecture
6. Environment ও PostgreSQL configuration
7. Database design
8. Model ও relation
9. Enum
10. Authentication
11. Profile ও avatar
12. Role-based authorization
13. Super admin seeder
14. Category module
15. Product module
16. Search, filter, sorting ও pagination
17. Media upload
18. Local ও Cloudinary storage
19. Order ও stock transaction
20. API Resource ও response format
21. Route structure
22. Validation ও Form Request
23. Security decisions
24. Automated testing
25. Final verification
26. Project চালানোর নিয়ম
27. নতুন feature যোগ করার নিয়ম
28. Common সমস্যা ও সমাধান
29. গুরুত্বপূর্ণ file map
30. বর্তমান সীমাবদ্ধতা

---

## 1. Project-এর উদ্দেশ্য

এটি একটি learning-focused Laravel REST API। এতে একটি ছোট e-commerce application-এর প্রয়োজনীয় backend concepts বাস্তবভাবে ব্যবহার করা হয়েছে।

মূল feature:

- User registration, login ও logout
- Forgot/reset password
- নিজের profile ও avatar update
- `super_admin` ও `user` role
- Category CRUD
- Product CRUD
- Public product catalog
- Search, filter, sorting ও pagination
- Image, video, PDF, DOC ও DOCX upload
- Local অথবা Cloudinary storage
- Authenticated order creation
- Database price থেকে order total calculation
- Transaction ও row lock দিয়ে stock protection
- User শুধু নিজের order দেখতে পারবে

ইচ্ছাকৃতভাবে payment, cart, coupon, review, Redis, queue এবং product variant যোগ করা হয়নি। Projectটি ছোট ও শেখার উপযোগী রাখতেই scope সীমিত রাখা হয়েছে।

---

## 2. Technology stack

| Technology | ব্যবহার | কেন ব্যবহার করা হয়েছে |
|---|---|---|
| PHP `8.3+` | Programming language | Laravel 12-এর supported modern PHP version |
| Laravel `12` | API framework | Validation, ORM, routing, authentication ও testing সহজ করে |
| PostgreSQL | Primary database | Reliable relational database, transaction ও row lock support |
| Laravel Sanctum `4` | API token authentication | Lightweight personal access token authentication |
| Laravel Password Broker | Password reset | Secure token generation ও reset workflow |
| Laravel Storage | File abstraction | Local ও Cloudinary একই interface দিয়ে ব্যবহার করা যায় |
| Cloudinary Laravel `3` | Cloud storage adapter | Production media cloud-এ রাখার সুবিধা |
| PHPUnit `12` | Automated testing | Feature behavior verify করার জন্য |
| Laravel Pint | Code formatting | একই coding style বজায় রাখে |

Dependencies দেখা যাবে [`composer.json`](./composer.json)-এ।

---

## 3. Development environment প্রস্তুতি

Windows-এর PHP executable organization-এর Device Guard policy দ্বারা blocked ছিল। তাই নিরাপত্তা policy bypass না করে **Ubuntu WSL** ব্যবহার করা হয়েছে।

WSL-এর মধ্যে install করা হয়েছে:

```bash
apt-get install php-cli php-curl php-mbstring php-xml php-zip \
  php-pgsql php-sqlite3 composer postgresql postgresql-contrib unzip
```

প্রয়োজনীয় PHP extensions:

- `pdo_pgsql` ও `pgsql` — PostgreSQL connection
- `mbstring` — Unicode string handling
- `xml` — framework ও test tooling
- `curl` — HTTP client/package communication
- `zip` — Composer package extraction
- `fileinfo` — uploaded file MIME detection

### PostgreSQL database

Development-এর জন্য PostgreSQL-এ আলাদা role ও database তৈরি করা হয়েছে:

- Application database: `simple_shop`
- Test database: `simple_shop_test`
- Application role: `simple_shop`

আলাদা test database রাখার কারণে automated test production/development data নষ্ট করে না।

---

## 4. Laravel version নির্বাচন

প্রথম scaffold-এর সময় Composer সর্বশেষ Laravel 13 install করেছিল। কিন্তু Cloudinary Laravel adapter-এর latest stable version Laravel 13 support করছিল না।

তাই framework Laravel 12-এ pin করা হয়েছে:

```json
{
  "laravel/framework": "^12.0",
  "cloudinary-labs/cloudinary-laravel": "^3.0"
}
```

### কেন Laravel 12?

- Guide-এর requirement-এর সঙ্গে compatible
- Sanctum 4 support করে
- Cloudinary adapter officially compatible
- Stable ও long-running project-এর জন্য নিরাপদ

Unsupported package combination force install করা হয়নি, কারণ তাতে runtime bug হওয়ার ঝুঁকি থাকত।

---

## 5. Project architecture

Applicationটি Laravel-এর conventional layered architecture অনুসরণ করে।

```mermaid
flowchart LR
    A[Client / Postman] --> B[API Route]
    B --> C[Middleware]
    C --> D[Form Request]
    D --> E[Controller]
    E --> F[Service]
    E --> G[Eloquent Model]
    F --> G
    G --> H[(PostgreSQL)]
    F --> I[Local / Cloudinary Storage]
    E --> J[API Resource]
    J --> A
```

### Layer-এর দায়িত্ব

| Layer | দায়িত্ব |
|---|---|
| Route | URL ও controller method connect করা |
| Middleware | Authentication ও role check |
| Form Request | Input validation ও request authorization |
| Controller | Request গ্রহণ, service/model call, response return |
| Service | Transaction, stock calculation ও media lifecycle |
| Model | Database relation, casts ও reusable query scope |
| Resource | Client response-এর safe field নির্বাচন |
| Migration | Database schema |
| Seeder | Initial super admin |
| Feature Test | বাস্তব HTTP behavior যাচাই |

Controller-এ বড় business logic না রেখে [`app/Services`](./app/Services)-এ রাখা হয়েছে। এতে code test ও maintain করা সহজ হয়।

---

## 6. Environment ও PostgreSQL configuration

Example configuration [`/.env.example`](./.env.example)-এ রাখা হয়েছে। Real password বা credential version control-এ রাখা হয়নি।

```dotenv
APP_NAME="Simple Shop API"
APP_URL=http://localhost:8000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=simple_shop
DB_USERNAME=simple_shop
DB_PASSWORD=

FILESYSTEM_DISK=uploads

CLOUDINARY_URL=

SUPER_ADMIN_NAME="Super Admin"
SUPER_ADMIN_EMAIL=admin@example.com
SUPER_ADMIN_PASSWORD=
```

### `CACHE_STORE=file` কেন?

Fresh project-এ database migration হওয়ার আগে `cache` table থাকে না। `CACHE_STORE=database` থাকলে migration-এর আগে `php artisan optimize:clear` চালানোর সময় error হতে পারে। তাই default setup-এ file cache রাখা হয়েছে।

---

## 7. Database design

Migration files [`database/migrations`](./database/migrations)-এ আছে।

### `users`

- Account information
- Unique email ও optional unique phone
- Hashed password
- `user` অথবা `super_admin` role
- Avatar-এর original disk ও path

### `categories`

- Unique name ও slug
- Description
- Optional image disk/path
- Active/inactive status

### `products`

- Category foreign key
- Name, slug ও description
- Exact `decimal(12,2)` price
- Stock
- Active/inactive status
- Category ও price indexes

### `media`

Polymorphic table হিসেবে তৈরি হয়েছে। ফলে ভবিষ্যতে Product ছাড়াও অন্য model-এর media একই table-এ রাখা যাবে।

- `mediable_type`, `mediable_id`
- Original storage disk
- Stored path/public ID
- Client-facing URL
- Original filename
- MIME type
- Media type
- File size

### `orders`

- Unique order number
- Owner user
- Status
- Server-calculated total
- Shipping information

### `order_items`

- Order ও product reference
- Purchase-time product name snapshot
- Purchase-time unit price snapshot
- Quantity ও subtotal

Price snapshot রাখার কারণে পরে product price পরিবর্তন হলেও পুরনো order-এর হিসাব পরিবর্তন হবে না।

---

## 8. Model ও relation

Models [`app/Models`](./app/Models)-এ আছে।

```mermaid
erDiagram
    USER ||--o{ ORDER : places
    CATEGORY ||--o{ PRODUCT : contains
    PRODUCT ||--o{ MEDIA : has
    ORDER ||--|{ ORDER_ITEM : contains
    PRODUCT ||--o{ ORDER_ITEM : referenced_by
```

### গুরুত্বপূর্ণ relation

- `User hasMany Order`
- `Category hasMany Product`
- `Product belongsTo Category`
- `Product morphMany Media`
- `Order belongsTo User`
- `Order hasMany OrderItem`
- `OrderItem belongsTo Product`

### Cast

- Password automatically hashed
- Role PHP enum-এ cast
- Order status PHP enum-এ cast
- Price ও total দুই decimal string হিসেবে cast
- Boolean field সত্যিকারের boolean হিসেবে cast

Mass assignment protection-এর জন্য প্রতিটি model-এ প্রয়োজনীয় `$fillable` field নির্দিষ্ট করা হয়েছে।

---

## 9. Enum

Enums [`app/Enums`](./app/Enums)-এ আছে।

### `UserRole`

```php
enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case USER = 'user';
}
```

### `OrderStatus`

- `pending`
- `confirmed`
- `cancelled`
- `completed`

String literal বারবার লেখার পরিবর্তে enum ব্যবহার করলে typo কমে এবং IDE type support পাওয়া যায়।

---

## 10. Authentication

Authentication logic [`AuthController`](./app/Http/Controllers/Api/AuthController.php)-এ আছে। Validation আলাদা request class-এ রাখা হয়েছে।

### Registration

`POST /api/v1/auth/register`

- Name, email, phone ও confirmed password validate হয়
- Client `role` পাঠাতে পারে না
- Role server থেকে সবসময় `user` দেওয়া হয়
- Password hashed cast দিয়ে hash হয়
- Successful registration-এর পরে Sanctum token return হয়

Client থেকে role গ্রহণ না করার কারণ হলো privilege escalation প্রতিরোধ করা।

### Login

`POST /api/v1/auth/login`

- Email দিয়ে user খোঁজা হয়
- `Hash::check()` দিয়ে password verify হয়
- ভুল credentials-এ `422`
- সফল হলে নতুন personal access token পাওয়া যায়

### Logout

`POST /api/v1/auth/logout`

শুধু current token delete হয়। User-এর অন্য device/session-এর token অক্ষত থাকে।

### Forgot/reset password

- Laravel Password Broker ব্যবহার করা হয়েছে
- Reset token framework secureভাবে তৈরি করে
- Development-এ mail `log` driver ব্যবহার করা যায়
- Password reset-এর সময় `remember_token` regenerate হয়

---

## 11. Profile ও avatar

Endpoints:

- `GET /api/v1/profile`
- `PATCH /api/v1/profile`

User নিজের:

- Name
- Phone
- Password
- Avatar

update করতে পারে।

### Safe avatar replacement flow

1. New avatar validate করা হয়
2. Random UUID filename দিয়ে store করা হয়
3. Database update চেষ্টা করা হয়
4. Database update ব্যর্থ হলে new file delete হয়
5. Database update সফল হলে old avatar delete হয়

Old file আগে delete করা হয়নি, কারণ database update ব্যর্থ হলে user-এর আগের avatar হারিয়ে যেত।

---

## 12. Role-based authorization

Custom middleware: [`EnsureUserHasRole`](./app/Http/Middleware/EnsureUserHasRole.php)

Middleware alias [`bootstrap/app.php`](./bootstrap/app.php)-এ register করা হয়েছে:

```php
'role' => EnsureUserHasRole::class
```

Admin routes:

```php
Route::middleware(['auth:sanctum', 'role:super_admin'])
```

ফলে:

- Guest প্রথমে `401` পায়
- Authenticated normal user `403` পায়
- শুধু super admin write operation করতে পারে

---

## 13. Super admin seeder

Seeder: [`SuperAdminSeeder`](./database/seeders/SuperAdminSeeder.php)

- Name, email ও password config থেকে নেয়
- Application code-এ সরাসরি `env()` ব্যবহার করা হয়নি
- `updateOrCreate()` ব্যবহার করা হয়েছে
- বারবার seed করলেও duplicate admin তৈরি হয় না
- Password কমপক্ষে 12 character না হলে explicit error হয়

Run command:

```bash
php artisan db:seed --class=SuperAdminSeeder
```

---

## 14. Category module

### Public

- `GET /api/v1/categories`
- `GET /api/v1/categories/{slug}`

শুধু active category public response-এ আসে।

### Admin

- `POST /api/v1/admin/categories`
- `PATCH /api/v1/admin/categories/{id}`
- `DELETE /api/v1/admin/categories/{id}`

### Slug generation

Name থেকে server-side slug তৈরি হয়। Duplicate slug হলে deterministic suffix যোগ হয়:

```text
phones
phones-2
phones-3
```

### Delete protection

Category-এর product থাকলে delete request `409 Conflict` return করে। এতে accidental orphan product বা foreign-key failure এড়ানো যায়।

---

## 15. Product module

### Public

- `GET /api/v1/products`
- `GET /api/v1/products/{slug}`

শুধু active product এবং active category-এর product publicভাবে দেখা যায়।

### Admin

- `POST /api/v1/admin/products`
- `PATCH /api/v1/admin/products/{id}`
- `DELETE /api/v1/admin/products/{id}`

Product create/update multipart form-data support করে। একই request-এ একাধিক media file দেওয়া যায়।

Order item-এ ব্যবহৃত product delete করা যায় না। Historical order data নিরাপদ রাখতে `409 Conflict` return হয়।

---

## 16. Search, filter, sorting ও pagination

Example:

```text
/api/v1/products?search=shirt&category=men&min_price=100&max_price=1000&sort=price_asc&per_page=12
```

Supported filter:

- Product name/description search
- Category slug
- Minimum price
- Maximum price

Allowed sort:

- `latest`
- `price_asc`
- `price_desc`
- `name_asc`

Client-এর arbitrary sort column query-তে ব্যবহার করা হয়নি। Allow-list ব্যবহার করায় SQL injection ও unexpected query behavior প্রতিরোধ হয়।

Pagination database query দিয়েই করা হয়। সব product memory-তে এনে PHP দিয়ে paginate করা হয়নি। `per_page` সর্বোচ্চ `100`।

---

## 17. Media upload

Service: [`MediaStorageService`](./app/Services/MediaStorageService.php)

Supported file:

- JPEG, PNG, WebP image
- MP4 video
- PDF
- DOC
- DOCX

প্রতি request-এ সর্বোচ্চ 5টি এবং প্রতি file প্রায় 50 MB পর্যন্ত অনুমোদিত।

### File security

- Original extension একা বিশ্বাস করা হয় না
- Server-side MIME validation হয়
- Original filename storage filename হিসেবে ব্যবহার করা হয় না
- UUID filename ব্যবহার করা হয়
- File size validate হয়
- Internal path API response-এ প্রকাশ করা হয় না

### Failure cleanup

File store হওয়ার পরে media database record তৈরি ব্যর্থ হলে নতুন file delete হয়। Multiple upload-এর মাঝখানে error হলে ঐ request-এ store হওয়া আগের file-ও cleanup হয়।

---

## 18. Local ও Cloudinary storage

Default local disk:

```dotenv
FILESYSTEM_DISK=uploads
```

Local file যায়:

```text
public/uploads
```

Cloudinary ব্যবহার করতে:

```dotenv
FILESYSTEM_DISK=cloudinary
CLOUDINARY_URL=cloudinary://API_KEY:API_SECRET@CLOUD_NAME
```

প্রতিটি media row-তে original `disk` রাখা হয়। পরে default provider বদলালেও old media তার original disk থেকেই delete হয়।

উদাহরণ:

```php
Storage::disk($media->disk)->delete($media->path);
```

---

## 19. Order ও stock transaction

Service: [`OrderService`](./app/Services/OrderService.php)

Endpoints:

- `POST /api/v1/orders`
- `GET /api/v1/orders`
- `GET /api/v1/orders/{id}`

### Order creation algorithm

1. Client-এর product ID ও quantity নেওয়া হয়
2. Product rows database থেকে query করা হয়
3. ID অনুযায়ী deterministic order-এ row lock নেওয়া হয়
4. Product active কি না দেখা হয়
5. Stock যথেষ্ট কি না দেখা হয়
6. Database price থেকে subtotal হিসাব হয়
7. Server-side total হিসাব হয়
8. Order তৈরি হয়
9. Name ও price snapshot সহ items তৈরি হয়
10. Stock decrement হয়
11. সব operation একই transaction-এ commit হয়

### `lockForUpdate()` কেন?

একই product শেষ stock থাকা অবস্থায় দুই user একই সময়ে order করলে race condition হতে পারে। Row lock থাকলে একটি transaction শেষ না হওয়া পর্যন্ত অন্য transaction সেই stock modify করতে পারে না।

### Money calculation

Floating-point rounding error এড়াতে price cents-এ convert করে integer দিয়ে subtotal/total হিসাব করা হয়। শেষে আবার decimal string-এ convert হয়।

### Rollback

একটি item-এর stock কম হলেও সম্পূর্ণ order rollback হয়। Partial order বা partial stock decrement হয় না।

### Ownership

Order lookup সবসময় authenticated user relation দিয়ে হয়:

```php
$request->user()->orders()->findOrFail($id);
```

তাই অন্য user-এর order ID অনুমান করলেও response পাওয়া যায় না।

---

## 20. API Resource ও response format

Resources [`app/Http/Resources`](./app/Http/Resources)-এ আছে।

Resource ব্যবহার করার কারণ:

- Password response-এ যায় না
- Internal storage path প্রকাশ হয় না
- Response field consistent থাকে
- Relation loaded হলে তবেই nested data আসে

Success response example:

```json
{
  "success": true,
  "message": "Product created successfully.",
  "data": {}
}
```

Paginated product response Laravel-এর standard `data`, `links` ও `meta` structure ব্যবহার করে।

---

## 21. Route structure

সব API route [`routes/api.php`](./routes/api.php)-এ এবং `/api/v1` prefix-এর নিচে আছে।

Route group:

- `/api/v1/auth/*` — authentication
- `/api/v1/categories` — public category
- `/api/v1/products` — public product
- `/api/v1/profile` — authenticated profile
- `/api/v1/orders` — authenticated order
- `/api/v1/admin/*` — super-admin operation

বর্তমানে মোট 20টি API route আছে।

Route দেখতে:

```bash
php artisan route:list --path=api/v1 --except-vendor
```

---

## 22. Validation ও Form Request

Requests [`app/Http/Requests`](./app/Http/Requests)-এ feature অনুযায়ী ভাগ করা হয়েছে।

Validation controller থেকে আলাদা রাখার সুবিধা:

- Controller ছোট থাকে
- Rules reuse ও test সহজ হয়
- Laravel standard `422` response পাওয়া যায়
- Invalid input business logic পর্যন্ত পৌঁছায় না

বিশেষ validation:

- Duplicate email/phone নিষিদ্ধ
- Registration role prohibited
- Password confirmation প্রয়োজন
- Price non-negative ও সর্বোচ্চ দুই decimal
- Stock non-negative integer
- Order quantity 1–100
- Order product ID distinct
- Maximum pagination size 100
- Sort allow-list
- MIME ও file size validation

---

## 23. Security decisions

Project-এ নিচের গুরুত্বপূর্ণ security rule প্রয়োগ করা হয়েছে:

1. Client role বিশ্বাস করা হয় না
2. Client order price বা total বিশ্বাস করা হয় না
3. Password hashed অবস্থায় থাকে
4. API Resource sensitive field hide করে
5. Admin route authentication ও role middleware-এ protected
6. User order ownership relation দিয়ে enforce করা হয়
7. File extension একা বিশ্বাস করা হয় না
8. UUID storage filename ব্যবহার হয়
9. Cloudinary credential code বা response-এ নেই
10. Sort column allow-listed
11. `per_page` সীমিত
12. Order transaction ও row lock ব্যবহার করে
13. Database foreign key relation enforce করে
14. Ordered product delete blocked
15. `.env` version control-এ রাখা হয় না

---

## 24. Automated testing

Feature tests [`tests/Feature`](./tests/Feature)-এ আছে।

### Authentication tests

- Register, login ও logout
- Role escalation rejection
- Duplicate email rejection
- Invalid login
- Unauthenticated profile rejection
- Forgot password notification
- Profile ও avatar update

### Category tests

- Public active-only list
- Normal user admin action করতে পারে না
- Super admin category তৈরি করতে পারে
- Product থাকা category delete conflict

### Product tests

- Search, category ও price filter
- Sorting ও pagination metadata
- Invalid sort rejection
- Guest product details দেখতে পারে
- Admin media upload
- Normal user product তৈরি করতে পারে না
- Invalid media MIME rejection
- Product delete করলে media cleanup

### Order tests

- Guest order করতে পারে না
- Database price ব্যবহার হয়
- Stock decrement হয়
- Insufficient stock-এ complete rollback
- User অন্য user-এর order দেখতে পারে না

Final result:

```text
17 tests passed
63 assertions passed
```

Test suite SQLite এবং PostgreSQL—দুই database mode-এই সফল হয়েছে।

---

## 25. Final verification

নিচের verification সফলভাবে চালানো হয়েছে:

```bash
php artisan migrate:fresh --seed
php artisan test
php artisan route:list --path=api/v1 --except-vendor
./vendor/bin/pint --test
composer validate --strict
composer audit --locked
```

ফলাফল:

- Clean PostgreSQL migration সফল
- Super admin seeding সফল
- সব test pass
- সব route register হয়েছে
- Code formatting pass
- Composer configuration valid
- কোনো known Composer security advisory পাওয়া যায়নি

---

## 26. Project চালানোর নিয়ম

### প্রথমবার setup

```bash
composer install
cp .env.example .env
php artisan key:generate
```

`.env`-এ PostgreSQL ও super admin values দিন। এরপর:

```bash
php artisan migrate:fresh --seed
php artisan serve
```

API base URL:

```text
http://localhost:8000/api/v1
```

### WSL থেকে চালানো

```bash
cd '/mnt/c/Users/ECG Admin/Desktop/larabel-project/simple-shop-api'
php artisan serve
```

### Test

```bash
php artisan test
```

PostgreSQL test database দিয়ে:

```bash
DB_CONNECTION=pgsql \
DB_HOST=127.0.0.1 \
DB_PORT=5432 \
DB_DATABASE=simple_shop_test \
DB_USERNAME=simple_shop \
DB_PASSWORD=your_password \
php artisan test
```

---

## 27. নতুন feature যোগ করার নিয়ম

নতুন feature যোগ করার recommended order:

1. Requirement ও authorization rule নির্ধারণ
2. Migration তৈরি
3. Model relation ও cast যোগ
4. Form Request validation
5. Service-এ business logic
6. Controller method
7. API Resource
8. Route ও middleware
9. Focused feature test
10. Formatter ও full test

Command example:

```bash
php artisan make:model Example -mf
php artisan make:request Example/StoreExampleRequest
php artisan make:controller Api/ExampleController --api
php artisan make:resource ExampleResource
php artisan make:test ExampleTest
```

Scope-এর বাইরে feature যোগ করার আগে existing transaction, authorization ও response conventions অনুসরণ করতে হবে।

---

## 28. Common সমস্যা ও সমাধান

### PostgreSQL connection refused

PostgreSQL service চলছে কি না দেখুন:

```bash
sudo service postgresql start
```

তারপর `.env`-এর host, port, database, username ও password যাচাই করুন।

### `could not find driver`

`pdo_pgsql` extension install/enable করুন:

```bash
sudo apt-get install php-pgsql
```

### Configuration পরিবর্তন কাজ করছে না

```bash
php artisan config:clear
php artisan cache:clear
```

### Upload size error

Laravel validation ছাড়াও PHP configuration-এ `upload_max_filesize` ও `post_max_size` যথেষ্ট বড় হতে হবে।

### Local upload URL কাজ করছে না

- `APP_URL` সঠিক কি না দেখুন
- `public/uploads` writable কি না দেখুন
- `FILESYSTEM_DISK=uploads` আছে কি না দেখুন

### Cloudinary upload error

- `FILESYSTEM_DISK=cloudinary` যাচাই করুন
- `CLOUDINARY_URL` সঠিক কি না দেখুন
- Credential response বা log-এ print করবেন না

### Seeder password error

`SUPER_ADMIN_PASSWORD` কমপক্ষে 12 character দিন।

---

## 29. গুরুত্বপূর্ণ file map

| কাজ | File/Folder |
|---|---|
| API routes | [`routes/api.php`](./routes/api.php) |
| Application bootstrap | [`bootstrap/app.php`](./bootstrap/app.php) |
| Authentication | [`AuthController.php`](./app/Http/Controllers/Api/AuthController.php) |
| Profile | [`ProfileController.php`](./app/Http/Controllers/Api/ProfileController.php) |
| Category | [`CategoryController.php`](./app/Http/Controllers/Api/CategoryController.php) |
| Product | [`ProductController.php`](./app/Http/Controllers/Api/ProductController.php) |
| Order | [`OrderController.php`](./app/Http/Controllers/Api/OrderController.php) |
| Media logic | [`MediaStorageService.php`](./app/Services/MediaStorageService.php) |
| Order logic | [`OrderService.php`](./app/Services/OrderService.php) |
| Models | [`app/Models`](./app/Models) |
| Validation | [`app/Http/Requests`](./app/Http/Requests) |
| API Resources | [`app/Http/Resources`](./app/Http/Resources) |
| Migrations | [`database/migrations`](./database/migrations) |
| Seeder | [`database/seeders`](./database/seeders) |
| Factories | [`database/factories`](./database/factories) |
| Tests | [`tests/Feature`](./tests/Feature) |
| Storage config | [`config/filesystems.php`](./config/filesystems.php) |
| Media config | [`config/media.php`](./config/media.php) |
| Admin config | [`config/admin.php`](./config/admin.php) |
| Environment template | [`.env.example`](./.env.example) |

---

## 30. বর্তমান সীমাবদ্ধতা

- Payment gateway নেই
- Cart table নেই
- Coupon, review ও notification নেই
- Product variant নেই
- Admin order status management endpoint নেই
- Queue/Redis ব্যবহার করা হয়নি
- Live Cloudinary credential না থাকায় actual Cloudinary account-এ upload পরীক্ষা করা হয়নি

Cloudinary adapter install ও configure করা আছে এবং application Laravel Storage abstraction ব্যবহার করে। Valid credential দিলে provider switch করা যাবে।

---

## শেষ কথা

এই project-এ Laravel-এর গুরুত্বপূর্ণ basic ও intermediate concept একসঙ্গে ব্যবহার করা হয়েছে:

- Routing
- Middleware
- Sanctum authentication
- Form Request validation
- Eloquent model ও relation
- Enum cast
- Migration ও foreign key
- Seeder ও factory
- API Resource
- File storage abstraction
- Service layer
- Database transaction
- PostgreSQL row locking
- Ownership authorization
- Feature testing

কোনো পরিবর্তনের পরে অন্তত নিচের command চালানো উচিত:

```bash
./vendor/bin/pint --test
php artisan test
```

Database schema পরিবর্তন করলে clean migration-ও যাচাই করুন:

```bash
php artisan migrate:fresh --seed
```
