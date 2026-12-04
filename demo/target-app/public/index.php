<?php

// نقطة الدخول الويب للتطبيق التجريبي — الشاشات في v1 عبر الـ Console فقط.

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
