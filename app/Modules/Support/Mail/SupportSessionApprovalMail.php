<?php

namespace App\Modules\Support\Mail;

use App\Modules\Support\Models\SupportSession;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope as MailEnvelope;
use Illuminate\Queue\SerializesModels;

/**
 * بريد موافقة جلسة الدعم — يُرسل إلى بريد جهة اتصال العميل المعتمدة (§4.12، §7.6):
 * رابط موقّع أحادي الاستخدام صالح support_approval_ttl_hours مع عرض الصلاحيات
 * والمدة والسبب قبل القرار. يُرسل عبر Queue (§11: البريد عبر الطوابير).
 */
final class SupportSessionApprovalMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public function __construct(
        public readonly SupportSession $session,
        public readonly string $approvalUrl,
        public readonly string $contactName,
    ) {}

    public function envelope(): MailEnvelope
    {
        return new MailEnvelope(
            subject: __('support.approval_mail_subject'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.support.approval',
            with: [
                'session' => $this->session,
                'approvalUrl' => $this->approvalUrl,
                'contactName' => $this->contactName,
            ],
        );
    }
}
