<?php

namespace Tests\Unit\Updates;

use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Models\UpdateApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * آلات الحالة — M9 (خطة التنفيذ §7: كل انتقال يمر عبر Action، أي انتقال غير
 * مسجل يرفض). Release: draft → released → withdrawn. UpdateApproval:
 * pending → approved/rejected/expired/cancelled.
 */
final class UpdateStateMachineTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = false;

    public function test_release_transitions_table_is_closed(): void
    {
        $release = new Release(['status' => Release::STATUS_DRAFT]);

        $this->assertTrue($release->canTransitionTo(Release::STATUS_RELEASED));
        $this->assertFalse($release->canTransitionTo(Release::STATUS_WITHDRAWN));
        $this->assertFalse($release->canTransitionTo(Release::STATUS_DRAFT));

        $release->status = Release::STATUS_RELEASED;
        $this->assertTrue($release->canTransitionTo(Release::STATUS_WITHDRAWN));
        $this->assertFalse($release->canTransitionTo(Release::STATUS_RELEASED));
        $this->assertFalse($release->canTransitionTo(Release::STATUS_DRAFT));

        // السحب نهائي — لا عودة
        $release->status = Release::STATUS_WITHDRAWN;
        $this->assertFalse($release->canTransitionTo(Release::STATUS_RELEASED));
        $this->assertFalse($release->canTransitionTo(Release::STATUS_DRAFT));
        $this->assertSame([Release::STATUS_WITHDRAWN], Release::TERMINAL_STATUSES);
    }

    public function test_update_approval_transitions_table_is_closed(): void
    {
        $approval = new UpdateApproval(['status' => UpdateApproval::STATUS_PENDING]);

        $this->assertTrue($approval->canTransitionTo(UpdateApproval::STATUS_APPROVED));
        $this->assertTrue($approval->canTransitionTo(UpdateApproval::STATUS_REJECTED));
        $this->assertTrue($approval->canTransitionTo(UpdateApproval::STATUS_EXPIRED));
        $this->assertTrue($approval->canTransitionTo(UpdateApproval::STATUS_CANCELLED));

        // القرارات النهائية لا عودة منها — وبالموافقة لا انتقال مسجل بعدها
        foreach (UpdateApproval::TERMINAL_STATUSES as $terminal) {
            $approval->status = $terminal;
            $this->assertFalse($approval->canTransitionTo(UpdateApproval::STATUS_PENDING), $terminal);
            $this->assertFalse($approval->canTransitionTo(UpdateApproval::STATUS_APPROVED), $terminal);
        }

        $approval->status = UpdateApproval::STATUS_APPROVED;
        $this->assertFalse($approval->canTransitionTo(UpdateApproval::STATUS_PENDING));
        $this->assertFalse($approval->canTransitionTo(UpdateApproval::STATUS_APPROVED));
    }

    public function test_effective_mandatory_considers_deadline(): void
    {
        $release = Release::factory()->make(['is_mandatory' => false, 'mandatory_after' => null]);
        $this->assertFalse($release->isEffectivelyMandatory());

        $release->mandatory_after = now()->subDay();
        $this->assertTrue($release->isEffectivelyMandatory());

        $release->mandatory_after = now()->addDay();
        $this->assertFalse($release->isEffectivelyMandatory());

        $release->is_mandatory = true;
        $this->assertTrue($release->isEffectivelyMandatory());
    }

    public function test_usable_for_start_requires_approved_unconsumed_and_future_deadline(): void
    {
        $usable = UpdateApproval::factory()->approved()->make();
        $this->assertTrue($usable->isUsableForStart());

        $consumed = UpdateApproval::factory()->consumed()->make();
        $this->assertFalse($consumed->isUsableForStart());

        $past = UpdateApproval::factory()->approved()->make(['approval_deadline_at' => now()->subMinute()]);
        $this->assertFalse($past->isUsableForStart());

        $rejected = UpdateApproval::factory()->rejected()->make();
        $this->assertFalse($rejected->isUsableForStart());
    }
}
