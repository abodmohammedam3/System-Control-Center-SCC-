<?php

/** Updates & approvals module translations — M9 (implementation plan §4.13/§8-M9). */

return [
    'title' => 'Updates & approvals',
    'subtitle' => 'Release distribution board and update success/failure reports',
    'request_approval' => 'Request update approval',
    'back_to_updates' => 'Back to updates board',

    'distribution' => 'Distribution — available updates per installation',
    'no_distribution' => 'No updates are currently available for any installation.',
    'approvals' => 'Update approvals',
    'reports' => 'Execution reports',

    'request' => 'Request approval',
    'cancel_approval' => 'Cancel request',
    'cancel' => 'Cancel',
    'reason' => 'Reason',
    'select_installation' => 'Select installation',
    'select_release' => 'Select a released version',
    'no_updates_available' => 'No updates available for this installation — the release is either older than the installed version or withdrawn.',

    'approval_requested' => 'The approval link was queued to the customer contact email.',
    'approval_cancelled' => 'The approval request was cancelled.',

    'fields' => [
        'release' => 'Target release',
        'current_version' => 'Current version',
        'target_version' => 'Target version',
        'status' => 'Status',
        'requested_by' => 'Requested by',
        'deadline' => 'Link expires at',
        'approved_at' => 'Decided at',
        'approved_via' => 'Decision channel',
        'consumed_at' => 'Consumed at',
        'decided_ip' => 'Decision IP',
        'cancel_reason' => 'Cancel reason',
        'cancelled_by' => 'Cancelled by',
        'reported_at' => 'Reported at',
        'error_summary' => 'Error summary',
        'from_release' => 'From release',
        'to_release' => 'To release',
        'component' => 'Component',
        'approval' => 'Referenced approval',
    ],

    'status_pending' => 'Awaiting customer decision',
    'status_approved' => 'Approved',
    'status_rejected' => 'Rejected',
    'status_expired' => 'Expired',
    'status_cancelled' => 'Cancelled',

    'approval_none' => 'No approval',
    'is_mandatory' => 'Mandatory',
    'optional' => 'Optional',

    'report_started' => 'Started',
    'report_succeeded' => 'Succeeded',
    'report_failed' => 'Failed',

    'silent_install_notice' => 'The server rejects any update start without a documented customer approval — no silent installation.',

    // Public approval page
    'approval_title' => 'Update approval',
    'approval_request' => 'An update approval request for your system',
    'approval_mail_subject' => 'Your approval is required for a new update',
    'approval_mail_greeting' => 'Hello :name,',
    'approval_mail_intro' => 'Please review the following update details and decide — the update will not start without your documented approval:',
    'approval_single_use' => 'This link is personal and single-use; it becomes useless after the decision or once it expires.',
    'approval_mail_button' => 'Review update and decide',
    'approval_mail_footer' => 'If you did not expect this request, please ignore the message and notify your service provider.',
    'approval_state_invalid' => 'The approval link is invalid.',
    'approval_state_consumed' => 'A decision was already taken on this link — the link is single-use.',
    'approval_state_expired' => 'The approval link has expired — please request a new link from your service provider.',
    'approval_done_approved' => 'The update was approved — execution will start over the secure channel and every step is recorded.',
    'approval_done_rejected' => 'The update was rejected — execution will not start, and a new approval can be requested later.',
    'approve' => 'Approve update',
    'reject' => 'Reject update',
    'confirm_approve' => 'Do you approve starting this update?',
    'confirm_reject' => 'Do you reject this update?',
    'approval_deadline_line' => 'Decision deadline:',

    // Server-side validation messages
    'release_not_released' => 'Approvals are requested for released versions only.',
    'release_not_in_product' => 'The release does not belong to this installation\'s product.',
    'installation_not_updatable' => 'Updates target active or maintenance installations only (current status: :status).',
    'no_deployment_for_component' => 'This installation has no deployment for the release component.',
    'version_not_newer' => 'The target version (:target) is not newer than the current version (:current) — no update needed.',
    'pending_approval_exists' => 'A pending approval already exists for this installation and release.',
    'already_executed' => 'This update was already executed on this installation — re-execution requires a new release.',
    'no_contact_email' => 'No customer contact has an email address — add a contact first.',
    'invalid_decision' => 'Allowed decisions: approve or reject.',
    'approval_link_invalid' => 'The approval link is invalid, already used, or expired.',
    'transition_rejected' => 'The status transition from :from to :to is not registered in the state machine.',
    'reason_required' => 'A reason is required to cancel the approval request.',
];
