<?php
// category.php - نمایش مقالات یک دسته خاص
// URL: /category/slug/

// تنظیمات error handling (موقت برای عیب‌یابی)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ini_set('log_errors', 1);
register_shutdown_function(function() {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo "FATAL in category.php: {$e['message']} at {$e['file']}:{$e['line']}\n";
    }
});
error_log('category.php: boot');

// شروع session
session_start();

// بارگذاری فایل‌های مورد نیاز
require_once __DIR__ . '/cms-panel/config/config.php';
// Re-enable debug in case config.php disabled it in production
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/cms-panel/config/database_switcher.php';
require_once __DIR__ . '/cms-panel/includes/functions.php';

// دریافت پارامترهای URL
$categorySlug = $_GET['slug'] ?? '';

// بررسی ورودی‌ها
if (empty($categorySlug)) {
    http_response_code(404);
    include '404.php';
    exit;
}

try {
    // اتصال به دیتابیس MySQL
    $db = getDatabase();
    $connection = $db->getConnection();
    
    // دریافت اطلاعات دسته
    $stmt = $connection->prepare("SELECT * FROM categories WHERE slug = ? LIMIT 1");
    $stmt->execute([$categorySlug]);
    $category = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$category) {
        http_response_code(404);
        include '404.php';
        exit;
    }
    
    // دریافت مقالات این دسته
    $stmt = $connection->prepare("
        SELECT * FROM articles 
        WHERE category = ? AND status = 'published' 
        ORDER BY created_at DESC 
        LIMIT 50
    ");
    $stmt->execute([$categorySlug]);
    $articles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // دریافت آمار دسته
    $stmt = $connection->prepare("
        SELECT COUNT(*) as total, 
               COUNT(CASE WHEN lang = 'fa' THEN 1 END) as fa_count,
               COUNT(CASE WHEN lang = 'en' THEN 1 END) as en_count
        FROM articles 
        WHERE category = ? AND status = 'published'
    ");
    $stmt->execute([$categorySlug]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // تولید meta tags
    $pageTitle = htmlspecialchars($category['name'] . ' - ' . SITE_NAME);
    $metaDescription = htmlspecialchars($category['description'] ?: 'مقالات دسته ' . $category['name']);
    
    // تولید URL canonical
    $canonicalUrl = base_url() . "/category/$categorySlug/";
    
} catch (Exception $e) {
    error_log("Error loading category: " . $e->getMessage());
    http_response_code(500);
    include '500.php';
    exit;
}

?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    
    <!-- Meta Tags -->
    <meta name="description" content="<?php echo $metaDescription; ?>">
    <meta name="keywords" content="<?php echo htmlspecialchars($category['name']); ?>">
    <meta name="author" content="Zagruse">
    <meta name="robots" content="index,follow">
    
    <!-- Open Graph -->
    <meta property="og:title" content="<?php echo htmlspecialchars($category['name']); ?>">
    <meta property="og:description" content="<?php echo $metaDescription; ?>">
    <meta property="og:url" content="<?php echo $canonicalUrl; ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?php echo SITE_NAME; ?>">
    
    <!-- Canonical URL -->
    <link rel="canonical" href="<?php echo $canonicalUrl; ?>">
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="/cms-panel/assets/images/favicon-32x32.png">
    
    <!-- CSS -->
    <link rel="stylesheet" href="/cms-panel/assets/css/tailwind.min.css">
    <link rel="stylesheet" href="/cms-panel/assets/css/main.css">
    <link rel="stylesheet" href="/cms-panel/assets/fonts/vazir-font.css">
    
    <style>
        body { font-family: 'Vazirmatn', 'Segoe UI', sans-serif; }
        .article-card { transition: transform 0.2s, box-shadow 0.2s; }
        .article-card:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Header -->
    <header class="bg-white shadow-sm border-b">
        <div class="max-w-6xl mx-auto px-6 py-4">
            <div class="flex items-center justify-between">
                <a href="/" class="flex items-center space-x-2">
                    <img src="/cms-panel/assets/images/zagruse_logo_transparent.png" alt="Zagruse" class="h-8 w-auto">
                    <span class="text-xl font-bold text-gray-800"><?php echo SITE_NAME; ?></span>
                </a>
                
                <!-- Navigation -->
                <nav class="hidden md:flex space-x-6">
                    <a href="/" class="text-gray-600 hover:text-blue-600 transition-colors">خانه</a>
                    <a href="/category/business/" class="text-gray-600 hover:text-blue-600 transition-colors">کسب‌وکار</a>
                    <a href="/category/export/" class="text-gray-600 hover:text-blue-600 transition-colors">صادرات</a>
                    <a href="/category/import/" class="text-gray-600 hover:text-blue-600 transition-colors">واردات</a>
                </nav>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-6xl mx-auto px-6 py-8">
        <!-- Breadcrumb -->
        <nav class="text-sm text-gray-500 mb-6">
            <a href="/" class="hover:text-blue-600">خانه</a>
            <span class="mx-2">/</span>
            <span class="text-gray-800"><?php echo htmlspecialchars($category['name']); ?></span>
        </nav>

        <!-- Category Header -->
        <div class="bg-white rounded-lg shadow-sm p-8 mb-8">
            <h1 class="text-3xl font-bold text-gray-900 mb-4">
                دسته: <?php echo htmlspecialchars($category['name']); ?>
            </h1>
            
            <?php if ($category['description']): ?>
            <p class="text-lg text-gray-600 mb-6">
                <?php echo htmlspecialchars($category['description']); ?>
            </p>
            <?php endif; ?>
            
            <!-- Stats -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-blue-50 p-4 rounded-lg text-center">
                    <div class="text-2xl font-bold text-blue-600"><?php echo $stats['total']; ?></div>
                    <div class="text-sm text-blue-600">کل مقالات</div>
                </div>
                <div class="bg-green-50 p-4 rounded-lg text-center">
                    <div class="text-2xl font-bold text-green-600"><?php echo $stats['fa_count']; ?></div>
                    <div class="text-sm text-green-600">مقالات فارسی</div>
                </div>
                <div class="bg-purple-50 p-4 rounded-lg text-center">
                    <div class="text-2xl font-bold text-purple-600"><?php echo $stats['en_count']; ?></div>
                    <div class="text-sm text-purple-600">مقالات انگلیسی</div>
                </div>
            </div>
        </div>

        <!-- Articles Grid -->
        <?php if (!empty($articles)): ?>
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php foreach ($articles as $article): ?>
            <article class="article-card bg-white rounded-lg shadow-sm overflow-hidden">
                <?php if ($article['thumbnail']): ?>
                <img src="<?php echo $article['thumbnail']; ?>" alt="<?php echo htmlspecialchars($article['title']); ?>" 
                     class="w-full h-48 object-cover">
                <?php endif; ?>
                
                <div class="p-6">
                    <div class="flex items-center text-sm text-gray-500 mb-2">
                        <span class="bg-blue-100 text-blue-800 px-2 py-1 rounded text-xs">
                            <?php echo $article['lang'] === 'fa' ? 'فارسی' : 'English'; ?>
                        </span>
                        <span class="mx-2">•</span>
                        <span><?php echo date('Y/m/d', strtotime($article['created_at'])); ?></span>
                    </div>
                    
                    <h2 class="font-semibold text-gray-900 mb-3 line-clamp-2">
                        <a href="/articles/<?php echo $article['lang']; ?>/<?php echo $article['slug']; ?>/" 
                           class="hover:text-blue-600 transition-colors">
                            <?php echo htmlspecialchars($article['title']); ?>
                        </a>
                    </h2>
                    
                    <?php if ($article['description']): ?>
                    <p class="text-gray-600 text-sm line-clamp-3 mb-4">
                        <?php echo htmlspecialchars($article['description']); ?>
                    </p>
                    <?php endif; ?>
                    
                    <div class="flex items-center justify-between text-sm text-gray-500">
                        <span>نویسنده: <?php echo htmlspecialchars($article['author']); ?></span>
                        <span>بازدید: <?php echo number_format($article['views']); ?></span>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="text-center py-12">
            <div class="text-6xl text-gray-300 mb-4">📝</div>
            <h3 class="text-xl font-semibold text-gray-600 mb-2">هنوز مقاله‌ای در این دسته وجود ندارد</h3>
            <p class="text-gray-500">به زودی مقالات جدیدی اضافه خواهند شد.</p>
        </div>
        <?php endif; ?>
    </main>

    <!-- Footer -->
    <footer class="bg-gray-800 text-white mt-16">
        <div class="max-w-6xl mx-auto px-6 py-8">
            <div class="text-center">
                <h3 class="text-xl font-bold mb-4"><?php echo SITE_NAME; ?></h3>
                <p class="text-gray-300 mb-4"><?php echo SITE_DESCRIPTION; ?></p>
                <div class="flex justify-center space-x-6">
                    <a href="/" class="text-gray-300 hover:text-white">خانه</a>
                    <a href="/cms-panel/" class="text-gray-300 hover:text-white">پنل مدیریت</a>
                    <a href="/sitemap.xml" class="text-gray-300 hover:text-white">نقشه سایت</a>
                </div>
                <p class="text-gray-400 text-sm mt-4">
                    © <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. تمام حقوق محفوظ است.
                </p>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script src="/cms-panel/assets/js/main.js"></script>
</body>
</html>


