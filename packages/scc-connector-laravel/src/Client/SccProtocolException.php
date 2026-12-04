<?php

namespace Scc\Connector\Client;

use RuntimeException;

/** استجابة SCC بغلاف غير مفهوم — خلل بروتوكولي لا يُعاد المحاولة عليه تلقائياً. */
class SccProtocolException extends RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus)
    {
        parent::__construct($message);
    }
}
