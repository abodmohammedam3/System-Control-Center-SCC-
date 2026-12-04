<?php

// Devices module translations — milestone M7 (plan §4.11/§8-M7).
return [
    'nav' => [
        'devices' => 'Devices',
    ],

    'title' => 'Device Management',
    'subtitle' => 'Installation devices — registered via Connector, server-side checks, and unregister / block / unblock with mandatory reason.',

    // Status cards
    'status_active' => 'Active',
    'status_unregistered' => 'Unregistered',
    'status_blocked' => 'Blocked',

    // Filters
    'filter_type' => 'Type',
    'filter_status' => 'Status',
    'filter_app_version' => 'App version',
    'filter_last_seen' => 'Last seen',
    'filter_installation' => 'Installation UID',
    'filter_all_types' => 'All types',
    'filter_apply' => 'Apply',
    'last_seen_1' => 'Within 24 hours',
    'last_seen_7' => 'Within 7 days',
    'last_seen_30' => 'Within 30 days',
    'last_seen_stale' => 'More than 30 days',

    // List columns
    'device_uid' => 'Device UID',
    'type' => 'Type',
    'os' => 'Operating system',
    'app_version' => 'App version',
    'app_user_ref' => 'User reference',
    'status' => 'Status',
    'first_seen' => 'First seen',
    'last_seen' => 'Last seen',
    'installation' => 'Installation',
    'customer' => 'Customer',
    'product' => 'Product',
    'actions' => 'Actions',
    'none' => 'No matching devices.',

    // Show page
    'details_title' => 'Device details',
    'block_reason' => 'Block reason',
    'blocked_at' => 'Blocked at',
    'max_devices' => 'Device limit (max_devices)',
    'active_devices' => 'Active devices of installation',
    'operations_log' => 'Operations log (Audit)',
    'no_operations' => 'No operations recorded yet.',
    'operations_action' => 'Operation',
    'operations_actor' => 'Actor',
    'operations_when' => 'When',
    'operations_context' => 'Context',
    'actor_user' => 'User',
    'actor_connector' => 'Connector channel',
    'actor_system' => 'System',

    // Actions
    'block' => 'Block device',
    'unblock' => 'Unblock',
    'unregister' => 'Unregister',
    'reason' => 'Reason',
    'note' => 'Note (optional)',
    'reason_required_hint' => 'The reason is mandatory and is recorded in Audit.',
    'unregister_note_hint' => 'Unregistering does not wipe device data; re-registration remains possible unless limits are exceeded.',

    // Success messages
    'blocked' => 'Device blocked server-side.',
    'unblocked' => 'Device unblocked.',
    'unregistered' => 'Device unregistered.',

    // State machine errors
    'invalid_transition' => 'Device status transition from ":from" to ":to" is not allowed by the state machine.',
    'unregister_not_allowed' => 'Cannot unregister a device in ":from" status — a blocked device requires unblocking first.',

    // Device types
    'type_android' => 'Android',
    'type_ios' => 'iOS',
    'type_windows' => 'Windows',
    'type_macos' => 'macOS',
    'type_linux' => 'Linux',
    'type_web' => 'Web',
];
