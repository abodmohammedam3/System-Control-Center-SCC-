<?php

namespace App\Modules\Updates\Mail;

use App\Modules\Updates\Models\UpdateApproval;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope as MailEnvelope;
use Illuminate\Queue\SerializesModels;

/**
 * بريد موافقة التحديث — M9 (خطة التنفيذ §1.3/§4.13؛ مواصفات البناء §10):
 * يُرسل إلى بريد جهة اتصال العميل المعتمدة، ويعرض الإصدار الحالي والمستهدف
 * وملاحظات الإصدار والإلزامية قبل القرار. رابط موقّع أحادي الاستخدام صالح
 * update_approval_ttl_hours. يُرسل عبر Queue (§11: البريد عبر الطوابير).
 */
final class UpdateApprovalMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public function __construct(
        public readonly UpdateApproval $approval,
        public readonly string $approvalUrl,
        public readonly string $contactName,
    ) {}

    public function envelope(): MailEnvelope
    {
        return new MailEnvelope(
            subject: __('updates.approval_mail_subject'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.updates.approval',
            with: [
                'approval' => $this->approval,
                'approvalUrl' => $this->approvalUrl,
                'contactName' => $this->contactName,
            ],
        );
    }
}
