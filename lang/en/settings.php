<?php

// Settings module translations — English
return [
    'title' => 'System settings',
    'save' => 'Save settings',
    'updated' => 'Settings saved.',
    'unknown_key' => 'Unknown key: :key',
    'must_be_boolean' => ':key must be a valid on/off value.',
    'must_be_integer' => 'Value must be an integer: :key',
    'must_be_array' => 'Value must be a list: :key',
    'must_be_numeric_array' => 'List must contain numbers only: :key',
    'out_of_range' => 'Value out of allowed range (:min – :max): :key',
    'string_too_long' => 'String exceeds maximum length (:max): :key',
    'keys' => [
        'heartbeat_interval_sec' => 'Heartbeat interval (seconds)',
        'offline_after_missed' => 'Missed intervals before Offline',
        'default_grace_period_days' => 'Default grace period (days)',
        'support_session_default_min' => 'Default support session length (minutes)',
        'support_session_max_min' => 'Maximum support session length (minutes)',
        'support_preauthorization_enabled' => 'Support session pre-authorization (on/off — disabled by default)',
        'support_approval_ttl_hours' => 'Support approval link validity (hours)',
        'expiry_alert_days' => 'License expiry alert days',
        'api_rate_limit_per_min' => 'API rate limit per minute',
        'clock_skew_sec' => 'Allowed clock skew (seconds)',
        'billing_default_currency' => 'Default billing currency',
        'heartbeats_retention_days' => 'Heartbeat retention (days)',
        'connector_command_ttl_hours' => 'Connector command result wait (hours)',
        'update_approval_ttl_hours' => 'Update approval link validity (hours)',
        'dashboard_expiry_window_days' => 'Dashboard "nearing expiry" window (days)',
        'alert_email_recipients' => 'Alert email recipients (comma-separated list)',
    ],
    'note' => 'Times are stored in UTC. Defaults per build spec section 11.',
];
