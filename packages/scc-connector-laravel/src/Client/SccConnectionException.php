<?php

namespace Scc\Connector\Client;

use RuntimeException;

/** فشل اتصال شبكي — قابلة لإعادة المحاولة (خطة التنفيذ §4.7: إعادة المحاولة عند فشل الشبكة). */
class SccConnectionException extends RuntimeException {}
