@component('mail::message')
{{-- بريد موافقة جلسة الدعم — M8 (مواصفات البناء §7.6): عرض الصلاحيات والمدة قبل القرار --}}
# {{ __('support.approval_request') }}

{{ __('support.approval_mail_greeting', ['name' => $contactName]) }}

{{ __('support.approval_mail_intro') }}

**{{ __('support.installation') }}:** {{ $session->installation?->name }} ({{ $session->installation?->uid }})  
**{{ __('support.customer') }}:** {{ $session->installation?->customer?->name }}  
**{{ __('support.approval_agent_line', ['name' => '']) }}** {{ $session->agent?->name }}  
**{{ __('support.approval_duration_line', ['min' => '']) }}** {{ $session->requested_duration_min }}  
**{{ __('support.approval_reason_line') }}** {{ $session->reason }}

**{{ __('support.approval_scopes_line') }}**

@foreach ($session->scopes as $scope)
- {{ __('support.scope_'.$scope) }} (`{{ $scope }}`)
@endforeach

{{ __('support.approval_single_use') }}

@component('mail::button', ['url' => $approvalUrl])
{{ __('support.approval_mail_button') }}
@endcomponent

{{ __('support.approval_mail_footer') }}

{{ __('common.app_name') }}
@endcomponent
