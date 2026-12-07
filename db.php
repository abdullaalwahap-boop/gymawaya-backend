<?php
// GYMAWAYA API - storage layer (PDO + SQLite by default, MySQL when GYMA_DB_HOST is set)
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $mysqlHost = getenv('GYMA_DB_HOST');
    if ($mysqlHost) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=utf8mb4',
            $mysqlHost,
            getenv('GYMA_DB_NAME') ?: 'gymawaya'
        );
        $pdo = new PDO($dsn, getenv('GYMA_DB_USER') ?: '', getenv('GYMA_DB_PASS') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    } else {
        $dir = __DIR__ . '/data';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $dir . '/gymawaya.sqlite', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    migrate($pdo);

    return $pdo;
}

function migrate(PDO $pdo): void
{
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $pk = $driver === 'mysql'
        ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY'
        : 'INTEGER PRIMARY KEY AUTOINCREMENT';

    $pdo->exec("CREATE TABLE IF NOT EXISTS gyms (
        id $pk,
        url_slug VARCHAR(120) UNIQUE NOT NULL,
        name_ar VARCHAR(190) NOT NULL,
        name_en VARCHAR(190) DEFAULT '',
        area_ar VARCHAR(120) DEFAULT '',
        address_ar VARCHAR(190) DEFAULT '',
        phone VARCHAR(40) DEFAULT '',
        price_ar VARCHAR(60) DEFAULT '',
        price_value INTEGER DEFAULT 0,
        rating_value DECIMAL(2,1) DEFAULT 4.8,
        reviews INTEGER DEFAULT 0,
        current_people INTEGER DEFAULT 0,
        capacity INTEGER DEFAULT 0,
        desc_ar TEXT,
        lat DECIMAL(9,6) DEFAULT 0,
        lng DECIMAL(9,6) DEFAULT 0,
        main_image VARCHAR(190) DEFAULT '',
        payments TEXT,
        gallery TEXT,
        created_at VARCHAR(30) DEFAULT ''
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS products (
        id $pk,
        name_ar VARCHAR(190) NOT NULL,
        category VARCHAR(80) DEFAULT '',
        price VARCHAR(60) DEFAULT '',
        desc TEXT,
        image VARCHAR(190) DEFAULT '',
        stock INTEGER DEFAULT 0
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
        id $pk,
        product_id INTEGER NOT NULL,
        customer_name VARCHAR(120) NOT NULL,
        phone VARCHAR(40) NOT NULL,
        notes TEXT,
        status VARCHAR(30) DEFAULT 'new',
        created_at VARCHAR(30) DEFAULT ''
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS checkins (
        id $pk,
        gym_id INTEGER NOT NULL,
        created_at VARCHAR(30) DEFAULT ''
    )");

    seed($pdo);
}

function seed(PDO $pdo): void
{
    if ((int) $pdo->query('SELECT COUNT(*) FROM gyms')->fetchColumn() > 0) {
        return;
    }

    $gyms = [
        [
            'url_slug' => 'inspire-gym-salam',
            'name_ar' => 'إنسباير جيم (فرع السلام) - INSPIRE GYM',
            'name_en' => 'INSPIRE GYM - El Salam',
            'area_ar' => 'مدينة السلام - حي عتاقة',
            'address_ar' => 'السويس - مدينة السلام - بجوار المستشفى العسكري',
            'phone' => '01050661939',
            'price_ar' => '550 ج.م / شهرياً',
            'price_value' => 550,
            'rating_value' => 4.9,
            'reviews' => 120,
            'current_people' => 18,
            'capacity' => 45,
            'desc_ar' => 'صالة رياضية متكاملة في مدينة السلام، أجهزة حديثة، كلاسات فتنس وكروس فيت، وإشراف تدريبي محترف.',
            'lat' => 29.9921,
            'lng' => 32.5204,
            'main_image' => 'gym-hero.avif',
            'payments' => json_encode(['إنستاباي', 'فودافون كاش', 'كاش'], JSON_UNESCAPED_UNICODE),
            'gallery' => json_encode(['gym-hero.avif', 'gym-cardio.avif']),
        ],
        [
            'url_slug' => 'informa-gym-faisal',
            'name_ar' => 'إنفورما جيم (فرع فيصل) - Informa Gym',
            'name_en' => 'Informa Gym - Faisal',
            'area_ar' => 'حي فيصل - السويس',
            'address_ar' => 'السويس - حي فيصل - المنطقة التجارية',
            'phone' => '01000000000',
            'price_ar' => '450 ج.م / شهرياً',
            'price_value' => 450,
            'rating_value' => 4.7,
            'reviews' => 95,
            'current_people' => 32,
            'capacity' => 60,
            'desc_ar' => 'جيم شعبي بأسعار مناسبة وأجهزة أوزان حرة وكارديو، قريب من وسط السويس.',
            'lat' => 29.9668,
            'lng' => 32.5333,
            'main_image' => 'gym-cardio.avif',
            'payments' => json_encode(['كاش', 'فودافون كاش'], JSON_UNESCAPED_UNICODE),
            'gallery' => json_encode(['gym-cardio.avif']),
        ],
    ];

    $stmt = $pdo->prepare(
        'INSERT INTO gyms (url_slug, name_ar, name_en, area_ar, address_ar, phone, price_ar, price_value,
            rating_value, reviews, current_people, capacity, desc_ar, lat, lng, main_image, payments, gallery, created_at)
         VALUES (:url_slug, :name_ar, :name_en, :area_ar, :address_ar, :phone, :price_ar, :price_value,
            :rating_value, :reviews, :current_people, :capacity, :desc_ar, :lat, :lng, :main_image, :payments, :gallery, :created_at)'
    );
    foreach ($gyms as $gym) {
        $gym['created_at'] = date('c');
        $stmt->execute($gym);
    }

    $products = [
        [
            'name_ar' => 'جهاز تعقيم البارات والدنابل بالبخار',
            'category' => 'تعقيم',
            'price' => '1850 ج.م',
            'desc' => 'تعقيم سريع وآمن لمعدات الجيم والأسطح عالية الاستخدام.',
            'image' => 'bakhar.jpg',
            'stock' => 12,
        ],
        [
            'name_ar' => 'دعامة ركبة ودعامة معصم احترافية',
            'category' => 'دعامات مفاصل',
            'price' => '420 ج.م',
            'desc' => 'ثبات ودعم ممتاز للمفاصل أثناء الأوزان الثقيلة.',
            'image' => 'weights.avif',
            'stock' => 30,
        ],
    ];

    $pstmt = $pdo->prepare(
        'INSERT INTO products (name_ar, category, price, desc, image, stock)
         VALUES (:name_ar, :category, :price, :desc, :image, :stock)'
    );
    foreach ($products as $product) {
        $pstmt->execute($product);
    }
}
