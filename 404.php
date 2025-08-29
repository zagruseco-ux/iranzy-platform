<?php
// 404.php - صفحه خطای 404
http_response_code(404);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>صفحه یافت نشد - زاگرس</title>
    <link rel="stylesheet" href="/cms-panel/assets/css/tailwind.min.css">
    <link rel="stylesheet" href="/cms-panel/assets/fonts/vazir-font.css">
    <style>
        * {
            font-family: 'Vazir', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen flex items-center justify-center">
    <div class="text-center">
        <div class="text-6xl font-bold text-gray-300 mb-4">404</div>
        <h1 class="text-2xl font-bold text-gray-800 mb-4">صفحه یافت نشد</h1>
        <p class="text-gray-600 mb-8">صفحه‌ای که دنبال آن می‌گردید وجود ندارد یا حذف شده است.</p>
        <div class="space-x-4">
            <a href="/" class="bg-blue-600 text-white px-6 py-3 rounded-lg hover:bg-blue-700 transition">
                بازگشت به خانه
            </a>
            <a href="/articles/fa/" class="border border-blue-600 text-blue-600 px-6 py-3 rounded-lg hover:bg-blue-50 transition">
                مشاهده مقالات
            </a>
        </div>
    </div>
</body>
</html>
