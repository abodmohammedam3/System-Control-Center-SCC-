<?php

namespace App\Modules\Monitoring\Mail;

use App\Modules\Monitoring\Models\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope as MailEnvelope;
use Illuminate\Queue\SerializesModels;

/**
 * بريد التنبيهات التشغيلية — يُرسل حصراً لمستلمي إعداد alert_email_recipients
 * (خطة التنفيذ §8-M10، مواصفات البناء §Monitoring: تنبيهات داخلية وبريدية عند
 * الانقطاع والعودة، و§11: البريد عبر الطوابير). بلا مستلمين لا يُصفّ بريد —
 * التنبيه الداخلي يبقى في SCC (RaiseAlertAction).
 */
final class SystemAlertMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public function __construct(public readonly Alert $alert) {}

    public function envelope(): MailEnvelope
    {
        return new MailEnvelope(
            subject: '[SCC] '.$this->alert->title,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.alerts.system',
            with: ['alert' => $this->alert],
        );
    }
}
