<?php

/** Releases module translations — M9 (implementation plan §4.13/§8-M9). */

return [
    'nav' => [
        'releases' => 'Releases',
    ],
    'title' => 'Releases',
    'subtitle' => 'Register component releases and track their distribution',
    'nav_updates' => 'Updates & approvals',

    'create' => 'Register release',
    'edit' => 'Edit release',
    'publish' => 'Publish release',
    'withdraw' => 'Withdraw release',
    'save' => 'Save',

    'release_created' => 'Release registered as draft — publish it to make it available.',
    'release_updated' => 'Release updated.',
    'release_published' => 'Release published — now available to installations on older versions.',
    'release_withdrawn' => 'Release withdrawn — all its pending approvals were cancelled.',

    'fields' => [
        'product' => 'Product',
        'component' => 'Component',
        'version' => 'Version (semantic MAJOR.MINOR.PATCH)',
        'channel' => 'Channel',
        'notes' => 'Release notes',
        'status' => 'Status',
        'is_mandatory' => 'Mandatory',
        'mandatory_after' => 'Mandatory after (deadline)',
        'download_url' => 'Download URL (metadata only — SCC never pushes files)',
        'checksum_sha256' => 'SHA-256 checksum (required with download URL)',
        'released_at' => 'Released at',
        'created_by' => 'Registered by',
    ],

    'channel_stable' => 'Stable',
    'channel_beta' => 'Beta',

    'status_draft' => 'Draft',
    'status_released' => 'Released',
    'status_withdrawn' => 'Withdrawn',

    'filters' => [
        'status' => 'Status',
        'channel' => 'Channel',
        'product' => 'Product',
        'all' => 'All',
        'apply' => 'Filter',
    ],

    'distribution' => 'Release distribution across installations',
    'no_deployments' => 'No deployments of this component yet.',
    'reports' => 'Execution reports for this release',
    'no_reports' => 'No execution reports yet.',
    'approvals_count' => 'Approvals',

    // Server-side validation messages
    'product_not_active' => 'Releases are registered for active products only.',
    'component_not_in_product' => 'The selected component does not belong to the selected product.',
    'component_not_active' => 'Releases are registered for active components only.',
    'invalid_channel' => 'Channel must be one of the closed list: stable or beta.',
    'invalid_version' => 'Version must follow semantic versioning: MAJOR.MINOR.PATCH with an optional pre-release suffix (e.g. 1.2.0 or 1.2.0-rc.1).',
    'version_exists' => 'A release with this version already exists for this component.',
    'checksum_required_with_download' => 'A SHA-256 checksum is required when a download URL is provided (M9 item: checksum when files are distributed).',
    'invalid_checksum' => 'The checksum must be 64 hexadecimal characters.',
    'mandatory_after_requires_mandatory' => 'A mandatory-after deadline requires marking the release as mandatory.',
    'withdrawn_immutable' => 'A withdrawn release is final and cannot be edited.',
    'transition_rejected' => 'The status transition from :from to :to is not registered in the state machine.',
    'reason_required' => 'A reason is required to withdraw a release.',
    'withdrawn_cancel_reason' => 'Release withdrawn — pending approvals cancelled automatically.',
];
