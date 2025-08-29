<?php
// article.php - نمایش مقالات با URL زیبا و MySQL
// URL: /articles/lang/slug/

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
        echo "FATAL in article.php: {$e['message']} at {$e['file']}:{$e['line']}\n";
    }
});
error_log('article.php: boot');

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
require_once __DIR__ . '/cms-panel/includes/related.php';

// دریافت پارامترهای URL
$lang = $_GET['lang'] ?? 'fa';
$slug = $_GET['slug'] ?? '';

// بررسی ورودی‌ها
if (empty($slug) || !in_array($lang, array_keys(getLanguages()))) {
    http_response_code(404);
    include '404.php';
    exit;
}

try {
    // اتصال به دیتابیس MySQL
    $db = getDatabase();
    $connection = $db->getConnection();
    
    // دریافت مقاله از دیتابیس
    $stmt = $connection->prepare("SELECT * FROM articles WHERE slug = ? AND lang = ? AND status = 'published' LIMIT 1");
    $stmt->execute([$slug, $lang]);
    $article = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$article) {
        http_response_code(404);
        include '404.php';
        exit;
    }
    
    // افزایش تعداد بازدید
    $updateStmt = $connection->prepare("UPDATE articles SET views = views + 1 WHERE id = ?");
    $updateStmt->execute([$article['id']]);
    
    // دریافت نسخه‌های زبانی این مقاله برای سوئیچر
    $articleVersions = [];
    try {
        $verStmt = $connection->prepare("SELECT lang, slug, title FROM articles WHERE article_group_id = ? AND status = 'published'");
        $verStmt->execute([$article['article_group_id']]);
        while ($row = $verStmt->fetch(PDO::FETCH_ASSOC)) {
            $articleVersions[$row['lang']] = [
                'slug' => $row['slug'],
                'title' => $row['title']
            ];
        }
        
        // اگر نسخه‌های زبانی وجود دارند، اطمینان حاصل کنید که پرچم زبان فعال است
        if (!empty($articleVersions) && count($articleVersions) > 1) {
            // به‌روزرسانی مقاله برای فعال کردن سوئیچر زبان اگر غیرفعال است
            $updateLangSwitchStmt = $connection->prepare("UPDATE articles SET enable_lang_switch = 1 WHERE id = ?");
            $updateLangSwitchStmt->execute([$article['id']]);
        }
    } catch (Exception $e) {
        error_log('Error loading article versions: ' . $e->getMessage());
    }

    // اضافه کردن سوئیچر زبان به HTML کامل
    if (preg_match('/<(html|head|body)\b/i', $article['content'])) {
        $fullHtmlContent = $article['content'];
        
        // اضافه کردن سوئیچر زبان به HTML کامل با بررسی دقیق‌تر
        if (!empty($articleVersions) && function_exists('generateLanguageSwitcher')) {
            $switcher = generateLanguageSwitcher($lang, $slug, $articleVersions);
            if (!empty($switcher)) {
                // اضافه کردن سوئیچر قبل از بسته شدن body
                $fullHtmlContent = str_replace('</body>', $switcher . '</body>', $fullHtmlContent);
            }
        }
        
        header('Content-Type: text/html; charset=utf-8');
        echo $fullHtmlContent;
        exit;
    }

    // دریافت مقالات مرتبط (برای حالت محتوای بدنه)
    $relatedArticles = [];
    if (function_exists('getRelatedArticles')) {
        $relatedArticles = getRelatedArticles($article['category'], $article['tags'], $lang, 6, $article['id']);
    }
    
    // دریافت آخرین مقالات
    $latestArticles = [];
    if (function_exists('getLatestArticles')) {
        $latestArticles = getLatestArticles($lang, 5);
    }
    
    // اطلاعات زبان
    $languages = getLanguages();
    $currentLang = $languages[$lang] ?? $languages['fa'];
    
    // تولید URL canonical
    $canonicalUrl = articles_url($lang, $slug);
    
    // تولید meta tags
    $pageTitle = htmlspecialchars($article['title'] . ' - ' . SITE_NAME);
    $metaDescription = htmlspecialchars($article['description'] ?: substr(strip_tags($article['content']), 0, 160));
    $metaKeywords = htmlspecialchars($article['meta_keywords'] ?: $article['tags']);
    
    // تولید schema.org structured data
    $schemaData = [
        "@context" => "https://schema.org",
        "@type" => "Article",
        "headline" => $article['title'],
        "description" => $article['description'],
        "author" => [
            "@type" => "Organization",
            "name" => "Zagruse"
        ],
        "publisher" => [
            "@type" => "Organization",
            "name" => "Zagruse",
            "logo" => [
                "@type" => "ImageObject",
                "url" => asset_url('images/zagruse_logo_transparent.png')
            ]
        ],
        "datePublished" => date('c', strtotime($article['created_at'])),
        "dateModified" => date('c', strtotime($article['updated_at'])),
        "mainEntityOfPage" => [
            "@type" => "WebPage",
            "@id" => $canonicalUrl
        ],
        "inLanguage" => $lang
    ];
    
    if ($article['thumbnail']) {
        $schemaData["image"] = [
            "@type" => "ImageObject",
            "url" => uploads_url($article['thumbnail'])
        ];
    }
    
} catch (Exception $e) {
    error_log("Error loading article: " . $e->getMessage());
    http_response_code(500);
    include '500.php';
    exit;
}

?><!DOCTYPE html>
<html lang="<?php echo $lang; ?>" dir="<?php echo $currentLang['dir']; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    
    <!-- Meta Tags -->
    <meta name="description" content="<?php echo $metaDescription; ?>">
    <meta name="keywords" content="<?php echo $metaKeywords; ?>">
    <meta name="author" content="Zagruse">
    <meta name="robots" content="<?php echo $article['meta_robots'] ?? 'index,follow'; ?>">
    
    <!-- Open Graph -->
    <meta property="og:title" content="<?php echo htmlspecialchars($article['title']); ?>">
    <meta property="og:description" content="<?php echo $metaDescription; ?>">
    <meta property="og:url" content="<?php echo $canonicalUrl; ?>">
    <meta property="og:type" content="article">
    <meta property="og:site_name" content="<?php echo SITE_NAME; ?>">
    <meta property="og:locale" content="<?php echo $lang; ?>">
    <?php if ($article['thumbnail']): ?>
    <meta property="og:image" content="<?php echo uploads_url($article['thumbnail']); ?>">
    <?php endif; ?>
    
    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($article['title']); ?>">
    <meta name="twitter:description" content="<?php echo $metaDescription; ?>">
    <?php if ($article['thumbnail']): ?>
    <meta name="twitter:image" content="<?php echo uploads_url($article['thumbnail']); ?>">
    <?php endif; ?>
    
    <!-- Canonical URL -->
    <link rel="canonical" href="<?php echo $canonicalUrl; ?>">
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo asset_url('images/favicon-32x32.png'); ?>">
    
    <!-- CSS -->
    <link rel="stylesheet" href="<?php echo asset_url('css/tailwind.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset_url('css/main.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset_url('css/all.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset_url('css/language-switcher.css'); ?>">
    <?php if ($currentLang['dir'] === 'rtl'): ?>
    <link rel="stylesheet" href="<?php echo asset_url('fonts/vazir-font.css'); ?>">
    <?php else: ?>
    <link rel="stylesheet" href="<?php echo asset_url('fonts/inter-font.css'); ?>">
    <?php endif; ?>
    
    <!-- Schema.org Structured Data -->
    <script type="application/ld+json">
    <?php echo json_encode($schemaData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
    </script>
    
    <style>
        body {
            font-family: <?php echo $currentLang['dir'] === 'rtl' ? "'Vazirmatn', 'Segoe UI'" : "'Inter', 'Segoe UI'"; ?>, sans-serif;
        }
        .article-content {
            line-height: 1.8;
            font-size: 16px;
        }
        .article-content h1, .article-content h2, .article-content h3 {
            margin: 24px 0 16px 0;
            font-weight: 600;
        }
        .article-content p {
            margin: 16px 0;
        }
        .article-content img {
            max-width: 100%;
            height: auto;
            border-radius: 8px;
            margin: 16px auto;
            display: block;
        }
        .related-articles {
            background: #f8fafc;
            border-radius: 12px;
            padding: 24px;
            margin-top: 32px;
        }
        .language-switch {
            position: fixed;
            top: 20px;
            <?php echo $currentLang['dir'] === 'rtl' ? 'left' : 'right'; ?>: 20px;
            z-index: 1000;
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            padding: 8px;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Header -->
    <?php if (!empty($article['use_fixed_header'])): ?>
    <header class="bg-white shadow-sm border-b">
        <div class="max-w-4xl mx-auto px-6 py-4">
            <div class="flex items-center justify-between">
                <a href="<?php echo base_url(); ?>" class="flex items-center space-x-2">
                    <img src="<?php echo asset_url('images/zagruse_logo_transparent.png'); ?>" alt="Zagruse" class="h-8 w-auto">
                    <span class="text-xl font-bold text-gray-800"><?php echo SITE_NAME; ?></span>
                </a>
                
                <!-- Navigation -->
                <nav class="hidden md:flex space-x-6">
                    <a href="<?php echo base_url(); ?>" class="text-gray-600 hover:text-blue-600 transition-colors">خانه</a>
                    <a href="<?php echo base_url(); ?>/category/business/" class="text-gray-600 hover:text-blue-600 transition-colors">کسب‌وکار</a>
                    <a href="<?php echo base_url(); ?>/category/export/" class="text-gray-600 hover:text-blue-600 transition-colors">صادرات</a>
                    <a href="<?php echo base_url(); ?>/category/import/" class="text-gray-600 hover:text-blue-600 transition-colors">واردات</a>
                </nav>
            </div>
        </div>
    </header>
    <?php endif; ?>

    <!-- Language Switch (Glass dropdown bottom-left) -->
    <?php if (!empty($articleVersions) && count($articleVersions) > 1 && $article['enable_lang_switch']): ?>
        <?php echo generateLanguageSwitcher($lang, $slug, $articleVersions); ?>
    <?php endif; ?>

    <!-- Main Content -->
    <main class="max-w-4xl mx-auto px-6 py-8">
        <!-- Breadcrumb -->
        <nav class="text-sm text-gray-500 mb-6">
            <a href="<?php echo base_url(); ?>" class="hover:text-blue-600">خانه</a>
            <span class="mx-2">/</span>
            <a href="<?php echo base_url(); ?>/category/<?php echo $article['category']; ?>/" class="hover:text-blue-600">
                <?php echo ucfirst($article['category']); ?>
            </a>
            <span class="mx-2">/</span>
            <span class="text-gray-800"><?php echo htmlspecialchars($article['title']); ?></span>
        </nav>

        <!-- Article -->
        <article class="bg-white rounded-lg shadow-sm p-8">
            <!-- Article Header -->
            <header class="mb-8">
                <h1 class="text-3xl font-bold text-gray-900 mb-4 leading-tight">
                    <?php echo htmlspecialchars($article['title']); ?>
                </h1>
                
                <div class="flex items-center text-sm text-gray-500 space-x-4 mb-4">
                    <span>نویسنده: <?php echo htmlspecialchars($article['author']); ?></span>
                    <span>تاریخ انتشار: <?php echo date('Y/m/d', strtotime($article['created_at'])); ?></span>
                    <span>بازدید: <?php echo number_format($article['views']); ?></span>
                    <span>دسته: <?php echo ucfirst($article['category']); ?></span>
                </div>
                
                <?php if ($article['description']): ?>
                <p class="text-lg text-gray-600 leading-relaxed">
                    <?php echo htmlspecialchars($article['description']); ?>
                </p>
                <?php endif; ?>
                
                <?php if ($article['thumbnail']): ?>
                <div class="mt-6">
                    <img src="<?php echo uploads_url($article['thumbnail']); ?>" alt="<?php echo htmlspecialchars($article['title']); ?>" 
                         class="w-full h-64 object-cover rounded-lg">
                </div>
                <?php endif; ?>
            </header>

            <!-- Article Content -->
            <div class="article-content prose prose-lg max-w-none">
                <?php echo $article['content']; ?>
            </div>
            
            <!-- Tags -->
            <?php if ($article['tags']): ?>
            <div class="mt-8 pt-6 border-t">
                <h3 class="text-sm font-medium text-gray-500 mb-3">برچسب‌ها:</h3>
                <div class="flex flex-wrap gap-2">
                    <?php foreach (explode(',', $article['tags']) as $tag): ?>
                    <span class="inline-block bg-gray-100 text-gray-700 px-3 py-1 rounded-full text-sm">
                        <?php echo trim(htmlspecialchars($tag)); ?>
                    </span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </article>

        <!-- Related Articles -->
        <?php if ($article['enable_related_articles'] && !empty($relatedArticles)): ?>
        <section class="related-articles bg-gradient-to-br from-blue-50 to-purple-50 py-16 -mx-6 px-6 mt-16">
            <div class="max-w-7xl mx-auto">
                <h2 class="text-3xl font-bold text-gray-800 mb-8 text-center">مقالات مرتبط</h2>
                
                <style>
                    .line-clamp-2 {
                        display: -webkit-box;
                        -webkit-line-clamp: 2;
                        -webkit-box-orient: vertical;
                        overflow: hidden;
                    }
                    .line-clamp-3 {
                        display: -webkit-box;
                        -webkit-line-clamp: 3;
                        -webkit-box-orient: vertical;
                        overflow: hidden;
                    }
                </style>
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                    <?php foreach ($relatedArticles as $related): ?>
                    <article class="bg-white rounded-xl shadow-xl overflow-hidden hover:shadow-2xl transition-all duration-300 transform hover:-translate-y-2">
                        
                        <!-- تصویر شاخص -->
                        <?php if (!empty($related['thumbnail'])): ?>
                        <div class="relative overflow-hidden h-48">
                            <img src="<?php echo uploads_url($related['thumbnail']); ?>" 
                                 alt="<?php echo htmlspecialchars($related['title']); ?>" 
                                 class="w-full h-full object-cover transition-transform duration-300 hover:scale-110">
                            <div class="absolute inset-0 bg-gradient-to-t from-black/50 to-transparent"></div>
                            <div class="absolute bottom-3 right-3">
                                <span class="bg-blue-600 text-white px-3 py-1 rounded-full text-xs font-medium">
                                    <?php echo ucfirst($related['category'] ?? 'عمومی'); ?>
                                </span>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div class="p-6">
                            <h3 class="text-xl font-bold text-gray-800 mb-3 line-clamp-2">
                                <a href="<?php echo articles_url($related['lang'], $related['slug']); ?>" 
                                   class="hover:text-blue-600 transition-colors">
                                    <?php echo htmlspecialchars($related['title']); ?>
                                </a>
                            </h3>
                            
                            <?php if (!empty($related['description'])): ?>
                            <p class="text-gray-600 mb-4 line-clamp-3 leading-relaxed">
                                <?php echo htmlspecialchars(substr($related['description'], 0, 120)) . '...'; ?>
                            </p>
                            <?php endif; ?>
                            
                            <div class="flex justify-between items-center text-sm text-gray-500 pt-4 border-t border-gray-100">
                                <div class="flex items-center space-x-2 space-x-reverse">
                                    <i class="fas fa-calendar text-blue-500"></i>
                                    <span><?php echo date('Y-m-d', strtotime($related['created_at'])); ?></span>
                                </div>
                                <div class="flex items-center space-x-2 space-x-reverse">
                                    <i class="fas fa-eye text-green-500"></i>
                                    <span><?php echo number_format($related['views'] ?? 0); ?> بازدید</span>
                                </div>
                            </div>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <!-- Latest Articles -->
        <?php if ($article['enable_latest_articles'] && !empty($latestArticles)): ?>
        <section class="mt-12">
            <h2 class="text-2xl font-bold text-gray-900 mb-6">آخرین مقالات</h2>
            <div class="space-y-4">
                <?php foreach ($latestArticles as $latest): ?>
                <article class="bg-white rounded-lg shadow-sm p-4 hover:shadow-md transition-shadow">
                    <div class="flex items-start space-x-4">
                        <?php if ($latest['thumbnail']): ?>
                        <img src="<?php echo uploads_url($latest['thumbnail']); ?>" alt="<?php echo htmlspecialchars($latest['title']); ?>" 
                             class="w-16 h-16 object-cover rounded">
                        <?php endif; ?>
                        <div class="flex-1">
                            <h3 class="font-semibold text-gray-900 mb-1">
                                <a href="<?php echo articles_url($latest['lang'], $latest['slug']); ?>" 
                                   class="hover:text-blue-600 transition-colors">
                                    <?php echo htmlspecialchars($latest['title']); ?>
                                </a>
                            </h3>
                            <p class="text-sm text-gray-500">
                                <?php echo date('Y/m/d', strtotime($latest['created_at'])); ?>
                            </p>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <!-- Footer -->
    <footer class="bg-gray-800 text-white mt-16">
        <div class="max-w-4xl mx-auto px-6 py-8">
            <div class="text-center">
                <h3 class="text-xl font-bold mb-4"><?php echo SITE_NAME; ?></h3>
                <p class="text-gray-300 mb-4"><?php echo SITE_DESCRIPTION; ?></p>
                <div class="flex justify-center space-x-6">
                    <a href="<?php echo base_url(); ?>" class="text-gray-300 hover:text-white">خانه</a>
                    <a href="<?php echo cms_url(); ?>" class="text-gray-300 hover:text-white">پنل مدیریت</a>
                    <a href="<?php echo base_url(); ?>/sitemap.xml" class="text-gray-300 hover:text-white">نقشه سایت</a>
                </div>
                <p class="text-gray-400 text-sm mt-4">
                    © <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. تمام حقوق محفوظ است.
                </p>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script src="<?php echo asset_url('js/main.js'); ?>"></script>
    <script src="<?php echo asset_url('js/shared-functions.js'); ?>"></script>
    <script src="<?php echo asset_url('js/shared-functions.js'); ?>"></script>
    <script>
        function switchLanguage(lang) {
            // This would need to be implemented based on your multilingual setup
            window.location.href = '<?php echo base_url(); ?>/articles/' + lang + '/<?php echo $slug; ?>/';
        }
        
        // Lazy loading for images
        if ('IntersectionObserver' in window) {
            const imageObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const img = entry.target;
                        img.src = img.dataset.src;
                        img.classList.remove('lazy');
                        imageObserver.unobserve(img);
                    }
                });
            });
            
            document.querySelectorAll('img[data-src]').forEach(img => imageObserver.observe(img));
        }
        
        // Reading progress indicator
        window.addEventListener('scroll', () => {
            const article = document.querySelector('article');
            if (article) {
                const progress = window.scrollY / (article.offsetHeight - window.innerHeight);
                document.documentElement.style.setProperty('--reading-progress', Math.min(progress * 100, 100) + '%');
            }
        });
    </script>
</body>
</html>


