@component('mail::message')
{{-- بريد موافقة التحديث — M9 (مواصفات البناء §4.13/§10): عرض الإصدار الحالي والمستهدف
     والملاحظات والإلزامية قبل القرار — لا يبدأ التحديث إلا بموافقة موثقة --}}
# {{ __('updates.approval_request') }}

{{ __('updates.approval_mail_greeting', ['name' => $contactName]) }}

{{ __('updates.approval_mail_intro') }}

**{{ __('updates.select_installation') }}:** {{ $approval->installation?->name }} ({{ $approval->installation?->uid }})  
**{{ __('support.customer') }}:** {{ $approval->installation?->customer?->name }}  
**{{ __('updates.fields.component') }}:** {{ $approval->release?->component?->name }}  
**{{ __('updates.fields.target_version') }}:** {{ $approval->release?->version }}  
**{{ __('releases.fields.channel') }}:** {{ __('releases.channel_'.$approval->release?->channel) }}  
**{{ __('releases.fields.is_mandatory') }}:** {{ $approval->release?->isEffectivelyMandatory() ? __('updates.is_mandatory') : __('updates.optional') }}

**{{ __('releases.fields.notes') }}**

{{ $approval->release?->notes ?? '—' }}

{{ __('updates.approval_single_use') }}

@component('mail::button', ['url' => $approvalUrl])
{{ __('updates.approval_mail_button') }}
@endcomponent

{{ __('updates.approval_mail_footer') }}

{{ __('common.app_name') }}
@endcomponent
