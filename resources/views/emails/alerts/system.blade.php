@component('mail::message')
{{-- بريد التنبيهات التشغيلية — M10 (خطة التنفيذ §8-M10، مواصفات البناء §Monitoring) --}}
# {{ $alert->title }}

{{ $alert->body }}

**{{ __('monitoring.mail_severity') }}:** {{ __('monitoring.severity_'.$alert->severity) }}  
@if ($alert->installation)
**{{ __('monitoring.mail_installation') }}:** {{ $alert->installation->name }}  
@endif

{{ __('monitoring.mail_footer') }}

@component('mail::button', ['url' => route('alerts.index')])
{{ __('monitoring.mail_button') }}
@endcomponent

{{ __('common.app_name') }}
@endcomponent
