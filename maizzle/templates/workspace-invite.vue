<template>
  <EmailLayout>
    <EmailMessage>
      <EmailHeading>
        <Raw>{{ __('mail.workspace_invite.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{!! __('mail.workspace_invite.intro', ['workspace' => e($workspaceName)]) !!}</Raw>
      </p>

      <p class="m-0 mt-4 leading-6">
        <Raw>@if($isAdmin)</Raw>
          <Raw>{!! __('mail.workspace_invite.role', ['role' => '<strong>'.e(__('mail.workspace_invite.roles.admin')).'</strong>']) !!}</Raw>
        <Raw>@elseif($requiresApproval)</Raw>
          <Raw>{!! __('mail.workspace_invite.role', ['role' => '<strong>'.e(__('mail.workspace_invite.roles.needs_approval')).'</strong>']) !!}</Raw>
        <Raw>@else</Raw>
          <Raw>{!! __('mail.workspace_invite.role', ['role' => '<strong>'.e(__('mail.workspace_invite.roles.member')).'</strong>']) !!}</Raw>
        <Raw>@endif</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.workspace_invite.button') }}</Raw>
      </EmailButton>

      <EmailSpacer height="24px" />

      <p class="m-0 leading-6 text-muted-foreground text-sm">
        <Raw>{{ __('mail.workspace_invite.expiry') }}</Raw>
      </p>
    </EmailMessage>
  </EmailLayout>
</template>
