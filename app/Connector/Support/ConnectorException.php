<?php

namespace App\Connector\Support;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * استثناء Connector — يُرَنْدَر حصراً كغلاف موحد بالكود والحالة الموثقة.
 */
final class ConnectorException extends Exception
{
    public function __construct(
        public readonly ConnectorError $error,
        string $message,
        /** @var array<string, mixed> */
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return Envelope::fail($this->error, $this->getMessage(), $this->details);
    }
}
